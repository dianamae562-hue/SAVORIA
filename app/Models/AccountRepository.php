<?php
final class AccountRepository {
 public function __construct(public PDO $pdo){}
 public function run(string $sql,array $args=[]):PDOStatement{$q=$this->pdo->prepare($sql);$q->execute($args);return $q;}
 public function user(int $id,bool $lock=false):?array{return $this->run('SELECT * FROM users WHERE user_id=?'.($lock?' FOR UPDATE':''),[$id])->fetch()?:null;}
 public function email(string $email,bool $lock=false):?array{return $this->run('SELECT * FROM users WHERE email=?'.($lock?' FOR UPDATE':''),[$email])->fetch()?:null;}
 public function create(array $d):int{$this->run("INSERT INTO users(firstname,lastname,username,email,phone,password,role,terms_at,marketing_opt_in) VALUES(?,?,?,?,?,?,'customer',?,?)",[$d['firstname'],$d['lastname'],'c_'.bin2hex(random_bytes(12)),$d['email'],$d['phone'],password_hash($d['password'],PASSWORD_DEFAULT),date('Y-m-d H:i:s'),$d['marketing']]);$id=(int)$this->pdo->lastInsertId();$this->run('INSERT INTO notification_preferences(user_id) VALUES(?)',[$id]);return $id;}
 public function own(int $userId,int $id,bool $lock=false):?array{return $this->run('SELECT r.*,t.label,t.area,t.seats,th.name AS theme FROM reservations r JOIN dining_tables t ON t.table_id=r.table_id LEFT JOIN themes th ON th.theme_id=r.theme_id WHERE r.reservation_id=? AND r.user_id=?'.($lock?' FOR UPDATE':''),[$id,$userId])->fetch()?:null;}
 public function reservations(int $userId,string $tab):array{$where=match($tab){'cancelled'=>"r.status IN ('cancelled','declined','expired')",'past'=>"r.status NOT IN ('cancelled','declined','expired') AND (r.status IN ('completed','no-show') OR TIMESTAMP(r.res_date,r.res_time)<?)",default=>"r.status IN ('unconfirmed','pending','confirmed','seated') AND TIMESTAMP(r.res_date,r.res_time)>=?"};$args=[$userId];if($tab!=='cancelled')$args[]=date('Y-m-d H:i:s');return $this->run('SELECT r.*,t.label,t.area,th.name AS theme FROM reservations r JOIN dining_tables t ON t.table_id=r.table_id LEFT JOIN themes th ON th.theme_id=r.theme_id WHERE r.user_id=? AND '.$where.' ORDER BY r.res_date '.($tab==='upcoming'?'ASC':'DESC').',r.res_time LIMIT 100',$args)->fetchAll();}
 public function attach(array $user):void{$this->run('UPDATE reservations SET user_id=? WHERE LOWER(guest_email)=? AND user_id IS NULL',[$user['user_id'],strtolower($user['email'])]);}
 public function history(int $userId,int $id):array{return $this->run('SELECT a.after_json,a.created_at FROM reservation_activity a JOIN reservations r ON r.reservation_id=a.reservation_id WHERE r.user_id=? AND r.reservation_id=? ORDER BY a.created_at,a.id',[$userId,$id])->fetchAll();}
 public function notifications(int $userId,int $limit=100):array{$limit=max(1,min(100,$limit));return $this->run("SELECT n.*,r.short_reference FROM notifications n LEFT JOIN reservations r ON r.reservation_id=n.reservation_id WHERE n.user_id=? ORDER BY n.id DESC LIMIT $limit",[$userId])->fetchAll();}
 public function unread(int $userId):int{return (int)$this->run('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL',[$userId])->fetchColumn();}
 public function notificationPage(int $userId,int $requestedPage):array {
  $total=(int)$this->run('SELECT COUNT(*) FROM notifications WHERE user_id=?',[$userId])->fetchColumn();
  $pages=max(1,(int)ceil($total/20));$page=max(1,min($requestedPage,$pages));$offset=($page-1)*20;
  $items=$this->run("SELECT n.*,r.short_reference FROM notifications n LEFT JOIN reservations r ON r.reservation_id=n.reservation_id WHERE n.user_id=? ORDER BY n.id DESC LIMIT 20 OFFSET $offset",[$userId])->fetchAll();
  return compact('items','page','pages','total');
 }
 public function notify(int $userId,string $type,string $title,string $message,?int $reservationId):void{$this->run('INSERT INTO notifications(user_id,type,title,message,reservation_id,created_at) VALUES(?,?,?,?,?,?)',[$userId,$type,$title,$message,$reservationId,date('Y-m-d H:i:s')]);}
 public function mark(int $userId,?int $id=null):void{$this->run('UPDATE notifications SET read_at=COALESCE(read_at,?) WHERE user_id=?'.($id?' AND id=?':''),$id?[date('Y-m-d H:i:s'),$userId,$id]:[date('Y-m-d H:i:s'),$userId]);}
 public function reminderPreference(int $id):bool{$v=$this->run('SELECT reminder_emails FROM notification_preferences WHERE user_id=?',[$id])->fetchColumn();return $v===false||(bool)$v;}
 public function preference(int $id,bool $on):void{$this->run('INSERT INTO notification_preferences VALUES(?,?) ON DUPLICATE KEY UPDATE reminder_emails=VALUES(reminder_emails)',[$id,$on?1:0]);}
}

