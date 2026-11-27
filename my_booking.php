<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_customer();

$user = current_user();
$customerId = (int) ($user['customer_id'] ?? 0);
$idInput = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['booking_id'] ?? null) : ($_GET['id'] ?? null);
$bookingId = filter_var($idInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
if ($customerId < 1 || $bookingId < 1) {
    http_response_code(404);
    exit('Không tìm thấy lượt đặt sân.');
}

$bookingStatement = $pdo->prepare("
    SELECT b.*,
           c.code AS court_code, c.name AS court_name, c.court_type
    FROM bookings b
    JOIN courts c ON c.id = b.court_id
    WHERE b.id = ? AND b.customer_id = ?
    LIMIT 1
");
$bookingStatement->execute([$bookingId, $customerId]);
$booking = $bookingStatement->fetch();
if (!$booking) {
    http_response_code(404);
    exit('Không tìm thấy lượt đặt sân.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    try {
        if ($action === 'cancel_booking') {
            cancel_booking($pdo, $bookingId, $customerId);
            set_flash('success', 'Đã hủy lượt đặt sân.');
        } elseif ($action === 'order_service') {
            order_service($pdo, $bookingId, $user, [
                'service_id' => $_POST['service_id'] ?? null,
                'quantity' => $_POST['quantity'] ?? null,
                'notes' => $_POST['notes'] ?? null,
                'request_key' => $_POST['request_key'] ?? null,
            ]);
            set_flash('success', 'Đã gửi yêu cầu dịch vụ. Nhân viên sẽ xử lý.');
        } elseif ($action === 'cancel_service') {
            $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$orderId) {
                throw new RuntimeException('Yêu cầu dịch vụ không hợp lệ.');
            }
            $ownedOrderStatement = $pdo->prepare('SELECT id FROM service_orders WHERE id = ? AND booking_id = ?');
            $ownedOrderStatement->execute([$orderId, $bookingId]);
            if (!$ownedOrderStatement->fetchColumn()) {
                throw new RuntimeException('Không tìm thấy yêu cầu dịch vụ của bạn.');
            }
            cancel_service_order($pdo, (int) $orderId, $user);
            set_flash('success', 'Đã hủy yêu cầu dịch vụ.');
        } else {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }
    } catch (PDOException $exception) {
        error_log('Customer booking action failed: ' . $exception->getMessage());
        set_flash('danger', 'Chưa thể thực hiện thao tác. Hãy tải lại trang và thử lại.');
    } catch (RuntimeException $exception) {
        set_flash('danger', $exception->getMessage());
    }
    redirect('my_booking.php?id=' . $bookingId);
}

$totals = booking_totals($pdo, $bookingId);
$priceSnapshot = booking_price_snapshot($booking);
$paymentProofs = payment_proof_history($pdo, $bookingId);
$pendingPaymentProof = payment_proof_pending($pdo, $bookingId);
$serviceStatement = $pdo->prepare("
    SELECT id, service_name, unit, quantity, unit_price, total_amount, status, notes, created_at
    FROM service_orders
    WHERE booking_id = ?
    ORDER BY created_at DESC, id DESC
");
$serviceStatement->execute([$bookingId]);
$serviceOrders = $serviceStatement->fetchAll();
$catalogue = $pdo->query('SELECT id, code, name, unit, price, description, track_stock, stock_quantity, stock_reserved FROM services WHERE is_active = 1 ORDER BY name')->fetchAll();
$paymentStatement = $pdo->prepare('SELECT amount, method, paid_at FROM payments WHERE booking_id = ? ORDER BY paid_at DESC, id DESC');
$paymentStatement->execute([$bookingId]);
$payments = $paymentStatement->fetchAll();

$now = new DateTimeImmutable('now');
$canOrder = in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)
    && new DateTimeImmutable($booking['end_at']) > $now;
$hasDeliveredService = false;
foreach ($serviceOrders as $serviceOrder) {
    if ($serviceOrder['status'] === 'delivered') {
        $hasDeliveredService = true;
        break;
    }
}
$canCancelBooking = in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)
    && new DateTimeImmutable($booking['start_at']) > $now
    && (float) $totals['paid'] < 0.01
    && !$hasDeliveredService
    && $pendingPaymentProof === null;
