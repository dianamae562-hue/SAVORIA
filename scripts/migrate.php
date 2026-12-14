<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../bootstrap/app.php';
if(!function_exists('addColumn')){function addColumn(PDO $p,string $table,string $definition):void{$column=strtok($definition,' ');$q=$p->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');$q->execute([$table,$column]);if(!$q->fetchColumn())$p->exec("ALTER TABLE $table ADD COLUMN $definition");}}
$p=Database::connect();$p->exec('CREATE TABLE IF NOT EXISTS schema_migrations(version VARCHAR(80) PRIMARY KEY,applied_at DATETIME NOT NULL) ENGINE=InnoDB');
foreach(['001_guest'=>base_path('database/migrations/001_guest.php'),'002_operations'=>__DIR__.'/../database/migrations/002_operations.php','003_staff_notes'=>__DIR__.'/../database/migrations/003_staff_notes.php','004_customer_accounts'=>__DIR__.'/../database/migrations/004_customer_accounts.php','005_disable_remember'=>__DIR__.'/../database/migrations/005_disable_remember.php','006_reservation_workflow'=>__DIR__.'/../database/migrations/006_reservation_workflow.php'] as $version=>$file){$q=$p->prepare('SELECT 1 FROM schema_migrations WHERE version=?');$q->execute([$version]);if($q->fetchColumn())continue;(static function($file){require $file;})($file);$q=$p->prepare('INSERT INTO schema_migrations VALUES(?,?)');$q->execute([$version,date('Y-m-d H:i:s')]);echo "Applied $version\n";}
echo "Database schema is current.\n";



