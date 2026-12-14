<?php
final class ManagementRepository {
 public function __construct(private GuestRepository $db){}
 public function table(int $id,array $v,?string $shape=null):void{
  if($id){$this->db->query('UPDATE dining_tables SET pos_x=IF(area<>?,NULL,pos_x),pos_y=IF(area<>?,NULL,pos_y),label=?,area=?,seats=?,is_active=?,shape=COALESCE(?,shape) WHERE table_id=?',[$v[1],$v[1],$v[0],$v[1],$v[2],$v[3],$shape,$id]);$this->db->query('UPDATE reservations SET needs_review=1 WHERE table_id=? AND active=1 AND (guests>? OR ?=0)',[$id,$v[2],$v[3]]);}
  else $this->db->query('INSERT INTO dining_tables(label,area,seats,is_active,shape) VALUES(?,?,?,?,?)',[$v[0],$v[1],$v[2],$v[3],$shape??($v[2]<=2?'round':($v[2]<=4?'square':'rect'))]);
 }
 public function position(int $id,float $x,float $y):void{$this->db->query('UPDATE dining_tables SET pos_x=?,pos_y=? WHERE table_id=?',[$x,$y,$id]);}
 public function resetPositions():void{$this->db->query('UPDATE dining_tables SET pos_x=NULL,pos_y=NULL');}
 public function theme(int $id,array $v):void{if($id){$v[]=$id;$this->db->query('UPDATE themes SET name=?,blurb=?,setup=?,accent=?,is_active=? WHERE theme_id=?',$v);}else $this->db->query('INSERT INTO themes(name,blurb,setup,accent,is_active) VALUES(?,?,?,?,?)',$v);}
 public function category(int $id,string $name,int $sort=0):void{if($id)$this->db->query('UPDATE menu_categories SET name=?,sort_order=? WHERE id=?',[$name,$sort,$id]);else $this->db->query('INSERT INTO menu_categories(name,sort_order) VALUES(?,?)',[$name,$sort]);}
 public function deleteCategory(int $id):void{$this->db->query('DELETE FROM menu_categories WHERE id=?',[$id]);}
 public function deleteItem(int $id):void{$this->db->query('DELETE FROM menu_items WHERE id=?',[$id]);}
 public function availability(int $id,bool $available):void{$this->db->query('UPDATE menu_items SET is_available=? WHERE id=?',[$available?1:0,$id]);}
 public function item(int $id,array $v,?string $image=null,bool $removeImage=false):void{
  if($id){$extra=$image!==null?',image_path=?':($removeImage?',image_path=NULL':'');$args=$v;if($image!==null)$args[]=$image;$args[]=$id;$this->db->query('UPDATE menu_items SET category_id=?,name=?,description=?,price=?,is_available=?,archived=?,is_featured=?,tags=?'.$extra.' WHERE id=?',$args);}
  else{$v[]=$image;$this->db->query('INSERT INTO menu_items(category_id,name,description,price,is_available,archived,is_featured,tags,image_path) VALUES(?,?,?,?,?,?,?,?,?)',$v);}
 }
}
final class UserRepository {
 public function __construct(private PDO $pdo){}
 public function byUsername(string $username):?array{$q=$this->pdo->prepare('SELECT * FROM users WHERE username=?');$q->execute([$username]);return $q->fetch()?:null;}
 public function byEmail(string $email):?array{$q=$this->pdo->prepare('SELECT * FROM users WHERE email=?');$q->execute([$email]);return $q->fetch()?:null;}
 public function byId(int $id):?array{$q=$this->pdo->prepare('SELECT user_id,firstname,lastname,username,email,role FROM users WHERE user_id=?');$q->execute([$id]);return $q->fetch()?:null;}
}


