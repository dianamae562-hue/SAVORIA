<?php
// Usage: php scripts/test-reservation-mail.php your@email.com
// Sends one test email through EmailJS and prints exactly what EmailJS answers.
require __DIR__.'/../config/environment.php';
$to=$argv[1]??'';
if(!filter_var($to,FILTER_VALIDATE_EMAIL)){echo "Usage: php scripts/test-reservation-mail.php your@email.com\n";exit(1);}
foreach(['EMAILJS_SERVICE_ID','EMAILJS_PUBLIC_KEY','EMAILJS_PRIVATE_KEY','EMAILJS_RESERVATION_TEMPLATE_ID'] as $k){
 $v=(string)getenv($k);
 echo str_pad($k,34).($v===''?'*** EMPTY ***':'set ('.strlen($v).' chars)')."\n";
}
echo "curl extension: ".(function_exists('curl_init')?'loaded':'*** NOT LOADED ***')."\n";
if(!function_exists('curl_init')||!getenv('EMAILJS_RESERVATION_TEMPLATE_ID'))exit(1);
$payload=['service_id'=>getenv('EMAILJS_SERVICE_ID'),'template_id'=>getenv('EMAILJS_RESERVATION_TEMPLATE_ID'),'user_id'=>getenv('EMAILJS_PUBLIC_KEY'),
 'template_params'=>['to_email'=>$to,'customer_name'=>'Test','email_subject'=>'Savoria test email','email_heading'=>'Test email','email_message'=>'This is a test.','confirm_code'=>'123456','show_code'=>true,'action_url'=>'http://127.0.0.1:8000','action_label'=>'Open','support_contact'=>'']];
if(getenv('EMAILJS_PRIVATE_KEY'))$payload['accessToken']=getenv('EMAILJS_PRIVATE_KEY');
$c=curl_init('https://api.emailjs.com/api/v1.0/email/send');
$o=[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload)];
if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))$o[CURLOPT_SSL_OPTIONS]=CURLSSLOPT_NATIVE_CA;
curl_setopt_array($c,$o);
$body=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);$err=curl_error($c);
echo "\nHTTP status: $status\n";
echo "EmailJS says: ".($body===false?'(no response)':$body)."\n";
if($err)echo "cURL error: $err\n";
echo $status===200?"\nSUCCESS - check the inbox (and spam).\n":"\nFAILED - send this output to Claude.\n";
