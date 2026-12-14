<?php
final class IntentRepository {
 public function __construct(private GuestRepository $db){}
 public function find(string $key,?string $owner=null,bool $lock=false):?array{return $this->db->query('SELECT * FROM booking_intents WHERE id=?'.($owner!==null?' AND owner_hash=?':'').($lock?' FOR UPDATE':''),$owner!==null?[$key,$owner]:[$key])->fetch()?:null;}
 public function insert(string $key,string $owner,string $fingerprint,string $payload):void{$this->db->query('INSERT IGNORE INTO booking_intents(id,owner_hash,fingerprint,payload,expires_at,created_at) VALUES(?,?,?,?,?,?)',[$key,$owner,$fingerprint,$payload,date('Y-m-d H:i:s',time()+1800),date('Y-m-d H:i:s')]);}
 public function prepareCode(string $key,string $hash):void{$this->db->query('UPDATE booking_intents SET code_hash=?,code_expires=?,attempts=0,delivery_accepted=0,last_sent=? WHERE id=?',[$hash,date('Y-m-d H:i:s',time()+600),date('Y-m-d H:i:s'),$key]);}
 public function delivery(string $key,string $hash,bool $accepted):void{$this->db->query('UPDATE booking_intents SET delivery_accepted=?,code_hash=IF(?=1,code_hash,NULL) WHERE id=? AND code_hash=?',[$accepted?1:0,$accepted?1:0,$key,$hash]);}
 public function attempt(string $key,bool $ok):void{$this->db->query('UPDATE booking_intents SET attempts=attempts+1,verified=?,code_hash=IF(?=1,NULL,code_hash) WHERE id=?',[$ok?1:0,$ok?1:0,$key]);}
 public function bind(string $key,int $id):void{$this->db->query('UPDATE booking_intents SET reservation_id=?,code_hash=NULL WHERE id=?',[$id,$key]);}
}
final class NotificationRepository {
 public function __construct(private GuestRepository $db){}
 public function enqueue(int $id,string $recipient,string $subject,string $message):void{$this->db->query('INSERT INTO notification_log(reservation_id,recipient,subject,message,created_at) VALUES(?,?,?,?,?)',[$id,$recipient,$subject,$message,date('Y-m-d H:i:s')]);}
 public function eligible():array{$now=date('Y-m-d H:i:s');return $this->db->query("SELECT * FROM notification_log WHERE state<>'accepted' AND subject<>'Verification delivery failed' AND attempts<5 AND (next_attempt_at IS NULL OR next_attempt_at<=?) AND (lease_until IS NULL OR lease_until<=?) ORDER BY id LIMIT 10 FOR UPDATE",[$now,$now])->fetchAll();}
 public function lease(int $id,string $token):void{$this->db->query('UPDATE notification_log SET claim_token=?,lease_until=?,attempts=attempts+1 WHERE id=?',[$token,date('Y-m-d H:i:s',time()+300),$id]);}
 public function result(array $row,bool $ok):void{$this->db->query('UPDATE notification_log SET state=?,claim_token=NULL,lease_until=NULL,next_attempt_at=? WHERE id=? AND claim_token=?',[$ok?'accepted':'failed',$ok?null:date('Y-m-d H:i:s',time()+min(3600,60*(2**($row['attempts']-1)))),$row['id'],$row['claim_token']]);}
 public function exhaust():void{$this->db->query("UPDATE notification_log SET state='failed',claim_token=NULL,lease_until=NULL WHERE state<>'accepted' AND attempts>=5 AND lease_until<=?",[date('Y-m-d H:i:s')]);}
 public function retry():void{$this->db->query("UPDATE notification_log SET attempts=0,next_attempt_at=NULL WHERE state='failed' AND subject<>'Verification delivery failed' AND (lease_until IS NULL OR lease_until<=?)",[date('Y-m-d H:i:s')]);}
}
