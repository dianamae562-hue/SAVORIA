<?php
if($_SERVER['REQUEST_METHOD']!=='POST')jsonOut(405,['success'=>false,'message'=>'Method not allowed.']);
checkCsrf();
$identifier=trim((string)($_POST['username']??''));$password=(string)($_POST['password']??'');
if($identifier===''||$password===''||mb_strlen($identifier)>120)jsonOut(422,['success'=>false,'message'=>'Enter your username or email and password.']);
try{$db=Database::connect();$verification=new VerificationService(new GuestRepository($db),new EmailTransport());$verification->limit('login-ip:'.($_SERVER['REMOTE_ADDR']??'local'),20,900);$verification->limit('login-user:'.strtolower($identifier),8,900);$users=new UserRepository($db);$user=$users->byUsername($identifier)??$users->byEmail($identifier);if(!$user||$user['role']!=='admin'||$user['status']!=='active'||!password_verify($password,$user['password']))jsonOut(401,['success'=>false,'message'=>'Invalid username or password.']);session_regenerate_id(true);$_SESSION=['user_id'=>(int)$user['user_id'],'auth_time'=>time(),'last_activity'=>time(),'csrf'=>bin2hex(random_bytes(32))];jsonOut(200,['success'=>true,'message'=>'Welcome back, '.$user['firstname'].'.','redirect'=>'admin.php']);}catch(InvalidArgumentException $e){jsonOut(429,['success'=>false,'message'=>$e->getMessage()]);}catch(Throwable $e){error_log($e->getMessage());jsonOut(500,['success'=>false,'message'=>'Sign in is temporarily unavailable.']);}




