<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$p=Database::connect();addColumn($p,'reservations','staff_notes TEXT NULL');
