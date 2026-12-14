<?php
// Compatibility endpoint. Authorization and CSRF remain centralized.
if(!in_array($_GET['action']??'',['save-table','save-theme'],true)){http_response_code(404);exit;}
require app_path('Controllers/ApiController.php');
