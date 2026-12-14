<?php
declare(strict_types=1);
/** Evaluates how much a no-payment booking can be trusted, from facts the system actually knows. */
final class GuestTrust {
    public static function evaluate(array $history,?array $account): array {
        $facts=[];
        $facts[]=['ok'=>$account&&!empty($account['email_verified_at']),'text'=>$account?(!empty($account['email_verified_at'])?'Email address verified':'Email address not verified'):'No customer account (legacy booking)'];
        $facts[]=['ok'=>!empty($account['phone']),'text'=>!empty($account['phone'])?'Mobile number on file':'No mobile number on file'];
        $facts[]=['ok'=>$history['completed']>0,'text'=>$history['completed'].' completed '.($history['completed']===1?'visit':'visits')];
        $facts[]=['ok'=>$history['no_show']===0,'text'=>$history['no_show'].' no-show'.($history['no_show']===1?'':'s')];
        if($history['cancelled']>0)$facts[]=['ok'=>$history['cancelled']<3,'text'=>$history['cancelled'].' cancellation'.($history['cancelled']===1?'':'s').' by the guest'];
        if($history['active']>0)$facts[]=['ok'=>$history['active']<3,'text'=>$history['active'].' other open request'.($history['active']===1?'':'s')];
        [$level,$label]=match(true){
            $history['no_show']>=2=>['risk','High risk: repeated no-shows'],
            $history['no_show']===1=>['watch','Watch: one earlier no-show'],
            $history['completed']>=2=>['trusted','Trusted returning guest'],
            $history['total']===0=>['new','New guest: first booking'],
            default=>['ok','Standard guest'],
        };
        return ['level'=>$level,'label'=>$label,'facts'=>$facts];
    }
}

