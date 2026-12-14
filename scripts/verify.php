<?php
// Retain the existing verification command.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/tests/integration.php';
