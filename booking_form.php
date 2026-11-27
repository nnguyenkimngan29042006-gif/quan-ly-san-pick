<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookingId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
}
$existing = null;
if ($bookingId) {
    $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
    $statement->execute([$bookingId]);
    $existing = $statement->fetch() ?: null;
    if (!$existing) {
        set_flash('danger', 'Không tìm thấy lượt đặt sân.');
        redirect('bookings.php');
    }
    if (!in_array($existing['status'], ['awaiting_payment', 'pending', 'confirmed'], true)) {
        set_flash('warning', 'Chỉ có thể chỉnh sửa lượt đang chờ thanh toán, chờ xác nhận hoặc đã xác nhận.');
        redirect('booking_view.php?id=' . (int) $bookingId);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && payment_proof_pending($pdo, (int) $bookingId)) {
        set_flash('warning', 'Ảnh chuyển khoản đang chờ đối soát. Hãy duyệt hoặc từ chối trước khi sửa lịch sân.');
        redirect('booking_view.php?id=' . (int) $bookingId);
    }
}

$timelineFields = null;
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !$bookingId && booking_draft_has_range($_GET)) {
    $timelineFields = booking_draft_fields($_GET);
    try {
        $timelineFields = booking_draft_validate($pdo, $_GET);
    } catch (PDOException $exception) {
        error_log('Staff booking selection check failed: ' . $exception->getMessage());
        $error = 'Chưa thể kiểm tra khung giờ đã chọn. Vui lòng tải lại lịch sân.';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $customerId = filter_var($_POST['customer_id'] ?? null, FILTER_VALIDATE_INT);
        $courtId = filter_var($_POST['court_id'] ?? null, FILTER_VALIDATE_INT);
        $startInput = (string) ($_POST['start_at'] ?? '');
        $endInput = (string) ($_POST['end_at'] ?? '');
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $status = (string) ($_POST['status'] ?? 'pending');
        if (!$customerId || !$courtId || $notes && mb_strlen($notes) > 1000) {
            throw new RuntimeException('Hãy chọn khách hàng, sân và nhập ghi chú không quá 1.000 ký tự.');
        }
        if (!in_array($status, ['awaiting_payment', 'pending', 'confirmed', 'completed'], true)) {
            throw new RuntimeException('Trạng thái đặt sân không hợp lệ.');
        }

        $start = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $startInput);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $endInput);
        if (!$start || !$end || $start->format('Y-m-d\TH:i') !== $startInput || $end->format('Y-m-d\TH:i') !== $endInput) {
            throw new RuntimeException('Ngày giờ đặt sân không hợp lệ.');
        }
        $minutes = booking_range_minutes($start, $end);
        $pdo->beginTransaction();
        $courtStatement = $pdo->prepare('SELECT id, hourly_rate, is_active FROM courts WHERE id = ? FOR UPDATE');
        $courtStatement->execute([$courtId]);
        $court = $courtStatement->fetch();
        if (!$court || (int) $court['is_active'] !== 1) {
            throw new RuntimeException('Sân không tồn tại hoặc đang tạm ngừng hoạt động.');
        }
        expire_unpaid_bookings($pdo, (int) $courtId);
        if ($bookingId) {
            $lockedBookingStatement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
            $lockedBookingStatement->execute([$bookingId]);
            $existing = $lockedBookingStatement->fetch();
            if (!$existing || !in_array($existing['status'], ['awaiting_payment', 'pending', 'confirmed'], true)) {
                throw new RuntimeException('Lượt đặt đã thay đổi và không thể chỉnh sửa. Hãy tải lại trang.');
            }
            booking_assert_not_expired($pdo, $existing);
            if (payment_proof_pending($pdo, (int) $bookingId)) {
                throw new RuntimeException('Ảnh chuyển khoản đang chờ đối soát. Hãy duyệt hoặc từ chối trước khi sửa lịch sân.');
            }
        }
        $sameOriginalTime = $existing
            && (int) $existing['court_id'] === $courtId
            && $start->format('Y-m-d H:i:s') === $existing['start_at']
            && $end->format('Y-m-d H:i:s') === $existing['end_at'];
        if (!$sameOriginalTime && $start <= new DateTimeImmutable('now')) {
            throw new RuntimeException('Không thể tạo hoặc chuyển lượt đặt về thời gian đã qua.');
        }
        $customerStatement = $pdo->prepare('SELECT id FROM customers WHERE id = ?');
        $customerStatement->execute([$customerId]);
        if (!$customerStatement->fetchColumn()) {
            throw new RuntimeException('Khách hàng không tồn tại.');
        }

        $conflictSql = "SELECT id FROM bookings WHERE court_id = ? AND status NOT IN ('cancelled', 'expired') AND start_at < ? AND end_at > ?";
        $conflictParameters = [$courtId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')];
        if ($bookingId) {
            $conflictSql .= ' AND id <> ?';
            $conflictParameters[] = $bookingId;
        }
        $conflictSql .= ' LIMIT 1 FOR UPDATE';
        $conflictStatement = $pdo->prepare($conflictSql);
        $conflictStatement->execute($conflictParameters);
        if ($conflictStatement->fetch()) {
            throw new RuntimeException('Sân đã có lượt đặt trùng hoặc chồng thời gian này.');
        }

        $rate = $existing && (int) $existing['court_id'] === $courtId
            ? (string) $existing['hourly_rate']
            : (string) $court['hourly_rate'];
        $customerChanged = $existing && (int) $existing['customer_id'] !== $customerId;
        if ($bookingId) {
            $totals = booking_totals($pdo, (int) $bookingId);
            $paidAmount = $totals['paid'];
            if ($customerChanged) {
                $proofCount = $pdo->prepare('SELECT COUNT(*) FROM payment_proofs WHERE booking_id = ?');
                $proofCount->execute([$bookingId]);
                $serviceCount = $pdo->prepare("SELECT COUNT(*) FROM service_orders WHERE booking_id = ? AND status <> 'cancelled'");
                $serviceCount->execute([$bookingId]);
                if ($paidAmount > 0 || (int) $proofCount->fetchColumn() > 0 || (int) $serviceCount->fetchColumn() > 0) {
                    throw new RuntimeException('Không thể đổi khách hàng khi lượt đặt đã có thanh toán, ảnh chuyển khoản hoặc dịch vụ.');
                }
            }
            if ($paidAmount > 0 && !$sameOriginalTime) {
                throw new RuntimeException('Lượt đã thanh toán không thể đổi khách, sân hoặc khung giờ. Hãy liên hệ quản lý để xử lý.');
            }
        }
        $membership = $existing && !$customerChanged
            ? booking_price_snapshot($existing)
            : booking_membership($pdo, $customerId, true);
        $price = $existing && !$customerChanged && $sameOriginalTime
            ? booking_price_snapshot($existing)
            : booking_price_for_range($rate, $start, $end, $membership);
        $totalAmount = (float) $price['total_amount'];
        if ($bookingId) {
            if ($paidAmount > $totalAmount + $totals['services'] + 0.009) {
                throw new RuntimeException('Tổng tiền mới không thể thấp hơn số tiền khách đã thanh toán.');
            }
            if (($existing['booking_source'] ?? 'staff') === 'customer'
                && in_array($status, ['confirmed', 'completed'], true)
                && $paidAmount + 0.009 < $totalAmount) {
                throw new RuntimeException('Khách cần thanh toán đủ tiền sân trước khi xác nhận. Hãy đối soát ảnh chuyển khoản hoặc ghi nhận tiền tại quầy.');
            }
            if ($status === 'completed') {
                $pending = $pdo->prepare("SELECT COUNT(*) FROM service_orders WHERE booking_id = ? AND status = 'pending'");
                $pending->execute([$bookingId]);
                if ((int) $pending->fetchColumn() > 0) {
                    throw new RuntimeException('Hãy xử lý các yêu cầu dịch vụ trước khi hoàn thành lượt đặt.');
                }
            }
            $statement = $pdo->prepare('UPDATE bookings SET customer_id = ?, court_id = ?, start_at = ?, end_at = ?,
                status = ?, hourly_rate = ?, membership_tier = ?, discount_percent = ?, subtotal_amount = ?,
                discount_amount = ?, total_amount = ?, notes = ? WHERE id = ?');
            $statement->execute([
                $customerId, $courtId, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'),
                $status, $rate, $price['membership_tier'], $price['discount_percent'], $price['subtotal_amount'],
                $price['discount_amount'], $price['total_amount'], $notes ?: null, $bookingId,
            ]);
        } else {
            $statement = $pdo->prepare('INSERT INTO bookings
                (customer_id, court_id, created_by, start_at, end_at, status, hourly_rate,
                 membership_tier, discount_percent, subtotal_amount, discount_amount, total_amount, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([
                $customerId, $courtId, current_user()['id'], $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'),
                $status, $rate, $price['membership_tier'], $price['discount_percent'], $price['subtotal_amount'],
                $price['discount_amount'], $price['total_amount'], $notes ?: null,
            ]);
            $bookingId = (int) $pdo->lastInsertId();
        }
        $currentStatement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
        $currentStatement->execute([$bookingId]);
        refresh_booking_payment_state($pdo, $currentStatement->fetch());
        $pdo->commit();
        set_flash('success', $existing ? 'Đã cập nhật lượt đặt sân.' : 'Đã tạo lượt đặt sân.');
        redirect('booking_view.php?id=' . (int) $bookingId);
    } catch (PDOException $exception) {
        booking_finish_failed_action($pdo, $exception);
        error_log('Booking save failed: ' . $exception->getMessage());
        $error = 'Không thể lưu lượt đặt sân. Hãy thử lại.';
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException) {
            error_log('Booking save failed: ' . $exception->getMessage());
            $error = 'Không thể lưu lượt đặt sân. Hãy thử lại.';
        } else {
            $error = $exception->getMessage();
        }
    }
}

$customers = $pdo->query('SELECT c.id, c.full_name, c.phone, COALESCE(a.points_balance, 0) AS points_balance FROM customers c LEFT JOIN loyalty_accounts a ON a.customer_id = c.id ORDER BY c.full_name')->fetchAll();
$courtStatement = $pdo->prepare('SELECT id, code, name, hourly_rate, is_active FROM courts WHERE is_active = 1 OR id = ? ORDER BY code');
$courtStatement->execute([$existing['court_id'] ?? 0]);
$courts = $courtStatement->fetchAll();
$defaultRange = booking_default_range(date('Y-m-d'), new DateTimeImmutable('now'));
$startValue = $_POST['start_at'] ?? ($existing ? date('Y-m-d\TH:i', strtotime($existing['start_at'])) : ($timelineFields['start_at'] ?? $defaultRange['start_at']));
$endValue = $_POST['end_at'] ?? ($existing ? date('Y-m-d\TH:i', strtotime($existing['end_at'])) : ($timelineFields['end_at'] ?? $defaultRange['end_at']));
$savedQuote = null;
if ($existing) {
    $savedPrice = booking_price_snapshot($existing);
    $savedQuote = [
        'customer_id' => (int) $existing['customer_id'],
        'court_id' => (int) $existing['court_id'],
        'hourly_rate' => (string) $existing['hourly_rate'],
        'start_at' => date('Y-m-d\TH:i', strtotime($existing['start_at'])),
        'end_at' => date('Y-m-d\TH:i', strtotime($existing['end_at'])),
        'membership_label' => $savedPrice['membership_label'],
        'discount_percent' => $savedPrice['discount_percent'],
        'subtotal_amount' => $savedPrice['subtotal_amount'],
        'discount_amount' => $savedPrice['discount_amount'],
        'total_amount' => $savedPrice['total_amount'],
    ];
}
$pageTitle = $existing ? 'Chỉnh sửa lượt đặt' : 'Tạo lượt đặt';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1><?= e($pageTitle) ?></h1><div class="text-muted">Khung giờ hoạt động: <?= e(OPENING_TIME) ?>–<?= e(CLOSING_TIME) ?> · Mỗi lượt tối thiểu 30 phút.</div></div></div>
<section class="card form-card"><div class="card-body p-4">
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$customers): ?><div class="alert alert-warning">Cần thêm khách hàng trước khi tạo lượt đặt. <a href="customers.php">Thêm khách hàng</a></div><?php endif; ?>
    <?php if (!$courts): ?><div class="alert alert-warning">Chưa có sân đang hoạt động. <a href="courts.php">Quản lý sân</a></div><?php endif; ?>
    <form method="post" action="booking_form.php<?= $bookingId ? '?id=' . (int) $bookingId : '' ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($bookingId ?? 0) ?>">
        <div class="row g-3">
            <div class="col-12 col-md-6"><label class="form-label" for="customer_id">Khách hàng</label><select class="form-select" id="customer_id" name="customer_id" required><option value="">Chọn khách hàng</option><?php foreach ($customers as $customer): $customerTier = loyalty_tier((int) $customer['points_balance']); ?><option value="<?= (int) $customer['id'] ?>" data-discount-percent="<?= (int) $customerTier['discount_percent'] ?>" data-membership-label="<?= e($customerTier['label']) ?>" <?= (int) ($_POST['customer_id'] ?? $existing['customer_id'] ?? 0) === (int) $customer['id'] ? 'selected' : '' ?>><?= e($customer['full_name']) ?> · <?= e($customer['phone']) ?> · <?= e($customerTier['label']) ?><?= (int) $customerTier['discount_percent'] > 0 ? ' (giảm ' . (int) $customerTier['discount_percent'] . '%)' : '' ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-md-6"><label class="form-label" for="court_id">Sân</label><select class="form-select" id="court_id" name="court_id" required><option value="">Chọn sân</option><?php foreach ($courts as $court): ?><option value="<?= (int) $court['id'] ?>" data-rate="<?= e((string) $court['hourly_rate']) ?>" <?= (int) ($_POST['court_id'] ?? $existing['court_id'] ?? $timelineFields['court_id'] ?? 0) === (int) $court['id'] ? 'selected' : '' ?>><?= e($court['code']) ?> · <?= e($court['name']) ?> · <?= e(format_money($court['hourly_rate'])) ?>/giờ<?= (int) $court['is_active'] === 1 ? '' : ' (tạm ngừng)' ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-md-6"><label class="form-label" for="start_at">Bắt đầu</label><input class="form-control" id="start_at" name="start_at" type="datetime-local" step="1800" required value="<?= e($startValue) ?>"></div>
            <div class="col-12 col-md-6"><label class="form-label" for="end_at">Kết thúc</label><input class="form-control" id="end_at" name="end_at" type="datetime-local" step="1800" required value="<?= e($endValue) ?>"><div class="form-text">Chơi đến 24:00: chọn 00:00 ngày kế tiếp.</div></div>
            <?php if ($existing): ?><div class="col-12 col-md-6"><label class="form-label" for="status">Trạng thái</label><select class="form-select" id="status" name="status"><?php foreach (['awaiting_payment' => 'Chờ thanh toán', 'pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'completed' => 'Đã hoàn thành'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($_POST['status'] ?? $existing['status']) === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div><?php endif; ?>
            <div class="col-12"><label class="form-label" for="notes">Ghi chú</label><textarea class="form-control" id="notes" name="notes" rows="3" maxlength="1000"><?= e($_POST['notes'] ?? $existing['notes'] ?? '') ?></textarea></div>
        </div>
        <div class="rounded-3 bg-light p-3 mt-4" aria-live="polite">
            <div class="d-flex justify-content-between gap-3 mb-2"><span>Tiền sân trước ưu đãi</span><strong id="staffSubtotal">—</strong></div>
            <div class="d-flex justify-content-between gap-3 mb-2"><span id="staffDiscountLabel">Ưu đãi thành viên</span><strong id="staffDiscount" class="text-success">—</strong></div>
            <div class="d-flex justify-content-between gap-3 border-top pt-2"><span>Tiền sân dự kiến</span><strong id="staffTotal" class="text-success">Chọn khách, sân và thời gian</strong></div>
            <p class="small text-muted mb-0 mt-3"><?= $existing ? 'Khi sửa lịch của cùng khách, giữ hạng và tỷ lệ ưu đãi đã lưu. Đổi khách sẽ áp dụng hạng hiện tại của khách mới.' : 'Ưu đãi được áp dụng tự động theo hạng của khách khi tạo lượt đặt.' ?> Tiền dịch vụ tính riêng.</p>
        </div>
        <div class="mt-4 d-flex gap-2"><button class="btn btn-success" type="submit" <?= (!$customers || !$courts) ? 'disabled' : '' ?>><?= $existing ? 'Lưu thay đổi' : 'Tạo lượt đặt' ?></button><a class="btn btn-outline-secondary" href="<?= $existing ? 'booking_view.php?id=' . (int) $existing['id'] : 'bookings.php' ?>">Hủy</a></div>
    </form>
</div></section>
<script>
(() => {
    const customer = document.getElementById('customer_id');
    const court = document.getElementById('court_id');
    const start = document.getElementById('start_at');
    const end = document.getElementById('end_at');
    const subtotalOutput = document.getElementById('staffSubtotal');
    const discountOutput = document.getElementById('staffDiscount');
    const discountLabel = document.getElementById('staffDiscountLabel');
    const totalOutput = document.getElementById('staffTotal');
    const original = <?= json_encode($savedQuote, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const openingMinutes = <?= (int) substr(OPENING_TIME, 0, 2) * 60 + (int) substr(OPENING_TIME, 3, 2) ?>;
    const closingMinutes = <?= (int) substr(CLOSING_TIME, 0, 2) * 60 + (int) substr(CLOSING_TIME, 3, 2) ?>;
    if (!customer || !court || !start || !end || !totalOutput) return;
    const money = value => new Intl.NumberFormat('vi-VN').format(value) + ' ₫';
    function updateQuote() {
        const sameCustomer = original && Number(customer.value) === Number(original.customer_id);
        const sameCourt = original && Number(court.value) === Number(original.court_id);
        const selectedCustomer = customer.selectedOptions[0];
        const label = sameCustomer ? original.membership_label : (selectedCustomer?.dataset.membershipLabel || 'Khách thường');
        const percent = Number(sameCustomer ? original.discount_percent : (selectedCustomer?.dataset.discountPercent || 0));
        const rate = Number(sameCourt ? original.hourly_rate : (court.selectedOptions[0]?.dataset.rate || 0));
        const a = new Date(start.value);
        const b = new Date(end.value);
        const hours = (b - a) / 3600000;
        const opening = new Date(start.value.slice(0, 10) + 'T00:00');
        const closing = new Date(opening);
        opening.setMinutes(openingMinutes);
        closing.setMinutes(closingMinutes);
        discountLabel.textContent = 'Ưu đãi ' + label + ' (' + percent + '%)';
        if (!customer.value || rate <= 0 || !Number.isFinite(hours) || hours < 0.5 || hours * 2 % 1 !== 0 || a < opening || b > closing || ![0, 30].includes(a.getMinutes()) || ![0, 30].includes(b.getMinutes())) {
            subtotalOutput.textContent = '—';
            discountOutput.textContent = '—';
            totalOutput.textContent = 'Chọn khách, sân và thời gian';
            return;
        }
        let subtotal, discount, total;
        if (sameCustomer && sameCourt && start.value === original.start_at && end.value === original.end_at) {
            subtotal = Number(original.subtotal_amount);
            discount = Number(original.discount_amount);
            total = Number(original.total_amount);
        } else {
            subtotal = Math.round(rate * hours);
            discount = Math.round(subtotal * percent / 100);
            total = subtotal - discount;
        }
        subtotalOutput.textContent = money(subtotal);
        discountOutput.textContent = (discount > 0 ? '−' : '') + money(discount);
        totalOutput.textContent = money(total);
    }
    [customer, court, start, end].forEach(element => element.addEventListener('change', updateQuote));
    updateQuote();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
