<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
if (session_status() !== PHP_SESSION_ACTIVE) {
    $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('picklehub_rieng');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!session_start()) {
        http_response_code(500);
        exit('Không thể khởi tạo phiên đăng nhập. Hãy kiểm tra quyền ghi thư mục lưu phiên của PHP.');
    }
}

define('APP_NAME', 'PickleHub');
define('OPENING_TIME', '06:00');
define('CLOSING_TIME', '24:00');
