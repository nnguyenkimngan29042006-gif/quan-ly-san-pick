<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_admin();
$filter = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'pending';
if (!in_array($filter, ['pending', 'approved', 'rejected', 'all'], true)) {
    $filter = 'pending';
}
$bookingFilter = filter_var($_GET['booking_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $proofId = filter_var($_POST['proof_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $note = is_string($_POST['review_note'] ?? null) ? $_POST['review_note'] : '';
    try {
        if ($action === 'approve' && ($_POST['received_confirmed'] ?? '') !== '1') {
            throw new RuntimeException('Vui lòng xác nhận đã đối chiếu giao dịch và nhận đúng số tiền trước khi duyệt.');
        }
        $result = review_payment_proof($pdo, $proofId, current_user(), $action, $note);
        if ($result['already_reviewed']) {
            set_flash('info', 'Ảnh thanh toán này đã được xử lý trước đó. Không ghi nhận thêm khoản thanh toán.');
        } elseif ($action === 'reject') {
            set_flash('success', 'Đã từ chối ảnh thanh toán và gửi lý do cho khách. Khách có thể gửi lại ảnh đúng.');
        } else {
            set_flash('success', 'Đã duyệt và ghi nhận tiền chuyển khoản.' . ($result['confirmed'] ? ' Lượt đặt sân đã được xác nhận.' : ''));
        }
    } catch (PDOException $exception) {
        error_log('Payment proof review failed: ' . $exception->getMessage());
        set_flash('danger', 'Chưa thể xử lý ảnh thanh toán. Hãy tải lại trang và thử lại.');
    } catch (RuntimeException $exception) {
        set_flash('danger', $exception->getMessage());
    }
    redirect('payment_proofs.php?status=' . $filter . ($bookingFilter ? '&booking_id=' . $bookingFilter : ''));
}
$where = [];
$parameters = [];
if ($filter !== 'all') {
    $where[] = 'pp.status = ?';
    $parameters[] = $filter;
}
if ($bookingFilter > 0) {
    $where[] = 'pp.booking_id = ?';
    $parameters[] = $bookingFilter;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStatement = $pdo->prepare('SELECT COUNT(*) FROM payment_proofs pp' . $whereSql);
$countStatement->execute($parameters);
$count = (int) $countStatement->fetchColumn();
$pageSize = 20;
$page = min($page, max(1, (int) ceil($count / $pageSize)));
$statement = $pdo->prepare('SELECT pp.*, b.status AS booking_status, b.start_at, b.end_at, b.total_amount AS court_amount,
    c.name AS court_name, cu.full_name AS customer_name, cu.phone, submitter.full_name AS submitter_name, reviewer.full_name AS reviewer_name,
    COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.booking_id = b.id), 0) AS paid_amount,
    b.total_amount + COALESCE((SELECT SUM(o.total_amount) FROM service_orders o WHERE o.booking_id = b.id AND o.status <> \'cancelled\'), 0) AS bill_total
    FROM payment_proofs pp JOIN bookings b ON b.id = pp.booking_id JOIN courts c ON c.id = b.court_id
    JOIN customers cu ON cu.id = b.customer_id JOIN users submitter ON submitter.id = pp.submitted_by
    LEFT JOIN users reviewer ON reviewer.id = pp.reviewed_by' . $whereSql . ' ORDER BY pp.id DESC LIMIT ? OFFSET ?');
foreach ($parameters as $index => $parameter) {
    $statement->bindValue($index + 1, $parameter, is_int($parameter) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$statement->bindValue(count($parameters) + 1, $pageSize, PDO::PARAM_INT);
$statement->bindValue(count($parameters) + 2, ($page - 1) * $pageSize, PDO::PARAM_INT);
$statement->execute();
$proofs = $statement->fetchAll();
$pageTitle = 'Duyệt thanh toán';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1>Duyệt thanh toán đặt sân</h1><div class="text-muted">Xem ảnh khách gửi, đối chiếu tiền thực nhận rồi xác nhận thanh toán và sân.</div></div><a class="btn btn-outline-secondary" href="bookings.php">Danh sách đặt sân</a></div>
<form method="get" action="payment_proofs.php" class="card card-body mb-4"><div class="row g-3 align-items-end"><div class="col-12 col-md-4"><label for="proof_status" class="form-label">Trạng thái ảnh</label><select id="proof_status" name="status" class="form-select"><?php foreach (['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối', 'all' => 'Tất cả'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $filter === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div><div class="col-12 col-md-4"><label for="proof_booking" class="form-label">Mã lượt đặt</label><input id="proof_booking" name="booking_id" type="number" min="1" class="form-control" value="<?= $bookingFilter ?: '' ?>" placeholder="Ví dụ: 12"></div><div class="col-12 col-md-4"><button type="submit" class="btn btn-primary">Lọc ảnh thanh toán</button></div></div></form>
<p class="text-muted small"><?= $count ?> ảnh thanh toán · Trang <?= $page ?></p>
<?php if (!$proofs): ?><div class="card card-body text-center text-muted py-5">Không có ảnh thanh toán theo bộ lọc.</div><?php endif; ?>
<div class="d-grid gap-4">
<?php foreach ($proofs as $proof): $due = max(0, (float) $proof['bill_total'] - (float) $proof['paid_amount']); ?>
<section class="card"><div class="card-body p-4"><div class="row g-4">
    <div class="col-12 col-md-4 col-xl-3"><a href="payment_proof_image.php?id=<?= (int) $proof['id'] ?>" target="_blank" rel="noopener"><img src="payment_proof_image.php?id=<?= (int) $proof['id'] ?>" alt="Ảnh chuyển khoản khách gửi cho lượt đặt <?= (int) $proof['booking_id'] ?>" class="img-fluid rounded border w-100" style="height:300px;object-fit:contain;background:#f7faf8" loading="lazy"></a><a href="payment_proof_image.php?id=<?= (int) $proof['id'] ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary w-100 mt-2">Xem ảnh đầy đủ</a></div>
    <div class="col-12 col-md-8 col-xl-9">
        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start"><div><h2 class="h4"><a href="booking_view.php?id=<?= (int) $proof['booking_id'] ?>">Lượt đặt #<?= (int) $proof['booking_id'] ?></a> · <?= e($proof['court_name']) ?></h2><p class="mb-1"><?= e($proof['customer_name']) ?> · <?= e($proof['phone']) ?></p><p class="small text-muted"><?= e(format_datetime($proof['start_at'])) ?> – <?= e(format_booking_end_time($proof['start_at'], $proof['end_at'])) ?> · <?= e(booking_status_label($proof['booking_status'])) ?></p></div><span class="badge text-bg-<?= e(payment_proof_status_class($proof['status'])) ?>"><?= e(payment_proof_status_label($proof['status'])) ?></span></div>
        <div class="row g-3 bg-light rounded-3 p-2 mb-3"><div class="col-12 col-sm-4"><small class="text-muted d-block">Khách khai đã chuyển</small><strong class="fs-5"><?= e(format_money($proof['amount'])) ?></strong></div><div class="col-6 col-sm-4"><small class="text-muted d-block">Còn phải thu</small><strong><?= e(format_money($due)) ?></strong></div><div class="col-6 col-sm-4"><small class="text-muted d-block">Nội dung chuyển khoản</small><strong><?= e(payment_proof_reference((int) $proof['booking_id'])) ?></strong></div></div>
        <p class="small text-muted">Ảnh #<?= (int) $proof['id'] ?> · Gửi lúc <?= e(format_datetime($proof['created_at'])) ?><?php if ($proof['reviewed_at']): ?> · Duyệt bởi <?= e($proof['reviewer_name'] ?? '') ?> lúc <?= e(format_datetime($proof['reviewed_at'])) ?><?php endif; ?></p>
        <?php if ($proof['review_note']): ?><p class="small mb-3"><strong>Ghi chú xử lý:</strong> <?= e($proof['review_note']) ?></p><?php endif; ?>
        <?php if ($proof['status'] === 'pending'): ?>
            <div class="alert alert-info small">Chỉ duyệt sau khi đã đối chiếu giao dịch trong tài khoản nhận tiền. Khi khoản đã duyệt đủ tiền sân, lượt đặt tự chuyển sang Đã xác nhận.</div>
            <div class="row g-3">
                <div class="col-12 col-lg-6"><form method="post" action="payment_proofs.php?status=<?= e($filter) ?><?= $bookingFilter ? '&amp;booking_id=' . $bookingFilter : '' ?>"><?= csrf_field() ?><input type="hidden" name="proof_id" value="<?= (int) $proof['id'] ?>"><input type="hidden" name="action" value="approve"><div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="received_confirmed" value="1" id="received_<?= (int) $proof['id'] ?>" required><label class="form-check-label small" for="received_<?= (int) $proof['id'] ?>">Tôi đã đối chiếu và nhận đúng <?= e(format_money($proof['amount'])) ?></label></div><button type="submit" class="btn btn-success" <?= booking_closed($proof['booking_status']) || (float) $proof['amount'] > $due + 0.009 ? 'disabled' : '' ?>>Duyệt thanh toán</button></form></div>
                <div class="col-12 col-lg-6"><form method="post" action="payment_proofs.php?status=<?= e($filter) ?><?= $bookingFilter ? '&amp;booking_id=' . $bookingFilter : '' ?>"><?= csrf_field() ?><input type="hidden" name="proof_id" value="<?= (int) $proof['id'] ?>"><input type="hidden" name="action" value="reject"><label for="reject_note_<?= (int) $proof['id'] ?>" class="form-label small">Lý do từ chối để khách gửi lại</label><input id="reject_note_<?= (int) $proof['id'] ?>" name="review_note" class="form-control mb-3" maxlength="500" placeholder="Ví dụ: chưa thấy giao dịch, ảnh thiếu thông tin" required><button type="submit" class="btn btn-outline-danger">Từ chối ảnh</button></form></div>
            </div>
        <?php endif; ?>
    </div>
</div></div></section>
<?php endforeach; ?>
</div>
<?php if ($count > $pageSize): $base = 'payment_proofs.php?status=' . $filter . ($bookingFilter ? '&booking_id=' . $bookingFilter : ''); ?>
<nav aria-label="Phân trang ảnh thanh toán" class="d-flex gap-2 mt-4"><?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="<?= e($base . '&page=' . ($page - 1)) ?>">Trang trước</a><?php endif; ?><?php if ($page * $pageSize < $count): ?><a class="btn btn-outline-secondary" href="<?= e($base . '&page=' . ($page + 1)) ?>">Trang sau</a><?php endif; ?></nav>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
