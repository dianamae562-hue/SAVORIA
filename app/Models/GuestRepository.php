<?php
final class GuestRepository {
 public function __construct(public PDO $pdo){}
 public function query(string $sql,array $args=[]):PDOStatement{$q=$this->pdo->prepare($sql);$q->execute($args);return $q;}
 public function lock():void{$this->query('SELECT id FROM booking_mutex WHERE id=1 FOR UPDATE')->fetch();}
 public function settings():array{return (new SettingsRepository($this->pdo))->all();}
 public function find(int $id):array{$r=$this->query('SELECT * FROM reservations WHERE reservation_id=?',[$id])->fetch();if(!$r)throw new InvalidArgumentException('Reservation unavailable.');return $r;}
 public function closed(string $date,string $time,?int $duration=null):bool{
  $s=$this->settings();$duration??=$s['dining_minutes']+$s['buffer_minutes'];$start=strtotime("$date $time");$end=$start+$duration*60;
  foreach($this->query('SELECT slot FROM availability_closures WHERE closed_date=?',[$date]) as $r){if($r['slot']==='')return true;$c=strtotime($date.' '.$r['slot']);if($start<$c+($s['dining_minutes']+$s['buffer_minutes'])*60&&$c<$end)return true;}return false;
 }
 public function table(string $date,string $time,int $guests,int $except=0,int $preferred=0,?int $dining=null,?int $buffer=null):?int{
  $s=$this->settings();$minutes=($dining??$s['dining_minutes'])+($buffer??$s['buffer_minutes']);if($this->closed($date,$time,$minutes))return null;$start=$date.' '.$time;$end=date('Y-m-d H:i:s',strtotime($start)+$minutes*60);
  $id=$this->query("SELECT t.table_id FROM dining_tables t WHERE t.is_active=1 AND t.seats>=? AND (?=0 OR t.table_id=?) AND NOT EXISTS(SELECT 1 FROM reservations r WHERE r.table_id=t.table_id AND r.reservation_id<>? AND LEAST(COALESCE(r.seated_at,TIMESTAMP(r.res_date,r.res_time)),TIMESTAMP(r.res_date,r.res_time))<? AND ((r.status='seated') OR (r.occupancy_end>? AND (r.status IN ('confirmed','completed') OR (r.status IN ('pending','unconfirmed') AND r.hold_until>?))))) ORDER BY t.seats,t.table_id LIMIT 1",[$guests,$preferred,$preferred,$except,$end,$start,date('Y-m-d H:i:s')])->fetchColumn();return $id?(int)$id:null;
 }
 public function details(int $id):array{return $this->query('SELECT r.*,t.label,t.area,th.name AS theme FROM reservations r JOIN dining_tables t ON t.table_id=r.table_id LEFT JOIN themes th ON th.theme_id=r.theme_id WHERE r.reservation_id=?',[$id])->fetch()?:[];}
 public function expireCandidates():array{return $this->query("SELECT reservation_id FROM reservations WHERE status IN ('pending','unconfirmed') AND hold_until<=?",[date('Y-m-d H:i:s')])->fetchAll();}
 public function status(int $id,string $status):void{$this->query('UPDATE reservations SET status=? WHERE reservation_id=?',[$status,$id]);if(!in_array($status,['unconfirmed','pending','confirmed','seated'],true))$this->closeProposalsFor($id);}
 public function withdraw(int $id):void{$this->query("UPDATE reservation_changes SET status='cancelled' WHERE reservation_id=? AND status='pending'",[$id]);}
 public function change(int $id):?array{return $this->query("SELECT * FROM reservation_changes WHERE reservation_id=? AND status='pending' ORDER BY id DESC LIMIT 1",[$id])->fetch()?:null;}
 public function requestChange(int $id,string $date,string $time,int $guests):void{$this->withdraw($id);$this->query('INSERT INTO reservation_changes(reservation_id,res_date,res_time,guests,created_at) VALUES(?,?,?,?,?)',[$id,$date,$time,$guests,date('Y-m-d H:i:s')]);}
 public function audit(?int $id,string $action,?array $before,?array $after,string $reason=''):void{
  $actor=isset($_SESSION['user_id'])?(($this->query('SELECT role FROM users WHERE user_id=?',[(int)$_SESSION['user_id']])->fetchColumn()==='admin')?'staff:':'customer:').(int)$_SESSION['user_id']:(isset($_SESSION['guest_booking'])?'verified guest':(PHP_SAPI==='cli'?'maintenance':'guest'));
  // Contact details and notes are excluded from activity snapshots.
  $allowed=array_flip(['status','table_id','res_date','res_time','guests','hold_until','occupancy_end','needs_review']);
  $this->query('INSERT INTO reservation_activity(reservation_id,actor,action,before_json,after_json,reason,created_at) VALUES(?,?,?,?,?,?,?)',[$id,$actor,$action,$before?json_encode(array_intersect_key($before,$allowed)):null,$after?json_encode(array_intersect_key($after,$allowed)):null,$reason,date('Y-m-d H:i:s')]);
 }
 public function create(array $d,int $table,?int $theme,string $deadline,array $s,string $status='pending'):int{
  $this->query("INSERT INTO reservations(guest_name,guest_email,guest_phone,booking_reference,table_id,theme_id,res_date,res_time,guests,notes,status,hold_until,dining_minutes,buffer_minutes,occupancy_end) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",[$d['guest_name'],$d['guest_email'],$d['guest_phone']?:null,strtoupper(bin2hex(random_bytes(12))),$table,$theme,$d['date'],$d['time'],$d['guests'],$d['notes']?:null,$status,$deadline,$s['dining_minutes'],$s['buffer_minutes'],date('Y-m-d H:i:s',strtotime($d['date'].' '.$d['time'])+($s['dining_minutes']+$s['buffer_minutes'])*60)]);return (int)$this->pdo->lastInsertId();
 }
 public function updateVisit(int $id,array $target,int $table,string $status,array $snapshot):void{$this->query('UPDATE reservations SET table_id=?,res_date=?,res_time=?,guests=?,status=?,dining_minutes=?,buffer_minutes=?,occupancy_end=?,needs_review=0 WHERE reservation_id=?',[$table,$target['res_date'],$target['res_time'],$target['guests'],$status,$snapshot['dining_minutes'],$snapshot['buffer_minutes'],date('Y-m-d H:i:s',strtotime($target['res_date'].' '.$target['res_time'])+($snapshot['dining_minutes']+$snapshot['buffer_minutes'])*60),$id]);}
 public function activeOccasion(int $id):bool{return (bool)$this->query('SELECT 1 FROM themes WHERE theme_id=? AND is_active=1',[$id])->fetchColumn();}
 public function notes(int $id,string $notes,?int $theme):void{$this->query('UPDATE reservations SET notes=?,theme_id=? WHERE reservation_id=?',[$notes,$theme,$id]);}
 public function seat(int $id):void{$this->query("UPDATE reservations SET status='seated',seated_at=?,checked_in_at=COALESCE(checked_in_at,?) WHERE reservation_id=?",[date('Y-m-d H:i:s'),date('Y-m-d H:i:s'),$id]);}
 public function complete(int $id,int $buffer):void{$this->query("UPDATE reservations SET status='completed',completed_at=?,occupancy_end=? WHERE reservation_id=?",[date('Y-m-d H:i:s'),date('Y-m-d H:i:s',time()+$buffer*60),$id]);}
 public function reassign(int $id,int $table):void{$this->query('UPDATE reservations SET table_id=?,needs_review=0 WHERE reservation_id=?',[$table,$id]);}
 public function decideChange(int $id,string $status):void{$this->query('UPDATE reservation_changes SET status=? WHERE id=?',[$status,$id]);}
 public function closureChange(string $date,string $slot,string $reason,bool $open):void{
  if($open){$this->query('DELETE FROM availability_closures WHERE closed_date=? AND slot=?',[$date,$slot]);return;}
  $this->query('INSERT INTO availability_closures(closed_date,slot,reason) VALUES(?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)',[$date,$slot,$reason]);$s=$this->settings();$start=$date.' '.($slot?:'00:00');$end=$slot?date('Y-m-d H:i:s',strtotime($start)+($s['dining_minutes']+$s['buffer_minutes'])*60):$date.' 23:59:59';$this->query("UPDATE reservations SET needs_review=1 WHERE active=1 AND TIMESTAMP(res_date,res_time)<? AND (occupancy_end>? OR status='seated')",[$end,$start]);
 }
 public function staffNotes(int $id,string $notes):void{$this->query('UPDATE reservations SET staff_notes=? WHERE reservation_id=?',[$notes,$id]);}
 public function restaurantCancel(int $id,string $reason):void{$this->closeProposalsFor($id);$this->query("UPDATE reservations SET status='cancelled',cancelled_by='restaurant',cancel_reason=?,cancelled_at=? WHERE reservation_id=?",[$reason?:null,date('Y-m-d H:i:s'),$id]);}
 /** Every active table with its state for one slot: available, small (too few seats), taken or closed. */
 public function tableStates(string $date,string $time,int $guests,int $except=0,?int $dining=null,?int $buffer=null):array{
  $s=$this->settings();$minutes=($dining??$s['dining_minutes'])+($buffer??$s['buffer_minutes']);$closed=$this->closed($date,$time,$minutes);$start=$date.' '.$time;$end=date('Y-m-d H:i:s',strtotime($start)+$minutes*60);
  $rows=$this->query("SELECT t.*,r.reservation_id AS occ_id,r.guest_name AS occ_name,r.status AS occ_status,r.guests AS occ_guests,r.res_time AS occ_time,r.short_reference AS occ_ref FROM dining_tables t LEFT JOIN reservations r ON r.table_id=t.table_id AND r.reservation_id<>? AND LEAST(COALESCE(r.seated_at,TIMESTAMP(r.res_date,r.res_time)),TIMESTAMP(r.res_date,r.res_time))<? AND ((r.status='seated') OR (r.occupancy_end>? AND (r.status IN ('confirmed','completed') OR (r.status IN ('pending','unconfirmed') AND r.hold_until>?)))) WHERE t.is_active=1 ORDER BY FIELD(t.area,'Garden','Window','Main Hall','Private Room'),t.label,r.res_time",[$except,$end,$start,date('Y-m-d H:i:s')])->fetchAll();
  $tables=[];foreach($rows as $row){$id=(int)$row['table_id'];if(isset($tables[$id]))continue;$tables[$id]=$row;}
  $tables=FloorLayout::arrange(array_values($tables));
  foreach($tables as &$t){$t['table_id']=(int)$t['table_id'];$t['seats']=(int)$t['seats'];$t['state']=$closed?'closed':($t['occ_id']?'taken':($t['seats']<$guests?'small':'available'));}
  return $tables;
 }
 public function activeTables():array{return FloorLayout::arrange($this->query("SELECT * FROM dining_tables WHERE is_active=1 ORDER BY FIELD(area,'Garden','Window','Main Hall','Private Room'),label")->fetchAll());}
 public function tableById(int $id):?array{return $this->query('SELECT * FROM dining_tables WHERE table_id=?',[$id])->fetch()?:null;}
 /** Booking history used by staff to evaluate a request that has no payment behind it. */
 public function guestHistory(array $r):array{
  $args=[(int)$r['reservation_id']];$match=[];
  if(!empty($r['user_id'])){$match[]='user_id=?';$args[]=(int)$r['user_id'];}
  if(!empty($r['guest_email'])){$match[]='LOWER(guest_email)=?';$args[]=strtolower((string)$r['guest_email']);}
  if(!$match)return ['total'=>0,'completed'=>0,'no_show'=>0,'cancelled'=>0,'active'=>0];
  $row=$this->query("SELECT COUNT(*) AS total,COALESCE(SUM(status='completed'),0) AS completed,COALESCE(SUM(status='no-show'),0) AS no_show,COALESCE(SUM(status='cancelled' AND cancelled_by='customer'),0) AS cancelled,COALESCE(SUM(status IN ('unconfirmed','pending','confirmed','seated')),0) AS active FROM reservations WHERE reservation_id<>? AND (".implode(' OR ',$match).')',$args)->fetch();
  return array_map('intval',$row);
 }
 public function activeCount(int $userId):int{return (int)$this->query("SELECT COUNT(*) FROM reservations WHERE user_id=? AND status IN ('unconfirmed','pending','confirmed') AND TIMESTAMP(res_date,res_time)>?",[$userId,date('Y-m-d H:i:s')])->fetchColumn();}
 public function unconfirmedCount(int $userId):int{return (int)$this->query("SELECT COUNT(*) FROM reservations WHERE user_id=? AND status='unconfirmed' AND hold_until>?",[$userId,date('Y-m-d H:i:s')])->fetchColumn();}
 public function confirmRequest(int $id,string $deadline):void{$this->query("UPDATE reservations SET status='pending',hold_until=?,confirmed_at=? WHERE reservation_id=? AND status='unconfirmed'",[$deadline,date('Y-m-d H:i:s'),$id]);}
 public function extendConfirmation(int $id,string $until):void{$this->query("UPDATE reservations SET hold_until=? WHERE reservation_id=? AND status='unconfirmed'",[$until,$id]);}
 public function checkIn(int $id):void{$this->query('UPDATE reservations SET checked_in_at=? WHERE reservation_id=? AND checked_in_at IS NULL',[date('Y-m-d H:i:s'),$id]);}
 public function decision(int $id,string $status,string $reason,?int $staffId):void{$this->query('UPDATE reservations SET status=?,decision_reason=?,decided_at=?,decided_by=? WHERE reservation_id=?',[$status,$reason?:null,date('Y-m-d H:i:s'),$staffId,$id]);}
 public function noShowCandidates(int $graceMinutes):array{return $this->query("SELECT reservation_id FROM reservations WHERE status='confirmed' AND checked_in_at IS NULL AND TIMESTAMP(res_date,res_time)<=?",[date('Y-m-d H:i:s',time()-$graceMinutes*60)])->fetchAll(PDO::FETCH_COLUMN);}
 // Rearrangement proposals (staff asks, customer approves).
 public function proposal(int $id):?array{return $this->query('SELECT p.*,t.label AS to_label,t.area AS to_area,f.label AS from_label,f.area AS from_area FROM reservation_proposals p JOIN dining_tables t ON t.table_id=p.to_table_id JOIN dining_tables f ON f.table_id=p.from_table_id WHERE p.id=?',[$id])->fetch()?:null;}
 public function pendingProposal(int $reservationId):?array{$id=$this->query("SELECT id FROM reservation_proposals WHERE reservation_id=? AND status='pending' ORDER BY id DESC LIMIT 1",[$reservationId])->fetchColumn();return $id?$this->proposal((int)$id):null;}
 public function createProposal(int $reservationId,int $from,int $to,?string $date,?string $time,string $message,?int $staffId,string $respondBy):int{$this->query("UPDATE reservation_proposals SET status='withdrawn',responded_at=? WHERE reservation_id=? AND status='pending'",[date('Y-m-d H:i:s'),$reservationId]);$this->query('INSERT INTO reservation_proposals(reservation_id,from_table_id,to_table_id,new_date,new_time,message,proposed_by,respond_by,created_at) VALUES(?,?,?,?,?,?,?,?,?)',[$reservationId,$from,$to,$date,$time,$message,$staffId,$respondBy,date('Y-m-d H:i:s')]);return (int)$this->pdo->lastInsertId();}
 public function closeProposal(int $id,string $status):void{$this->query('UPDATE reservation_proposals SET status=?,responded_at=? WHERE id=? AND status=\'pending\'',[$status,date('Y-m-d H:i:s'),$id]);}
 public function expiredProposals():array{return $this->query("SELECT id,reservation_id FROM reservation_proposals WHERE status='pending' AND respond_by<=?",[date('Y-m-d H:i:s')])->fetchAll();}
 public function closeProposalsFor(int $reservationId,string $status='withdrawn'):void{$this->query("UPDATE reservation_proposals SET status=?,responded_at=? WHERE reservation_id=? AND status='pending'",[$status,date('Y-m-d H:i:s'),$reservationId]);}
 public function pendingProposalCount():int{return (int)$this->query("SELECT COUNT(*) FROM reservation_proposals WHERE status='pending' AND respond_by>?",[date('Y-m-d H:i:s')])->fetchColumn();}
}
