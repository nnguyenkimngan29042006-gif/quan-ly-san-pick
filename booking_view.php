<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$statement = $pdo->prepare("
    SELECT b.*, c.code AS court_code, c.name AS court_name, c.court_type, cu.full_name AS customer_name, cu.phone, cu.email,
           u.full_name AS staff_name, COALESCE(p.paid_amount, 0) AS paid_amount
    FROM bookings b
    JOIN courts c ON c.id = b.court_id
    JOIN customers cu ON cu.id = b.customer_id
    JOIN users u ON u.id = b.created_by
    LEFT JOIN (SELECT booking_id, SUM(amount) AS paid_amount FROM payments GROUP BY booking_id) p ON p.booking_id = b.id
    WHERE b.id = ?
");
$statement->execute([$id ?: 0]);
$booking = $statement->fetch();
if (!$booking) {
    set_flash('danger', 'Không tìm thấy lượt đặt sân.');
    redirect('bookings.php');
}
$totals = booking_totals($pdo, (int) $id);
$priceSnapshot = booking_price_snapshot($booking);
$paid = $totals['paid'];
$total = $totals['total'];
$due = $totals['due'];
$serviceStatement = $pdo->prepare('SELECT * FROM service_orders WHERE booking_id = ? ORDER BY created_at DESC, id DESC');
$serviceStatement->execute([$id]);
$serviceOrders = $serviceStatement->fetchAll();
$paymentStatement = $pdo->prepare('SELECT p.*, u.full_name AS staff_name FROM payments p JOIN users u ON u.id = p.created_by WHERE p.booking_id = ? ORDER BY p.paid_at DESC, p.id DESC');
$paymentStatement->execute([$id]);
$payments = $paymentStatement->fetchAll();
$paymentProofs = payment_proof_history($pdo, (int) $id);
$pendingPaymentProof = payment_proof_pending($pdo, (int) $id);
$paymentRequestKey = manual_payment_request_key((int) $id);

$pageTitle = 'Chi tiết lượt đặt';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1>Chi tiết lượt đặt #<?= (int) $booking['id'] ?></h1><div class="text-muted"><?= e(booking_status_label($booking['status'])) ?></div></div><div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="bookings.php">Quay lại</a><?php if (in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)): ?><a class="btn btn-outline-primary" href="booking_form.php?id=<?= (int) $booking['id'] ?>">Sửa</a><?php endif; ?></div></div>
<?php require __DIR__ . '/includes/booking_hold_notice.php'; ?>
<div class="row g-4">
    <div class="col-12 col-xl-7">
        <section class="card"><div class="card-body p-4">
            <h2 class="h5 mb-3">Thông tin đặt sân</h2>
            <dl class="row mb-0">
                <dt class="col-sm-4">Khách hàng</dt><dd class="col-sm-8"><?= e($booking['customer_name']) ?> · <?= e($booking['phone']) ?><?php if ($booking['email']): ?> · <?= e($booking['email']) ?><?php endif; ?></dd>
                <dt class="col-sm-4">Sân</dt><dd class="col-sm-8"><?= e($booking['court_code']) ?> · <?= e($booking['court_name']) ?> (<?= e($booking['court_type']) ?>)</dd>
                <dt class="col-sm-4">Thời gian</dt><dd class="col-sm-8"><?= e(format_datetime($booking['start_at'])) ?> – <?= e(format_booking_end_time($booking['start_at'], $booking['end_at'])) ?></dd>
                <dt class="col-sm-4">Giá tại thời điểm đặt</dt><dd class="col-sm-8"><?= e(format_money($booking['hourly_rate'])) ?>/giờ</dd>
                <dt class="col-sm-4">Tiền sân trước ưu đãi</dt><dd class="col-sm-8"><?= e(format_money($priceSnapshot['subtotal_amount'])) ?></dd>
                <dt class="col-sm-4">Ưu đãi lúc đặt</dt><dd class="col-sm-8"><?= e($priceSnapshot['membership_label']) ?> · giảm <?= (int) $priceSnapshot['discount_percent'] ?>% (<span class="text-success"><?= (int) $priceSnapshot['discount_percent'] > 0 ? '−' : '' ?><?= e(format_money($priceSnapshot['discount_amount'])) ?></span>)</dd>
                <dt class="col-sm-4">Tiền sân sau ưu đãi</dt><dd class="col-sm-8 fw-semibold"><?= e(format_money($totals['court'])) ?></dd>
                <dt class="col-sm-4">Tiền dịch vụ</dt><dd class="col-sm-8"><?= e(format_money($totals['services'])) ?></dd>
                <dt class="col-sm-4">Tổng cộng</dt><dd class="col-sm-8 fw-semibold"><?= e(format_money($total)) ?></dd>
                <dt class="col-sm-4">Đã thanh toán</dt><dd class="col-sm-8"><?= e(format_money($paid)) ?></dd>
                <dt class="col-sm-4">Còn phải thu</dt><dd class="col-sm-8"><?= e(format_money($due)) ?></dd>
                <dt class="col-sm-4">Người tạo</dt><dd class="col-sm-8"><?= e($booking['staff_name']) ?> · <?= e(format_datetime($booking['created_at'])) ?></dd>
                <dt class="col-sm-4">Ghi chú</dt><dd class="col-sm-8"><?= nl2br(e($booking['notes'] ?: '—')) ?></dd>
            </dl>
            <?php if (in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)): ?>
                <form method="post" action="booking_cancel.php" class="mt-4" onsubmit="return confirm('Bạn có chắc muốn hủy lượt đặt này?')">
                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $booking['id'] ?>"><button class="btn btn-outline-danger" type="submit">Hủy lượt đặt</button>
                </form>
            <?php endif; ?>
        </div></section>
    </div>
    <div class="col-12 col-xl-5">
        <section class="card mb-4"><div class="card-body p-4">
            <h2 class="h5 mb-3">Ghi nhận thanh toán</h2>
            <?php if (booking_closed($booking['status'])): ?>
                <div class="text-muted">Không thể ghi nhận thanh toán cho lượt đặt đã hủy.</div>
            <?php elseif ($pendingPaymentProof): ?>
                <div class="alert alert-warning mb-0">Khách đã gửi ảnh chuyển khoản <?= e(format_money($pendingPaymentProof['amount'])) ?> đang chờ duyệt. Kiểm tra ảnh trước khi ghi nhận khoản thu khác. <a href="payment_proofs.php?booking_id=<?= (int) $id ?>" class="alert-link">Duyệt ảnh thanh toán</a></div>
            <?php elseif ($due <= 0.009): ?>
                <div class="alert alert-success mb-0">Lượt đặt đã được thanh toán đủ.</div>
            <?php else: ?>
                <form method="post" action="payment_create.php">
                    <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>"><input type="hidden" name="request_key" value="<?= e($paymentRequestKey) ?>">
                    <div class="mb-3"><label class="form-label" for="amount">Số tiền (₫)</label><input class="form-control" id="amount" name="amount" type="number" min="1" max="<?= e((string) $due) ?>" step="1" value="<?= e((string) $due) ?>" required></div>
                    <div class="mb-3"><label class="form-label" for="method">Phương thức</label><select class="form-select" id="method" name="method" required><option value="cash">Tiền mặt</option><option value="transfer">Chuyển khoản</option><option value="card">Thẻ</option><option value="other">Khác</option></select></div>
                    <div class="mb-3"><label class="form-label" for="reference">Mã giao dịch (nếu có)</label><input class="form-control" id="reference" name="reference" maxlength="120"></div>
                    <button class="btn btn-success" type="submit">Ghi nhận thanh toán</button>
                </form>
            <?php endif; ?>
        </div></section>
        <section class="card"><div class="card-body border-bottom"><h2 class="h5 mb-0">Lịch sử thanh toán</h2></div>
            <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Thời điểm</th><th>Phương thức</th><th>Số tiền</th></tr></thead><tbody>
            <?php foreach ($payments as $payment): $methodNames = ['cash' => 'Tiền mặt', 'transfer' => 'Chuyển khoản', 'card' => 'Thẻ', 'other' => 'Khác']; ?>
                <tr><td><?= e(format_datetime($payment['paid_at'])) ?><div class="small text-muted"><?= e($payment['staff_name']) ?></div></td><td><?= e($methodNames[$payment['method']] ?? 'Khác') ?></td><td><?= e(format_money($payment['amount'])) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$payments): ?><tr><td colspan="3" class="text-center text-muted py-3">Chưa có thanh toán.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
    </div>
