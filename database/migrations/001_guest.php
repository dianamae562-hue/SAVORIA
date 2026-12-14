<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__, 2) . '/bootstrap/app.php';
$p = Database::connect();
if (!function_exists('addColumn')) {
    function addColumn(PDO $p, string $table, string $definition): void
    {
        $column = strtok($definition, ' ');
        $q = $p->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
        $q->execute([$table, $column]);
        if (!$q->fetchColumn())
            $p->exec("ALTER TABLE $table ADD COLUMN $definition");
    }
}
foreach (['users' => ["role ENUM('customer','admin') NOT NULL DEFAULT 'customer'"], 'dining_tables' => ['is_active TINYINT NOT NULL DEFAULT 1'], 'themes' => ['is_active TINYINT NOT NULL DEFAULT 1'], 'reservations' => ['guest_name VARCHAR(161) NULL', 'guest_email VARCHAR(120) NULL', 'booking_reference CHAR(24) NULL', 'hold_until DATETIME NULL', 'needs_review TINYINT NOT NULL DEFAULT 0']] as $table => $defs)
    foreach ($defs as $def)
        addColumn($p, $table, $def);
$p->exec("ALTER TABLE reservations MODIFY user_id INT NULL, MODIFY theme_id INT NULL, MODIFY status ENUM('pending','confirmed','declined','cancelled','expired') NOT NULL DEFAULT 'pending'");
foreach (['reservation_active_insert', 'reservation_active_update'] as $trigger)
    $p->exec("DROP TRIGGER IF EXISTS $trigger");
$p->exec("UPDATE reservations r LEFT JOIN users u ON u.user_id=r.user_id SET r.guest_name=COALESCE(r.guest_name,CONCAT(u.firstname,' ',u.lastname)),r.guest_email=COALESCE(r.guest_email,u.email) WHERE r.guest_name IS NULL OR r.guest_email IS NULL");
foreach ($p->query('SELECT reservation_id FROM reservations WHERE booking_reference IS NULL')->fetchAll() as $r) {
    $q = $p->prepare('UPDATE reservations SET booking_reference=? WHERE reservation_id=?');
    $q->execute([strtoupper(bin2hex(random_bytes(12))), $r['reservation_id']]);
}
$p->exec("UPDATE reservations SET active=NULL WHERE status NOT IN ('pending','confirmed')");
$p->exec("UPDATE reservations SET active=1 WHERE status IN ('pending','confirmed')");
foreach (['uq_booking_reference' => 'booking_reference', 'uq_user_slot' => 'user_id,res_date,res_time,active'] as $index => $cols) {
    $q = $p->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'reservations\' AND INDEX_NAME=?');
    $q->execute([$index]);
    if (!$q->fetchColumn())
        $p->exec("ALTER TABLE reservations ADD UNIQUE KEY $index ($cols)");
}
foreach (['INSERT' => 'reservation_active_insert', 'UPDATE' => 'reservation_active_update'] as $event => $name)
    $p->exec("CREATE TRIGGER $name BEFORE $event ON reservations FOR EACH ROW SET NEW.active=CASE WHEN NEW.status IN ('pending','confirmed') THEN 1 ELSE NULL END");
$p->exec("CREATE TABLE IF NOT EXISTS booking_mutex(id INT PRIMARY KEY) ENGINE=InnoDB");
$p->exec('INSERT IGNORE INTO booking_mutex VALUES(1)');
$p->exec("CREATE TABLE IF NOT EXISTS availability_closures(id INT AUTO_INCREMENT PRIMARY KEY,closed_date DATE NOT NULL,slot VARCHAR(5) NOT NULL DEFAULT '',reason VARCHAR(160) NOT NULL,UNIQUE KEY(closed_date,slot)) ENGINE=InnoDB");
$p->exec("CREATE TABLE IF NOT EXISTS reservation_changes(id INT AUTO_INCREMENT PRIMARY KEY,reservation_id INT NOT NULL,res_date DATE NOT NULL,res_time TIME NOT NULL,guests TINYINT NOT NULL,status ENUM('pending','approved','declined','cancelled') NOT NULL DEFAULT 'pending',created_at DATETIME NOT NULL,FOREIGN KEY(reservation_id) REFERENCES reservations(reservation_id)) ENGINE=InnoDB");
$p->exec("CREATE TABLE IF NOT EXISTS verification_codes(id INT AUTO_INCREMENT PRIMARY KEY,reservation_id INT NOT NULL,purpose VARCHAR(16) NOT NULL,target_email VARCHAR(120) NOT NULL,code_hash VARCHAR(255) NOT NULL,expires_at DATETIME NOT NULL,attempts INT NOT NULL DEFAULT 0,used TINYINT NOT NULL DEFAULT 0,created_at DATETIME NOT NULL,KEY(reservation_id,purpose,created_at),FOREIGN KEY(reservation_id) REFERENCES reservations(reservation_id)) ENGINE=InnoDB");
$p->exec("CREATE TABLE IF NOT EXISTS request_limits(bucket CHAR(64) PRIMARY KEY,window_start DATETIME NOT NULL,hits INT NOT NULL) ENGINE=InnoDB");
$p->exec("CREATE TABLE IF NOT EXISTS notification_log(id INT AUTO_INCREMENT PRIMARY KEY,reservation_id INT NOT NULL,subject VARCHAR(160) NOT NULL,message TEXT NOT NULL,state ENUM('pending','accepted','failed') NOT NULL DEFAULT 'pending',attempts INT NOT NULL DEFAULT 0,created_at DATETIME NOT NULL,FOREIGN KEY(reservation_id) REFERENCES reservations(reservation_id)) ENGINE=InnoDB");
$p->exec("CREATE TABLE IF NOT EXISTS menu_categories(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(80) NOT NULL UNIQUE) ENGINE=InnoDB");
$p->exec("CREATE TABLE IF NOT EXISTS menu_items(id INT AUTO_INCREMENT PRIMARY KEY,category_id INT NOT NULL,name VARCHAR(100) NOT NULL,description VARCHAR(300) NOT NULL,price DECIMAL(10,2) NOT NULL,is_available TINYINT NOT NULL DEFAULT 1,archived TINYINT NOT NULL DEFAULT 0,FOREIGN KEY(category_id) REFERENCES menu_categories(id)) ENGINE=InnoDB");
echo "Guest architecture migration complete. Records preserved.\n";