final class ReservationWorkflowService {
    public function __construct(private GuestRepository $repo,private AccountRepository $accounts,private NotificationService $notifications,private EmailTransport $mail){}
    private function events():AccountEvents{return new AccountEvents($this->accounts);}
    private function settings():array{return $this->repo->settings();}
    private function tx(callable $action):mixed{
        $p=$this->repo->pdo;$p->beginTransaction();
        try{$this->repo->lock();$result=$action();$p->commit();return $result;}
        catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    private function own(int $userId,int $id,bool $lock=false):array{$r=$this->accounts->own($userId,$id,$lock);if(!$r)throw new InvalidArgumentException('Reservation unavailable.');return $r;}
    public static function maskEmail(string $email):string{[$name,$domain]=array_pad(explode('@',$email,2),2,'');return mb_substr($name,0,1).str_repeat('*',max(2,mb_strlen($name)-1)).'@'.$domain;}

    // ---- 1. Email confirmation of a new request --------------------------------------------------------------
    /** Emails a fresh six-digit code. Returns false when the provider did not accept the message (the request stays held until its short deadline). */
    public function sendCode(int $userId,int $id,bool $resend=false):bool{
        $verification=new VerificationService($this->repo,$this->mail);$r=$this->own($userId,$id);
        if($r['status']!=='unconfirmed'||strtotime((string)$r['hold_until'])<=time())throw new InvalidArgumentException('This request is no longer waiting for confirmation. Please make a new reservation.');
        if($resend){$last=$this->repo->query("SELECT created_at FROM verification_codes WHERE reservation_id=? AND purpose='confirm' ORDER BY id DESC LIMIT 1",[$id])->fetchColumn();if($last&&strtotime((string)$last)>time()-60)throw new InvalidArgumentException('Please wait a minute before asking for another code.');}
        $verification->limit('confirm-code:'.$id,6,3600);$verification->limit('confirm-code-user:'.$userId,12,3600);
        $user=$this->accounts->user($userId);$email=(string)$user['email'];$code=(string)random_int(100000,999999);$records=new VerificationRepository($this->repo);$p=$this->repo->pdo;$p->beginTransaction();
        try{$key=$records->issue($id,'confirm',$email,password_hash($code,PASSWORD_DEFAULT));$p->commit();}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
        $minutes=max(1,(int)ceil((min(strtotime((string)$r['hold_until']),time()+600)-time())/60));$when=AccountEvents::when($r);
        $this->mail->templateParams=['customer_name'=>$user['firstname'],'confirm_code'=>$code,'email_heading'=>'Confirm your reservation','action_url'=>AccountAuthService::baseUrl().'/my-reservations.php?reservation='.$id,'action_label'=>'Open my reservation','support_contact'=>(string)($this->settings()['restaurantEmail']??'')];
        try{$ok=$this->mail->send($email,'Confirm your Savoria reservation',"Your confirmation code is $code. Enter it on the website within $minutes minutes to confirm your request for {$r['guests']} guests on $when. Until it is confirmed the request is not sent to our staff and the table is released automatically. If you did not make this request, ignore this email.");}
        finally{$this->mail->templateParams=[];}
        if(!$ok)$records->failure($id,$key);
        return $ok;
    }
    public function confirm(int $userId,int $id,string $code):array{
        $code=trim($code);if(!preg_match('/^[0-9]{6}$/D',$code))throw new InvalidArgumentException('Enter the six-digit code from your email.');
        $verification=new VerificationService($this->repo,$this->mail);$verification->limit('confirm-attempt:'.$id,10,3600);
        $r=$this->own($userId,$id);
        if($r['status']==='pending'&&$r['confirmed_at'])return ['status'=>'pending','deadline'=>$r['hold_until'],'already'=>true];
        if($r['status']!=='unconfirmed'||strtotime((string)$r['hold_until'])<=time())throw new InvalidArgumentException('This request has expired and the table was released. Please make a new reservation.');
        $user=$this->accounts->user($userId);
        if(!$verification->consume($id,'confirm',(string)$user['email'],$code))throw new InvalidArgumentException('That code is not correct or has expired. You can request a new one.');
        return $this->tx(function()use($userId,$id){
            $r=$this->own($userId,$id,true);
            if($r['status']!=='unconfirmed'||strtotime((string)$r['hold_until'])<=time())throw new InvalidArgumentException('This request has expired and the table was released. Please make a new reservation.');
            $policy=new BookingPolicy($this->settings());
            try{$deadline=$policy->deadline($r['res_date'],substr($r['res_time'],0,5));}
            catch(InvalidArgumentException $e){$this->repo->status($id,'expired');$this->repo->audit($id,'expired',$r,$this->repo->find($id),'Too little staff review time remained at confirmation.');throw $e;}
            $before=$r;$this->repo->confirmRequest($id,$deadline);$after=$this->repo->find($id);$this->repo->audit($id,'confirmed by customer',$before,$after,'Email code verified');$this->notifications->queue($id,'Verified request received');
            return ['status'=>'pending','deadline'=>$deadline];
        });
    }

    // ---- 2. Check-in (opens N minutes before the reservation time) ---------------------------------------------
    public function checkInWindow(array $r):array{$s=$this->settings();$start=strtotime($r['res_date'].' '.$r['res_time']);return ['opens'=>$start-(int)$s['checkin_minutes']*60,'closes'=>$start+(int)$s['no_show_minutes']*60,'start'=>$start];}
    public function checkIn(int $userId,int $id):array{
        return $this->tx(function()use($userId,$id){
            $r=$this->own($userId,$id,true);if($r['checked_in_at'])return ['already'=>true,'at'=>$r['checked_in_at']];
            if($r['status']!=='confirmed')throw new InvalidArgumentException('Only confirmed reservations can be checked in.');
            $w=$this->checkInWindow($r);$minutes=(int)$this->settings()['checkin_minutes'];
            if(time()<$w['opens'])throw new InvalidArgumentException("Check-in opens at ".date('g:i A',$w['opens'])." ($minutes minutes before your reservation).");
            if(time()>$w['closes'])throw new InvalidArgumentException('The check-in period for this reservation has ended. Please speak to our host.');
            $this->repo->checkIn($id);$after=$this->repo->find($id);$this->repo->audit($id,'checked in',$r,$after,'Guest checked in');
            $t=$this->repo->tableById((int)$r['table_id']);$this->events()->notice($after,'checked_in','Guest checked in',$r['guest_name'].' is here for '.date('g:i A',$w['start']).' · Table '.($t['label']??'-').'.',false,true,false);
            return ['already'=>false,'at'=>$after['checked_in_at']];
        });
    }
    public function staffCheckIn(int $id):void{
        $this->tx(function()use($id){
            $r=$this->repo->find($id);if($r['status']!=='confirmed')throw new InvalidArgumentException('Only confirmed reservations can be checked in.');if($r['res_date']!==date('Y-m-d'))throw new InvalidArgumentException('Guests can only be checked in on the day of their visit.');
            $this->repo->checkIn($id);$this->repo->audit($id,'checked in by staff',$r,$this->repo->find($id),'Checked in at the host stand');
        });
    }
    /** Maintenance: confirmed bookings with no check-in after the grace period are released so the table can be re-sold. */
    public function releaseNoShows():int{
        $s=$this->settings();if(empty($s['auto_release']))return 0;$count=0;
        foreach($this->repo->noShowCandidates((int)$s['no_show_minutes']) as $candidate){
            $rid=(int)$candidate;
            $this->tx(function()use($rid,&$count,$s){
                $r=$this->repo->find($rid);if($r['status']!=='confirmed'||$r['checked_in_at'])return;
                $this->repo->status($rid,'no-show');$this->repo->withdraw($rid);$this->repo->closeProposalsFor($rid);$this->repo->audit($rid,'released automatically',$r,$this->repo->find($rid),'No check-in within '.$s['no_show_minutes'].' minutes of the reservation time');
                $this->notifications->queue($rid,'Released: no check-in');$count++;
            });
        }
        return $count;
    }

    // ---- 3. Rearranging a booking: staff proposes, the customer decides --------------------------------------
    public function propose(int $staffId,int $id,int $tableId,string $date,string $time,string $message):int{
        $message=trim($message);if($message===''||mb_strlen($message)>300)throw new InvalidArgumentException('Tell the guest why (up to 300 characters).');
        return $this->tx(function()use($staffId,$id,$tableId,$date,$time,$message){
            $r=$this->repo->find($id);$s=$this->settings();if(!in_array($r['status'],['pending','confirmed'],true))throw new InvalidArgumentException('Only pending or confirmed reservations can be rearranged.');
            $start=strtotime($r['res_date'].' '.$r['res_time']);if($start<=time()+1800)throw new InvalidArgumentException('This visit is too close to propose a change online. Please call the guest.');
            $currentTime=substr($r['res_time'],0,5);$date=$date!==''?$date:$r['res_date'];$time=$time!==''?$time:$currentTime;$moved=$date!==$r['res_date']||$time!==$currentTime;
            if($tableId===(int)$r['table_id']&&!$moved)throw new InvalidArgumentException('Choose a different table or a different time.');
            if($moved&&!(new BookingPolicy($s))->open($date,$time))throw new InvalidArgumentException('That replacement time is not an open seating.');
            if($this->repo->table($date,$time,(int)$r['guests'],$id,$tableId,(int)$r['dining_minutes'],(int)$r['buffer_minutes'])!==$tableId)throw new InvalidArgumentException('That table is not free for the guest\'s party at that time.');
            $respondBy=min(time()+(int)$s['proposal_hours']*3600,$start-1800);if($respondBy<time()+600)throw new InvalidArgumentException('This visit is too close to give the guest time to respond. Please call them.');
            $pid=$this->repo->createProposal($id,(int)$r['table_id'],$tableId,$moved?$date:null,$moved?$time:null,$message,$staffId,date('Y-m-d H:i:s',$respondBy));
            $p=$this->repo->proposal($pid);$this->repo->audit($id,'rearrangement proposed',$r,$r,'To table '.$p['to_label'].($moved?" on $date $time":'').': '.$message);
            $what='Table '.$p['to_label'].' ('.$p['to_area'].')'.($moved?', '.date('D, M j',strtotime($date)).' at '.date('g:i A',strtotime($time)):'');
            $this->events()->notice($r,'proposal','Action needed: new table suggested',"We would like to move {$r['short_reference']} to $what. Reason: $message Your current booking stays as it is unless you accept. Please reply by ".date('M j, g:i A',$respondBy).'.',true,false,true);
            return $pid;
        });
    }
    public function respond(int $userId,int $id,int $proposalId,bool $accept):string{
        $outcome='';$error=null;
        $this->tx(function()use($userId,$id,$proposalId,$accept,&$outcome,&$error){
            $r=$this->own($userId,$id,true);$p=$this->repo->proposal($proposalId);
            if(!$p||(int)$p['reservation_id']!==$id||$p['status']!=='pending')throw new InvalidArgumentException('This suggestion is no longer open.');
            if(strtotime($p['respond_by'])<=time()){$this->repo->closeProposal($proposalId,'expired');$error='This suggestion has expired, so your original booking stays as it is.';return;}
            if(!$accept){$this->repo->closeProposal($proposalId,'declined');$this->repo->audit($id,'rearrangement declined by customer',$r,$r,'Guest keeps the original arrangement');$this->events()->notice($r,'proposal_declined','Guest declined the change','Declined the move to Table '.$p['to_label'].'. The original booking stays in place.',false,true,false);$outcome='declined';return;}
            if(!in_array($r['status'],['pending','confirmed'],true)||strtotime($r['res_date'].' '.$r['res_time'])<=time())throw new InvalidArgumentException('This reservation can no longer be changed.');
            $date=$p['new_date']?:$r['res_date'];$time=$p['new_time']?substr($p['new_time'],0,5):substr($r['res_time'],0,5);
            if($this->repo->table($date,$time,(int)$r['guests'],$id,(int)$p['to_table_id'],(int)$r['dining_minutes'],(int)$r['buffer_minutes'])!==(int)$p['to_table_id']){$this->repo->closeProposal($proposalId,'expired');$this->events()->notice($r,'proposal_expired','Suggested table no longer free','Table '.$p['to_label'].' was taken before the guest accepted. Propose another option.',false,true,false);$error='Sorry, that table was taken a moment ago. Your original booking is unchanged and staff will be in touch.';return;}
            $target=['res_date'=>$date,'res_time'=>$time.':00','guests'=>$r['guests']];$this->repo->updateVisit($id,$target,(int)$p['to_table_id'],$r['status'],$r);
            if($date!==$r['res_date']||$time!==substr($r['res_time'],0,5))$this->repo->query('UPDATE reservations SET reminder_sent_at=NULL WHERE reservation_id=?',[$id]);
            $this->repo->closeProposal($proposalId,'accepted');$after=$this->repo->find($id);$this->repo->audit($id,'rearrangement accepted by customer',$r,$after,'Moved to table '.$p['to_label']);
            $this->events()->notice($after,'proposal_accepted','Your reservation was updated','Now Table '.$p['to_label'].' ('.$p['to_area'].'), '.AccountEvents::when($after).'. Reference '.$r['short_reference'].'.',true,true,true);$outcome='accepted';
        });
        if($error!==null)throw new InvalidArgumentException($error);
        return $outcome;
    }
    public function withdrawProposal(int $id):void{
        $this->tx(function()use($id){
            $r=$this->repo->find($id);if(!$this->repo->pendingProposal($id))throw new InvalidArgumentException('There is no open suggestion to withdraw.');
            $this->repo->closeProposalsFor($id);$this->repo->audit($id,'rearrangement withdrawn',$r,$r,'Staff withdrew the suggestion');
            $this->events()->notice($r,'proposal_withdrawn','Suggestion withdrawn','The earlier table suggestion was withdrawn. Your booking '.$r['short_reference'].' stays exactly as it was.',true,false,true);
        });
    }
    public function expireProposals():int{
        $n=0;foreach($this->repo->expiredProposals() as $row){$this->tx(function()use($row,&$n){$this->repo->closeProposal((int)$row['id'],'expired');$r=$this->repo->find((int)$row['reservation_id']);$this->repo->audit((int)$r['reservation_id'],'rearrangement expired',$r,$r,'No answer from the guest');$this->events()->notice($r,'proposal_expired','Table suggestion unanswered','The guest did not answer in time; the original booking is unchanged.',false,true,false);$n++;});}
        return $n;
    }
}
