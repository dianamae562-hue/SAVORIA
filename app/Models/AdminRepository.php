<?php
final class AdminRepository {
 public function __construct(private GuestRepository $repo){}
 public function health():array{return $this->repo->query('SELECT * FROM maintenance_health WHERE id=1')->fetch();}
 public function failedCount():int{return (int)$this->repo->query("SELECT COUNT(*) FROM notification_log WHERE state='failed'")->fetchColumn();}
 public function stats():array{return $this->repo->query("SELECT SUM(status='pending') AS pending,SUM(status='confirmed' AND res_date=?) AS confirmed,SUM(needs_review=1 AND active=1) AS review FROM reservations",[date('Y-m-d')])->fetch();}
 public function records(string $type):array{return $this->repo->query($type==='tables'?'SELECT * FROM dining_tables ORDER BY table_id':'SELECT * FROM themes ORDER BY theme_id')->fetchAll();}
 public function tables():array{return $this->repo->query('SELECT * FROM dining_tables WHERE is_active=1 ORDER BY seats,label')->fetchAll();}
 public function closures():array{return $this->repo->query('SELECT * FROM availability_closures ORDER BY closed_date,slot')->fetchAll();}
 public function notifications():array{return $this->repo->query('SELECT * FROM notification_log ORDER BY id DESC LIMIT 100')->fetchAll();}
 public function submissionFailures():int{return (int)$this->repo->query('SELECT COUNT(*) FROM account_mail WHERE accepted=0')->fetchColumn();}
 public function categories():array{return $this->repo->query('SELECT * FROM menu_categories ORDER BY sort_order,name')->fetchAll();}
 public function items(bool $public=false):array{return $this->repo->query($public?'SELECT m.*,c.name AS category FROM menu_items m JOIN menu_categories c ON c.id=m.category_id WHERE m.archived=0 ORDER BY c.sort_order,c.name,m.is_featured DESC,m.name':'SELECT * FROM menu_items ORDER BY archived,name')->fetchAll();}
 public function activity():array{return $this->repo->query('SELECT a.*,r.short_reference AS booking_reference FROM reservation_activity a LEFT JOIN reservations r ON r.reservation_id=a.reservation_id ORDER BY a.id DESC LIMIT 100')->fetchAll();}
 public function listing(array $input,string $view):array{
  $where=['1=1'];$args=[];if($view==='overview'){$where[]="(r.status='pending' OR r.res_date=?)";$args[]=date('Y-m-d');}if(!empty($input['date'])){$where[]='r.res_date=?';$args[]=$input['date'];}if(!empty($input['statuses'])&&is_array($input['statuses'])){$where[]='r.status IN ('.implode(',',array_fill(0,count($input['statuses']),'?')).')';foreach($input['statuses'] as $st)$args[]=$st;}if(in_array($input['status']??'',['pending','confirmed','seated','completed','no-show','declined','cancelled','expired'],true)){$where[]='r.status=?';$args[]=$input['status'];}if(!empty($input['search'])){$where[]='(r.guest_name LIKE ? OR r.short_reference=? OR r.guest_email LIKE ? OR CAST(r.reservation_id AS CHAR)=?)';$args[]='%'.$input['search'].'%';$args[]=$input['search'];$args[]='%'.$input['search'].'%';$args[]=$input['search'];}
  $clause=implode(' AND ',$where);$total=(int)$this->repo->query('SELECT COUNT(*) FROM reservations r WHERE '.$clause,$args)->fetchColumn();$pages=max(1,(int)ceil($total/15));$page=max(1,min($pages,(int)($input['page']??1)));$offset=($page-1)*15;$rows=$this->repo->query('SELECT r.*,t.label,t.area,th.name AS theme FROM reservations r JOIN dining_tables t ON t.table_id=r.table_id LEFT JOIN themes th ON th.theme_id=r.theme_id WHERE '.$clause." ORDER BY ".($view==='declined'?'COALESCE(r.decided_at,r.created_at) DESC':"(r.status='pending') DESC,r.res_date,r.res_time")." LIMIT 15 OFFSET $offset",$args)->fetchAll();return ['rows'=>$rows,'total'=>$total,'pages'=>$pages,'page'=>$page,'tables'=>$this->tables()];
 }
 public function dashboard():array{
  $today=date('Y-m-d');$stats=$this->repo->query("SELECT SUM(status='pending') AS pending,SUM(res_date=? AND status IN ('pending','confirmed','seated','completed','no-show')) AS today,COALESCE(SUM(IF(res_date=? AND status IN ('confirmed','seated','completed'),guests,0)),0) AS guests FROM reservations",[$today,$today])->fetch();$capacity=$this->repo->query('SELECT COUNT(*) AS total,COALESCE(SUM(is_active=1),0) AS active_tables,COALESCE(SUM(IF(is_active=1,seats,0)),0) AS seats FROM dining_tables')->fetch();$stats=array_merge($stats,$capacity);
  $pending=$this->repo->query("SELECT reservation_id,short_reference,guest_name,res_date,res_time,guests,hold_until FROM reservations WHERE status='pending' ORDER BY hold_until LIMIT 6")->fetchAll();$visits=$this->repo->query("SELECT r.*,t.label FROM reservations r JOIN dining_tables t ON t.table_id=r.table_id WHERE res_date=? AND status IN ('pending','confirmed','seated','completed','no-show') ORDER BY res_time LIMIT 8",[$today])->fetchAll();return ['stats'=>$stats,'pending'=>$pending,'visits'=>$visits];
 }
 public function counts():array{return $this->repo->query("SELECT COALESCE(SUM(status='pending'),0) AS pending,COALESCE(SUM(status='unconfirmed' AND hold_until>?),0) AS awaiting,COALESCE(SUM(status='confirmed' AND res_date=? AND checked_in_at IS NOT NULL),0) AS arrived FROM reservations",[date('Y-m-d H:i:s'),date('Y-m-d')])->fetch()+['proposals'=>$this->repo->pendingProposalCount()];}
 public function proposals(array $ids):array{if(!$ids)return [];$m=implode(',',array_fill(0,count($ids),'?'));$o=[];foreach($this->repo->query("SELECT reservation_id FROM reservation_proposals WHERE status='pending' AND reservation_id IN ($m)",$ids)->fetchAll(PDO::FETCH_COLUMN) as $rid)$o[(int)$rid]=$this->repo->pendingProposal((int)$rid);return $o;}
 public function tableStatus(array $table):string{return $table['is_active']?'Active':'Inactive';}