</div>

<section class="card mt-4">
    <div class="card-body border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2"><h2 class="h5 mb-0">Ảnh thanh toán của khách</h2><a href="payment_proofs.php?booking_id=<?= (int) $id ?>&amp;status=all" class="btn btn-sm btn-outline-success">Xem và duyệt thanh toán</a></div>
    <div class="card-body">
    <?php if (!$paymentProofs): ?><p class="text-muted mb-0">Khách chưa gửi ảnh thanh toán.</p><?php else: ?>
        <div class="row g-3"><?php foreach ($paymentProofs as $proof): ?><div class="col-12 col-md-6 col-xl-4"><div class="border rounded-3 p-3 h-100"><div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><strong><?= e(format_money($proof['amount'])) ?></strong><span class="badge text-bg-<?= e(payment_proof_status_class($proof['status'])) ?>"><?= e(payment_proof_status_label($proof['status'])) ?></span></div><a href="payment_proof_image.php?id=<?= (int) $proof['id'] ?>" target="_blank" rel="noopener"><img src="payment_proof_image.php?id=<?= (int) $proof['id'] ?>" class="img-fluid w-100 rounded border" style="height:240px;object-fit:contain" loading="lazy" alt="Ảnh chuyển khoản lượt đặt <?= (int) $id ?>"></a><p class="small text-muted mt-3 mb-1">Gửi lúc <?= e(format_datetime($proof['created_at'])) ?><?php if ($proof['reviewed_at']): ?> · Xử lý lúc <?= e(format_datetime($proof['reviewed_at'])) ?><?php endif; ?></p><?php if ($proof['review_note']): ?><p class="small mb-1"><?= e($proof['review_note']) ?></p><?php endif; ?><?php if ($proof['status'] === 'pending'): ?><a href="payment_proofs.php?booking_id=<?= (int) $id ?>" class="btn btn-sm btn-success mt-2">Kiểm tra và duyệt</a><?php endif; ?></div></div><?php endforeach; ?></div>
    <?php endif; ?>
    </div>
