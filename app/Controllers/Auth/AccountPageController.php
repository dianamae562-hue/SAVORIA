<?php
require_once view_path('layouts/site.php');require_once view_path('layouts/auth.php');header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
$view=(string)($_GET['view']??'login');if(!in_array($view,['login','register','forgot','reset','verify','check','verified','updated','verify-invalid','reset-invalid','unavailable'],true))$view='login';
$return=AccountAuthService::returnTo((string)($_GET['return']??$_SESSION['after_account']??'dashboard.php'));$_SESSION['after_account']=$return;
try{$accounts=new AccountRepository(Database::connect());$auth=new AccountAuthService($accounts,new EmailJsTransport());$user=currentUser();}catch(Throwable){http_response_code(503);authStart('Please try again shortly','Your Savoria account','Account access is temporarily unavailable. Please try again shortly.');authEnd();echo '</body></html>';exit;}
if(isset($_GET['token'])||isset($_GET['selector'])){
 $type=$view==='verify'?'VERIFY_EMAIL':'RESET_PASSWORD';$target=$view==='verify'?'verify':'reset';unset($_SESSION['account_link']);
 try{$auth->limit('open-link:'.($_SERVER['REMOTE_ADDR']??'local'),30,900);$auth->validateToken((string)($_GET['selector']??''),(string)($_GET['token']??''),$type);$_SESSION['account_link']=['type'=>$type,'selector'=>(string)$_GET['selector'],'token'=>(string)$_GET['token']];}
 catch(InvalidArgumentException){$target.='-invalid';}catch(Throwable){$target='unavailable';}
 header('Location: account.php?view='.$target.'&return='.rawurlencode($return),true,303);exit;
}
if(in_array($view,['verify','reset'],true)){
 try{$auth->validateToken((string)($_SESSION['account_link']['selector']??''),(string)($_SESSION['account_link']['token']??''),$view==='verify'?'VERIFY_EMAIL':'RESET_PASSWORD');}catch(InvalidArgumentException){$view.='-invalid';}catch(Throwable){$view='unavailable';}
}
if(in_array($view,['verified','updated'],true)&&($_SESSION['account_result']??'')!==$view)$view=$view==='verified'?'verify-invalid':'reset-invalid';
if($user&&$user['role']==='admin'&&in_array($view,['login','register'],true)){header('Location: admin.php');exit;}
if(in_array($view,['login','register'],true)&&$user&&$user['role']==='customer'){header('Location: '.$return);exit;}
$title=['login'=>'Welcome back','register'=>'A place at our table','forgot'=>'Forgot your password?','reset'=>'Create a new password','verify'=>'Verify your email','check'=>'Check your email','verified'=>'Email verified','updated'=>'Password updated','verify-invalid'=>'Verification link expired','reset-invalid'=>'Reset link expired','unavailable'=>'Please try again shortly'][$view];
$intro=['login'=>'Sign in to reserve a table and keep up with your visits.','register'=>'Create your account and verify your email once. Your next visit starts here.','forgot'=>"Enter your email address and we'll send you a link to reset your password.",'reset'=>'Choose a new password to secure your Savoria account.','verify'=>'Confirm your email address to finish setting up your account.','check'=>'Please verify your email address before continuing to your dashboard.','verified'=>'Your email address has been verified. You can now sign in to your Savoria account.','updated'=>'Your password has been changed successfully. You can now sign in with your new password.','verify-invalid'=>'This verification link is no longer valid. Request a new one to continue.','reset-invalid'=>'This password reset link is no longer valid. Request a new link to reset your password.','unavailable'=>'Account access is temporarily unavailable. Please try again shortly.'][$view];
require view_path('auth/account.php');
