<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/database.php';

function has_schema_object(PDO $pdo, string $kind, string $table, string $name): bool
{
    $sql = match ($kind) {
        'column' => 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        'constraint' => 'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
        default => throw new RuntimeException('Loại đối tượng schema không hợp lệ.'),
    };
    $statement = $pdo->prepare($sql);
    $statement->execute([$table, $name]);
    return (int) $statement->fetchColumn() > 0;
}

$lockName = 'stock_payment_upgrade_' . sha1($dbName);
$lockStatement = $pdo->prepare('SELECT GET_LOCK(?, 10)');
$lockStatement->execute([$lockName]);
if ((int) $lockStatement->fetchColumn() !== 1) {
    fwrite(STDERR, "Một tiến trình nâng cấp khác đang chạy.\n");
    exit(1);
}

$failed = false;
try {
    $bookingSourceAdded = !has_schema_object($pdo, 'column', 'bookings', 'booking_source');
    if ($bookingSourceAdded) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN booking_source ENUM('staff', 'customer') NOT NULL DEFAULT 'staff' AFTER created_by");
        $pdo->exec("UPDATE bookings b JOIN users u ON u.id = b.created_by SET b.booking_source = 'customer' WHERE u.role = 'customer'");
    }

    $stockColumnAdded = !has_schema_object($pdo, 'column', 'services', 'track_stock');
    $columns = [
        ['services', 'track_stock', 'ALTER TABLE services ADD COLUMN track_stock TINYINT(1) NOT NULL DEFAULT 0 AFTER price'],
        ['services', 'stock_quantity', 'ALTER TABLE services ADD COLUMN stock_quantity INT UNSIGNED NOT NULL DEFAULT 0 AFTER track_stock'],
        ['services', 'stock_reserved', 'ALTER TABLE services ADD COLUMN stock_reserved INT UNSIGNED NOT NULL DEFAULT 0 AFTER stock_quantity'],
        ['service_orders', 'inventory_quantity', 'ALTER TABLE service_orders ADD COLUMN inventory_quantity INT UNSIGNED NOT NULL DEFAULT 0 AFTER quantity'],
    ];
    foreach ($columns as [$table, $name, $sql]) {
        if (!has_schema_object($pdo, 'column', $table, $name)) {
            $pdo->exec($sql);
        }
    }

    if ($stockColumnAdded) {
        $water = $pdo->prepare("UPDATE services s SET s.track_stock = 1 WHERE s.code = 'NUOC' AND s.unit = 'chai' AND s.stock_quantity = 0 AND s.stock_reserved = 0 AND NOT EXISTS (SELECT 1 FROM service_orders so WHERE so.service_id = s.id)");
        $water->execute();
    }

    $constraints = [
        ['services', 'chk_services_stock', 'ALTER TABLE services ADD CONSTRAINT chk_services_stock CHECK (stock_reserved <= stock_quantity)'],
        ['service_orders', 'chk_service_orders_inventory', 'ALTER TABLE service_orders ADD CONSTRAINT chk_service_orders_inventory CHECK (inventory_quantity <= quantity)'],
    ];
    foreach ($constraints as [$table, $name, $sql]) {
        if (!has_schema_object($pdo, 'constraint', $table, $name)) {
            $pdo->exec($sql);
        }
    }

    $schema = file_get_contents(__DIR__ . '/../database.sql');
    if ($schema === false) {
        throw new RuntimeException('Không đọc được database.sql.');
    }
    foreach (['inventory_movements', 'payment_proofs'] as $table) {
        if (!preg_match('/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\(.*?ENGINE=InnoDB[^;]*;/s', $schema, $match)) {
            throw new RuntimeException('Không tìm thấy schema cho bảng ' . $table . '.');
        }
        $pdo->exec($match[0]);
    }

    fwrite(STDOUT, "Đã nâng cấp kho và ảnh thanh toán; dữ liệu cũ được giữ nguyên.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, "Nâng cấp chưa hoàn tất: " . $exception->getMessage() . "\n");
    $failed = true;
} finally {
    $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lockName]);
}
exit($failed ? 1 : 0);
