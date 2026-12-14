<?php
require_once view_path('layouts/site.php');$user=currentUser();if(!$user){header('Location: account.php?view=login&return=notifications.php');exit;}$GLOBALS['customerLayout']=$user['role']==='customer';header('Cache-Control: no-store');$accounts=new AccountRepository(Database::connect());$listing=$accounts->notificationPage((int)$user['user_id'],(int)($_GET['page']??1));$items=$listing['items'];
require view_path('shared/notifications.php');
