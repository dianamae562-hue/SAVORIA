<?php
// Compatibility for the previous CLI command; the actual migration lives with its peers.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/database/migrations/001_guest.php';
