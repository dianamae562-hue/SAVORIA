<?php
declare(strict_types=1);

// Convenience entry point for installs opened from the project folder
// (e.g. http://localhost/restaurant-main/). Redirects to the real front controller.
$directory=str_replace('\\','/',dirname((string)($_SERVER['SCRIPT_NAME']??'/index.php')));
$base=in_array($directory,['/','.'],true)?'':rtrim($directory,'/');
$query=(string)($_SERVER['QUERY_STRING']??'');
header('Location: '.$base.'/public/index.php'.($query!==''?'?'.$query:''),true,302);
exit;
