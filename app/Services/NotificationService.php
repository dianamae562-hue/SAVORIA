<?php
class EmailTransport {
 public ?string $idempotencyKey=null;public ?string $htmlBody=null;public ?string $authType=null;public array $templateParams=[];public ?string $failureReason=null;
 /** Reservation mail goes out through EmailJS when a reservation template exists, otherwise Resend, and can always be mirrored to a log file for local testing. */
 public function emailJsReady():bool{foreach(['EMAILJS_SERVICE_ID','EMAILJS_PUBLIC_KEY','EMAILJS_RESERVATION_TEMPLATE_ID'] as $key)if(!trim((string)getenv($key)))return false;return true;}
 public function resendReady():bool{return (bool)(getenv('RESEND_API_KEY')&&filter_var(getenv('MAIL_FROM'),FILTER_VALIDATE_EMAIL));}
 public function logPath():?string{$path=trim((string)getenv('MAIL_LOG_FILE'));if($path==='')return null;return preg_match('~^(?:[A-Za-z]:)?[\\\\/]~',$path)?$path:base_path($path);}
 public function smtpReady():bool{foreach(['SMTP_HOST','SMTP_USER','SMTP_PASS'] as $key)if(!trim((string)getenv($key)))return false;return filter_var(trim((string)getenv('SMTP_USER')),FILTER_VALIDATE_EMAIL)!==false;}
 public function configured():bool{return $this->smtpReady()||$this->emailJsReady()||$this->resendReady()||$this->logPath()!==null;}
 private function mirror(string $email,string $subject,string $text):void{
  $path=$this->logPath();if(!$path)return;$dir=dirname($path);if(!is_dir($dir))@mkdir($dir,0775,true);
  @file_put_contents($path,'['.date('Y-m-d H:i:s').'] To: '.$email."\nSubject: ".$subject."\n".$text.(isset($this->templateParams['confirm_code'])?"\nCODE: ".$this->templateParams['confirm_code']:'')."\n----\n",FILE_APPEND|LOCK_EX);
 }
 public function send(string $email,string $subject,string $text):bool{
  $this->failureReason=null;if(!$this->configured())return false;$this->mirror($email,$subject,$text);
  $sent=$this->smtpReady()?$this->sendViaSmtp($email,$subject,$text):($this->emailJsReady()?$this->sendViaEmailJs($email,$subject,$text):($this->resendReady()?$this->sendViaResend($email,$subject,$text):true));
  // MAIL_LOG_FILE is a development-only mailbox: when it is set, the log file counts as delivery so the flow can be tried without a mail provider.
  if(!$sent&&$this->failureReason&&($log=$this->logPath()))@file_put_contents($log,'['.date('Y-m-d H:i:s').'] DELIVERY FAILED to '.$email.': '.$this->failureReason."\n----\n",FILE_APPEND|LOCK_EX);
  return $sent||$this->logPath()!==null;
 }
 private function sendViaEmailJs(string $email,string $subject,string $text):bool{
  $t=$this->templateParams;$code=(string)($t['confirm_code']??'');
  $params=['to_email'=>$email,'customer_name'=>(string)($t['customer_name']??'Guest'),'email_subject'=>$subject,'email_heading'=>(string)($t['email_heading']??$subject),'email_message'=>$text,'confirm_code'=>$code,'show_code'=>$code!=='','action_url'=>(string)($t['action_url']??AccountAuthService::baseUrl().'/my-reservations.php'),'action_label'=>(string)($t['action_label']??'View my reservation'),'support_contact'=>(string)($t['support_contact']??'')];
  $payload=['service_id'=>getenv('EMAILJS_SERVICE_ID'),'template_id'=>getenv('EMAILJS_RESERVATION_TEMPLATE_ID'),'user_id'=>getenv('EMAILJS_PUBLIC_KEY'),'template_params'=>$params];if(getenv('EMAILJS_PRIVATE_KEY'))$payload['accessToken']=getenv('EMAILJS_PRIVATE_KEY');
  $response=$this->emailJsRequest($payload);if($response['status']===200)return true;
  $reason=EmailJsTransport::providerFailure($response['status'],$response['body']);$this->failureReason=$reason;
  // Fall back to the second provider when both are configured.
  if($this->resendReady()){if($this->sendViaResend($email,$subject,$text))return true;$this->failureReason=$reason.' (Resend fallback also failed.)';}
  return false;
 }
 protected function emailJsRequest(array $payload):array{
  $c=curl_init('https://api.emailjs.com/api/v1.0/email/send');
  $options=[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR)];
  if(defined('CURLOPT_PROTOCOLS_STR'))$options[CURLOPT_PROTOCOLS_STR]='https';elseif(defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTPS'))$options[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
  if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))$options[CURLOPT_SSL_OPTIONS]=CURLSSLOPT_NATIVE_CA;
  curl_setopt_array($c,$options);$body=(string)curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);return ['status'=>$status,'body'=>$body];
 }

 /** HTML is built here in code, so no EmailJS template is needed. */
 private function mailHtml(string $subject,string $text):string{
  $t=$this->templateParams;$code=(string)($t['confirm_code']??'');
  if($code===''&&$this->htmlBody)return $this->htmlBody;
  if($code==='')return EmailTemplates::frame($subject,$text,AccountAuthService::baseUrl().'/my-reservations.php','View reservations');
  $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
  return '<!doctype html><html><body style="margin:0;background:#F6F1EA;padding:24px 12px;font-family:Arial,sans-serif;color:#2A211C"><div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #E5DED3;border-radius:14px;overflow:hidden"><div style="background:#7A4E2D;color:#ffffff;padding:22px 28px;font-size:22px;letter-spacing:.04em">Savoria</div><div style="padding:28px"><h1 style="font-size:22px;margin:0 0 12px">'.$e($t['email_heading']??$subject).'</h1><p style="font-size:15px;line-height:1.6;margin:0 0 14px">Hello '.$e($t['customer_name']??'Guest').',</p><p style="font-size:15px;line-height:1.6;margin:0 0 20px">'.$e($text).'</p><div style="text-align:center;margin:24px 0"><div style="display:inline-block;background:#F6F1EA;border:1px dashed #7A4E2D;border-radius:12px;padding:14px 28px;font-family:\'Courier New\',monospace;font-size:34px;letter-spacing:.35em;font-weight:bold;color:#5F3B20">'.$e($code).'</div><p style="font-size:13px;color:#6B6258;margin:10px 0 0">Enter this code on the website to confirm your reservation request.</p></div></div></div></body></html>';
 }
 /** Plain PHP SMTP (Gmail: smtp.gmail.com, port 465 or 587, App Password). No library or EmailJS template needed. */
 private function sendViaSmtp(string $email,string $subject,string $text):bool{
  $host=trim((string)getenv('SMTP_HOST'));$port=(int)(trim((string)getenv('SMTP_PORT'))?:465);$user=trim((string)getenv('SMTP_USER'));$pass=preg_replace('/\s+/','',(string)getenv('SMTP_PASS'));
  if(!filter_var($email,FILTER_VALIDATE_EMAIL)){$this->failureReason='Recipient address is invalid.';return false;}
  $ctx=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
  $fp=@stream_socket_client(($port===465?'ssl://':'tcp://').$host.':'.$port,$errno,$errstr,12,STREAM_CLIENT_CONNECT,$ctx);
  if(!$fp){$this->failureReason='SMTP connection failed ('.$errno.' '.$errstr.'). Check the internet connection, firewall, and that extension=openssl is enabled in php.ini.';return false;}
  stream_set_timeout($fp,15);
  $last='';
  $read=function()use($fp,&$last):int{$out='';while(($l=fgets($fp,1024))!==false){$out.=$l;if(strlen($l)<4||$l[3]===' ')break;}$last=trim($out);return (int)substr($out,0,3);};
  $cmd=function(string $c,array $ok)use($fp,$read):bool{if($c!=='')fwrite($fp,$c."\r\n");return in_array($read(),$ok,true);};
  $b=static fn(string $v):string=>'=?UTF-8?B?'.base64_encode($v).'?=';
  try{
   if(!$cmd('',[220])||!$cmd('EHLO localhost',[250]))throw new RuntimeException('Server greeting failed');
   if($port!==465){
    if(!$cmd('STARTTLS',[220])||!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT)||!$cmd('EHLO localhost',[250]))throw new RuntimeException('STARTTLS failed');
   }
   if(!$cmd('AUTH LOGIN',[334])||!$cmd(base64_encode($user),[334])||!$cmd(base64_encode((string)$pass),[235]))throw new RuntimeException('Login rejected');
   if(!$cmd('MAIL FROM:<'.$user.'>',[250])||!$cmd('RCPT TO:<'.$email.'>',[250,251])||!$cmd('DATA',[354]))throw new RuntimeException('Sender or recipient rejected');
   $boundary='b'.bin2hex(random_bytes(12));
   $msg='Date: '.date('r')."\r\n".'From: '.$b('Savoria').' <'.$user.">\r\n".'To: <'.$email.">\r\n".'Subject: '.$b($subject)."\r\n".'Message-ID: <'.bin2hex(random_bytes(10)).'@savoria.local>'."\r\n".'MIME-Version: 1.0'."\r\n".'Content-Type: multipart/alternative; boundary="'.$boundary.'"'."\r\n\r\n"
    .'--'.$boundary."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($text))
    .'--'.$boundary."\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($this->mailHtml($subject,$text)))
    .'--'.$boundary."--\r\n";
   fwrite($fp,$msg."\r\n.\r\n");
   if($read()!==250)throw new RuntimeException('Message rejected');
   fwrite($fp,"QUIT\r\n");fclose($fp);return true;
  }catch(Throwable $e){
   $hint=str_contains($last,'535')?' Gmail rejected the login: use a Gmail App Password (16 letters), not your normal password.':'';
   $this->failureReason='SMTP: '.$e->getMessage().' ('.substr($last,0,140).').'.$hint;@fclose($fp);return false;
  }
 }
 private function sendViaResend(string $email,string $subject,string $text):bool{
  $headers=['Authorization: Bearer '.getenv('RESEND_API_KEY'),'Content-Type: application/json'];if($this->idempotencyKey)$headers[]='Idempotency-Key: '.$this->idempotencyKey;
  $c=curl_init('https://api.resend.com/emails');curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>12,CURLOPT_HTTPHEADER=>$headers,CURLOPT_POSTFIELDS=>json_encode(['from'=>getenv('MAIL_FROM'),'to'=>[$email],'subject'=>$subject,'text'=>$text,'html'=>$this->htmlBody??EmailTemplates::frame($subject,$text,AccountAuthService::baseUrl().'/my-reservations.php','View reservations')])]);$result=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);
  $ok=$status>=200&&$status<300&&isset(json_decode((string)$result,true)['id']);if(!$ok)$this->failureReason='Resend rejected the message (HTTP '.$status.'). Use a sender on a domain verified in Resend.';return $ok;
 }
}
final class NotificationService {
 private NotificationRepository $records; public function __construct(private GuestRepository $repo,private EmailTransport $mail){$this->records=new NotificationRepository($repo);}
 public function queue(int $id,string $event):void{if(str_starts_with($event,'Restaurant action: reassign'))return;(new AccountEvents(new AccountRepository($this->repo->pdo)))->reservation($this->repo->find($id),$event);}
 public function claim():array{
  $p=$this->repo->pdo;$token=bin2hex(random_bytes(16));$now=date('Y-m-d H:i:s');$p->beginTransaction();try{$rows=$this->records->eligible();foreach($rows as &$row){$this->records->lease((int)$row['id'],$token);$row['claim_token']=$token;$row['attempts']++;}unset($row);$p->commit();return $rows;}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 public function deliver():void{
  foreach($this->claim() as $row){$ok=false;try{$this->mail->idempotencyKey='savoria-'.hash('sha256',getenv('DB_NAME').':'.$row['id'].':'.$row['created_at'].':'.$row['message']);$this->mail->htmlBody=$row['html_body']??null;$this->mail->templateParams=['customer_name'=>$this->customerName($row),'support_contact'=>(string)($this->repo->settings()['restaurantEmail']??'')];$ok=$this->mail->send((string)$row['recipient'],$row['subject'],$row['message']);}catch(Throwable){/* Store a safe failure; never log provider payloads or credentials. */}finally{$this->mail->idempotencyKey=null;$this->mail->htmlBody=null;$this->mail->templateParams=[];}
   $this->records->result($row,$ok);
  }
  $this->records->exhaust();
 }
 private function customerName(array $row):string{if(empty($row['account_user_id']))return 'Guest';$n=$this->repo->query('SELECT firstname FROM users WHERE user_id=?',[(int)$row['account_user_id']])->fetchColumn();return $n?:'Guest';}
 public function retry():void{$this->records->retry();}
}


