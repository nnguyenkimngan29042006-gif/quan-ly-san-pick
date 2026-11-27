<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../config/database.php';

$lockName = 'membership_discount_upgrade_' . sha1($dbName);
$lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
$lock->execute([$lockName]);
if ((int) $lock->fetchColumn() !== 1) {
    fwrite(STDERR, "Một tiến trình nâng cấp ưu đãi đang chạy. Hãy thử lại sau.\n");
    exit(1);
}
$failed = false;
try {
    $table = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    foreach (['bookings', 'loyalty_accounts'] as $name) {
        $table->execute([$name]);
        if ((int) $table->fetchColumn() !== 1) {
            throw new RuntimeException('Cần nâng cấp tài khoản khách, kho và điểm trước: scripts/migrate_loyalty.php.');
        }
    }
    $column = $pdo->prepare('SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $definitions = [
        'membership_tier' => "ENUM('regular', 'silver', 'gold', 'diamond') NOT NULL DEFAULT 'regular' AFTER hourly_rate",
        'discount_percent' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER membership_tier',
        'subtotal_amount' => 'DECIMAL(12,2) NULL DEFAULT NULL AFTER discount_percent',
        'discount_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER subtotal_amount',
    ];
    $added = 0;
    foreach ($definitions as $name => $definition) {
        $column->execute(['bookings', $name]);
        if ($column->fetchColumn() === false) {
            $pdo->exec('ALTER TABLE bookings ADD COLUMN ' . $name . ' ' . $definition);
            $added++;
        }
    }
    // NULL marks historical rows not yet initialized; total_amount is never rewritten.
    $backfilled = $pdo->exec('UPDATE bookings SET subtotal_amount = total_amount + discount_amount WHERE subtotal_amount IS NULL');
    $column->execute(['bookings', 'subtotal_amount']);
    if ($column->fetchColumn() === 'YES') {
        $pdo->exec('ALTER TABLE bookings MODIFY COLUMN subtotal_amount DECIMAL(12,2) NOT NULL');
    }
    $constraint = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?');
    $constraint->execute(['bookings', 'chk_bookings_price_snapshot']);
    if ((int) $constraint->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE bookings ADD CONSTRAINT chk_bookings_price_snapshot CHECK (
            discount_percent <= 100 AND subtotal_amount >= 0 AND discount_amount >= 0
            AND discount_amount <= subtotal_amount AND total_amount = subtotal_amount - discount_amount
        )');
    }
    fwrite(STDOUT, 'Đã nâng cấp ưu đãi thành viên: thêm ' . $added . ' cột, giữ nguyên tiền của ' . $backfilled . " lượt đặt cũ.\n");
    fwrite(STDOUT, "Lượt đặt mới: Khách thường 0%, Bạc 5%, Vàng 10%, Kim cương 18%. Chạy lại không đổi giá đã lưu.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Nâng cấp chưa hoàn tất: ' . $exception->getMessage() . "\n");
    $failed = true;
} finally {
    $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lockName]);
}
exit($failed ? 1 : 0);
