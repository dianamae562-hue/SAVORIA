<?php
if($_SERVER['REQUEST_METHOD']!=='POST')jsonOut(405,['success'=>false,'message'=>'Method not allowed.']);checkCsrf();
try{$action=(string)($_GET['action']??'');$accounts=new AccountRepository(Database::connect());$auth=new AccountAuthService($accounts,new EmailJsTransport());$ip=$_SERVER['REMOTE_ADDR']??'local';$email=(string)($_POST['email']??'');$return=AccountAuthService::returnTo((string)($_POST['return']??'dashboard.php'));$_SESSION['after_account']=$return;
 if($action==='register'){$auth->register($_POST,$ip);$_SESSION['resend_until']=time()+60;jsonOut(202,['success'=>true,'message'=>'Your account request was received. If verification is needed, open the link in your inbox or request another link.','redirect'=>'account.php?view=check&return='.rawurlencode($return)]);}
 if($action==='login'){$u=$auth->login($email,(string)($_POST['password']??''),$ip);jsonOut(200,['success'=>true,'message'=>$u['email_verified_at']?'Welcome back.':'Please verify your email before continuing.','redirect'=>$u['email_verified_at']?$return:'account.php?view=check&return='.rawurlencode($return)]);}
 if(in_array($action,['forgot','resend'],true)){if($action==='resend'&&AccountAuthService::pendingId())$email=$accounts->user(AccountAuthService::pendingId())['email'];$auth->requestLink($email,$action==='forgot'?'RESET_PASSWORD':'VERIFY_EMAIL',$ip);jsonOut(200,['success'=>true,'message'=>"If an account exists for that email, a link will be sent. Check your inbox and spam folder.",'cooldown'=>60]);}
 if(in_array($action,['verify','reset'],true)){
  $auth->limit('consume:'.$ip,20,3600);$link=$_SESSION['account_link']??[];$type=$action==='verify'?'VERIFY_EMAIL':'RESET_PASSWORD';if(($link['type']??'')!==$type)throw new InvalidArgumentException('This link is invalid or expired. Request a new one.');
  if($action==='reset'&&!hash_equals((string)($_POST['password']??''),(string)($_POST['confirm_password']??'')))throw new InvalidArgumentException('Your passwords do not match.');
  $auth->consume((string)($link['selector']??''),(string)($link['token']??''),$type,(string)($_POST['password']??''));unset($_SESSION['account_link']);$_SESSION['account_result']=$action==='verify'?'verified':'updated';
  if($action==='verify')unset($_SESSION['pending_account'],$_SESSION['pending_email']);jsonOut(200,['success'=>true,'message'=>$action==='verify'?'Your email is verified. Please sign in.':'Your password has been updated. Please sign in.','redirect'=>'account.php?view='.($action==='verify'?'verified':'updated').'&return='.rawurlencode($return)]);
 }
 if($action==='read'){$viewer=requireUser(true);$accounts->mark((int)$viewer['user_id'],isset($_POST['id'])?(int)$_POST['id']:null);jsonOut(200,['success'=>true,'message'=>'Notifications marked as read.']);}
 $u=requireCustomer(true);$id=(int)$u['user_id'];
 if($action==='profile'){$auth->profile($id,$_POST);jsonOut(200,['success'=>true,'message'=>'Your profile is updated.']);}
 if($action==='password'){$auth->limit('password:'.$id,8,900);if(!hash_equals((string)($_POST['password']??''),(string)($_POST['confirm_password']??'')))throw new InvalidArgumentException('Your passwords do not match.');$auth->changePassword($id,(string)($_POST['current_password']??''),(string)($_POST['password']??''));jsonOut(200,['success'=>true,'message'=>'Your password is updated.']);}
 if($action==='read'){$accounts->mark($id,isset($_POST['id'])?(int)$_POST['id']:null);jsonOut(200,['success'=>true,'message'=>'Notifications marked as read.']);}
 jsonOut(404,['success'=>false,'message'=>'Action unavailable.']);
}catch(InvalidArgumentException $e){jsonOut(422,['success'=>false,'message'=>$e->getMessage()]);}catch(RuntimeException $e){jsonOut(503,['success'=>false,'message'=>$e instanceof PDOException?'We couldn’t complete that request. Please try again.':$e->getMessage()]);}catch(Throwable){jsonOut(500,['success'=>false,'message'=>'Please try again shortly.']);}


