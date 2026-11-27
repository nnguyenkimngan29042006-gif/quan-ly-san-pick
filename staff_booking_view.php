<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_staff();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$statement = $pdo->prepare("SELECT b.id, b.start_at, b.end_at, b.status, b.notes, c.code AS court_code, c.name AS court_name, c.court_type, cu.full_name AS customer_name, cu.phone FROM bookings b JOIN courts c ON c.id = b.court_id JOIN customers cu ON cu.id = b.customer_id WHERE b.id = ?");
$statement->execute([$id ?: 0]);
$booking = $statement->fetch();
if (!$booking) {
    set_flash('warning', 'Không tìm thấy lượt đặt sân.');
    redirect('explore.php');
}
$pageTitle = 'Thông tin lượt đặt';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
    <div><h1>Thông tin lượt đặt #<?= (int) $booking['id'] ?></h1><div class="text-muted">Thông tin phục vụ nhân viên kiểm tra lịch sân</div></div>
    <a class="btn btn-outline-success" href="explore.php?date=<?= e(date('Y-m-d', strtotime($booking['start_at']))) ?>">← Quay lại lịch sân</a>
</div>
<div class="row g-3">
    <div class="col-12 col-xl-8">
        <section class="card"><div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 class="h5 mb-0">Chi tiết đặt sân</h2><span class="badge text-bg-light border"><?= e(booking_status_label((string) $booking['status'])) ?></span></div>
            <dl class="row mb-0">
                <dt class="col-sm-4">Khách hàng</dt><dd class="col-sm-8"><?= e($booking['customer_name']) ?></dd>
                <dt class="col-sm-4">Số điện thoại</dt><dd class="col-sm-8"><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $booking['phone'])) ?>"><?= e($booking['phone']) ?></a></dd>
                <dt class="col-sm-4">Sân</dt><dd class="col-sm-8"><?= e($booking['court_code']) ?> · <?= e($booking['court_name']) ?> (<?= e($booking['court_type']) ?>)</dd>
                <dt class="col-sm-4">Bắt đầu</dt><dd class="col-sm-8"><?= e(format_datetime($booking['start_at'])) ?></dd>
                <dt class="col-sm-4">Kết thúc</dt><dd class="col-sm-8"><?= e(format_booking_end_time($booking['start_at'], $booking['end_at'])) ?></dd>
                <dt class="col-sm-4">Ghi chú</dt><dd class="col-sm-8"><?= nl2br(e($booking['notes'] ?: 'Không có ghi chú')) ?></dd>
            </dl>
            <div class="alert alert-info mt-3 mb-0">Tài khoản nhân viên được xem thông tin lịch đặt tại đây. Các thao tác xác nhận thanh toán, sửa hoặc hủy lượt đặt do quản trị viên thực hiện.</div>
        </div></section>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
