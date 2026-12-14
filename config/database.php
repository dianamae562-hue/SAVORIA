<?php
require_once __DIR__.'/environment.php';
// Local credentials are optional and ignored by Git; environment values take precedence.
final class Database
{
    public static function connect(): PDO
    {
        $localFile=__DIR__.'/database.local.php';
        $local=is_file($localFile)?require $localFile:[];
        $get=static function(string $key,string $fallback) use($local):string {
            $value=getenv($key);
            return $value!==false?$value:(string)($local[$key]??$fallback);
        };
        $host=$get('DB_HOST','127.0.0.1');$port=$get('DB_PORT','3306');$name=$get('DB_NAME','restaurant_auth');
        return new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",$get('DB_USER','root'),$get('DB_PASS','yana'),[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
    }
}