 private function pageMeta(int $total,array $input,int $size=25):array{$pages=max(1,(int)ceil($total/$size));$page=max(1,min($pages,(int)($input['page']??1)));return ['total'=>$total,'pages'=>$pages,'page'=>$page,'size'=>$size,'offset'=>($page-1)*$size];}
 public function deliveryListing(array $input):array{
  $account=($input['stream']??'')==='account';$table=$account?'account_mail':'notification_log';$where=['1=1'];$args=[];
  if(in_array($input['delivery']??'',['failed','accepted','queued'],true)){
   if($account){$where[]=($input['delivery']==='queued'?'0=1':'accepted=?');if($input['delivery']!=='queued')$args[]=$input['delivery']==='accepted'?1:0;}
   else{$where[]='state=?';$args[]=$input['delivery'];}
  }
  $clause=implode(' AND ',$where);$meta=$this->pageMeta((int)$this->repo->query("SELECT COUNT(*) FROM $table WHERE $clause",$args)->fetchColumn(),$input);
  $sql=$account?"SELECT m.*,u.email AS recipient FROM account_mail m JOIN users u ON u.user_id=m.user_id WHERE ".str_replace('accepted','m.accepted',$clause):"SELECT * FROM notification_log WHERE $clause";
  $meta['rows']=$this->repo->query($sql.' ORDER BY '.($account?'m.id':'id').' DESC LIMIT 25 OFFSET '.$meta['offset'],$args)->fetchAll();$meta['account']=$account;return $meta;
 }
 public function deliverySummary():array{return ['reservation'=>$this->repo->query("SELECT COUNT(*) AS total,COALESCE(SUM(state='failed'),0) AS failed,COALESCE(SUM(state='queued'),0) AS queued FROM notification_log")->fetch(),'account'=>$this->repo->query('SELECT COUNT(*) AS total,COALESCE(SUM(accepted=0),0) AS failed FROM account_mail')->fetch(),'retryable'=>(int)$this->repo->query("SELECT COUNT(*) FROM notification_log WHERE state='failed' AND subject<>'Verification delivery failed' AND (lease_until IS NULL OR lease_until<=?)",[date('Y-m-d H:i:s')])->fetchColumn()];}
 public function menuListing(array $input):array{
  $where=['1=1'];$args=[];if((int)($input['category']??0)>0){$where[]='m.category_id=?';$args[]=(int)$input['category'];}
  if(in_array($input['menu_status']??'',['available','unavailable','archived'],true))$where[]=match($input['menu_status']){'available'=>'m.archived=0 AND m.is_available=1','unavailable'=>'m.archived=0 AND m.is_available=0','archived'=>'m.archived=1'};
  if(trim((string)($input['search']??''))!==''){$where[]='m.name LIKE ?';$args[]='%'.mb_substr(trim($input['search']),0,120).'%';}
  $from=' FROM menu_items m JOIN menu_categories c ON c.id=m.category_id WHERE '.implode(' AND ',$where);$meta=$this->pageMeta((int)$this->repo->query('SELECT COUNT(*)'.$from,$args)->fetchColumn(),$input,24);$meta['rows']=$this->repo->query('SELECT m.*,c.name AS category'.$from.' ORDER BY m.archived,c.sort_order,c.name,m.name LIMIT 24 OFFSET '.$meta['offset'],$args)->fetchAll();return $meta;
 }
 public function activityListing(array $input):array{
  $where=['1=1'];$args=[];if(!empty($input['date'])){$where[]='a.created_at>=? AND a.created_at<DATE_ADD(?,INTERVAL 1 DAY)';$args[]=$input['date'];$args[]=$input['date'];}
  if(!empty($input['action_filter'])){$where[]='a.action=?';$args[]=mb_substr($input['action_filter'],0,80);}
  if((int)($input['reservation']??0)>0){$where[]='a.reservation_id=?';$args[]=(int)$input['reservation'];}
  $clause=implode(' AND ',$where);$meta=$this->pageMeta((int)$this->repo->query('SELECT COUNT(*) FROM reservation_activity a WHERE '.$clause,$args)->fetchColumn(),$input);
  $meta['rows']=$this->repo->query("SELECT a.*,r.short_reference AS booking_reference,u.firstname,u.lastname,u.username FROM reservation_activity a LEFT JOIN reservations r ON r.reservation_id=a.reservation_id LEFT JOIN users u ON a.actor=CONCAT(IF(u.role='admin','staff:','customer:'),u.user_id) WHERE $clause ORDER BY a.id DESC LIMIT 25 OFFSET ".$meta['offset'],$args)->fetchAll();$meta['actions']=$this->repo->query('SELECT DISTINCT action FROM reservation_activity ORDER BY action LIMIT 80')->fetchAll(PDO::FETCH_COLUMN);return $meta;
 }
 public function reservationActivity(array $ids):array{if(!$ids)return [];$marks=implode(',',array_fill(0,count($ids),'?'));$history=[];foreach($this->repo->query("SELECT * FROM reservation_activity WHERE reservation_id IN ($marks) ORDER BY id DESC LIMIT 150",$ids) as $row)$history[(int)$row['reservation_id']][]=$row;return $history;}
}


