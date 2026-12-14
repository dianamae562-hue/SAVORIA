<?php
final class AccountAuthService {
 public function __construct(private AccountRepository $repo,private EmailTransport $mail){}
 public static function phone(string $phone):string{$p=preg_replace('/[\s()-]/','',trim($phone));if(preg_match('/^09[0-9]{9}$/D',$p))return '+63'.substr($p,1);if(preg_match('/^\+639[0-9]{9}$/D',$p))return $p;throw new InvalidArgumentException('Enter a mobile number like 0917 123 4567.');}
 public static function password(string $password):void{if(mb_strlen($password)<10||strlen($password)>72)throw new InvalidArgumentException('Use at least 10 characters and no more than 72 bytes for your password.');}
 public static function returnTo(string $url):string{if($url==='index.php#reserve')return 'reserve.php';if(preg_match('~^(?:reserve\.php|dashboard\.php|index\.php#reserve|my-reservations\.php(?:\?reservation=[0-9]+)?|profile\.php|notifications\.php)$~D',$url))return $url;return 'dashboard.php';}
 public function limit(string $scope,int $max,int $window):void{(new VerificationService(new GuestRepository($this->repo->pdo),$this->mail))->limit('account:'.$scope,$max,$window);}
 public function register(array $input,string $ip):void{
  $this->limit('register:'.$ip,6,3600);$d=['firstname'=>trim((string)($input['firstname']??'')),'lastname'=>trim((string)($input['lastname']??'')),'email'=>strtolower(trim((string)($input['email']??''))),'phone'=>self::phone((string)($input['phone']??'')),'password'=>(string)($input['password']??''),'marketing'=>0];foreach(['firstname','lastname'] as $k)if($d[$k]===''||mb_strlen($d[$k])>80)throw new InvalidArgumentException('Enter your first and last name (up to 80 characters each).');if(!filter_var($d['email'],FILTER_VALIDATE_EMAIL)||strlen($d['email'])>120)throw new InvalidArgumentException('Enter a valid email address.');self::password($d['password']);if(!hash_equals($d['password'],(string)($input['confirm_password']??'')))throw new InvalidArgumentException('Your passwords do not match.');if(!isset($input['terms']))throw new InvalidArgumentException('Please agree to the Terms and Privacy notice.');
  if(!$this->mail->configured())throw new RuntimeException('Account email is not configured yet. Please contact the restaurant.');self::baseUrl();$_SESSION['pending_email']=$d['email'];$existing=$this->repo->email($d['email']);if($existing){if(!$existing['email_verified_at']&&$existing['role']==='customer'&&$existing['status']==='active')$this->registrationLink($existing);return;}
  try{$id=$this->repo->create($d);}catch(PDOException $e){if(($e->errorInfo[1]??0)===1062)return;throw $e;}$this->registrationLink($this->repo->user($id));
 }
 private function registrationLink(array $user):void{try{$this->sendLink($user,'VERIFY_EMAIL');}catch(RuntimeException $e){if($e instanceof PDOException)throw $e;/* Retain pending account; safe delivery audit already recorded. */}}
 public function login(string $email,string $password,string $ip):array{
  $email=strtolower(trim($email));$this->limit('login-ip:'.$ip,25,900);$this->limit('login-email:'.$email,10,900);$p=$this->repo->pdo;$p->beginTransaction();try{$u=$this->repo->email($email,true);$locked=$u&&$u['locked_until']&&strtotime($u['locked_until'])>time();$ok=$u&&$u['status']==='active'&&$u['role']==='customer'&&!$locked&&password_verify($password,$u['password']);if(!$ok){if($u&&!$locked){$attempts=$u['locked_until']&&strtotime($u['locked_until'])<=time()?1:((int)$u['failed_attempts']+1);$this->repo->run('UPDATE users SET failed_attempts=?,locked_until=? WHERE user_id=?',[$attempts,$attempts>=5?date('Y-m-d H:i:s',time()+900):null,$u['user_id']]);}$p->commit();throw new InvalidArgumentException('We couldn’t sign you in. Check your details or try again later.');}$this->repo->run('UPDATE users SET failed_attempts=0,locked_until=NULL,last_login_at=? WHERE user_id=?',[date('Y-m-d H:i:s'),$u['user_id']]);$p->commit();$this->logout();unset($_SESSION['user_id'],$_SESSION['password_version']);if(!$u['email_verified_at']){session_regenerate_id(true);$_SESSION['pending_account']=['id'=>(int)$u['user_id'],'until'=>time()+1800];$_SESSION['pending_email']=$u['email'];return $u;}unset($_SESSION['pending_account'],$_SESSION['pending_email']);$this->session($u);return $u;}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 public function session(array $u):void{session_regenerate_id(true);$_SESSION['user_id']=(int)$u['user_id'];$_SESSION['auth_time']=time();$_SESSION['last_activity']=time();$_SESSION['password_version']=(int)$u['password_version'];$_SESSION['csrf']=bin2hex(random_bytes(32));}
 private static function cookie(string $value,int $expires):void{if(PHP_SAPI==='cli')return;setcookie('savoria_remember',$value,['expires'=>$expires,'path'=>'/','httponly'=>true,'secure'=>secureCookies(),'samesite'=>'Lax']);}
 public function logout():void{$parts=explode(':',(string)($_COOKIE['savoria_remember']??''));if(isset($parts[0]))$this->repo->run('DELETE FROM remember_tokens WHERE id=?',[$parts[0]]);self::cookie('',time()-3600);unset($_COOKIE['savoria_remember']);}
 public static function baseUrl():string {
  $base=rtrim((string)(getenv('APP_BASE_URL')?:getenv('APP_URL')),'/');$parts=parse_url($base);
  if(!$parts||!isset($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||!in_array($parts['scheme']??'',['http','https'],true)||($parts['scheme']!=='https'&&!in_array($parts['host'],['127.0.0.1','localhost'],true)))throw new RuntimeException('Account email is unavailable. Please contact the restaurant.');return $base;
 }
 public static function tokenSeconds(string $type):int {$key=$type==='VERIFY_EMAIL'?'AUTH_VERIFY_TTL_SECONDS':'AUTH_RESET_TTL_SECONDS';$default=$type==='VERIFY_EMAIL'?86400:1800;return max(300,min(172800,(int)(getenv($key)?:$default)));}
 public static function pendingId():?int {$p=$_SESSION['pending_account']??null;return $p&&($p['until']??0)>time()?(int)$p['id']:null;}
 private function mailResult(int $id,string $subject,bool $accepted,string $kind):void {$this->repo->run('INSERT INTO account_mail(user_id,subject,body,accepted,created_at) VALUES(?,?,?,?,?)',[$id,$subject,$kind.' delivery '.($accepted?'accepted':'failed').'. No credentials retained.'.(!$accepted&&$this->mail->failureReason?' '.$this->mail->failureReason:''),$accepted?1:0,date('Y-m-d H:i:s')]);}
 public function sendLink(array $user,string $type):void {
  if(!in_array($type,['VERIFY_EMAIL','RESET_PASSWORD'],true))throw new InvalidArgumentException('Invalid email request.');
  if(!$this->mail->configured())throw new RuntimeException('Account email is not configured yet. Please contact the restaurant.');
  $base=self::baseUrl();$id=bin2hex(random_bytes(16));$raw=bin2hex(random_bytes(32));$expiry=time()+self::tokenSeconds($type);$p=$this->repo->pdo;$p->beginTransaction();
  try{$this->repo->user((int)$user['user_id'],true);$last=$this->repo->run('SELECT created_at FROM email_tokens WHERE user_id=? AND type=? ORDER BY created_at DESC LIMIT 1',[$user['user_id'],$type])->fetchColumn();if($last&&strtotime($last)>time()-60){$p->commit();return;}
   $this->repo->run('UPDATE email_tokens SET used_at=? WHERE user_id=? AND type=? AND used_at IS NULL',[date('Y-m-d H:i:s'),$user['user_id'],$type]);$this->repo->run('INSERT INTO email_tokens VALUES(?,?,?,?,?,NULL,?)',[$id,$user['user_id'],$type,hash('sha256',$raw),date('Y-m-d H:i:s',$expiry),date('Y-m-d H:i:s')]);$p->commit();
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
  $view=$type==='VERIFY_EMAIL'?'verify':'reset';$link=$base.'/account.php?view='.$view.'&selector='.$id.'&token='.$raw.'&return='.rawurlencode(self::returnTo($_SESSION['after_account']??'my-reservations.php'));$subject=$type==='VERIFY_EMAIL'?'Verify your email | Savoria':'Reset your password | Savoria';
  $minutes=(int)(self::tokenSeconds($type)/60);$expiration=$minutes>=60?($minutes/60).' hours':$minutes.' minutes';$text=$subject."\n$link\nThis link expires in $expiration.";
  $accepted=false;try{$this->mail->authType=$type;$this->mail->templateParams=['customer_name'=>$user['firstname'],'action_url'=>$link,'expiration_time'=>$expiration,'support_contact'=>(new SettingsRepository($p))->all()['restaurantEmail']??''];$this->mail->htmlBody=EmailTemplates::account($subject,$link,$type==='VERIFY_EMAIL'?'Verify email':'Reset password');$accepted=$this->mail->send($user['email'],$subject,$text);}catch(Throwable){$accepted=false;}finally{$this->mail->htmlBody=null;$this->mail->authType=null;$this->mail->templateParams=[];}
  if(!$accepted)$this->repo->run('UPDATE email_tokens SET used_at=? WHERE id=?',[date('Y-m-d H:i:s'),$id]);$this->mailResult((int)$user['user_id'],$subject,$accepted,'Account link');if(!$accepted)throw new RuntimeException('We could not send account email right now. Please wait a minute and try again.');
 }
 public function requestLink(string $email,string $type,string $ip):void {
  $email=strtolower(trim($email));if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>120)throw new InvalidArgumentException('Enter a valid email address.');$this->limit('token-ip:'.$ip,12,3600);$this->limit('token-email:'.$email,6,3600);
  if(!$this->mail->configured())throw new RuntimeException('Account email is not configured yet. Please contact the restaurant.');
  // Check globally before looking up an account, so setup failures behave identically.
  self::baseUrl();$u=$this->repo->email($email);if($u&&$u['role']==='customer'&&$u['status']==='active'&&($type==='RESET_PASSWORD'||!$u['email_verified_at'])){
   try{$this->sendLink($u,$type);}catch(RuntimeException){/* Generic response prevents account enumeration; safe delivery result is recorded. */}
  }
 }
 public function validateToken(string $selector,string $raw,string $type,bool $lock=false):array {
  if(!preg_match('/^[a-f0-9]{32}$/D',$selector)||!preg_match('/^[a-f0-9]{64}$/D',$raw))throw new InvalidArgumentException('This link is invalid or expired. Request a new one.');$token=$this->repo->run('SELECT * FROM email_tokens WHERE id=?'.($lock?' FOR UPDATE':''),[$selector])->fetch();
  if(!$token||$token['type']!==$type||$token['used_at']||strtotime($token['expires_at'])<=time()||!hash_equals($token['token_hash'],hash('sha256',$raw)))throw new InvalidArgumentException('This link is invalid or expired. Request a new one.');$u=$this->repo->user((int)$token['user_id']);if(!$u||$u['role']!=='customer'||$u['status']!=='active')throw new InvalidArgumentException('This link is invalid or expired. Request a new one.');return $token;
 }
 public function consume(string $selector,string $raw,string $type,?string $password=null):void {
  if($type==='RESET_PASSWORD')self::password((string)$password);$p=$this->repo->pdo;$p->beginTransaction();
  try{$owner=$this->repo->run('SELECT user_id FROM email_tokens WHERE id=?',[$selector])->fetchColumn();if($owner)$this->repo->user((int)$owner,true);$token=$this->validateToken($selector,$raw,$type,true);$u=$this->repo->user((int)$token['user_id'],true);
   $this->repo->run('UPDATE email_tokens SET used_at=? WHERE user_id=? AND type=? AND used_at IS NULL',[date('Y-m-d H:i:s'),$u['user_id'],$type]);
   if($type==='VERIFY_EMAIL'){$this->repo->run('UPDATE users SET email_verified_at=COALESCE(email_verified_at,?) WHERE user_id=?',[date('Y-m-d H:i:s'),$u['user_id']]);$this->repo->attach($u);}else{$this->repo->run('UPDATE users SET password=?,password_version=password_version+1,failed_attempts=0,locked_until=NULL WHERE user_id=?',[password_hash((string)$password,PASSWORD_DEFAULT),$u['user_id']]);$this->repo->run('DELETE FROM remember_tokens WHERE user_id=?',[$u['user_id']]);}$p->commit();
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
  if($type==='RESET_PASSWORD'){$this->passwordChanged($u);if((int)($_SESSION['user_id']??0)===(int)$u['user_id']){unset($_SESSION['user_id'],$_SESSION['password_version']);$this->logout();}}
 }
 private function passwordChanged(array $user):void {
  $accepted=false;$subject='Your password has been changed | Savoria';try{$this->mail->authType='PASSWORD_CHANGED';$this->mail->templateParams=['customer_name'=>$user['firstname'],'support_contact'=>(new SettingsRepository($this->repo->pdo))->all()['restaurantEmail']??''];$accepted=$this->mail->send($user['email'],$subject,'Your Savoria account password has been updated. If you did not make this change, contact the restaurant.');}catch(Throwable){}finally{$this->mail->authType=null;$this->mail->templateParams=[];}
  // Notification failure must never undo an already committed password change.
  try{$this->mailResult((int)$user['user_id'],$subject,$accepted,'Password change notification');}catch(Throwable){error_log('Password change notification could not be recorded.');}
 }
 public function profile(int $id,array $data):void{$first=trim((string)($data['firstname']??''));$last=trim((string)($data['lastname']??''));if($first===''||$last===''||mb_strlen($first)>80||mb_strlen($last)>80)throw new InvalidArgumentException('Enter your first and last name (up to 80 characters each).');$phone=self::phone((string)($data['phone']??''));$this->repo->run('UPDATE users SET firstname=?,lastname=?,phone=? WHERE user_id=?',[$first,$last,$phone,$id]);$this->repo->preference($id,isset($data['reminder_emails']));}
 public function changePassword(int $id,string $current,string $new):void {
  self::password($new);$p=$this->repo->pdo;$p->beginTransaction();
  try {
   $u=$this->repo->user($id,true);
   if(!$u||!password_verify($current,$u['password']))throw new InvalidArgumentException('Your current password is incorrect.');
   $this->repo->run('UPDATE users SET password=?,password_version=password_version+1 WHERE user_id=?',[password_hash($new,PASSWORD_DEFAULT),$id]);
   $this->repo->run('DELETE FROM remember_tokens WHERE user_id=?',[$id]);
   $this->repo->run("UPDATE email_tokens SET used_at=? WHERE user_id=? AND type='RESET_PASSWORD' AND used_at IS NULL",[date('Y-m-d H:i:s'),$id]);
   $p->commit();$this->passwordChanged($u);$_SESSION['password_version']=(int)$u['password_version']+1;session_regenerate_id(true);
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
}