<?php
require_once view_path('layouts/site.php');
$policyTitle=($_SERVER['SAVORIA_ROUTE']??'')==='/privacy.php'?'Privacy':'Terms';
require view_path('public/policy.php');
