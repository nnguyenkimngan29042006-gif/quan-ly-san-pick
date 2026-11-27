<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Script này chỉ được chạy từ dòng lệnh.\n");
}

require_once dirname(__DIR__) . '/config/database.php';

function read_input(string $label): string
{
    fwrite(STDOUT, $label);
    return trim((string) fgets(STDIN));
}

$username = read_input('Tên đăng nhập quản trị viên: ');
$fullName = read_input('Họ tên: ');
$password = read_input('Mật khẩu (ít nhất 10 ký tự): ');

if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $username) || $fullName === '' || strlen($password) < 10) {
    fwrite(STDERR, "Thông tin không hợp lệ. Tên đăng nhập cần từ 3–60 ký tự và mật khẩu ít nhất 10 ký tự.\n");
    exit(1);
}

try {
    $statement = $pdo->prepare("INSERT INTO users (username, full_name, password_hash, role, is_active) VALUES (?, ?, ?, 'admin', 1)");
    $statement->execute([$username, $fullName, password_hash($password, PASSWORD_DEFAULT)]);
    fwrite(STDOUT, "Đã tạo tài khoản quản trị viên. Hãy đăng nhập bằng tài khoản vừa tạo.\n");
} catch (PDOException $exception) {
    if ((string) $exception->getCode() === '23000') {
        fwrite(STDERR, "Tên đăng nhập đã tồn tại.\n");
        exit(1);
    }
    error_log('Admin creation failed: ' . $exception->getMessage());
    fwrite(STDERR, "Không thể tạo tài khoản. Hãy kiểm tra database và thử lại.\n");
    exit(1);
}
