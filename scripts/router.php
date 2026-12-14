<?php
// Development-only router. Both the new public root and the previous start command work.
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$public=realpath(dirname(__DIR__).'/public');
$path=rawurldecode((string)(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)??'/'));
// The root index.php redirects to /public/index.php and the pages use relative links,
// so requests such as /public/reserve.php or /public/assets/... must map to /reserve.php, /assets/...
if(realpath($_SERVER['DOCUMENT_ROOT']??'')!==$public){if($path==='/public')$path='/';elseif(str_starts_with($path,'/public/'))$path=substr($path,7);}
$file=str_contains($path,"\0")?false:realpath($public.$path);
$extensions=['css'=>'text/css; charset=utf-8','js'=>'application/javascript; charset=utf-8','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','gif'=>'image/gif','svg'=>'image/svg+xml','ico'=>'image/x-icon','woff'=>'font/woff','woff2'=>'font/woff2','ttf'=>'font/ttf','otf'=>'font/otf','txt'=>'text/plain; charset=utf-8'];
$extension=$file?strtolower(pathinfo($file,PATHINFO_EXTENSION)):'';
if($file&&is_file($file)&&str_starts_with($file,$public.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR)&&isset($extensions[$extension])){
 if(realpath($_SERVER['DOCUMENT_ROOT']??'')===$public&&($_SERVER['REQUEST_URI']??'')===$path)return false;
 // Compatibility with php -S ... scripts/router.php when the document root is the project.
 header('Content-Type: '.$extensions[$extension]);header('X-Content-Type-Options: nosniff');
 if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')readfile($file);
 return true;
}
$_SERVER['REQUEST_URI']=$path.(isset($_SERVER['QUERY_STRING'])&&$_SERVER['QUERY_STRING']!==''?'?'.$_SERVER['QUERY_STRING']:'');
$_SERVER['SCRIPT_NAME']='/index.php';$_SERVER['SCRIPT_FILENAME']=$public.'/index.php';
require $public.'/index.php';
return true;
