<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Revoke legacy persistent credentials; retain the table for compatible cleanup.
Database::connect()->exec('DELETE FROM remember_tokens');
