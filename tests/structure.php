<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/bootstrap/app.php';

function verifyStructure(): int
{
    $checks=0;
    $assert=static function(bool $ok,string $message) use (&$checks): void {
        if(!$ok) throw new RuntimeException($message);
        $checks++;
    };
    // Windows file_exists() tolerates case mismatches; deployment on Linux does not.
    $exactPath=static function(string $relative): bool {
        $cursor=BASE_PATH;
        foreach(explode('/',trim(str_replace('\\','/',$relative),'/')) as $part){
            if($part==='')continue;
            if(!is_dir($cursor)||!in_array($part,scandir($cursor),true))return false;
            $cursor.='/'.$part;
        }
        return file_exists($cursor);
    };
    $routes=require base_path('routes/web.php');
    foreach($routes as $url=>$controller){
        $assert(str_starts_with($url,'/')&&str_ends_with($url,'.php'),'Invalid route: '.$url);
        $assert($exactPath('app/Controllers/'.$controller),'Controller path/case mismatch: '.$controller);
    }
    foreach(['bootstrap/app.php','bootstrap/paths.php','config/environment.php','config/database.php','database/schema/restaurant_auth.sql','database/migrations/001_guest.php','resources/views/layouts/site.php','public/index.php'] as $file)$assert($exactPath($file),'Missing path: '.$file);
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE_PATH,FilesystemIterator::SKIP_DOTS));
    foreach($iterator as $file){
        $relative=str_replace('\\','/',substr($file->getPathname(),strlen(BASE_PATH)+1));
        if(str_starts_with($relative,'.git/')||str_starts_with($relative,'tests/')||$file->getExtension()!=='php'||$relative==='config/database.local.php')continue;
        $source=file_get_contents($file->getPathname());
        preg_match_all("~\\b(base_path|view_path|app_path|public_path)\\('([^']*)'\\)~",$source,$matches,PREG_SET_ORDER);
        foreach($matches as $match){
            // A trailing slash is a dynamic template directory prefix.
            $prefix=match($match[1]){'view_path'=>'resources/views/','app_path'=>'app/','public_path'=>'public/',default=>''};
            $assert($exactPath($prefix.$match[2]),'Broken path in '.$relative.': '.$prefix.$match[2]);
        }
        preg_match_all('~(?:src|href)="(assets/[^"<>?]+)"~',$source,$assets);
        foreach($assets[1] as $asset){if(str_contains($asset,'$'))continue;$assert($exactPath('public/'.$asset),'Missing asset in '.$relative.': '.$asset);}
        if(str_starts_with($relative,'public/'))$assert($relative==='public/index.php','Unexpected executable under public/: '.$relative);
    }
    $images=require base_path('config/images.php');
    foreach($images as $image)$assert($exactPath('public/'.$image['fallback']),'Missing fallback image.');
    $assert(!is_file(public_path('.env'))&&!is_dir(public_path('config'))&&!is_dir(public_path('database')),'Private files inside public/.');
    return $checks;
}

if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__)echo 'Structure checks passed: '.verifyStructure().PHP_EOL;
