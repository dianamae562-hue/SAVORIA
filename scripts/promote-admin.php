<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../bootstrap/app.php';
$username=trim((string)($argv[1]??''));if($username===''){fwrite(STDERR,"Usage: php scripts/promote-admin.php existing_username\n");exit(1);}
$p=Database::connect();$q=$p->prepare('SELECT user_id,role FROM users WHERE username=?');$q->execute([$username]);$user=$q->fetch();if(!$user){fwrite(STDERR,"Account not found. Register the intended administrator first.\n");exit(1);}$q=$p->prepare("UPDATE users SET role='admin' WHERE user_id=?");$q->execute([$user['user_id']]);echo "Administrator role assigned. Sign in again to open administration.\n";
