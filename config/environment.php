<?php
declare(strict_types=1);

// Shared by web requests and CLI scripts. Server-provided values take priority.
function loadEnvironmentFile(string $path): void
{
    if (!is_file($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) throw new RuntimeException('Cannot read the environment file.');
    foreach ($lines as $index => $line) {
        if ($index === 0) $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        if (!preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $parts)) {
            throw new RuntimeException('Invalid .env format on line '.($index + 1).'.');
        }
        $value = trim($parts[2]);
        if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
            $quote = $value[0];
            $end = strpos($value, $quote, 1);
            if ($end === false || !preg_match('/^\s*(?:#.*)?$/', substr($value, $end + 1))) {
                throw new RuntimeException('Invalid .env quotes on line '.($index + 1).'.');
            }
            $value = substr($value, 1, $end - 1);
        } else {
            $value = rtrim(preg_replace('/\s+#.*$/', '', $value));
        }
        // Keep credentials literal: no execution or variable expansion.
        if (getenv($parts[1]) === false) putenv($parts[1].'='.$value);
    }
}

loadEnvironmentFile(dirname(__DIR__).'/.env');
