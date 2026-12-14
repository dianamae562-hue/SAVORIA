<?php
declare(strict_types=1);

function secureCookies(): bool {
    $host=parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST);
    return !in_array($host,['localhost','127.0.0.1','[::1]'],true) || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off');
}

function currentUser(): ?array {
 $accounts=new AccountRepository(Database::connect());
 if(isset($_COOKIE['savoria_remember']))(new AccountAuthService($accounts,new EmailTransport()))->logout();
 if(empty($_SESSION['user_id']))return null;
 if(($_SESSION['auth_time']??0)<time()-28800||($_SESSION['last_activity']??0)<time()-1800){unset($_SESSION['user_id']);return null;}
 $user=$accounts->user((int)$_SESSION['user_id']);if(!$user||$user['status']!=='active'||($user['role']==='customer'&&((int)($_SESSION['password_version']??0)!==(int)$user['password_version']||!$user['email_verified_at']))){if($user&&$user['role']==='customer'&&!$user['email_verified_at'])$_SESSION['pending_account']=['id'=>(int)$user['user_id'],'until'=>time()+1800];unset($_SESSION['user_id']);return null;}$_SESSION['last_activity']=time();return $user;
}

function requireCustomer(bool $api=false,bool $verified=false):array {
 $u=currentUser();if(!$u&&AccountAuthService::pendingId()){if($api)jsonOut(403,['success'=>false,'message'=>'Please verify your email before continuing.','verify'=>true]);header('Location: account.php?view=check');exit;}if(!$u||$u['role']!=='customer'){if($api)jsonOut(401,['success'=>false,'message'=>'Please sign in to continue.']);$return=AccountAuthService::returnTo(ltrim($_SERVER['SAVORIA_REQUEST_URI']??$_SERVER['REQUEST_URI']??'my-reservations.php','/'));header('Location: account.php?view=login&return='.rawurlencode($return));exit;}
 if($verified&&!$u['email_verified_at']){if($api)jsonOut(403,['success'=>false,'message'=>'Please verify your email before reserving.','verify'=>true]);header('Location: account.php?view=check&return=reserve.php');exit;}return $u;
}

function requireUser(bool $api=false, bool $admin=false): array {
    $user=currentUser();
    if (!$user) { if ($api) jsonOut(401,['success'=>false,'message'=>'Please sign in again.']); header('Location: admin-login.php'); exit; }
    if ($admin && $user['role'] !== 'admin') { if ($api) jsonOut(403,['success'=>false,'message'=>'Administrator access required.']); http_response_code(403); exit('Administrator access required.'); }
    return $user;
}
