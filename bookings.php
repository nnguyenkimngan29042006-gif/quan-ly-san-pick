<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

$date = trim((string) ($_GET['date'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
if ($date !== '' && !valid_date($date)) {
    $date = '';
}
$allowedStatuses = ['awaiting_payment', 'pending', 'confirmed', 'completed', 'cancelled', 'expired'];
if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
    $status = '';
}
$where = [];
$parameters = [];
if ($date !== '') {
    $where[] = 'b.start_at >= ? AND b.start_at < DATE_ADD(?, INTERVAL 1 DAY)';
    array_push($parameters, $date, $date);
}
if ($status !== '') {
    $where[] = 'b.status = ?';
    $parameters[] = $status;
}
$sql = "
    SELECT b.*, c.code AS court_code, c.name AS court_name, cu.full_name AS customer_name, cu.phone,
           COALESCE(p.paid_amount, 0) AS paid_amount,
           (SELECT COUNT(*) FROM payment_proofs pp WHERE pp.booking_id = b.id AND pp.status = 'pending') AS pending_proof_count,
           COALESCE((SELECT SUM(so.total_amount) FROM service_orders so WHERE so.booking_id = b.id AND so.status <> 'cancelled'), 0) AS service_amount
    FROM bookings b
    JOIN courts c ON c.id = b.court_id
    JOIN customers cu ON cu.id = b.customer_id
    LEFT JOIN (SELECT booking_id, SUM(amount) AS paid_amount FROM payments GROUP BY booking_id) p ON p.booking_id = b.id
";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY b.start_at DESC';
$statement = $pdo->prepare($sql);
$statement->execute($parameters);
$bookings = $statement->fetchAll();

$pageTitle = 'Đặt sân';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1>Đặt sân</h1><div class="text-muted">Quản lý các lượt đặt và trạng thái thanh toán</div></div><a class="btn btn-success" href="booking_form.php">＋ Tạo lượt đặt</a></div>
<section class="card">
    <div class="card-body border-bottom"><form class="row g-2 align-items-end" method="get">
        <div class="col-12 col-sm-4 col-md-3"><label class="form-label" for="date">Ngày bắt đầu</label><input class="form-control" id="date" name="date" type="date" value="<?= e($date) ?>"></div>
        <div class="col-12 col-sm-4 col-md-3"><label class="form-label" for="status">Trạng thái</label><select class="form-select" id="status" name="status"><option value="">Tất cả</option><?php foreach ($allowedStatuses as $value): ?><option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e(booking_status_label($value)) ?></option><?php endforeach; ?></select></div>
        <div class="col-auto"><button class="btn btn-outline-success">Lọc</button> <a class="btn btn-outline-secondary" href="bookings.php">Xóa lọc</a></div>
    </form></div>
    <div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Thời gian</th><th>Sân</th><th>Khách hàng</th><th>Trạng thái</th><th>Tổng tiền</th><th>Thanh toán</th><th></th></tr></thead>
        <tbody><?php foreach ($bookings as $booking): $paid = (float) $booking['paid_amount']; $total = (float) $booking['total_amount'] + (float) $booking['service_amount']; ?>
            <tr>
                <td><?= e(format_datetime($booking['start_at'])) ?><div class="small text-muted">đến <?= e(format_booking_end_time($booking['start_at'], $booking['end_at'])) ?></div></td>
                <td><?= e($booking['court_code']) ?> · <?= e($booking['court_name']) ?></td>
                <td><?= e($booking['customer_name']) ?><div class="small text-muted"><?= e($booking['phone']) ?></div></td>
                <td><span class="badge text-bg-<?= e(booking_status_class($booking['status'])) ?>"><?= e(booking_status_label($booking['status'])) ?></span><?php if ((int) $booking['pending_proof_count'] > 0): ?><div class="small mt-1"><a href="payment_proofs.php?booking_id=<?= (int) $booking['id'] ?>">Có ảnh chuyển khoản chờ duyệt</a></div><?php endif; ?></td>
                <td><?= e(format_money($total)) ?></td>
                <td><span class="badge text-bg-<?= e(payment_status_class($paid, $total)) ?>"><?= e(payment_status_label($paid, $total)) ?></span></td>
                <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="booking_view.php?id=<?= (int) $booking['id'] ?>">Chi tiết</a><?php if (in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)): ?> <a class="btn btn-sm btn-outline-primary" href="booking_form.php?id=<?= (int) $booking['id'] ?>">Sửa</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$bookings): ?><tr><td colspan="7" class="text-center text-muted py-4">Không có lượt đặt phù hợp.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
