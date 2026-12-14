<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
function base_path(string $path=''): string { return BASE_PATH.($path!==''?'/'.ltrim($path,'/\\'):''); }
function app_path(string $path=''): string { return base_path('app'.($path!==''?'/'.ltrim($path,'/\\'):'')); }
function view_path(string $path=''): string { return base_path('resources/views'.($path!==''?'/'.ltrim($path,'/\\'):'')); }
function public_path(string $path=''): string { return base_path('public'.($path!==''?'/'.ltrim($path,'/\\'):'')); }
