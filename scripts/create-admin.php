<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../bootstrap/app.php';
$username=trim((string)($argv[1]??''));$email=trim((string)($argv[2]??''));$password=(string)getenv('ADMIN_INITIAL_PASSWORD');
if($username===''||mb_strlen($username)>60||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>120||strlen($password)<12||strlen($password)>72){fwrite(STDERR,"Set ADMIN_INITIAL_PASSWORD (12-72 bytes), then run: php scripts/create-admin.php username email\n");exit(1);}
try{$q=Database::connect()->prepare("INSERT INTO users(firstname,lastname,username,email,password,role) VALUES('Restaurant','Admin',?,?,?,'admin')");$q->execute([$username,$email,password_hash($password,PASSWORD_DEFAULT)]);echo "Administrator created. Clear ADMIN_INITIAL_PASSWORD after use.\n";}catch(PDOException){fwrite(STDERR,"Cannot create account. Check for an existing username/email. Use promote-admin.php for an existing account.\n");exit(1);}
