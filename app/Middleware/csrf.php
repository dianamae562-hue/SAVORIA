<?php
declare(strict_types=1);

function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }

function checkCsrf(): void {
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf'] ?? '');
    if ($token === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) jsonOut(403, ['success'=>false,'message'=>'Session expired. Refresh the page and try again.']);
}
