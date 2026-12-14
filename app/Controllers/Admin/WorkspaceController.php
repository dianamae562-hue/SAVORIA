<?php
require_once view_path('layouts/site.php');
require_once view_path('admin/components.php');
require_once view_path('admin/forms.php');
require_once view_path('components/floorplan.php');
$user=requireUser(false,true);
header('Cache-Control: no-store');
$titles=['overview'=>'Dashboard','requests'=>'Pending requests','approved'=>'Approved reservations','declined'=>'Declined reservations','reservations'=>'All reservations','floor'=>'Floor plan','tables'=>'Table management','menu'=>'Menu management','settings'=>'Restaurant settings','themes'=>'Occasions','availability'=>'Availability','notifications'=>'Notifications','history'=>'Activity history'];
$view=(string)($_GET['view']??'overview');if(!isset($titles[$view]))$view='overview';
$error=false;
try{
 $p=Database::connect();$repo=new GuestRepository($p);$adminData=new AdminRepository($repo);$mail=new EmailTransport();$authMail=new EmailJsTransport();
 $service=new GuestBookingService($repo,new NotificationService($repo,$mail));$service->expire();$adminSettings=$repo->settings();
 switch($view){
  case 'overview':$dashboard=$adminData->dashboard();$counts=$adminData->counts();$health=$adminData->health();$failures=$adminData->failedCount();break;
  case 'requests':case 'approved':case 'declined':case 'reservations':
   $scope=['requests'=>['pending'],'approved'=>['confirmed','seated','completed'],'declined'=>['declined','cancelled','expired','no-show'],'reservations'=>[]][$view];$input=$_GET;if($scope)$input['statuses']=$scope;
   $listing=$adminData->listing($input,$view);$counts_awaiting=$view==='requests'?$adminData->counts()['awaiting']:0;$ids=array_map('intval',array_column($listing['rows'],'reservation_id'));$history=$adminData->reservationActivity($ids);$proposals=$adminData->proposals($ids);$trust=[];
   foreach($listing['rows'] as $row){$trust[(int)$row['reservation_id']]=GuestTrust::evaluate($repo->guestHistory($row),$row['user_id']?(new AccountRepository($p))->user((int)$row['user_id']):null);}break;
  case 'floor':$slots=$adminSettings['slots'];$floorDate=preg_match('/^\d{4}-\d{2}-\d{2}$/D',(string)($_GET['date']??''))?$_GET['date']:date('Y-m-d');$floorTime=in_array($_GET['time']??'',$slots,true)?$_GET['time']:($slots[0]??'19:00');$floorTables=$repo->tableStates($floorDate,$floorTime,1);break;
  case 'tables':case 'themes':$records=$adminData->records($view);if($view==='tables')$layoutTables=$repo->activeTables();break;
  case 'menu':$categories=$adminData->categories();$menuListing=$adminData->menuListing($_GET);break;
  case 'availability':$closures=$adminData->closures();break;
  case 'notifications':$deliveryListing=$adminData->deliveryListing($_GET);$deliverySummary=$adminData->deliverySummary();$health=$adminData->health();break;
  case 'history':$activityListing=$adminData->activityListing($_GET);break;
  case 'settings':$settings=$adminSettings;break;
 }
}catch(Throwable){$error=true;}
require view_path('admin/workspace.php');
