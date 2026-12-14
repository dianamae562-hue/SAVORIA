<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Reservation workflow: emailed confirmation, visual seating, table-change proposals, check-in, richer menu.
$p=Database::connect();

// 1. New 'unconfirmed' status: a request that is waiting for the customer to confirm it by email code.
$p->exec("ALTER TABLE reservations MODIFY status ENUM('unconfirmed','pending','confirmed','seated','completed','no-show','declined','cancelled','expired') NOT NULL DEFAULT 'pending'");
foreach(['INSERT'=>'reservation_active_insert','UPDATE'=>'reservation_active_update'] as $event=>$trigger){
    $p->exec("DROP TRIGGER IF EXISTS $trigger");
    $p->exec("CREATE TRIGGER $trigger BEFORE $event ON reservations FOR EACH ROW SET NEW.active=CASE WHEN NEW.status IN ('unconfirmed','pending','confirmed','seated') THEN 1 ELSE NULL END");
}
foreach(['confirmed_at DATETIME NULL','checked_in_at DATETIME NULL','decision_reason VARCHAR(300) NULL','decided_at DATETIME NULL','decided_by INT NULL'] as $definition)addColumn($p,'reservations',$definition);
// Reservations that were already pending/confirmed before this feature existed count as customer-confirmed.
$p->exec("UPDATE reservations SET confirmed_at=created_at WHERE confirmed_at IS NULL AND status<>'unconfirmed'");

// 2. Visual seating plan. NULL positions are laid out automatically; staff can drag tables to fit the real room.
foreach(["pos_x DECIMAL(5,2) NULL","pos_y DECIMAL(5,2) NULL","shape ENUM('round','square','rect') NOT NULL DEFAULT 'square'"] as $definition)addColumn($p,'dining_tables',$definition);
$p->exec("UPDATE dining_tables SET shape=CASE WHEN seats<=2 THEN 'round' WHEN seats<=4 THEN 'square' ELSE 'rect' END WHERE pos_x IS NULL");

// 3. Staff-initiated rearrangements that the customer must approve.
$p->exec("CREATE TABLE IF NOT EXISTS reservation_proposals(
 id INT AUTO_INCREMENT PRIMARY KEY,
 reservation_id INT NOT NULL,
 from_table_id INT NOT NULL,
 to_table_id INT NOT NULL,
 new_date DATE NULL,
 new_time TIME NULL,
 message VARCHAR(300) NOT NULL DEFAULT '',
 status ENUM('pending','accepted','declined','expired','withdrawn') NOT NULL DEFAULT 'pending',
 proposed_by INT NULL,
 respond_by DATETIME NOT NULL,
 created_at DATETIME NOT NULL,
 responded_at DATETIME NULL,
 KEY idx_reservation_status(reservation_id,status),
 FOREIGN KEY(reservation_id) REFERENCES reservations(reservation_id),
 FOREIGN KEY(to_table_id) REFERENCES dining_tables(table_id)
) ENGINE=InnoDB");

// 4. Menu management: category order, dish photo, featured flag and dietary tags.
addColumn($p,'menu_categories','sort_order INT NOT NULL DEFAULT 0');
foreach(['image_path VARCHAR(200) NULL','is_featured TINYINT NOT NULL DEFAULT 0',"tags VARCHAR(120) NOT NULL DEFAULT ''"] as $definition)addColumn($p,'menu_items',$definition);

// 5. New policy settings (existing values are kept).
$settings=json_decode((string)$p->query('SELECT settings_json FROM restaurant_settings WHERE id=1')->fetchColumn(),true)?:[];
foreach(['checkin_minutes'=>20,'confirm_minutes'=>15,'max_active_per_guest'=>3,'auto_release'=>1,'proposal_hours'=>24] as $key=>$value)$settings[$key]??=$value;
$q=$p->prepare('UPDATE restaurant_settings SET settings_json=? WHERE id=1');$q->execute([json_encode($settings)]);
