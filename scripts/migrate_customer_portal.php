<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
date_default_timezone_set('Asia/Ho_Chi_Minh');
require __DIR__ . '/../config/database.php';

$setAdmin = in_array('--set-admin', $argv, true);
$seedDemo = in_array('--seed-demo', $argv, true);
$adminPassword = (string) (getenv('BADMINTON_ADMIN_PASSWORD') ?: '');
if ($setAdmin && (strlen($adminPassword) < 8 || strlen($adminPassword) > 72)) {
    fwrite(STDERR, "Đặt biến BADMINTON_ADMIN_PASSWORD từ 8–72 byte trước khi dùng --set-admin.\n");
    exit(1);
}

function schema_has(PDO $pdo, string $kind, string $name): bool
{
    $sql = match ($kind) {
        'column' => "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = ?",
        'index' => "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = ?",
        'constraint' => "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND CONSTRAINT_NAME = ?",
        default => throw new RuntimeException('Loại kiểm tra schema không hợp lệ.'),
    };
    $statement = $pdo->prepare($sql);
    $statement->execute([$name]);
    return (int) $statement->fetchColumn() > 0;
}

$lockName = 'portal_upgrade_' . sha1($dbName);
$lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
$lock->execute([$lockName]);
if ((int) $lock->fetchColumn() !== 1) {
    fwrite(STDERR, "Một tiến trình nâng cấp khác đang chạy.\n");
    exit(1);
}
$failed = false;
try {
    if (!schema_has($pdo, 'column', 'customer_id')) {
        $pdo->exec('ALTER TABLE users ADD COLUMN customer_id BIGINT UNSIGNED NULL AFTER role');
    }
    $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'staff', 'customer') NOT NULL DEFAULT 'staff'");
    if (!schema_has($pdo, 'index', 'uq_users_customer')) {
        $pdo->exec('ALTER TABLE users ADD UNIQUE KEY uq_users_customer (customer_id)');
    }
    if (!schema_has($pdo, 'constraint', 'fk_users_customer')) {
        $pdo->exec('ALTER TABLE users ADD CONSTRAINT fk_users_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON UPDATE CASCADE ON DELETE RESTRICT');
    }
    if (!schema_has($pdo, 'constraint', 'chk_users_customer_profile')) {
        $pdo->exec("ALTER TABLE users ADD CONSTRAINT chk_users_customer_profile CHECK (role <> 'customer' OR customer_id IS NOT NULL)");
    }
    $schema = file_get_contents(__DIR__ . '/../database.sql');
    if ($schema === false) {
        throw new RuntimeException('Không đọc được database.sql.');
    }
    foreach (['services', 'service_orders'] as $table) {
        if (!preg_match('/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\(.*?ENGINE=InnoDB[^;]*;/s', $schema, $match)) {
            throw new RuntimeException('Không tìm thấy schema cho bảng ' . $table . '.');
        }
        $pdo->exec($match[0]);
    }
    $pdo->beginTransaction();
    if ($setAdmin) {
        $statement = $pdo->prepare('SELECT id FROM users WHERE username = ? FOR UPDATE');
        $statement->execute(['admin']);
        $id = $statement->fetchColumn();
        if ($id) {
            $statement = $pdo->prepare("UPDATE users SET role = 'admin', is_active = 1, password_hash = ? WHERE id = ?");
            $statement->execute([password_hash($adminPassword, PASSWORD_DEFAULT), $id]);
        } else {
            $statement = $pdo->prepare("INSERT INTO users (username, full_name, password_hash, role, is_active) VALUES ('admin', 'Quản trị viên', ?, 'admin', 1)");
            $statement->execute([password_hash($adminPassword, PASSWORD_DEFAULT)]);
        }
    }
    if ($seedDemo && (int) $pdo->query('SELECT COUNT(*) FROM courts')->fetchColumn() === 0) {
        $statement = $pdo->prepare('INSERT INTO courts (code, name, court_type, hourly_rate, is_active, notes) VALUES (?, ?, ?, ?, 1, ?)');
        foreach ([
            ['SAN01', 'Sân pickleball 01', 'Pickleball trong nhà', 100000, 'Mặt sân cứng, phù hợp luyện tập và giao lưu pickleball.'],
            ['SAN02', 'Sân pickleball 02', 'Pickleball trong nhà', 100000, 'Mặt sân cứng, phù hợp luyện tập và giao lưu pickleball.'],
            ['SAN03', 'Sân pickleball 03', 'Pickleball trong nhà cao cấp', 150000, 'Không gian thoáng, hệ thống chiếu sáng đầy đủ.'],
        ] as $row) {
            $statement->execute($row);
        }
    }
    if ($seedDemo && (int) $pdo->query('SELECT COUNT(*) FROM services')->fetchColumn() === 0) {
        $tracksStock = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'services' AND COLUMN_NAME = 'track_stock'")->fetchColumn() > 0;
        $statement = $pdo->prepare($tracksStock
            ? 'INSERT INTO services (code, name, unit, price, is_active, description, track_stock) VALUES (?, ?, ?, ?, 1, ?, ?)'
            : 'INSERT INTO services (code, name, unit, price, is_active, description) VALUES (?, ?, ?, ?, 1, ?)');
        foreach ([
            ['NUOC', 'Nước suối', 'chai', 10000, 'Nước suối đóng chai phục vụ tại sân.', 1],
            ['VOT', 'Thuê vợt pickleball', 'vợt/lượt', 30000, 'Mượn vợt pickleball tại quầy và trả sau buổi chơi.', 0],
            ['CAU', 'Bóng pickleball', 'quả', 25000, 'Gọi thêm bóng pickleball trong buổi chơi.', 1],
        ] as $row) {
            $statement->execute($tracksStock ? $row : array_slice($row, 0, 5));
        }
    }
    $pdo->commit();
    fwrite(STDOUT, "Đã nâng cấp tài khoản khách, dịch vụ và giữ nguyên dữ liệu hiện có.\n");
    if ($setAdmin) {
        fwrite(STDOUT, "Đã cập nhật tài khoản admin bằng mật khẩu được cung cấp.\n");
    }
    if ($seedDemo) {
        fwrite(STDOUT, "Đã thêm dữ liệu mẫu vào những danh mục còn trống.\n");
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Nâng cấp chưa hoàn tất: " . $exception->getMessage() . "\n");
    $failed = true;
} finally {
    $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lockName]);
}
exit($failed ? 1 : 0);
