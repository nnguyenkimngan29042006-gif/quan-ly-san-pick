<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$timelineFields = null;
$timelineError = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && booking_draft_has_range($_GET)) {
    booking_draft_clear();
    $timelineFields = booking_draft_fields($_GET);
    try {
        $timelineFields = booking_draft_validate($pdo, $_GET);
    } catch (PDOException $exception) {
        error_log('Booking selection check failed: ' . $exception->getMessage());
        $timelineError = 'Chưa thể kiểm tra khung giờ đã chọn. Hãy tải lại lịch sân và thử lại.';
    } catch (RuntimeException $exception) {
        $timelineError = $exception->getMessage();
    }
    if (current_user() === null) {
        if ($timelineError === null) {
            booking_draft_save($timelineFields);
            set_flash('info', 'Đăng nhập hoặc đăng ký tài khoản khách để tiếp tục với sân và khung giờ đã chọn. Lựa chọn được lưu trong 30 phút.');
        } else {
            set_flash('warning', $timelineError . ' Sau khi đăng nhập, bạn có thể chọn lại trên lịch sân.');
        }
        redirect('login.php');
    }
}
require_customer();

$user = current_user();
$today = date('Y-m-d');
$dateInput = $_GET['date'] ?? $today;
$selectedDate = is_string($dateInput) && valid_date($dateInput) && $dateInput >= $today ? $dateInput : $today;
$openMinutes = (int) substr(OPENING_TIME, 0, 2) * 60 + (int) substr(OPENING_TIME, 3, 2);
$closeMinutes = (int) substr(CLOSING_TIME, 0, 2) * 60 + (int) substr(CLOSING_TIME, 3, 2);
$defaultRange = booking_default_range($selectedDate, new DateTimeImmutable('now'));
$selectedDate = $defaultRange['date'];
$defaultStart = $defaultRange['start_at'];
$defaultEnd = $defaultRange['end_at'];

