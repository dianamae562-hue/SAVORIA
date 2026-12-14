<?php
require_once view_path('layouts/site.php');$user=requireCustomer();$GLOBALS['customerLayout']=true;header('Cache-Control: no-store');$accounts=new AccountRepository(Database::connect());
require view_path('customer/profile.php');
