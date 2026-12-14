<?php
final class VerificationRepository {
 public function __construct(private GuestRepository $db){}
 public function rate(string $bucket):array{$this->db->query('INSERT IGNORE INTO request_limits VALUES(?,?,0)',[$bucket,date('Y-m-d H:i:s')]);return $this->db->query('SELECT * FROM request_limits WHERE bucket=? FOR UPDATE',[$bucket])->fetch();}
 public function rateHit(string $bucket,int $hits,string $start):void{$this->db->query('UPDATE request_limits SET hits=?,window_start=? WHERE bucket=?',[$hits,$start,$bucket]);}
 public function match(string $reference,string $email):?array{return $this->db->query('SELECT * FROM reservations WHERE booking_reference=? AND LOWER(guest_email)=?',[strtoupper($reference),strtolower(trim($email))])->fetch()?:null;}
 public function issue(int $id,string $purpose,string $target,string $hash):int{$this->db->query('UPDATE verification_codes SET used=1 WHERE reservation_id=? AND purpose=?',[$id,$purpose]);$this->db->query('INSERT INTO verification_codes(reservation_id,purpose,target_email,code_hash,expires_at,created_at) VALUES(?,?,?,?,?,?)',[$id,$purpose,$target,$hash,date('Y-m-d H:i:s',time()+600),date('Y-m-d H:i:s')]);return (int)$this->db->pdo->lastInsertId();}
 public function failure(int $id,int $codeId):void{$this->db->query('UPDATE verification_codes SET used=1 WHERE id=?',[$codeId]);$this->db->query("INSERT INTO notification_log(reservation_id,subject,message,state,attempts,created_at) VALUES(?,'Verification delivery failed','No code retained. Guest must request a new code.','failed',5,?)",[$id,date('Y-m-d H:i:s')]);}
 public function code(int $id,string $purpose):?array{return $this->db->query('SELECT * FROM verification_codes WHERE reservation_id=? AND purpose=? ORDER BY id DESC LIMIT 1 FOR UPDATE',[$id,$purpose])->fetch()?:null;}
 public function attempt(array $row,bool $ok):void{$this->db->query('UPDATE verification_codes SET attempts=attempts+1,used=? WHERE id=?',[$ok?1:$row['used'],$row['id']]);}
 public function contact(int $id,string $email):void{$this->db->query('UPDATE reservations SET guest_email=? WHERE reservation_id=?',[$email,$id]);}
}
final class MaintenanceRepository {
 public function __construct(private GuestRepository $db){}
 public function started():void{$this->db->query('UPDATE maintenance_health SET last_started=?,last_error=NULL WHERE id=1',[date('Y-m-d H:i:s')]);}
 public function success():void{$this->db->query('UPDATE maintenance_health SET last_success=?,last_error=NULL WHERE id=1',[date('Y-m-d H:i:s')]);}
 public function failed():void{$this->db->query('UPDATE maintenance_health SET last_error=? WHERE id=1',['Maintenance failed; check database and provider configuration.']);}
 public function purge(string $shortCutoff,string $retentionCutoff):void{
  $this->db->query('DELETE FROM email_tokens WHERE expires_at<?',[$shortCutoff]);$this->db->query('DELETE FROM remember_tokens WHERE expires_at<?',[$shortCutoff]);$this->db->query('DELETE FROM account_mail WHERE created_at<?',[$retentionCutoff]);$this->db->query('DELETE FROM notifications WHERE created_at<?',[$retentionCutoff]);
  $this->db->query('DELETE FROM verification_codes WHERE expires_at<?',[$shortCutoff]);$this->db->query('DELETE FROM request_limits WHERE window_start<?',[$shortCutoff]);$this->db->query('UPDATE booking_intents SET code_hash=NULL WHERE code_expires<?',[$shortCutoff]);$this->db->query('DELETE FROM booking_intents WHERE reservation_id IS NULL AND expires_at<?',[$shortCutoff]);
  $this->db->query('DELETE FROM booking_intents WHERE created_at<?',[$retentionCutoff]);$this->db->query('DELETE FROM notification_log WHERE created_at<?',[$retentionCutoff]);$this->db->query('DELETE FROM reservation_activity WHERE created_at<?',[$retentionCutoff]);$this->db->query("UPDATE reservations SET guest_name='Former guest',guest_email=NULL,guest_phone=NULL,notes=NULL,staff_notes=NULL WHERE status IN ('completed','no-show','declined','cancelled','expired') AND res_date<? AND guest_email IS NOT NULL",[substr($retentionCutoff,0,10)]);$this->db->query("UPDATE reservations SET needs_review=1 WHERE status='seated' AND occupancy_end<?",[date('Y-m-d H:i:s')]);
 }
}

