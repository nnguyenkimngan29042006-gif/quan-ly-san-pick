<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
require_staff();
$checks = [];
$checks['Database đang kết nối'] = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
$checks['Tài khoản đang đăng nhập'] = (string)(current_user()['username'] ?? '');
$checks['Quyền thực tế trong database'] = (string)(current_user()['role'] ?? '');
$checks['Phiên PHP'] = PHP_VERSION;
foreach (['users','courts','bookings','customers','refund_requests','app_settings','monthly_groups','monthly_group_bookings'] as $table) {
    try {
        $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $q->execute([$table]);
        $checks['Bảng ' . $table] = (int)$q->fetchColumn() > 0 ? 'Đã có' : 'Chưa có';
    } catch (Throwable $e) {
        $checks['Bảng ' . $table] = 'Không kiểm tra được';
    }
}
$courtColumns = [];
try {
    $courtColumns = $pdo->query('SHOW COLUMNS FROM courts')->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}
$checks['Cột bảng courts'] = $courtColumns ? implode(', ', $courtColumns) : 'Không đọc được';
$pageTitle = 'Kiểm tra hệ thống';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="portal-page"><div class="portal-list-heading portal-page-heading"><div><span class="portal-kicker">CHẨN ĐOÁN</span><h1>Kiểm tra cấu hình PickleHub</h1><p>Trang này không thay đổi dữ liệu. Gửi ảnh kết quả cho bộ phận hỗ trợ khi gặp lỗi.</p></div></div><div class="portal-panel p-3"><div class="table-responsive"><table class="table align-middle"><tbody><?php foreach ($checks as $label => $value): ?><tr><th style="width:35%"><?=e($label)?></th><td><?=e((string)$value)?></td></tr><?php endforeach; ?></tbody></table></div><a class="btn btn-outline-secondary" href="../courts.php">Quay lại Quản lý sân</a></div></div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
