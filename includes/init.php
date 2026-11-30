<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

set_exception_handler(static function (Throwable $exception): void {
    error_log($exception->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $message = ($exception instanceof RuntimeException && !$exception instanceof PDOException)
        ? $exception->getMessage()
        : 'The application could not complete that request.';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Application error</title>';
    echo '<style>body{font-family:Georgia,serif;background:#f6f1ea;color:#1a1412;display:grid;place-items:center;min-height:100vh;margin:0}div{max-width:34rem;padding:2rem}</style>';
    echo '</head><body><div><h1>Something needs attention</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></div></body></html>';
    exit;
});
