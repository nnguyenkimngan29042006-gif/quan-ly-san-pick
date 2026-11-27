<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

$error = null;
$selectedId = max(0, (int) (filter_var($_GET['customer_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0));
$requestKey = bin2hex(random_bytes(16));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    verify_csrf();
    $selectedId = max(0, (int) (filter_var($_POST['customer_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0));
    $points = filter_var($_POST['points'] ?? null, FILTER_VALIDATE_INT);
    $direction = is_string($_POST['direction'] ?? null) ? $_POST['direction'] : '';
    $reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';
    $submittedKey = is_string($_POST['request_key'] ?? null) ? $_POST['request_key'] : '';
    if (preg_match('/^[a-f0-9]{32}$/D', $submittedKey)) {
        $requestKey = $submittedKey;
    }
    try {
        if ($points === false || $points < 1 || $points > 1000000 || !in_array($direction, ['add', 'subtract'], true)) {
            throw new RuntimeException('Chọn cộng hoặc trừ và nhập số điểm từ 1 đến 1.000.000.');
        }
        loyalty_adjust_points($pdo, $selectedId, current_user(), $direction === 'add' ? $points : -$points, $reason, $submittedKey);
        set_flash('success', 'Đã cập nhật điểm thành viên và lưu lịch sử điều chỉnh.');
        redirect('rewards.php?customer_id=' . $selectedId);
    } catch (PDOException $exception) {
        error_log('Loyalty adjustment failed: ' . $exception->getMessage());
        $error = 'Chưa thể cập nhật điểm. Hãy tải lại trang và thử lại.';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$q = mb_substr($q, 0, 150);
$tierFilter = is_string($_GET['tier'] ?? null) ? $_GET['tier'] : '';
$tierBounds = ['regular' => [0, 499], 'silver' => [500, 1999], 'gold' => [2000, 4999], 'diamond' => [5000, null]];
if (!isset($tierBounds[$tierFilter])) {
    $tierFilter = '';
}
$where = [];
$parameters = [];
if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(c.full_name LIKE ? ESCAPE '!' OR c.phone LIKE ? ESCAPE '!' OR u.username LIKE ? ESCAPE '!')";
    array_push($parameters, $like, $like, $like);
}
if ($tierFilter !== '') {
    $where[] = 'COALESCE(a.points_balance, 0) >= ?';
    $parameters[] = $tierBounds[$tierFilter][0];
    if ($tierBounds[$tierFilter][1] !== null) {
        $where[] = 'COALESCE(a.points_balance, 0) <= ?';
        $parameters[] = $tierBounds[$tierFilter][1];
    }
}
$joins = ' FROM customers c LEFT JOIN loyalty_accounts a ON a.customer_id = c.id LEFT JOIN users u ON u.customer_id = c.id';
$condition = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$statement = $pdo->prepare('SELECT COUNT(*)' . $joins . $condition);
$statement->execute($parameters);
$customerCount = (int) $statement->fetchColumn();
$pageCount = max(1, (int) ceil($customerCount / 25));
$page = max(1, min($pageCount, (int) (filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1)));
$statement = $pdo->prepare('SELECT c.id, c.full_name, c.phone, u.username, COALESCE(a.points_balance, 0) AS points_balance, COALESCE(a.earned_points, 0) AS earned_points'
    . $joins . $condition . ' ORDER BY points_balance DESC, c.id DESC LIMIT ? OFFSET ?');
foreach ($parameters as $index => $parameter) {
    $statement->bindValue($index + 1, $parameter, is_int($parameter) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$statement->bindValue(count($parameters) + 1, 25, PDO::PARAM_INT);
$statement->bindValue(count($parameters) + 2, ($page - 1) * 25, PDO::PARAM_INT);
$statement->execute();
$customers = $statement->fetchAll();
$selected = null;
$history = [];
$historyPageCount = 1;
$historyPage = 1;
if ($selectedId > 0) {
    try {
        $selected = loyalty_customer_summary($pdo, $selectedId);
        $statement = $pdo->prepare('SELECT COUNT(*) FROM loyalty_entries WHERE customer_id = ? AND (points_delta <> 0 OR eligible_amount > 0)');
        $statement->execute([$selectedId]);
        $historyPageCount = max(1, (int) ceil((int) $statement->fetchColumn() / 20));
        $historyPage = max(1, min($historyPageCount, (int) (filter_var($_GET['history_page'] ?? 1, FILTER_VALIDATE_INT) ?: 1)));
        $history = loyalty_history($pdo, $selectedId, 20, ($historyPage - 1) * 20);
    } catch (RuntimeException $exception) {
        $error = 'Không tìm thấy hồ sơ khách hàng đã chọn.';
    }
}
$baseQuery = ['q' => $q, 'tier' => $tierFilter, 'page' => $page];
$pageTitle = 'Điểm thưởng và thành viên';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1>Điểm thưởng và thành viên</h1><p class="text-muted mb-0">Theo dõi tiến độ thẻ và lịch sử điểm của khách hàng.</p></div></div>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="card mb-4"><div class="card-body">
    <form method="get" class="row g-3 align-items-end">
        <div class="col-12 col-md-6"><label class="form-label" for="q">Tìm khách hàng</label><input class="form-control" id="q" name="q" maxlength="150" value="<?= e($q) ?>" placeholder="Tên, số điện thoại hoặc tài khoản"></div>
        <div class="col-12 col-md-4"><label class="form-label" for="tier">Hạng thành viên</label><select class="form-select" id="tier" name="tier"><option value="">Tất cả hạng</option><?php foreach (loyalty_tiers() as $level): ?><option value="<?= e($level['key']) ?>" <?= $tierFilter === $level['key'] ? 'selected' : '' ?>><?= e($level['label']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12 col-md-2"><button class="btn btn-success w-100">Tìm kiếm</button></div>
    </form>
    <div class="small text-muted mt-3">Khách thường: 0–499 · Bạc: 500–1.999 · Vàng: 2.000–4.999 · Kim cương: từ 5.000 điểm. Ưu đãi tiền sân: Bạc 5%, Vàng 10%, Kim cương 18%. Cứ 1.000đ tiền sân thực thu sau ưu đãi được cộng 1 điểm; hạng dựa trên điểm hiện có.</div>
</div></section>
<section class="card mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between gap-2"><h2 class="h5 mb-0">Khách hàng</h2><span class="text-muted small"><?= $customerCount ?> kết quả</span></div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Khách hàng</th><th>Tài khoản</th><th>Hạng thẻ</th><th class="text-end">Điểm hiện có</th><th>Tiến độ nâng hạng</th><th></th></tr></thead><tbody>
    <?php foreach ($customers as $customer): $level = loyalty_tier((int) $customer['points_balance']); ?>
        <tr class="<?= $selectedId === (int) $customer['id'] ? 'table-success' : '' ?>">
            <td><strong><?= e($customer['full_name']) ?></strong><div class="small text-muted"><?= e($customer['phone']) ?></div></td>
            <td><?= e($customer['username'] ?? 'Chưa có tài khoản') ?></td>
            <td><span class="badge bg-<?= e($level['class']) ?>"><?= e($level['label']) ?></span><div class="small text-muted mt-1"><?= (int) $level['discount_percent'] > 0 ? 'Giảm ' . (int) $level['discount_percent'] . '% tiền sân' : 'Giá niêm yết' ?></div></td>
            <td class="text-end fw-semibold"><?= e(loyalty_format_points($customer['points_balance'])) ?></td>
            <td><?php if ($level['next']): ?><div class="small mb-1">Còn <?= e(loyalty_format_points($level['remaining'])) ?> điểm lên <?= e($level['next']['label']) ?></div><div class="progress" role="progressbar" aria-label="Tiến độ của <?= e($customer['full_name']) ?>" aria-valuenow="<?= (int) $level['progress'] ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width: <?= (int) $level['progress'] ?>%"></div></div><?php else: ?><span class="small text-info-emphasis">Đã đạt hạng cao nhất</span><?php endif; ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-success text-nowrap" href="rewards.php?<?= e(http_build_query(array_merge($baseQuery, ['customer_id' => (int) $customer['id']]))) ?>#customer-points">Xem điểm</a></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$customers): ?><tr><td colspan="6" class="text-center text-muted py-4">Không có khách hàng phù hợp.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if ($pageCount > 1): ?><div class="card-footer d-flex justify-content-between align-items-center"><span class="small text-muted">Trang <?= $page ?> / <?= $pageCount ?></span><div class="d-flex gap-2"><?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="rewards.php?<?= e(http_build_query(array_merge($baseQuery, ['page' => $page - 1]))) ?>">Trang trước</a><?php endif; ?><?php if ($page < $pageCount): ?><a class="btn btn-sm btn-outline-secondary" href="rewards.php?<?= e(http_build_query(array_merge($baseQuery, ['page' => $page + 1]))) ?>">Trang sau</a><?php endif; ?></div></div><?php endif; ?>
</section>
<?php if ($selected): $level = $selected['tier']; ?>
<section id="customer-points" class="mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><div><h2 class="h4 mb-1"><?= e($selected['full_name']) ?></h2><span class="text-muted"><?= e($selected['phone']) ?></span></div><span class="badge bg-<?= e($level['class']) ?> fs-6"><?= e($level['label']) ?></span></div>
    <div class="row g-3">
        <div class="col-12 col-lg-5"><div class="card h-100"><div class="card-body">
            <div class="text-muted">Điểm hiện có</div><div class="display-6 fw-bold text-success mb-3"><?= e(loyalty_format_points($selected['points_balance'])) ?></div>
            <p class="mb-2">Đã tích từ thuê sân: <strong><?= e(loyalty_format_points($selected['earned_points'])) ?> điểm</strong></p>
            <p class="mb-2">Tiền sân đã ghi nhận: <strong><?= e(format_money($selected['court_paid'])) ?></strong></p>
            <p class="mb-0 small text-muted"><?= $level['next'] ? 'Cần thêm ' . e(loyalty_format_points($level['remaining'])) . ' điểm để lên hạng ' . e($level['next']['label']) . '.' : 'Khách đã đạt hạng thành viên cao nhất.' ?></p>
        </div></div></div>
        <div class="col-12 col-lg-7"><div class="card h-100"><div class="card-body">
            <h3 class="h5">Điều chỉnh điểm</h3>
            <?php if (current_user()['role'] === 'admin'): ?>
                <form method="post" class="row g-3">
                    <?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= $selectedId ?>"><input type="hidden" name="request_key" value="<?= e($requestKey) ?>">
                    <div class="col-5"><label class="form-label" for="direction">Thao tác</label><select class="form-select" id="direction" name="direction"><option value="add" <?= ($_POST['direction'] ?? '') === 'add' ? 'selected' : '' ?>>Cộng điểm</option><option value="subtract" <?= ($_POST['direction'] ?? '') === 'subtract' ? 'selected' : '' ?>>Trừ điểm</option></select></div>
                    <div class="col-7"><label class="form-label" for="points">Số điểm</label><input class="form-control" id="points" name="points" type="number" min="1" max="1000000" step="1" required value="<?= e(is_scalar($_POST['points'] ?? null) ? $_POST['points'] : '') ?>"></div>
                    <div class="col-12"><label class="form-label" for="reason">Lý do (khách cũng xem được)</label><textarea class="form-control" id="reason" name="reason" rows="2" minlength="3" maxlength="500" required><?= e(is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '') ?></textarea></div>
                    <div class="col-12"><button class="btn btn-success">Lưu điều chỉnh</button><span class="small text-muted ms-2">Điểm và hạng thẻ được cập nhật ngay.</span></div>
                </form>
            <?php else: ?><p class="text-muted mb-0">Nhân viên được xem điểm và tiến độ. Quản trị viên thực hiện cộng hoặc trừ điểm với lý do được lưu trong lịch sử.</p><?php endif; ?>
        </div></div></div>
    </div>
</section>
<section class="card">
    <div class="card-header bg-white py-3"><h2 class="h5 mb-0">Lịch sử điểm của <?= e($selected['full_name']) ?></h2></div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Ngày ghi điểm</th><th>Nguồn</th><th class="text-end">Thay đổi</th><th class="text-end">Số dư sau</th><th>Người ghi nhận</th><th>Lý do</th></tr></thead><tbody>
    <?php foreach ($history as $entry): ?><tr>
        <td class="text-nowrap"><?= e(format_datetime($entry['created_at'])) ?></td>
        <td><?php if ($entry['entry_type'] === 'payment'): ?><a href="booking_view.php?id=<?= (int) $entry['booking_id'] ?>">Lượt đặt #<?= (int) $entry['booking_id'] ?></a><div class="small text-muted"><?= e(format_money($entry['eligible_amount'])) ?> tiền sân</div><?php else: ?>Điều chỉnh<?php endif; ?></td>
        <td class="text-end fw-semibold <?= (int) $entry['points_delta'] < 0 ? 'text-danger' : 'text-success' ?>"><?= (int) $entry['points_delta'] > 0 ? '+' : '' ?><?= e(loyalty_format_points($entry['points_delta'])) ?></td>
        <td class="text-end"><?= e(loyalty_format_points($entry['balance_after'])) ?></td>
        <td><?= e($entry['actor_name'] ?? 'Hệ thống') ?></td><td><?= e($entry['reason']) ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$history): ?><tr><td colspan="6" class="text-center text-muted py-4">Khách chưa có lịch sử điểm.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if ($historyPageCount > 1): ?><div class="card-footer d-flex justify-content-between align-items-center"><span class="small text-muted">Trang <?= $historyPage ?> / <?= $historyPageCount ?></span><div class="d-flex gap-2"><?php if ($historyPage > 1): ?><a class="btn btn-sm btn-outline-secondary" href="rewards.php?<?= e(http_build_query(array_merge($baseQuery, ['customer_id' => $selectedId, 'history_page' => $historyPage - 1]))) ?>#customer-points">Trang trước</a><?php endif; ?><?php if ($historyPage < $historyPageCount): ?><a class="btn btn-sm btn-outline-secondary" href="rewards.php?<?= e(http_build_query(array_merge($baseQuery, ['customer_id' => $selectedId, 'history_page' => $historyPage + 1]))) ?>#customer-points">Trang sau</a><?php endif; ?></div></div><?php endif; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
