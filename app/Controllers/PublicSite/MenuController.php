<?php
// Full public menu: everything the restaurant manages in Menu management, visible without an account.
require_once view_path('layouts/site.php');require_once app_path('Models/LandingData.php');
$menuError=false;$items=[];$categories=[];$s=[];
try{$data=LandingData::load(Database::connect());extract($data);$s=$profile;}catch(Throwable){$menuError=true;}
$GLOBALS['publicSettings']=$s?:null;
require view_path('public/menu.php');
