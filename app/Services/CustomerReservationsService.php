<?php
final class EmailTemplates {
 public static function frame(string $title,string $message,string $url,string $label):string{$e=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');return '<!doctype html><html><body style="margin:0;background:#FAF8F5;color:#5B5750;font:16px/1.6 Arial,sans-serif"><div style="max-width:600px;margin:32px auto;padding:40px;background:#fff;border:1px solid #E7E3DC;border-radius:12px"><p style="font:30px Georgia,serif;color:#1C1A17">Savoria</p><h1 style="font:32px Georgia,serif;color:#1C1A17">'.$e($title).'</h1><p>'.$e($message).'</p><p><a style="display:inline-block;padding:14px 24px;border-radius:8px;background:#7A4E2D;color:#fff;text-decoration:none" href="'.$e($url).'">'.$e($label).'</a></p><p style="font-size:13px">Good food. Warm welcomes.</p></div></body></html>';}
 public static function account(string $title,string $url,string $label):string{return self::frame($title,'If you did not request this, you can safely ignore this message.',$url,$label);}
 public static function reservation(string $title,string $message,int $id):string{return self::frame($title,$message,AccountAuthService::baseUrl().'/my-reservations.php?reservation='.$id,'View my reservation');}
}
final class AccountEvents {
 public function __construct(private AccountRepository $accounts){}
 private function table(array $r):array{return $this->accounts->run('SELECT label,area FROM dining_tables WHERE table_id=?',[(int)($r['table_id']??0)])->fetch()?:['label'=>'-','area'=>''];}
 public static function when(array $r):string{return date('D, M j',strtotime($r['res_date'])).' at '.date('g:i A',strtotime($r['res_time']));}
 /** Staff recipients, kept in one place so every staff alert behaves the same. */
 private function staff():array{return $this->accounts->run("SELECT user_id FROM users WHERE role='admin' AND status='active'")->fetchAll();}
 private function queueMail(array $r,string $title,string $message,?int $userId):void{
  $email=$r['guest_email']??null;if($userId){$u=$this->accounts->user($userId);if($u)$email=$u['email'];}if(!$email)return;$id=(int)$r['reservation_id'];$html=null;
  try{$html=EmailTemplates::reservation($title,$message,$id);}catch(RuntimeException){/* Delivery remains queued until APP_URL is configured. */}
  $this->accounts->run('INSERT INTO notification_log(reservation_id,recipient,subject,message,html_body,account_user_id,created_at) VALUES(?,?,?,?,?,?,?)',[$id,$email,$title,$message,$html,$userId?:null,date('Y-m-d H:i:s')]);
 }
 public function reservation(array $r,string $event):void{
  $id=(int)$r['reservation_id'];$settings=(new SettingsRepository($this->accounts->pdo))->all();$checkin=(int)($settings['checkin_minutes']??20);$grace=(int)($settings['no_show_minutes']??15);
  $type=match(true){$event==='reminder'=>'reminder',$r['status']==='pending'=>'received',$r['status']==='cancelled'=>$r['cancelled_by']==='customer'?'cancelled_customer':'cancelled_restaurant',default=>$r['status']};
  $titles=['received'=>'Reservation received','confirmed'=>'Your table is confirmed','declined'=>'Your reservation was declined','expired'=>'Your reservation request expired','cancelled_customer'=>'Reservation cancelled','cancelled_restaurant'=>'Your reservation was cancelled','reminder'=>'Your visit is coming up','seated'=>'Welcome to Savoria','completed'=>'Thank you for joining us','no-show'=>'Your table was released'];
  $title=$titles[$type]??'Reservation update';$short=$r['short_reference'];$t=$this->table($r);$where='Table '.$t['label'].($t['area']?' ('.$t['area'].')':'');$when=self::when($r);$start=strtotime($r['res_date'].' '.$r['res_time']);
  $reason=trim((string)($r['decision_reason']??$r['cancel_reason']??''));
  $message=match($type){
   'received'=>"$short · $where · $when · {$r['guests']} guests. Your email is confirmed and staff are reviewing the request. Decision due by ".date('M j, g:i A',strtotime($r['hold_until'])).'.',
   'confirmed'=>"$short is confirmed: $where, $when, {$r['guests']} guests. Check in from ".date('g:i A',$start-$checkin*60)." ($checkin minutes before). Your table is held until ".date('g:i A',$start+$grace*60).'.',
   'declined'=>"$short ($when) could not be accepted.".($reason!==''?" Reason: $reason":'').' You are welcome to choose another time.',
   'expired'=>empty($r['confirmed_at'])?"$short was not confirmed in time, so the table was released. Make a new reservation whenever you are ready.":"$short expired before staff could review it. Please make a new reservation.",
   'reminder'=>"A reminder for $short: $where, $when. Check-in opens at ".date('g:i A',$start-$checkin*60).' on the day.',
   'no-show'=>"$short ($when) was released because no check-in was received within $grace minutes of your time.",
   'cancelled_restaurant'=>"$short ($when) was cancelled by the restaurant.".($reason!==''?" $reason":''),
   default=>"$short · $where · ".ucfirst($r['status']).' · '.$when.'.'};
  if($type==='cancelled_customer'&&$reason!=='')$message.=" Reason: $reason";
  $message=mb_substr($message,0,300);$userId=(int)($r['user_id']??0);if($userId)$this->accounts->notify($userId,$type,$title,$message,$id);
  // Staff only hear about requests the customer has actually confirmed.
  if(!empty($r['confirmed_at'])&&in_array($type,['received','cancelled_customer'],true))foreach($this->staff() as $staff)$this->accounts->notify((int)$staff['user_id'],$type,$type==='received'?'New reservation request':'Customer cancellation',mb_substr($r['guest_name'].' · '.$message,0,300),$id);
  if(in_array($type,['received','confirmed','declined','expired','cancelled_customer','cancelled_restaurant','reminder','seated','completed','no-show'],true)&&($type!=='reminder'||!$userId||$this->accounts->reminderPreference($userId)))$this->queueMail($r,$title,$message,$userId?:null);
 }
 /** Custom notices (check-in, table-change proposals...). Customer in-app + email, and/or staff in-app. */
 public function notice(array $r,string $type,string $title,string $message,bool $toCustomer=true,bool $toStaff=false,bool $email=true):void{
  $id=(int)$r['reservation_id'];$message=mb_substr($message,0,300);$userId=(int)($r['user_id']??0);
  if($toCustomer&&$userId)$this->accounts->notify($userId,$type,$title,$message,$id);
  if($toStaff)foreach($this->staff() as $staff)$this->accounts->notify((int)$staff['user_id'],$type,$title,mb_substr(($r['guest_name']??'Guest').' · '.$message,0,300),$id);
  if($toCustomer&&$email)$this->queueMail($r,$title,$message,$userId?:null);
 }
}
class CustomerReservationsService {
 public function __construct(private AccountRepository $accounts,private GuestRepository $repo,private GuestBookingService $bookings,private NotificationService $notifications,private ?EmailTransport $mail=null){$this->mail??=new EmailTransport();}
 public function workflow():ReservationWorkflowService{return new ReservationWorkflowService($this->repo,$this->accounts,$this->notifications,$this->mail);}
 public function create(int $userId,array $input,string $key):array{
  if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Please refresh the booking form and try again.');$user=$this->accounts->user($userId);if(!$user||$user['role']!=='customer'||$user['status']!=='active'||!$user['email_verified_at'])throw new InvalidArgumentException('Please verify your email before reserving.');$profile=['guest_name'=>$user['firstname'].' '.$user['lastname'],'guest_email'=>$user['email'],'guest_phone'=>AccountAuthService::phone((string)($user['phone']??''))];$data=$this->bookings->normalize(array_merge($input,$profile),false);$hash=hash('sha256',json_encode($data));$p=$this->repo->pdo;$p->beginTransaction();
  try{$this->repo->lock();foreach($this->repo->expireCandidates() as $expired){$expiredId=(int)$expired['reservation_id'];$this->repo->status($expiredId,'expired');$this->notifications->queue($expiredId,'Request expired before approval');}$saved=$this->accounts->run('SELECT * FROM account_booking_keys WHERE user_id=? AND submission_key=?',[$userId,$key])->fetch();if($saved){if(!hash_equals($saved['fingerprint'],$hash))throw new InvalidArgumentException('This request was already used for different details. Please start again.');$r=$this->accounts->own($userId,(int)$saved['reservation_id']);$p->commit();return $this->result($r);}
   // Expired holds are ignored by allocation and will be persisted by the expiry worker.
   $data=$this->bookings->normalize($data);$policy=new BookingPolicy($this->repo->settings());$limits=$policy->settings;
   // No payment is taken, so the request is rate-limited and must be confirmed by an emailed code before staff ever see it.
   if($this->repo->unconfirmedCount($userId)>=1)throw new InvalidArgumentException('Please confirm or cancel your earlier request before making another one.');
   if($this->repo->activeCount($userId)>=(int)$limits['max_active_per_guest'])throw new InvalidArgumentException('You already have '.(int)$limits['max_active_per_guest'].' open reservations. Please wait for a decision or cancel one before booking again.');
   if(!$this->mail->configured())throw new RuntimeException('Email confirmation is unavailable right now, so no table has been held. Please contact the restaurant.');
   $preferred=(int)($input['table_id']??0);$table=$this->repo->table($data['date'],$data['time'],$data['guests'],0,$preferred);
   if(!$table)throw new InvalidArgumentException($preferred?'That table is no longer available for your party at this time. Please choose another table or time.':'That time is no longer available. Please choose another.');
   $policy->deadline($data['date'],$data['time']);$hold=date('Y-m-d H:i:s',time()+(int)$limits['confirm_minutes']*60);
   $id=$this->repo->create($data,$table,$data['theme_id']?:null,$hold,$policy->settings,'unconfirmed');$short=self::shortReference($this->accounts);$this->accounts->run('UPDATE reservations SET user_id=?,short_reference=? WHERE reservation_id=?',[$userId,$short,$id]);$this->accounts->run('INSERT INTO account_booking_keys VALUES(?,?,?,?)',[$userId,$key,$hash,$id]);$r=$this->accounts->own($userId,$id);$this->repo->audit($id,'requested by customer',null,$r,'Waiting for email confirmation');$p->commit();
   $sent=false;try{$sent=$this->workflow()->sendCode($userId,$id);}catch(Throwable){/* The request stays held briefly; the customer can ask for a new code. */}
   return $this->result($r)+['email_sent'=>$sent,'email'=>ReservationWorkflowService::maskEmail((string)$user['email'])];
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 public static function shortReference(AccountRepository $repo):string{$alphabet='ABCDEFGHJKMNPQRSTUVWXYZ23456789';do{$ref='SAV-';for($i=0;$i<6;$i++)$ref.=$alphabet[random_int(0,strlen($alphabet)-1)];}while($repo->run('SELECT 1 FROM reservations WHERE short_reference=?',[$ref])->fetchColumn());return $ref;}
 private function result(array $r):array{return ['id'=>(int)$r['reservation_id'],'reference'=>$r['short_reference'],'status'=>$r['status'],'deadline'=>$r['hold_until'],'table'=>$this->repo->tableById((int)$r['table_id'])['label']??''];}
 public function cancel(int $userId,int $id,string $reason=''):void{
  $this->bookings->expire();if(mb_strlen($reason)>300)throw new InvalidArgumentException('Keep the reason under 300 characters.');$p=$this->repo->pdo;$p->beginTransaction();try{$this->repo->lock();$r=$this->accounts->own($userId,$id,true);if(!$r)throw new InvalidArgumentException('Reservation unavailable.');if($r['status']==='cancelled'){$p->commit();return;}if(!canCancel($r))throw new InvalidArgumentException('Cancellations have closed. Please call the restaurant to make changes.');$this->accounts->run("UPDATE reservations SET status='cancelled',cancelled_by='customer',cancel_reason=?,cancelled_at=? WHERE reservation_id=? AND user_id=?",[$reason?:null,date('Y-m-d H:i:s'),$id,$userId]);$after=$this->accounts->own($userId,$id);$this->repo->closeProposalsFor($id);$this->repo->audit($id,'cancelled by customer',$r,$after,$reason);$this->notifications->queue($id,'Customer cancellation');$p->commit();}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 public function reminders():void{$p=$this->repo->pdo;$p->beginTransaction();try{$this->repo->lock();$rows=$this->accounts->run("SELECT * FROM reservations WHERE status='confirmed' AND user_id IS NOT NULL AND reminder_sent_at IS NULL AND TIMESTAMP(res_date,res_time)>? AND TIMESTAMP(res_date,res_time)<=?",[date('Y-m-d H:i:s'),date('Y-m-d H:i:s',time()+86400)])->fetchAll();foreach($rows as $r){$this->accounts->run('UPDATE reservations SET reminder_sent_at=? WHERE reservation_id=?',[date('Y-m-d H:i:s'),$r['reservation_id']]);(new AccountEvents($this->accounts))->reservation($r,'reminder');}$p->commit();}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}}
}

