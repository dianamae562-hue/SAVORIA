<?php
/** Authentication mail only. Reservation mail keeps its existing delivery channel. */
final class EmailJsTransport extends EmailTransport {
 public function __construct(private $http=null){}
 public function configured():bool {
  foreach(['EMAILJS_SERVICE_ID','EMAILJS_PUBLIC_KEY','EMAILJS_VERIFY_TEMPLATE_ID','EMAILJS_RESET_TEMPLATE_ID'] as $key)if(!trim((string)getenv($key)))return false;
  return true;
 }
 public function send(string $email,string $subject,string $text):bool {
  $this->failureReason=null;
  if(!$this->configured()){$this->failureReason='EmailJS configuration is incomplete.';return false;}
  if(!filter_var($email,FILTER_VALIDATE_EMAIL)){$this->failureReason='Recipient address is invalid.';return false;}
  $key=match($this->authType){'VERIFY_EMAIL'=>'EMAILJS_VERIFY_TEMPLATE_ID','RESET_PASSWORD','PASSWORD_CHANGED'=>'EMAILJS_RESET_TEMPLATE_ID',default=>null};
  if(!$key)return false;
  $params=array_merge($this->templateParams,['to_email'=>$email]);
  if(in_array($this->authType,['RESET_PASSWORD','PASSWORD_CHANGED'],true)){
   $reset=$this->authType==='RESET_PASSWORD';
   // Explicit flags and a fresh allowlist prevent reset links leaking into change notices.
   $params=['to_email'=>$email,'customer_name'=>(string)($this->templateParams['customer_name']??''),'support_contact'=>(string)($this->templateParams['support_contact']??''),
    'email_subject'=>$reset?'Reset your password | Savoria':'Your password has been changed | Savoria',
    'email_heading'=>$reset?'Reset your password':'Your password has been changed',
    'show_reset'=>$reset,'show_changed'=>!$reset];
   if($reset){$params['action_url']=(string)($this->templateParams['action_url']??'');$params['expiration_time']=(string)($this->templateParams['expiration_time']??'');if($params['action_url']===''||$params['expiration_time']==='')return false;}
  }
  $payload=['service_id'=>getenv('EMAILJS_SERVICE_ID'),'template_id'=>getenv($key),'user_id'=>getenv('EMAILJS_PUBLIC_KEY'),'template_params'=>$params];
  if(getenv('EMAILJS_PRIVATE_KEY'))$payload['accessToken']=getenv('EMAILJS_PRIVATE_KEY');
  try{$response=$this->http?($this->http)($payload):$this->post($payload);$status=is_array($response)?(int)($response['status']??0):(int)$response;if($status===200)return true;
   if(!$this->failureReason)$this->failureReason=self::providerFailure($status,is_array($response)?(string)($response['body']??''):'');return false;
  }catch(Throwable){$this->failureReason='EmailJS connection could not be completed.';return false;}
 }
 public static function providerFailure(int $status,string $body):string {
  return match(true){stripos($body,'non-browser')!==false=>'Enable non-browser API requests in EmailJS Account Security.',
   stripos($body,'public key')!==false||stripos($body,'private key')!==false||stripos($body,'access token')!==false||stripos($body,'account id')!==false=>'EmailJS rejected the account credentials. Check the public/private keys.',
   stripos($body,'template')!==false=>'EmailJS rejected the template. Check its ID and configuration.',
   stripos($body,'recipient')!==false=>'EmailJS rejected the recipient. Check the template To Email field.',
   $status===429=>'EmailJS rate limit reached. Wait before trying again.',
   $status>=500=>'EmailJS is temporarily unavailable.',default=>'EmailJS rejected the request (HTTP '.$status.'). Check the connected service and account security settings.'};
 }
 private function post(array $payload):array {
  $c=curl_init('https://api.emailjs.com/api/v1.0/email/send');
  $options=[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR)];
  // CURLOPT_PROTOCOLS_STR only exists on PHP 8.3+; older PHP (8.1/8.2) would crash here.
  if(defined('CURLOPT_PROTOCOLS_STR'))$options[CURLOPT_PROTOCOLS_STR]='https';elseif(defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTPS'))$options[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
  // Windows PHP often has no curl.cainfo bundle. Trust the OS store, without bypassing TLS checks.
  if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))$options[CURLOPT_SSL_OPTIONS]=CURLSSLOPT_NATIVE_CA;
  curl_setopt_array($c,$options);$body=(string)curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);$errno=curl_errno($c);
  if($errno)$this->failureReason=$errno===60?'HTTPS certificate verification failed. Configure a trusted CA bundle or Windows native CA support.':'EmailJS network connection failed (cURL '.$errno.').';
  return ['status'=>$status,'body'=>$body];
 }
}
