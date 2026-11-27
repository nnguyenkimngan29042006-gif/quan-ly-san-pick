<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/database.php';
$lockName = 'payment_hold_upgrade_' . sha1($dbName);
$lock = $pdo->prepare('SELECT GET_LOCK(?, 10)'); $lock->execute([$lockName]);
if ((int) $lock->fetchColumn() !== 1) { fwrite(STDERR, "Một tiến trình nâng cấp đang chạy.\n"); exit(1); }
try {
    $statement = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'bookings'");
    $statement->execute([$dbName]); $columns = $statement->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec("ALTER TABLE bookings MODIFY status ENUM('awaiting_payment', 'pending', 'confirmed', 'completed', 'cancelled', 'expired') NOT NULL DEFAULT 'pending'");
    if (!in_array('payment_deadline_at', $columns, true)) $pdo->exec('ALTER TABLE bookings ADD payment_deadline_at DATETIME NULL AFTER status');
    if (!in_array('expired_at', $columns, true)) $pdo->exec('ALTER TABLE bookings ADD expired_at DATETIME NULL AFTER payment_deadline_at');
    $statement = $pdo->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'bookings' AND INDEX_NAME = 'idx_bookings_payment_deadline'");
    $statement->execute([$dbName]);
    if (!(int) $statement->fetchColumn()) $pdo->exec('ALTER TABLE bookings ADD INDEX idx_bookings_payment_deadline (status, payment_deadline_at)');
    // Old pending customer bookings without evidence receive one initial 10-minute window.
    // Re-running leaves existing awaiting-payment deadlines untouched.
    $pdo->exec("UPDATE bookings b SET b.status = 'awaiting_payment', b.payment_deadline_at = CASE
        WHEN NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id = b.id)
         AND NOT EXISTS (SELECT 1 FROM service_orders o WHERE o.booking_id = b.id AND o.status = 'delivered')
        THEN DATE_ADD(NOW(), INTERVAL 10 MINUTE) ELSE NULL END
        WHERE b.booking_source = 'customer' AND b.status = 'pending'
        AND NOT EXISTS (SELECT 1 FROM payment_proofs pp WHERE pp.booking_id = b.id AND pp.status = 'pending')");
    echo "Đã nâng cấp trạng thái và thời hạn giữ sân 10 phút.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Nâng cấp thất bại: ' . $exception->getMessage() . "\n"); exit(1);
} finally {
    $statement = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $statement->execute([$lockName]);
}
