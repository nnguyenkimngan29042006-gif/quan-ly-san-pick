<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
date_default_timezone_set('Asia/Ho_Chi_Minh');
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/loyalty_actions.php';

$lockName = 'loyalty_upgrade_' . sha1($dbName);
$lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
$lock->execute([$lockName]);
if ((int) $lock->fetchColumn() !== 1) {
    fwrite(STDERR, "Một tiến trình nâng cấp điểm đang chạy. Hãy thử lại sau.\n");
    exit(1);
}
$failed = false;
try {
    $schema = file_get_contents(__DIR__ . '/../database.sql');
    if ($schema === false) {
        throw new RuntimeException('Không đọc được database.sql.');
    }
    foreach (['loyalty_accounts', 'loyalty_entries'] as $table) {
        if (!preg_match('/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\(.*?ENGINE=InnoDB[^;]*;/s', $schema, $match)) {
            throw new RuntimeException('Không tìm thấy schema cho bảng ' . $table . '.');
        }
        $pdo->exec($match[0]);
    }
    $bookingIds = $pdo->query('SELECT DISTINCT booking_id FROM payments ORDER BY booking_id')->fetchAll(PDO::FETCH_COLUMN);
    $added = 0;
    foreach ($bookingIds as $bookingId) {
        $pdo->beginTransaction();
        $added += loyalty_sync_booking($pdo, (int) $bookingId);
        $pdo->commit();
    }
    fwrite(STDOUT, 'Đã nâng cấp điểm thành viên và đối chiếu ' . count($bookingIds) . ' lượt đặt; cộng mới ' . $added . " điểm.\n");
    fwrite(STDOUT, "Khách thường: 0; Bạc: 500; Vàng: 2.000; Kim cương: 5.000 điểm. Chạy lại không cộng trùng.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Nâng cấp chưa hoàn tất: ' . $exception->getMessage() . "\n");
    $failed = true;
} finally {
    $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lockName]);
}
exit($failed ? 1 : 0);
