<?php
require_once view_path('components/shared.php');require_once app_path('Models/LandingData.php');
$data=LandingData::load(Database::connect());extract($data);$s=$profile;$viewer=currentUser();$reserve='reserve.php';$account=$viewer?($viewer['role']==='admin'?'admin.php':'dashboard.php'):'account.php?view=login';$menuError=false;
$anchors=['about'=>'About'];if($items)$anchors['menu']='Menu';$anchors+=['gallery'=>'Gallery','visit'=>'Visit'];
require view_path('public/home.php');