$canRequestRefund = in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)
    && new DateTimeImmutable($booking['start_at']) > $now
    && (float) $totals['paid'] > 0.009
    && $pendingPaymentProof === null;
$requestKey = bin2hex(random_bytes(16));
$methodNames = ['cash' => 'Tiền mặt', 'transfer' => 'Chuyển khoản', 'card' => 'Thẻ', 'other' => 'Khác'];

$pageTitle = 'Lượt đặt #' . $bookingId;
require __DIR__ . '/includes/header.php';
?>
<div class="portal-page">
    <nav class="portal-breadcrumb" aria-label="Đường dẫn"><a href="my_bookings.php">Lượt đặt của tôi</a><span aria-hidden="true">/</span><span>Lượt #<?= $bookingId ?></span></nav>
    <div class="portal-list-heading portal-page-heading">
        <div><span class="portal-kicker">CHI TIẾT LƯỢT ĐẶT</span><h1>Lượt đặt #<?= $bookingId ?></h1><p>Đặt lúc <?= e(format_datetime($booking['created_at'])) ?></p></div>
        <span class="badge text-bg-<?= e(booking_status_class($booking['status'])) ?> portal-status-badge"><?= e(booking_status_label($booking['status'])) ?></span>
    </div>

    <?php require __DIR__ . '/includes/booking_hold_notice.php'; ?>
    <div class="portal-detail-grid">
        <div class="portal-detail-main">
            <section class="portal-panel">
                <div class="portal-panel-heading"><div><span class="portal-kicker">SÂN ĐÃ CHỌN</span><h2><?= e($booking['court_name']) ?> <small><?= e($booking['court_code']) ?></small></h2></div><span class="portal-panel-icon" aria-hidden="true"><?= pickleball_icon() ?></span></div>
                <div class="portal-facts">
                    <div><span>Loại sân</span><strong><?= e($booking['court_type']) ?></strong></div>
                    <div><span>Thời gian</span><strong><?= e(format_datetime($booking['start_at'])) ?> – <?= e(format_booking_end_time($booking['start_at'], $booking['end_at'])) ?></strong></div>
                    <div><span>Giá sân lúc đặt</span><strong><?= e(format_money($booking['hourly_rate'])) ?>/giờ</strong></div>
                    <?php if ($booking['notes']): ?><div class="portal-fact-wide"><span>Ghi chú</span><strong><?= nl2br(e($booking['notes'])) ?></strong></div><?php endif; ?>
                </div>
                <?php if ($canRequestRefund): ?>
                    <a class="btn btn-outline-danger mt-4" href="refund_request.php?id=<?= $bookingId ?>">Gửi yêu cầu hủy / hoàn tiền</a>
                <?php endif; ?>
                <?php if ($canCancelBooking): ?>
                    <form method="post" action="my_booking.php" class="mt-4" onsubmit="return confirm('Bạn có chắc muốn hủy lượt đặt này?')">
                        <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= $bookingId ?>"><input type="hidden" name="action" value="cancel_booking">
                        <button class="btn btn-outline-danger" type="submit">Hủy lượt đặt</button>
                    </form>
                <?php endif; ?>
            </section>

            <section class="portal-panel">
                <div class="portal-panel-heading"><div><span class="portal-kicker">THANH TOÁN QR</span><h2>Ảnh chuyển khoản và xác nhận sân</h2></div></div>
                <?php if (!booking_closed($booking['status']) && $totals['due'] > 0.009): ?>
                    <?php if ($pendingPaymentProof): ?><div class="alert alert-warning">Ảnh chuyển khoản <?= e(format_money($pendingPaymentProof['amount'])) ?> đang chờ quản lý duyệt. Trong thời gian này chưa thể hủy lượt đặt.</div><?php else: ?><p class="text-muted">Quét QR và gửi ảnh giao dịch. Quản lý kiểm tra tiền nhận rồi xác nhận sân khi đã thanh toán đủ tiền sân.</p><?php endif; ?>
                    <a class="btn btn-success mb-3" href="booking_checkout.php?id=<?= $bookingId ?>"><?= $pendingPaymentProof ? 'Theo dõi ảnh thanh toán' : 'Quét QR và gửi ảnh thanh toán' ?></a>
                <?php endif; ?>
                <?php if (!$paymentProofs): ?><div class="portal-empty-inline">Chưa gửi ảnh thanh toán.</div><?php else: ?>
                    <div class="d-grid gap-3"><?php foreach ($paymentProofs as $proof): ?><div class="border rounded-3 p-3"><div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= e(format_money($proof['amount'])) ?></strong><span class="badge text-bg-<?= e(payment_proof_status_class($proof['status'])) ?>"><?= e(payment_proof_status_label($proof['status'])) ?></span></div><small class="text-muted d-block my-2">Gửi lúc <?= e(format_datetime($proof['created_at'])) ?><?php if ($proof['reviewed_at']): ?> · Xử lý lúc <?= e(format_datetime($proof['reviewed_at'])) ?><?php endif; ?></small><?php if ($proof['review_note']): ?><p class="small mb-2"><?= e($proof['review_note']) ?></p><?php endif; ?><a href="payment_proof_image.php?id=<?= (int) $proof['id'] ?>" target="_blank" rel="noopener" class="small">Xem ảnh đã gửi</a></div><?php endforeach; ?></div>
                <?php endif; ?>
            </section>

            <section class="portal-panel">
                <div class="portal-panel-heading"><div><span class="portal-kicker">DỊCH VỤ ĐÃ GỌI</span><h2>Yêu cầu dịch vụ</h2></div></div>
                <?php if (!$serviceOrders): ?>
                    <div class="portal-empty-inline">Bạn chưa gọi dịch vụ cho lượt đặt này.</div>
                <?php else: ?>
                    <div class="portal-service-list">
                        <?php foreach ($serviceOrders as $order): ?>
                            <div class="portal-service-row">
                                <div class="portal-service-row-main">
                                    <strong><?= e($order['service_name']) ?> <span>× <?= (int) $order['quantity'] ?> <?= e($order['unit']) ?></span></strong>
                                    <small><?= e(format_datetime($order['created_at'])) ?><?php if ($order['notes']): ?> · <?= e($order['notes']) ?><?php endif; ?></small>
                                </div>
                                <div class="portal-service-row-end">
                                    <span class="badge text-bg-<?= e(service_status_class($order['status'])) ?>"><?= e(service_status_label($order['status'])) ?></span>
                                    <strong class="<?= $order['status'] === 'cancelled' ? 'text-decoration-line-through text-muted' : '' ?>"><?= e(format_money($order['total_amount'])) ?></strong>
                                    <?php if ($order['status'] === 'pending'): ?>
                                        <form method="post" action="my_booking.php" onsubmit="return confirm('Hủy yêu cầu dịch vụ này?')">
                                            <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= $bookingId ?>"><input type="hidden" name="action" value="cancel_service"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                            <button class="btn btn-sm btn-link text-danger p-0" type="submit">Hủy yêu cầu</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <?php if ($canOrder): ?>
                <section class="portal-panel">
                    <div class="portal-panel-heading"><div><span class="portal-kicker">GỌI THÊM DỊCH VỤ</span><h2>Bạn cần thêm gì?</h2></div><a class="btn btn-sm btn-outline-success" href="customer_services.php?booking_id=<?= $bookingId ?>">Xem danh mục dịch vụ</a></div>
                    <?php if (!$catalogue): ?>
                        <div class="portal-empty-inline">Hiện chưa có dịch vụ để gọi. Bạn có thể hỏi trực tiếp nhân viên tại quầy.</div>
                    <?php else: ?>
                        <form method="post" action="my_booking.php" class="row g-3">
                            <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= $bookingId ?>"><input type="hidden" name="action" value="order_service"><input type="hidden" name="request_key" value="<?= e($requestKey) ?>">
                            <div class="col-12 col-md-8"><label class="form-label" for="service_id">Dịch vụ</label><select class="form-select" id="service_id" name="service_id" required><option value="">Chọn dịch vụ</option><?php foreach ($catalogue as $service): $tracksStock = (int) $service['track_stock'] === 1; $available = $tracksStock ? inventory_available($service) : null; $soldOut = $tracksStock && $available <= 0; ?><option value="<?= (int) $service['id'] ?>" <?= $soldOut ? 'disabled' : '' ?>><?= e($service['name']) ?> · <?= e(format_money($service['price'])) ?>/<?= e($service['unit']) ?> · <?= $tracksStock ? e($soldOut ? 'Hết hàng' : 'Còn ' . $available . ' ' . $service['unit']) : 'Không giới hạn tồn kho' ?></option><?php endforeach; ?></select></div>
                            <div class="col-12 col-md-4"><label class="form-label" for="quantity">Số lượng</label><input class="form-control" id="quantity" name="quantity" type="number" min="1" max="99" step="1" value="1" required></div>
                            <div class="col-12"><label class="form-label" for="service_notes">Ghi chú (nếu có)</label><input class="form-control" id="service_notes" name="notes" maxlength="500" placeholder="Ví dụ: mang tới sân trước giờ chơi"></div>
                            <div class="col-12"><button class="btn btn-success" type="submit">Gửi yêu cầu dịch vụ</button></div>
                        </form>
                        <p class="portal-disclaimer mb-0 mt-3">Giá dịch vụ được lưu theo giá hiện tại khi bạn gửi yêu cầu. Nhân viên sẽ xác nhận và giao tại sân.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="portal-panel">
                <div class="portal-panel-heading"><div><span class="portal-kicker">THANH TOÁN</span><h2>Lịch sử thanh toán đã ghi nhận</h2></div></div>
                <?php if (!$payments): ?>
                    <div class="portal-empty-inline">Chưa có khoản thanh toán nào được ghi nhận.</div>
                <?php else: ?>
                    <div class="portal-payment-list">
                        <?php foreach ($payments as $payment): ?>
                            <div><span><?= e(format_datetime($payment['paid_at'])) ?> · <?= e($methodNames[$payment['method']] ?? 'Khác') ?></span><strong><?= e(format_money($payment['amount'])) ?></strong></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <aside class="portal-detail-aside">
            <section class="portal-panel portal-bill">
                <span class="portal-kicker">HÓA ĐƠN TẠM TÍNH</span>
                <h2>Chi phí lượt đặt</h2>
                <div class="portal-bill-line"><span>Tiền sân trước ưu đãi</span><strong><?= e(format_money($priceSnapshot['subtotal_amount'])) ?></strong></div>
                <div class="portal-bill-line"><span>Ưu đãi <?= e($priceSnapshot['membership_label']) ?> (<?= (int) $priceSnapshot['discount_percent'] ?>%)</span><strong class="text-success"><?= (int) $priceSnapshot['discount_percent'] > 0 ? '−' : '' ?><?= e(format_money($priceSnapshot['discount_amount'])) ?></strong></div>
                <div class="portal-bill-line"><span>Tiền sân sau ưu đãi</span><strong><?= e(format_money($totals['court'])) ?></strong></div>
                <div class="portal-bill-line"><span>Dịch vụ chưa hủy</span><strong><?= e(format_money($totals['services'])) ?></strong></div>
                <div class="portal-bill-line portal-bill-total"><span>Tổng cộng</span><strong><?= e(format_money($totals['total'])) ?></strong></div>
                <div class="portal-bill-line"><span>Đã thanh toán</span><strong><?= e(format_money($totals['paid'])) ?></strong></div>
                <div class="portal-bill-due"><span><?= booking_closed($booking['status']) ? booking_status_label($booking['status']) : 'Còn thanh toán' ?></span><strong><?= booking_closed($booking['status']) ? '—' : e(format_money($totals['due'])) ?></strong></div>
                <?php if (!booking_closed($booking['status'])): ?><span class="badge text-bg-<?= e(payment_status_class((float) $totals['paid'], (float) $totals['total'])) ?> mt-3"><?= e(payment_status_label((float) $totals['paid'], (float) $totals['total'])) ?></span><?php endif; ?>
            </section>
            <div class="portal-tip"><strong>Thanh toán và xác nhận sân</strong><span>Quét mã QR, gửi ảnh chuyển khoản và theo dõi kết quả duyệt. Số tiền chỉ được cập nhật sau khi quản lý kiểm tra.</span></div>
        </aside>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
