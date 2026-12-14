<?php
declare(strict_types=1);

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function jsonOut(int $code, array $data): never { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data); exit; }

/** Sends the JSON answer immediately, then runs slow follow-up work (such as delivering queued emails) without making the person wait. */
function jsonOutThen(int $code,array $data,callable $after): never {
    ignore_user_abort(true);http_response_code($code);header('Content-Type: application/json; charset=utf-8');
    $body=json_encode($data);header('Content-Length: '.strlen($body));header('Connection: close');
    while(ob_get_level()>0)ob_end_flush();echo $body;flush();if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    try{$after();}catch(Throwable){/* Failed emails stay queued and are retried by maintenance. */}
    exit;
}
