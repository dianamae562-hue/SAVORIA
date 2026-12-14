<?php
final class GuestBookingService {
 public function __construct(private GuestRepository $repo,private NotificationService $notifications){}
 private function transaction(callable $action):mixed{
  $p=$this->repo->pdo;$p->beginTransaction();try{$this->repo->lock();$this->expireLocked();$result=$action();$p->commit();return $result;}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 public static function actorId():?int{return isset($_SESSION['user_id'])?(int)$_SESSION['user_id']:null;}
 private function policy():BookingPolicy{return new BookingPolicy($this->repo->settings());}
 private function expireLocked():void{foreach($this->repo->expireCandidates() as $row){$id=(int)$row['reservation_id'];$before=$this->repo->find($id);$this->repo->status($id,'expired');$this->repo->withdraw($id);$this->repo->audit($id,'expired',$before,$this->repo->find($id));$this->notifications->queue($id,'Request expired before approval');}}
 public function expire():void{$this->transaction(fn()=>null);}
 public function normalize(array $data,bool $validateVisit=true):array{
  $d=['date'=>(string)($data['date']??''),'time'=>(string)($data['time']??''),'guests'=>filter_var($data['guests']??null,FILTER_VALIDATE_INT),'guest_name'=>trim((string)($data['guest_name']??'')),'guest_email'=>strtolower(trim((string)($data['guest_email']??''))),'guest_phone'=>trim((string)($data['guest_phone']??'')),'theme_id'=>(int)($data['theme_id']??0),'notes'=>trim((string)($data['notes']??''))];
  if($validateVisit&&(!$d['guests']||$d['guests']<1||$d['guests']>$this->policy()->settings['max_guests']||!$this->policy()->open($d['date'],$d['time'])))throw new InvalidArgumentException('Choose an eligible seating time and party size.');
  if($d['guest_name']===''||mb_strlen($d['guest_name'])>161||strlen($d['guest_email'])>120||!filter_var($d['guest_email'],FILTER_VALIDATE_EMAIL)||mb_strlen($d['notes'])>300||($d['guest_phone']!==''&&!preg_match('/^[+0-9 ()-]{7,30}$/D',$d['guest_phone'])))throw new InvalidArgumentException('Check your name, email, optional phone, and notes (maximum 300 characters).');
  if($validateVisit){$this->occasion($d);$this->policy()->deadline($d['date'],$d['time']);}return $d;
 }
 private function occasion(array $data,?int $preserve=null):?int{$id=(int)($data['theme_id']??0);if($id&&$id!==$preserve&&!$this->repo->activeOccasion($id))throw new InvalidArgumentException('Choose an available occasion.');return $id?:null;}
 public function availability(string $date,int $guests):array{
  $policy=$this->policy();if(!validDate($date)||$guests<1||$guests>$policy->settings['max_guests'])throw new InvalidArgumentException('Choose a valid date and party size.');
  // Read-only availability ignores expired holds. Allocation always rechecks under the mutex.
  $out=[];foreach($policy->settings['slots'] as $time){$open=$policy->open($date,$time)&&!$this->repo->closed($date,$time);if($open){try{$policy->deadline($date,$time);}catch(InvalidArgumentException){$open=false;}}$out[]=['time'=>$time,'open'=>$open,'available'=>$open&&$this->repo->table($date,$time,$guests)!==null];}return $out;
 }
 public function reserveIntent(string $intentId,string $owner):array{
  return $this->transaction(function()use($intentId,$owner){$intent=(new IntentRepository($this->repo))->find($intentId,$owner,true);if(!$intent)throw new InvalidArgumentException('Booking submission unavailable.');
   if($intent['reservation_id'])return $this->result((int)$intent['reservation_id']);
   if(!$intent['verified']||strtotime($intent['expires_at'])<=time())throw new InvalidArgumentException('Verify your email before reserving.');
   $data=$this->normalize(json_decode($intent['payload'],true,512,JSON_THROW_ON_ERROR));$policy=$this->policy();$table=$this->repo->table($data['date'],$data['time'],$data['guests']);if(!$table)throw new InvalidArgumentException('That seating is no longer available. Your details remain saved; choose another time.');
   $id=$this->repo->create($data,$table,$this->occasion($data),$policy->deadline($data['date'],$data['time']),$policy->settings);(new IntentRepository($this->repo))->bind($intentId,$id);$this->repo->audit($id,'request created',null,$this->repo->find($id));$this->notifications->queue($id,'Verified request received');return $this->result($id);
  });
 }
 public function result(int $id):array{$r=$this->repo->find($id);return ['reference'=>$r['booking_reference'],'status'=>$r['status'],'deadline'=>$r['hold_until']];}
 public function cancel(int $id,string $reason=''):void{$this->expire();$this->transaction(function()use($id,$reason){$r=$this->repo->find($id);$cutoff=$this->policy()->settings['cancel_minutes'];if(!in_array($r['status'],['pending','confirmed'],true)||strtotime($r['res_date'].' '.$r['res_time'])<=time()+$cutoff*60)throw new InvalidArgumentException('This reservation can no longer be cancelled.');$this->repo->restaurantCancel($id,$reason);$this->repo->withdraw($id);$this->repo->audit($id,'cancelled',$r,$this->repo->find($id),$reason);$this->notifications->queue($id,'Reservation cancelled'.($reason!==''?': '.$reason:''));});}
 public function update(int $id,array $data):void{$this->expire();$this->transaction(function()use($id,$data){$r=$this->repo->find($id);if(!in_array($r['status'],['pending','confirmed'],true)||strtotime($r['res_date'].' '.$r['res_time'])<=time())throw new InvalidArgumentException('This reservation cannot be updated.');$d=(string)($data['date']??'');$t=(string)($data['time']??'');$g=filter_var($data['guests']??null,FILTER_VALIDATE_INT);$material=$d!==$r['res_date']||$t!==substr($r['res_time'],0,5)||$g!==(int)$r['guests'];$notes=trim((string)($data['notes']??''));if(mb_strlen($notes)>300)throw new InvalidArgumentException('Notes must be at most 300 characters.');$theme=$this->occasion($data,(int)($r['theme_id']??0));
   if($material){$policy=$this->policy();if(!$g||$g<1||$g>$policy->settings['max_guests']||!$policy->open($d,$t))throw new InvalidArgumentException('Choose an eligible replacement seating.');if(!$this->repo->table($d,$t,$g,$id))throw new InvalidArgumentException('No suitable table remains for that change.');$this->repo->requestChange($id,$d,$t,$g);}
   $this->repo->notes($id,$notes,$theme);$this->repo->audit($id,$material?'change requested':'details updated',$r,$this->repo->find($id));$this->notifications->queue($id,$material?'Change requested; original booking remains in place':'Booking details updated');
  });}
 public function withdraw(int $id):void{$this->transaction(function()use($id){if(!$this->repo->change($id))throw new InvalidArgumentException('No pending change to withdraw.');$r=$this->repo->find($id);$this->repo->withdraw($id);$this->repo->audit($id,'change withdrawn',$r,$r);$this->notifications->queue($id,'Change withdrawn; original booking unchanged');});}
 public function decide(int $id,string $decision,int $preferred=0,string $reason=''):void{
  $this->expire();$this->transaction(function()use($id,$decision,$preferred,$reason){$r=$this->repo->find($id);$policy=$this->policy();$start=strtotime($r['res_date'].' '.$r['res_time']);$change=$this->repo->change($id);
   if(in_array($decision,['seat','complete','no-show'],true)){
    if($decision==='seat'){$window=(int)($policy->settings['checkin_minutes']??20);if($r['status']!=='confirmed'||$start>time()+$window*60)throw new InvalidArgumentException('Only confirmed guests may be seated, and only from '.$window.' minutes before their reservation time.');if(!$this->repo->table(date('Y-m-d'),date('H:i:s'),(int)$r['guests'],$id,(int)$r['table_id'],max((int)$r['dining_minutes'],(int)ceil((strtotime($r['occupancy_end'])-time())/60)),(int)$r['buffer_minutes']))throw new InvalidArgumentException('The assigned table is still occupied or conflicts with another booking. Reassign before seating.');$this->repo->seat($id);$this->repo->withdraw($id);}
    elseif($decision==='complete'){if($r['status']!=='seated')throw new InvalidArgumentException('Only seated visits may be completed.');$this->repo->complete($id,(int)$r['buffer_minutes']);}
    else{if($r['status']!=='confirmed'||time()<$start+$policy->settings['no_show_minutes']*60)throw new InvalidArgumentException('The configured no-show grace period has not passed.');$this->repo->status($id,'no-show');$this->repo->withdraw($id);}
   }elseif($decision==='reassign'){
    if(!in_array($r['status'],['pending','confirmed','seated'],true)||($r['status']!=='seated'&&$start<=time()))throw new InvalidArgumentException('This booking cannot be reassigned.');
    $d=$r['res_date'];$t=substr($r['res_time'],0,5);$dining=(int)$r['dining_minutes'];$buffer=(int)$r['buffer_minutes'];if($r['status']==='seated'){$d=date('Y-m-d');$t=date('H:i');$dining=max($dining,(int)ceil((strtotime($r['occupancy_end'])-time())/60));}
    $table=$this->repo->table($d,$t,(int)$r['guests'],$id,$preferred,$dining,$buffer);if(!$table)throw new InvalidArgumentException('That table conflicts with another visit, closure, or capacity rule.');$this->repo->reassign($id,$table);
   }elseif($decision==='decline-change'){if(!$change)throw new InvalidArgumentException('No pending change exists.');$this->repo->decideChange((int)$change['id'],'declined');}
   elseif($decision==='decline'){if($r['status']!=='pending')throw new InvalidArgumentException('Only pending requests may be declined.');$this->repo->decision($id,'declined',$reason,self::actorId());$this->repo->withdraw($id);$this->repo->closeProposalsFor($id);}
   elseif(in_array($decision,['approve','approve-change'],true)){
    if(!in_array($r['status'],['pending','confirmed'],true)||$start<=time())throw new InvalidArgumentException('This booking is no longer eligible.');if($decision==='approve'&&$r['status']!=='pending')throw new InvalidArgumentException('Booking is already confirmed.');$target=$decision==='approve-change'?($change?:throw new InvalidArgumentException('No pending change exists.')):$r;
    $snapshot=$decision==='approve-change'?$policy->settings:$r;$targetTime=substr($target['res_time'],0,5);if(strtotime($target['res_date'].' '.$targetTime)<=time()+$policy->settings['lead_minutes']*60)throw new InvalidArgumentException('Approval cutoff has passed.');$table=$this->repo->table($target['res_date'],$targetTime,(int)$target['guests'],$id,$decision==='approve'?(int)$r['table_id']:0,(int)$snapshot['dining_minutes'],(int)$snapshot['buffer_minutes']);if(!$table)throw new InvalidArgumentException('No table remains for that visit.');$this->repo->updateVisit($id,$target,$table,'confirmed',$snapshot);$this->repo->decision($id,'confirmed',$reason,self::actorId());if($decision==='approve-change')$this->repo->decideChange((int)$change['id'],'approved');
   }else throw new InvalidArgumentException('Unknown reservation action.');
   $after=$this->repo->find($id);$this->repo->audit($id,$decision,$r,$after,$reason);$this->notifications->queue($id,'Restaurant action: '.$decision.($reason!==''?'. '.$reason:''));
  });
 }
 public function closure(array $data):void{
  $this->transaction(function()use($data){$date=(string)($data['date']??'');$slot=(string)($data['time']??'');$reason=trim((string)($data['reason']??''));$mode=(string)($data['mode']??'close');if(!validDate($date)||($slot!==''&&!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$slot))||$reason===''||mb_strlen($reason)>160||!in_array($mode,['open','close'],true))throw new InvalidArgumentException('Choose a valid date, slot, action, and reason.');$this->repo->closureChange($date,$slot,$reason,$mode==='open');$this->repo->audit(null,'availability '.$mode,null,null,$date.' '.$slot.' '.$reason);});
 }
}


