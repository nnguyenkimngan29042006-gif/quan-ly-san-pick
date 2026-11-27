<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_customer();
$customerId = (int) (current_user()['customer_id'] ?? 0);
if ($customerId < 1) {
    http_response_code(403);
    exit('Tài khoản chưa được liên kết với hồ sơ khách hàng.');
}

$allowedStatuses = ['awaiting_payment', 'pending', 'confirmed', 'completed', 'cancelled', 'expired'];
$statusInput = $_GET['status'] ?? '';
$status = is_string($statusInput) && in_array($statusInput, $allowedStatuses, true) ? $statusInput : '';

$sql = "
    SELECT b.id, b.start_at, b.end_at, b.status, b.total_amount AS court_amount,
           c.code AS court_code, c.name AS court_name,
           COALESCE(s.services_amount, 0) AS services_amount,
           COALESCE(p.paid_amount, 0) AS paid_amount
    FROM bookings b
    JOIN courts c ON c.id = b.court_id
    LEFT JOIN (
        SELECT booking_id, SUM(total_amount) AS services_amount
        FROM service_orders
        WHERE status <> 'cancelled'
        GROUP BY booking_id
    ) s ON s.booking_id = b.id
    LEFT JOIN (
        SELECT booking_id, SUM(amount) AS paid_amount
        FROM payments
        GROUP BY booking_id
    ) p ON p.booking_id = b.id
    WHERE b.customer_id = ?
";
$params = [$customerId];
if ($status !== '') {
    $sql .= ' AND b.status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY b.start_at DESC, b.id DESC';
$statement = $pdo->prepare($sql);
$statement->execute($params);
$bookings = $statement->fetchAll();

$pageTitle = 'Lượt đặt của tôi';
require __DIR__ . '/includes/header.php';
?>
<div class="portal-page">
    <div class="portal-list-heading portal-page-heading">
        <div><span class="portal-kicker">TÀI KHOẢN KHÁCH</span><h1>Lượt đặt của tôi</h1><p>Theo dõi thời hạn thanh toán, kết quả xác nhận sân và dịch vụ đã gọi.</p></div>
        <a class="btn btn-success" href="explore.php">Đặt sân mới <span aria-hidden="true">↗</span></a>
    </div>

    <section class="portal-filter-panel portal-booking-filter">
        <div><span class="portal-kicker">BỘ LỌC</span><h2>Trạng thái lượt đặt</h2></div>
        <form method="get" action="my_bookings.php" class="portal-filter-form">
            <div><label class="form-label" for="status">Hiển thị</label><select class="form-select" id="status" name="status">
                <option value="">Tất cả lượt đặt</option>
                <?php foreach ($allowedStatuses as $value): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e(booking_status_label($value)) ?></option>
                <?php endforeach; ?>
            </select></div>
            <button class="btn btn-outline-success" type="submit">Lọc</button>
            <?php if ($status !== ''): ?><a class="btn btn-link text-success" href="my_bookings.php">Xóa lọc</a><?php endif; ?>
        </form>
    </section>

    <?php if (!$bookings): ?>
        <section class="portal-empty">
            <div class="portal-empty-icon" aria-hidden="true">📅</div>
            <h2>Chưa có lượt đặt phù hợp</h2>
            <p>Chọn sân và khung giờ bạn muốn chơi để tạo lượt đặt đầu tiên.</p>
            <a class="btn btn-success" href="explore.php">Khám phá sân</a>
        </section>
    <?php else: ?>
        <div class="portal-bookings-list">
            <?php foreach ($bookings as $booking):
                $courtAmount = (float) $booking['court_amount'];
                $servicesAmount = (float) $booking['services_amount'];
                $total = $courtAmount + $servicesAmount;
                $paid = (float) $booking['paid_amount'];
                $due = max(0, $total - $paid);
                $cancelled = booking_closed($booking['status']);
            ?>
                <article class="portal-booking-card">
                    <div class="portal-booking-main">
                        <div class="portal-booking-topline"><span class="portal-booking-id">Lượt #<?= (int) $booking['id'] ?></span><span class="badge text-bg-<?= e(booking_status_class($booking['status'])) ?>"><?= e(booking_status_label($booking['status'])) ?></span></div>
                        <h2><?= e($booking['court_name']) ?> <small><?= e($booking['court_code']) ?></small></h2>
                        <div class="portal-booking-time"><span aria-hidden="true">◷</span> <?= e(format_datetime($booking['start_at'])) ?> – <?= e(format_booking_end_time($booking['start_at'], $booking['end_at'])) ?></div>
                    </div>
                    <div class="portal-booking-money">
                        <div><span>Tiền sân</span><strong><?= e(format_money($courtAmount)) ?></strong></div>
                        <div><span>Dịch vụ</span><strong><?= e(format_money($servicesAmount)) ?></strong></div>
                        <div class="portal-booking-total"><span><?= $cancelled ? booking_status_label($booking['status']) : 'Còn thanh toán' ?></span><strong><?= $cancelled ? '—' : e(format_money($due)) ?></strong></div>
                    </div>
                    <div class="portal-booking-actions"><a class="btn btn-outline-success" href="my_booking.php?id=<?= (int) $booking['id'] ?>">Xem chi tiết <span aria-hidden="true">↗</span></a></div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
