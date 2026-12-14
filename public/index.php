<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/bootstrap/app.php';

// The public front controller is the only executable web entry point.
$requestPath=rawurldecode((string)(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)??'/'));
$scriptName=str_replace('\\','/',$_SERVER['SCRIPT_NAME']??'/index.php');
if(str_ends_with($scriptName,'/public/index.php'))$mount=substr($scriptName,0,-strlen('/public/index.php'));
else {$directory=str_replace('\\','/',dirname($scriptName));$mount=in_array($directory,['/','.'],true)?'':rtrim($directory,'/');}
if($mount!==''&&$requestPath===$mount)$requestPath='/';
if($mount!==''&&str_starts_with($requestPath,$mount.'/'))$requestPath=substr($requestPath,strlen($mount));
// Direct visits to the public/ folder (e.g. /restaurant-main/public/ or /public/index.php) map to the real routes.
if(str_ends_with($scriptName,'/public/index.php')){if($requestPath==='/public')$requestPath='/';elseif(str_starts_with($requestPath,'/public/'))$requestPath=substr($requestPath,strlen('/public'));}
if($requestPath===''||$requestPath==='/')$requestPath='/index.php';
$routes=require base_path('routes/web.php');
if(!isset($routes[$requestPath])){
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Page not found.';
    exit;
}
// Keep logical page identity for existing navigation and safe sign-in return targets.
$_SERVER['SAVORIA_ROUTE']=$requestPath;
$_SERVER['SAVORIA_REQUEST_URI']=$requestPath.(!empty($_SERVER['QUERY_STRING'])?'?'.$_SERVER['QUERY_STRING']:'');
$_SERVER['SCRIPT_NAME']=$mount.$requestPath;
$_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME'];
require app_path('Controllers/'.$routes[$requestPath]);
