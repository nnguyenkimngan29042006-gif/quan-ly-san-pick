<?php
declare(strict_types=1);

// Công cụ khôi phục quyền quản trị, chỉ chạy từ XAMPP Shell/Command Prompt.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Script này chỉ được chạy từ dòng lệnh.\n");
}
require_once dirname(__DIR__) . '/config/database.php';

function ask(string $label): string
{
    fwrite(STDOUT, $label);
    return trim((string) fgets(STDIN));
}

$username = ask('Nhập username hiện có cần nâng thành Admin: ');
if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/D', $username)) {
    fwrite(STDERR, "Username không hợp lệ.\n");
    exit(1);
}

try {
    $pdo->beginTransaction();
    $lock = $pdo->query('SELECT id, username, full_name, role, is_active FROM users ORDER BY id FOR UPDATE');
    $users = $lock->fetchAll();
    $target = null;
    foreach ($users as $user) {
        if (hash_equals((string) $user['username'], $username)) {
            $target = $user;
            break;
        }
    }
    if (!$target) {
        throw new RuntimeException('Không tìm thấy username này trong database.');
    }
    if ((int) $target['is_active'] !== 1) {
        throw new RuntimeException('Tài khoản đang bị khóa. Hãy mở khóa trước khi nâng quyền.');
    }
    fwrite(STDOUT, "Tài khoản: {$target['full_name']} ({$target['username']}) - vai trò hiện tại: {$target['role']}\n");
    $confirm = ask('Gõ YES để xác nhận cấp quyền Admin: ');
    if ($confirm !== 'YES') {
        throw new RuntimeException('Đã hủy, không thay đổi dữ liệu.');
    }
    $statement = $pdo->prepare("UPDATE users SET role = 'admin', customer_id = NULL WHERE id = ?");
    $statement->execute([(int) $target['id']]);
    $pdo->commit();
    fwrite(STDOUT, "Đã cấp quyền Admin cho {$username}. Hãy đăng xuất rồi đăng nhập lại.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
