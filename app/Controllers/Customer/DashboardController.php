<?php
require_once view_path('layouts/site.php');$user=requireCustomer();$GLOBALS['customerLayout']=true;$accounts=new AccountRepository(Database::connect());$upcoming=$accounts->reservations((int)$user['user_id'],'upcoming');$past=$accounts->reservations((int)$user['user_id'],'past');$latest=$accounts->notifications((int)$user['user_id'],5);$s=(new SettingsRepository($accounts->pdo))->all();$hour=(int)date('G');
require view_path('customer/dashboard.php');
