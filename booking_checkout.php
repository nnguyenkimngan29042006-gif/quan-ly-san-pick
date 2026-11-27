<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_customer();
$user = current_user();
$idInput = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['booking_id'] ?? null) : ($_GET['id'] ?? null);
$bookingId = filter_var($idInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$statement = $pdo->prepare('SELECT b.*, c.code AS court_code, c.name AS court_name FROM bookings b JOIN courts c ON c.id = b.court_id WHERE b.id = ? AND b.customer_id = ?');
$statement->execute([$bookingId, (int) $user['customer_id']]);
$booking = $statement->fetch();
if (!$booking) {
    http_response_code(404);
    exit('Không tìm thấy lượt đặt sân của bạn.');
}
$error = '';
$amountValue = is_scalar($_POST['amount'] ?? null) ? (string) $_POST['amount'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $upload = is_array($_FILES['receipt'] ?? null) ? $_FILES['receipt'] : [];
        submit_payment_proof($pdo, $bookingId, $user, [
            'amount' => $_POST['amount'] ?? null,
            'request_key' => $_POST['request_key'] ?? null,
        ], $upload);
        set_flash('success', 'Đã gửi ảnh chuyển khoản. Quản lý sẽ kiểm tra thanh toán và xác nhận sân khi đã nhận đủ tiền sân.');
        redirect('my_booking.php?id=' . $bookingId);
    } catch (PDOException $exception) {
        error_log('Payment proof upload failed: ' . $exception->getMessage());
        $error = 'Chưa gửi được ảnh thanh toán. Hãy thử lại sau.';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}
expire_unpaid_bookings($pdo);
$statement = $pdo->prepare('SELECT b.*, c.code AS court_code, c.name AS court_name FROM bookings b JOIN courts c ON c.id = b.court_id WHERE b.id = ? AND b.customer_id = ?');
$statement->execute([$bookingId, (int) $user['customer_id']]);
$booking = $statement->fetch();
$totals = booking_totals($pdo, $bookingId);
$priceSnapshot = booking_price_snapshot($booking);
$proofs = payment_proof_history($pdo, $bookingId);
$pendingProof = payment_proof_pending($pdo, $bookingId);
$canSubmit = !booking_closed($booking['status']) && $totals['due'] > 0.009 && $pendingProof === null;
if ($amountValue === '') {
    $amountValue = (string) (int) round($totals['due']);
}
$requestKey = bin2hex(random_bytes(16));
$reference = payment_proof_reference($bookingId);
$pageTitle = 'Thanh toán lượt đặt #' . $bookingId;
require __DIR__ . '/includes/header.php';
?>
<div class="portal-page">
    <nav class="portal-breadcrumb" aria-label="Đường dẫn"><a href="my_bookings.php">Lịch đặt của tôi</a><span aria-hidden="true">/</span><a href="my_booking.php?id=<?= $bookingId ?>">Lượt #<?= $bookingId ?></a><span aria-hidden="true">/</span><span>Thanh toán</span></nav>
    <div class="portal-list-heading portal-page-heading"><div><span class="portal-kicker">THANH TOÁN ĐẶT SÂN</span><h1>Quét mã và gửi ảnh chuyển khoản</h1><p><?= e($booking['court_name']) ?> · <?= e(format_datetime($booking['start_at'])) ?> – <?= e(format_booking_end_time($booking['start_at'], $booking['end_at'])) ?></p></div><span class="badge text-bg-<?= e(booking_status_class($booking['status'])) ?> portal-status-badge"><?= e(booking_status_label($booking['status'])) ?></span></div>
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php require __DIR__ . '/includes/booking_hold_notice.php'; ?>
    <div class="row g-4">
        <div class="col-12 col-lg-5">
            <section class="portal-panel h-100">
                <span class="portal-kicker">BƯỚC 1 · CHUYỂN KHOẢN</span><h2 class="h4 mt-2">Thanh toán bằng mã QR</h2>
                <div class="my-3">
                    <div class="portal-bill-line"><span>Tiền sân trước ưu đãi</span><strong><?= e(format_money($priceSnapshot['subtotal_amount'])) ?></strong></div>
                <div class="portal-bill-line"><span>Ưu đãi <?= e($priceSnapshot['membership_label']) ?> (<?= (int) $priceSnapshot['discount_percent'] ?>%)</span><strong class="text-success"><?= (int) $priceSnapshot['discount_percent'] > 0 ? '−' : '' ?><?= e(format_money($priceSnapshot['discount_amount'])) ?></strong></div>
                <div class="portal-bill-line"><span>Tiền sân sau ưu đãi</span><strong><?= e(format_money($totals['court'])) ?></strong></div>
                    <div class="portal-bill-line"><span>Dịch vụ chưa hủy</span><strong><?= e(format_money($totals['services'])) ?></strong></div>
                    <div class="portal-bill-line"><span>Đã thanh toán</span><strong><?= e(format_money($totals['paid'])) ?></strong></div>
                    <div class="portal-bill-due"><span><?= booking_closed($booking['status']) ? booking_status_label($booking['status']) : 'Còn thanh toán' ?></span><strong><?= booking_closed($booking['status']) ? '—' : e(format_money($totals['due'])) ?></strong></div>
                </div>
                <?php if (booking_closed($booking['status'])): ?>
                    <div class="alert alert-secondary mt-3">Lượt đặt đã hủy hoặc hết hạn. Không chuyển khoản cho lượt này; hãy chọn lịch mới.</div>
                <?php elseif ($totals['due'] <= 0.009): ?>
                    <div class="alert alert-success mt-3">Lượt đặt đã được thanh toán đủ.</div>
                <?php elseif ($pendingProof): ?>
                    <div class="alert alert-warning mt-3">Ảnh thanh toán <?= e(format_money($pendingProof['amount'])) ?> đang chờ duyệt. Bạn hãy đợi quản lý kiểm tra trước khi chuyển thêm tiền.</div>
                <?php else: ?>
                    <div class="text-center my-3" data-hold-payment-ui><img src="assets/images/payment-qr-scan.png" alt="Mã QR nhận thanh toán của Nguyễn Kim Ngân" class="img-fluid border rounded-3 p-3 bg-white" style="width:290px;max-width:100%"><p class="fw-semibold mt-3 mb-1">Người nhận: NGUYỄN KIM NGÂN</p><a href="assets/images/payment-qr.png" target="_blank" rel="noopener" class="small">Mở ảnh QR đầy đủ</a></div>
                    <div class="mt-3 p-3 bg-light rounded-3"><span class="d-block small text-muted">Nội dung chuyển khoản</span><strong class="fs-4 user-select-all"><?= e($reference) ?></strong></div>
                    <p class="small text-muted mt-3 mb-0">Quét QR bằng ứng dụng ngân hàng hoặc ví hỗ trợ, nhập số tiền và nội dung trên. Chụp ảnh giao dịch thành công để gửi ở bước 2.</p>
                <?php endif; ?>
            </section>
        </div>
        <div class="col-12 col-lg-7">
            <section class="portal-panel">
                <span class="portal-kicker">BƯỚC 2 · GỬI ẢNH THANH TOÁN</span><h2 class="h4 mt-2">Gửi quản lý kiểm tra</h2>
                <?php if ($canSubmit): ?>
                    <form method="post" action="booking_checkout.php" enctype="multipart/form-data" class="mt-4" data-hold-payment-ui>
                        <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= $bookingId ?>"><input type="hidden" name="request_key" value="<?= e($requestKey) ?>"><input type="hidden" name="MAX_FILE_SIZE" value="5242880">
                        <div class="mb-3"><label class="form-label" for="transfer_amount">Số tiền đã chuyển (₫)</label><input class="form-control form-control-lg" id="transfer_amount" name="amount" type="number" min="1" max="<?= e((string) (int) floor($totals['due'])) ?>" step="1" value="<?= e($amountValue) ?>" required><div class="form-text">Nhập đúng số tiền trong giao dịch. Sân được xác nhận khi quản lý duyệt và đã nhận đủ tiền sân.</div></div>
                        <div class="mb-4"><label class="form-label" for="receipt">Ảnh chuyển khoản thành công</label><input class="form-control" id="receipt" name="receipt" type="file" accept="image/jpeg,image/png,image/webp" required><div class="form-text">JPG, PNG hoặc WebP · tối đa 5 MB. Ảnh cần thấy số tiền, người nhận và thông tin giao dịch.</div></div>
                        <button class="btn btn-success btn-lg w-100" type="submit">Gửi ảnh thanh toán</button>
                    </form>
                <?php elseif ($pendingProof): ?>
                    <div class="alert alert-warning mt-3">Đã gửi ảnh lúc <?= e(format_datetime($pendingProof['created_at'])) ?>. Chưa có khoản tiền mới được ghi nhận cho đến khi quản lý duyệt.</div>
                    <a href="payment_proof_image.php?id=<?= (int) $pendingProof['id'] ?>" target="_blank" rel="noopener" class="btn btn-outline-success">Xem ảnh đã gửi</a>
                <?php else: ?>
                    <p class="text-muted mt-3">Lượt đặt hiện không nhận thêm ảnh thanh toán.</p>
                <?php endif; ?>
                <a href="my_booking.php?id=<?= $bookingId ?>" class="btn btn-outline-secondary mt-3">Về chi tiết lượt đặt</a>
            </section>
            <section class="portal-panel mt-4">
                <h2 class="h5">Ảnh thanh toán đã gửi</h2>
                <?php if (!$proofs): ?><p class="text-muted mb-0 mt-3">Chưa có ảnh thanh toán.</p><?php else: ?>
                    <div class="d-grid gap-3 mt-3"><?php foreach ($proofs as $proof): ?>
                        <div class="border rounded-3 p-3"><div class="d-flex flex-wrap gap-2 justify-content-between align-items-center"><strong><?= e(format_money($proof['amount'])) ?></strong><span class="badge text-bg-<?= e(payment_proof_status_class($proof['status'])) ?>"><?= e(payment_proof_status_label($proof['status'])) ?></span></div><p class="small text-muted mt-2 mb-1">Gửi lúc <?= e(format_datetime($proof['created_at'])) ?><?php if ($proof['reviewed_at']): ?> · Duyệt lúc <?= e(format_datetime($proof['reviewed_at'])) ?><?php endif; ?></p><?php if ($proof['review_note']): ?><p class="mb-2 small"><?= e($proof['review_note']) ?></p><?php endif; ?><a href="payment_proof_image.php?id=<?= (int) $proof['id'] ?>" target="_blank" rel="noopener" class="small">Xem ảnh chuyển khoản</a></div>
                    <?php endforeach; ?></div>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