$courts = $pdo->query('SELECT id, code, name, court_type, hourly_rate FROM courts WHERE is_active = 1 ORDER BY code')->fetchAll();
$preselectedCourt = filter_var($_GET['court_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$selectedCourt = filter_var($_POST['court_id'] ?? $preselectedCourt, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$startValue = is_string($_POST['start_at'] ?? null) ? $_POST['start_at'] : ($timelineFields['start_at'] ?? $defaultStart);
$endValue = is_string($_POST['end_at'] ?? null) ? $_POST['end_at'] : ($timelineFields['end_at'] ?? $defaultEnd);
$notesValue = is_string($_POST['notes'] ?? null) ? $_POST['notes'] : '';
$error = $timelineError;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $bookingId = create_customer_booking($pdo, $user, [
            'court_id' => $_POST['court_id'] ?? null,
            'start_at' => $_POST['start_at'] ?? null,
            'end_at' => $_POST['end_at'] ?? null,
            'notes' => $_POST['notes'] ?? null,
        ]);
        booking_draft_clear();
        set_flash('success', 'Đã giữ sân. Hãy chuyển khoản và gửi ảnh trước thời hạn hiển thị để chuyển sang Chờ xác nhận.');
        redirect('booking_checkout.php?id=' . $bookingId);
    } catch (PDOException $exception) {
        error_log('Customer booking failed: ' . $exception->getMessage());
        $error = 'Chưa thể đặt sân lúc này. Hãy thử lại sau.';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$membership = booking_membership($pdo, (int) $user['customer_id']);
$minimumStart = date('Y-m-d\TH:i', (int) (ceil((time() + 1) / 1800) * 1800));
$pageTitle = 'Đặt sân trực tuyến';
require __DIR__ . '/includes/header.php';
?>
<div class="portal-page">
    <nav class="portal-breadcrumb" aria-label="Đường dẫn"><a href="explore.php">Khám phá sân</a><span aria-hidden="true">/</span><span>Đặt sân</span></nav>
    <div class="portal-list-heading portal-page-heading">
        <div><span class="portal-kicker">ĐẶT SÂN TRỰC TUYẾN</span><h1>Chọn sân và khung giờ</h1><p>Tạo yêu cầu, quét QR và gửi ảnh thanh toán để quản lý xác nhận sân.</p></div>
    </div>

    <div class="portal-reserve-grid">
        <section class="portal-panel portal-form-panel">
            <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?> <a href="explore.php" class="alert-link">Chọn lại trên lịch sân</a></div><?php endif; ?>
            <?php if (!$courts): ?>
                <div class="portal-empty"><div class="portal-empty-icon" aria-hidden="true"><?= pickleball_icon(48) ?></div><h2>Chưa có sân đang hoạt động</h2><p>Vui lòng quay lại sau hoặc liên hệ nhân viên quản lý sân.</p><a class="btn btn-outline-success" href="explore.php">Xem sân</a></div>
            <?php else: ?>
                <form method="post" action="reserve.php" id="reserveForm">
                    <?= csrf_field() ?>
                    <div class="portal-section-title"><span>01</span><div><h2>Thông tin sân</h2><p>Đơn giá niêm yết; ưu đãi thành viên được trừ ở phần tổng tiền.</p></div></div>
                    <div class="mb-4">
                        <label class="form-label" for="court_id">Chọn sân</label>
                        <select class="form-select form-select-lg" id="court_id" name="court_id" required>
                            <option value="">Chọn sân bạn muốn chơi</option>
                            <?php foreach ($courts as $court): ?>
                                <option value="<?= (int) $court['id'] ?>" data-rate="<?= e((string) $court['hourly_rate']) ?>" <?= (int) $court['id'] === $selectedCourt ? 'selected' : '' ?>><?= e($court['code']) ?> · <?= e($court['name']) ?> (<?= e($court['court_type']) ?>) · <?= e(format_money($court['hourly_rate'])) ?>/giờ</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="portal-section-title"><span>02</span><div><h2>Thời gian chơi</h2><p>Mỗi lượt ít nhất 30 phút, theo mốc 30 phút.</p></div></div>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6"><label class="form-label" for="start_at">Bắt đầu</label><input class="form-control form-control-lg" type="datetime-local" id="start_at" name="start_at" step="1800" min="<?= e($minimumStart) ?>" value="<?= e($startValue) ?>" required></div>
                        <div class="col-12 col-md-6"><label class="form-label" for="end_at">Kết thúc</label><input class="form-control form-control-lg" type="datetime-local" id="end_at" name="end_at" step="1800" value="<?= e($endValue) ?>" required><div class="form-text">Chơi đến 24:00: chọn 00:00 ngày kế tiếp.</div></div>
                    </div>
                    <div class="mb-4"><label class="form-label" for="notes">Ghi chú cho sân (nếu có)</label><textarea class="form-control" id="notes" name="notes" rows="3" maxlength="1000" placeholder="Ví dụ: cần hỗ trợ khi đến sân"><?= e($notesValue) ?></textarea></div>
                    <div class="rounded-3 bg-light p-3" aria-live="polite">
                        <div class="portal-bill-line"><span>Tiền sân trước ưu đãi</span><strong id="reserveSubtotal">—</strong></div>
                        <div class="portal-bill-line"><span>Ưu đãi <?= e($membership['membership_label']) ?> (<?= (int) $membership['discount_percent'] ?>%)</span><strong class="text-success" id="reserveDiscount">—</strong></div>
                        <div class="portal-bill-due"><span>Tiền sân dự kiến</span><strong id="reserveEstimate">Chọn sân và thời gian</strong></div>
                        <p class="small text-muted mt-3 mb-0">Ưu đãi được chốt theo hạng khi gửi yêu cầu đặt sân. Điểm thưởng tính trên tiền sân thực tế đã thanh toán sau giảm.</p>
                    </div>
                    <button class="btn btn-success btn-lg w-100 mt-4" type="submit">Tiếp tục thanh toán <span aria-hidden="true">↗</span></button>
                </form>
            <?php endif; ?>
        </section>
        <aside class="portal-reserve-aside">
            <section class="portal-panel">
                <span class="portal-kicker">CÁCH ĐẶT SÂN</span>
                <h2>Ba bước là ra sân</h2>
                <ol class="portal-steps"><li><strong>Chọn sân và giờ chơi</strong><span>Xem các khung giờ đã có lịch ở trang khám phá sân.</span></li><li><strong>Quét QR và gửi ảnh</strong><span>Chuyển tiền với nội dung theo lượt đặt, rồi tải ảnh giao dịch thành công.</span></li><li><strong>Quản lý duyệt sân</strong><span>Quản lý kiểm tra tiền nhận và xác nhận sân khi đủ tiền sân.</span></li></ol>
            </section>
            <section class="portal-tip"><strong>Giờ hoạt động <?= e(OPENING_TIME) ?>–<?= e(CLOSING_TIME) ?></strong><span>Sân được giữ 15 phút nếu chơi trong ngày hoặc tối đa 24 giờ nếu chơi ngày tương lai (không vượt giờ bắt đầu). Gửi ảnh đúng hạn để chuyển sang Chờ xác nhận; hết hạn hệ thống tự trả khung sân.</span></section>
        </aside>
    </div>
</div>
<script>
(() => {
    const court = document.getElementById('court_id');
    const start = document.getElementById('start_at');
    const end = document.getElementById('end_at');
    const output = document.getElementById('reserveEstimate');
    const subtotalOutput = document.getElementById('reserveSubtotal');
    const discountOutput = document.getElementById('reserveDiscount');
    const discountPercent = <?= (int) $membership['discount_percent'] ?>;
    const openingMinutes = <?= $openMinutes ?>;
    const closingMinutes = <?= $closeMinutes ?>;
    const money = value => new Intl.NumberFormat('vi-VN').format(value) + ' ₫';
    if (!court || !start || !end || !output) return;
    function updateEstimate() {
        const rate = Number(court.selectedOptions[0]?.dataset.rate || 0);
        const a = new Date(start.value);
        const b = new Date(end.value);
        const hours = (b - a) / 3600000;
        const opening = new Date(start.value.slice(0, 10) + 'T00:00');
        const closing = new Date(opening);
        opening.setMinutes(openingMinutes);
        closing.setMinutes(closingMinutes);
        if (rate > 0 && Number.isFinite(hours) && hours >= 0.5 && hours * 2 % 1 === 0 && a >= opening && b <= closing && [0, 30].includes(a.getMinutes()) && [0, 30].includes(b.getMinutes())) {
            const subtotal = Math.round(rate * hours);
            const discount = Math.round(subtotal * discountPercent / 100);
            subtotalOutput.textContent = money(subtotal);
            discountOutput.textContent = (discount > 0 ? '−' : '') + money(discount);
            output.textContent = money(subtotal - discount);
        } else {
            subtotalOutput.textContent = '—';
            discountOutput.textContent = '—';
            output.textContent = 'Chọn sân và thời gian';
        }
    }
    [court, start, end].forEach(el => el.addEventListener('change', updateEstimate));
    updateEstimate();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
