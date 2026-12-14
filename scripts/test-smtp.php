<?php
// Usage: php scripts/test-smtp.php your@email.com
require __DIR__.'/../bootstrap/app.php';
$to=$argv[1]??'';
if(!filter_var($to,FILTER_VALIDATE_EMAIL)){echo "Usage: php scripts/test-smtp.php your@email.com\n";exit(1);}
echo "openssl: ".(extension_loaded('openssl')?'loaded':'*** NOT LOADED (enable extension=openssl in php.ini) ***')."\n";
$m=new EmailTransport();
echo "SMTP configured: ".($m->smtpReady()?'yes':'*** NO (SMTP_USER / SMTP_PASS empty in .env) ***')."\n";
if(!$m->smtpReady())exit(1);
$m->templateParams=['customer_name'=>'Test','confirm_code'=>'123456','email_heading'=>'Confirm your reservation'];
$ok=$m->send($to,'Savoria test email','Your confirmation code is 123456. This is a test.');
echo $ok&&!$m->failureReason?"SUCCESS - check the inbox (and spam).\n":"FAILED: ".$m->failureReason."\n";
