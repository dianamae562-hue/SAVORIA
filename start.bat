@echo off
cd /d "%~dp0"
echo Starting Savoria at http://127.0.0.1:8000
start "" http://127.0.0.1:8000
php -S 127.0.0.1:8000 -t public scripts/router.php
