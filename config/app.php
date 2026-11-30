<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
define('APP_NAME', 'The Saffron Table');
define('SESSION_IDLE_SECONDS', 7200);
define('UPLOAD_MAX_BYTES', 2 * 1024 * 1024);

date_default_timezone_set('Asia/Kolkata');

$cookiePath = '/';
$docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
$rootReal = realpath(ROOT_PATH) ?: ROOT_PATH;
if ($docRoot !== '') {
    $docNorm = str_replace('\\', '/', $docRoot);
    $rootNorm = str_replace('\\', '/', $rootReal);
    if (str_starts_with(strtolower($rootNorm), strtolower($docNorm))) {
        $cookiePath = rtrim(substr($rootNorm, strlen($docNorm)), '/') . '/';
        if ($cookiePath === '') {
            $cookiePath = '/';
        }
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookiePath,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('rms_session');
    session_start();
}
