<?php
final class BookingSubmissionService {
 private IntentRepository $intents; public function __construct(private GuestRepository $repo,private GuestBookingService $bookings,private VerificationService $verification,private EmailTransport $mail){$this->intents=new IntentRepository($repo);}
 public function owner():string{$_SESSION['booking_owner']??=bin2hex(random_bytes(32));return hash('sha256',$_SESSION['booking_owner']);}
 public function request(array $data,string $key,string $ip):array{
  if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Invalid submission key. Refresh the booking form.');
  $normalized=$this->bookings->normalize($data,false);$payload=json_encode($normalized,JSON_THROW_ON_ERROR);$hash=hash('sha256',$payload);$owner=$this->owner();$existing=$this->intents->find($key);
  if($existing){if(!hash_equals($existing['owner_hash'],$owner)||!hash_equals($existing['fingerprint'],$hash))throw new InvalidArgumentException('This submission key belongs to different details. Start a new request.');if($existing['reservation_id'])return $this->bookings->result((int)$existing['reservation_id']);if(strtotime($existing['expires_at'])<=time())throw new InvalidArgumentException('Submission expired. Start a new request.');if($existing['delivery_accepted'])return ['intent'=>$key,'verification_required'=>true];}
  $this->bookings->normalize($data);
  $this->verification->limit('submission-ip:'.$ip,10,3600);$this->verification->limit('submission-email:'.$normalized['guest_email'],6,3600);
  if(!$this->mail->configured())throw new RuntimeException('Email verification is unavailable. No table has been held. Please contact the restaurant.');
  // Ignore only duplicate-key races, then verify ownership/fingerprint again.
  $this->intents->insert($key,$owner,$hash,$payload);
  $row=$this->intents->find($key);if(!hash_equals($row['owner_hash'],$owner)||!hash_equals($row['fingerprint'],$hash))throw new InvalidArgumentException('Submission key conflict.');$this->send($key,$ip);return ['intent'=>$key,'verification_required'=>true];
 }
 public function send(string $key,string $ip):void{
  $this->verification->limit('intent-resend-ip:'.$ip,15,3600);$owner=$this->owner();$p=$this->repo->pdo;$p->beginTransaction();
  try{$row=$this->intents->find($key,$owner,true);if(!$row||strtotime($row['expires_at'])<=time()||$row['reservation_id'])throw new InvalidArgumentException('Submission unavailable.');if($row['last_sent']&&strtotime($row['last_sent'])>time()-60)throw new InvalidArgumentException('Wait 60 seconds before requesting another code.');if(!$this->mail->configured())throw new RuntimeException('Email verification is unavailable. No table has been held.');$code=(string)random_int(100000,999999);$codeHash=password_hash($code,PASSWORD_DEFAULT);$this->intents->prepareCode($key,$codeHash);$p->commit();}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
  $data=json_decode($row['payload'],true);$ok=$this->mail->send($data['guest_email'],'Verify your Savoria booking',"Your verification code is $code. It expires in 10 minutes. No table is held until verification and availability checks succeed.");
  $this->intents->delivery($key,$codeHash,$ok);
  if(!$ok)throw new RuntimeException('The email provider did not accept verification. No table is held. Retry later.');
 }
 public function finish(string $key,string $code,string $ip):array{
  $this->verification->limit('intent-verify-ip:'.$ip,30,3600);$owner=$this->owner();$p=$this->repo->pdo;$p->beginTransaction();
  try{$row=$this->intents->find($key,$owner,true);if(!$row)throw new InvalidArgumentException('Invalid or expired submission.');if($row['reservation_id']){$p->commit();return $this->bookings->result((int)$row['reservation_id']);}
   $ok=$row['verified']||(strtotime($row['expires_at'])>time()&&$row['delivery_accepted']&&$row['attempts']<5&&strtotime($row['code_expires']??'1970-01-01')>time()&&preg_match('/^[0-9]{6}$/D',$code)&&password_verify($code,(string)$row['code_hash']));
   $this->intents->attempt($key,(bool)$ok);$p->commit();if(!$ok)throw new InvalidArgumentException('Invalid or expired verification code.');
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
  return $this->bookings->reserveIntent($key,$owner);
 }
}



