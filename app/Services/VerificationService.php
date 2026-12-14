<?php
final class VerificationService {
 private VerificationRepository $records;
 public function __construct(private GuestRepository $repo,private EmailTransport $mail){$this->records=new VerificationRepository($repo);}
 public function limit(string $scope,int $maximum,int $seconds):void{
  $bucket=hash('sha256',$scope);$p=$this->repo->pdo;$p->beginTransaction();try{$r=$this->records->rate($bucket);$hits=strtotime($r['window_start'])<=time()-$seconds?0:(int)$r['hits'];if($hits>=$maximum)throw new InvalidArgumentException('Too many requests. Please wait before trying again.');$this->records->rateHit($bucket,$hits+1,$hits===0?date('Y-m-d H:i:s'):$r['window_start']);$p->commit();}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 public function request(string $reference,string $email,string $ip):void{
  $this->limit('otp-ip:'.$ip,12,3600);$this->limit('otp-ref:'.strtoupper($reference),4,3600);$this->limit('otp-email:'.strtolower($email),6,3600);if(!$this->mail->configured())throw new RuntimeException('Email verification is temporarily unavailable. Please contact the restaurant.');$r=$this->records->match($reference,$email);if($r){try{$this->issue((int)$r['reservation_id'],'manage',$r['guest_email']);}catch(InvalidArgumentException){/* Generic lookup response even during resend cooldown. */}}
 }
 public function issue(int $id,string $purpose,string $target):void{
  $this->limit('issue:'.$id.':'.$purpose,1,60);if(!$this->mail->configured())throw new RuntimeException('Email verification is temporarily unavailable. Please contact the restaurant.');$code=(string)random_int(100000,999999);$p=$this->repo->pdo;$p->beginTransaction();try{$key=$this->records->issue($id,$purpose,$target,password_hash($code,PASSWORD_DEFAULT));$p->commit();}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
  if(!$this->mail->send($target,'Savoria verification code',"Your verification code is $code. It expires in 10 minutes. Do not share this code."))$this->records->failure($id,$key);
 }
 public function verify(string $reference,string $email,string $code,string $ip):void{
  $this->limit('verify-ip:'.$ip,30,3600);$r=$this->records->match($reference,$email);if(!$r||!$this->consume((int)$r['reservation_id'],'manage',$email,$code))throw new InvalidArgumentException('Invalid or expired code.');session_regenerate_id(true);$_SESSION['guest_booking']=['id'=>(int)$r['reservation_id'],'until'=>time()+1200,'email'=>$r['guest_email']];
 }
 public function consume(int $id,string $purpose,string $email,string $code):bool{
  $p=$this->repo->pdo;$p->beginTransaction();try{$r=$this->records->code($id,$purpose);$ok=$r&&!$r['used']&&$r['attempts']<5&&strtotime($r['expires_at'])>time()&&strcasecmp($r['target_email'],trim($email))===0&&password_verify($code,$r['code_hash']);if($r)$this->records->attempt($r,(bool)$ok);$p->commit();return (bool)$ok;}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 public function guestId():int{$s=$_SESSION['guest_booking']??[];if(empty($s['id'])||($s['until']??0)<time())throw new InvalidArgumentException('Verification expired. Please verify your reservation again.');$r=$this->repo->find((int)$s['id']);if(!hash_equals((string)$r['guest_email'],(string)($s['email']??'')))throw new InvalidArgumentException('Contact changed. Please verify again.');return (int)$s['id'];}
 public function changeContact(int $id,string $email,string $code):void{if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>120)throw new InvalidArgumentException('Enter a valid email.');if(!$this->consume($id,'contact',$email,$code))throw new InvalidArgumentException('Invalid or expired code.');$this->records->contact($id,$email);$this->repo->audit($id,'contact verified and replaced',null,null);unset($_SESSION['guest_booking']);}
}
