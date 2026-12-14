<?php
require_once view_path('layouts/site.php');$user=requireCustomer();$GLOBALS['customerLayout']=true;header('Cache-Control: no-store');$accounts=new AccountRepository(Database::connect());$tab=(string)($_GET['tab']??'upcoming');if(!in_array($tab,['upcoming','past','cancelled'],true))$tab='upcoming';$rows=$accounts->reservations((int)$user['user_id'],$tab);$selected=null;$unavailable=false;
if(isset($_GET['reservation'])){$selected=$accounts->own((int)$user['user_id'],(int)$_GET['reservation']);$unavailable=!$selected;}
if($selected){
 $accounts->run('UPDATE notifications SET read_at=COALESCE(read_at,?) WHERE user_id=? AND reservation_id=?',[date('Y-m-d H:i:s'),$user['user_id'],$selected['reservation_id']]);
 if(!isset($_GET['tab'])){
  $tab=in_array($selected['status'],['cancelled','declined','expired'],true)?'cancelled':(in_array($selected['status'],['completed','no-show'],true)||strtotime($selected['res_date'].' '.$selected['res_time'])<time()?'past':'upcoming');
  $rows=$accounts->reservations((int)$user['user_id'],$tab);
 }
}
require view_path('customer/reservations.php');
