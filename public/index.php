<?php
declare(strict_types=1);

require __DIR__ . '/../app/lib.php';
require APP . '/mail.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
ini_set('display_errors', '0');

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
try {
    if ($path === '/admin' || str_starts_with($path, '/admin/')) {
        require APP . '/admin.php';
        admin(trim(substr($path, 6), '/'));
    } else {
        require APP . '/site.php';
        site($path);
    }
} catch (Throwable $error) {
    error_log((string) $error);
    http_response_code(500);
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>Fehler</title><p style="font:18px sans-serif;margin:10vh auto;max-width:34em">Da ist etwas schiefgelaufen. Bitte versuchen Sie es noch einmal oder schreiben Sie an <a href="mailto:info@nv-rostock.de">info@nv-rostock.de</a>.</p>';
}