</section>

<section class="card mt-4">
    <div class="card-body border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2"><h2 class="h5 mb-0">Dịch vụ của lượt đặt</h2><a class="btn btn-sm btn-outline-success" href="service_orders.php">Xử lý yêu cầu dịch vụ</a></div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Dịch vụ</th><th>Số lượng</th><th>Đơn giá lúc gọi</th><th>Thành tiền</th><th>Trạng thái</th></tr></thead><tbody>
    <?php foreach ($serviceOrders as $order): ?><tr>
        <td><strong><?= e($order['service_name']) ?></strong><?php if ($order['notes']): ?><div class="small text-muted"><?= nl2br(e($order['notes'])) ?></div><?php endif; ?></td>
        <td><?= (int) $order['quantity'] ?> <?= e($order['unit']) ?></td><td><?= e(format_money($order['unit_price'])) ?></td>
        <td><?= e(format_money($order['total_amount'])) ?></td><td><span class="badge text-bg-<?= e(service_status_class($order['status'])) ?>"><?= e(service_status_label($order['status'])) ?></span></td>
    </tr><?php endforeach; ?>
    <?php if (!$serviceOrders): ?><tr><td colspan="5" class="text-center text-muted py-4">Khách chưa gọi dịch vụ cho lượt đặt này.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
