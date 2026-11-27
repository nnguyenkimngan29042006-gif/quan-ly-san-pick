<?php
require_once __DIR__ . '/bootstrap.php';
require_customer();

$customerId = (int) current_user()['customer_id'];
$summary = loyalty_customer_summary($pdo, $customerId);
$tier = $summary['tier'];
$statement = $pdo->prepare('SELECT COUNT(*) FROM loyalty_entries WHERE customer_id = ? AND (points_delta <> 0 OR eligible_amount > 0)');
$statement->execute([$customerId]);
$historyCount = (int) $statement->fetchColumn();
$pageCount = max(1, (int) ceil($historyCount / 20));
$page = max(1, min($pageCount, (int) (filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1)));
$history = loyalty_history($pdo, $customerId, 20, ($page - 1) * 20);
$pageTitle = 'Điểm và thẻ thành viên';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
    <div><h1>Điểm và thẻ thành viên</h1><p class="text-muted mb-0">Theo dõi điểm đã tích và mốc nâng hạng của bạn.</p></div>
    <a class="btn btn-success" href="explore.php">Đặt sân tích điểm</a>
</div>
<div class="row g-3 mb-4">
    <div class="col-12 col-lg-6">
        <section class="card h-100 border-success"><div class="card-body p-4">
            <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                <div><div class="text-muted small">Thẻ thành viên</div><h2 class="h4 mb-0"><?= e($summary['full_name']) ?></h2></div>
                <span class="badge bg-<?= e($tier['class']) ?> fs-6"><?= e($tier['label']) ?></span>
            </div>
            <div class="text-muted">Điểm hiện có</div>
            <div class="display-5 fw-bold text-success mb-3"><?= e(loyalty_format_points($summary['points_balance'])) ?> <span class="fs-6 fw-normal">điểm</span></div>
            <p class="fw-semibold text-success mb-3"><?= (int) $tier['discount_percent'] > 0 ? 'Giảm ' . (int) $tier['discount_percent'] . '% tiền thuê sân cho lượt đặt mới' : 'Đặt sân theo giá niêm yết; lên hạng Bạc để được giảm 5%' ?></p>
            <?php if ($tier['next']): ?>
                <div class="d-flex justify-content-between gap-3 small mb-2"><span>Chặng <?= e($tier['label']) ?> → <?= e($tier['next']['label']) ?></span><span><?= e(loyalty_format_points((int) $summary['points_balance'] - $tier['threshold'])) ?> / <?= e(loyalty_format_points($tier['next']['threshold'] - $tier['threshold'])) ?> điểm</span></div>
                <div class="progress mb-2" role="progressbar" aria-label="Tiến độ nâng hạng" aria-valuenow="<?= (int) $tier['progress'] ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width: <?= (int) $tier['progress'] ?>%"></div></div>
                <p class="mb-0 small">Tích thêm <strong><?= e(loyalty_format_points($tier['remaining'])) ?> điểm</strong> để lên hạng <?= e($tier['next']['label']) ?>.</p>
            <?php else: ?>
                <div class="alert alert-info mb-0">Bạn đã đạt hạng Kim cương — hạng thành viên cao nhất.</div>
            <?php endif; ?>
        </div></section>
    </div>
    <div class="col-12 col-lg-6">
        <section class="card h-100"><div class="card-body p-4">
            <h2 class="h5">Cách tích điểm</h2>
            <p class="fs-5 fw-semibold text-success mb-2">100.000đ tiền sân đã thanh toán = 100 điểm</p>
            <p class="text-muted">Cứ 1.000đ tiền thuê sân thực tế đã thu sau ưu đãi được cộng 1 điểm. Các lần thanh toán một phần của cùng lượt đặt được cộng dồn. Ảnh chuyển khoản cần được quản lý duyệt trước khi có điểm.</p>
            <dl class="row mb-0"><dt class="col-7 fw-normal">Điểm đã tích từ thuê sân</dt><dd class="col-5 text-end fw-semibold"><?= e(loyalty_format_points($summary['earned_points'])) ?></dd><dt class="col-7 fw-normal">Tiền sân đã ghi nhận</dt><dd class="col-5 text-end fw-semibold"><?= e(format_money($summary['court_paid'])) ?></dd></dl>
            <p class="small text-muted border-top pt-3 mb-0">Ưu đãi chỉ áp dụng tiền sân, không giảm giá dịch vụ. Hạng và mức giảm được lưu theo từng lượt đặt. Khoản thu được tính cho tiền sân trước; phần dịch vụ không cộng điểm. Hạng thẻ dựa trên điểm hiện có, gồm cả các điều chỉnh được quản lý ghi rõ lý do.</p>
        </div></section>
    </div>
</div>
<section class="mb-4" aria-labelledby="tier-heading">
    <h2 class="h5 mb-3" id="tier-heading">Mốc nâng hạng</h2>
    <div class="row g-3">
        <?php foreach (loyalty_tiers() as $level): ?>
            <div class="col-6 col-xl-3"><div class="card h-100 <?= $level['key'] === $tier['key'] ? 'border-success border-2' : '' ?>"><div class="card-body">
                <h3 class="h6"><?= e($level['label']) ?></h3>
                <p class="fw-bold mb-1">Từ <?= e(loyalty_format_points($level['threshold'])) ?> điểm</p>
                <p class="small text-success mb-2"><?= (int) $level['discount_percent'] > 0 ? 'Giảm ' . (int) $level['discount_percent'] . '% tiền thuê sân' : 'Giá thuê sân niêm yết' ?></p>
                <span class="small <?= $level['key'] === $tier['key'] ? 'text-success fw-semibold' : 'text-muted' ?>"><?= $level['key'] === $tier['key'] ? 'Hạng hiện tại của bạn' : ((int) $summary['points_balance'] >= $level['threshold'] ? 'Đã đạt mốc' : 'Mốc tiếp theo') ?></span>
            </div></div></div>
        <?php endforeach; ?>
    </div>
</section>
<section class="card">
    <div class="card-header bg-white py-3"><h2 class="h5 mb-0">Lịch sử điểm</h2></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Ngày ghi điểm</th><th>Nguồn điểm</th><th class="text-end">Thay đổi</th><th class="text-end">Số dư sau</th><th>Lý do</th></tr></thead>
        <tbody>
        <?php foreach ($history as $entry): ?>
            <tr>
                <td class="text-nowrap"><?= e(format_datetime($entry['created_at'])) ?></td>
                <td><?php if ($entry['entry_type'] === 'payment'): ?><a href="my_booking.php?id=<?= (int) $entry['booking_id'] ?>">Lượt đặt #<?= (int) $entry['booking_id'] ?></a><div class="small text-muted"><?= e(format_money($entry['eligible_amount'])) ?> tiền sân</div><?php else: ?>Quản lý điều chỉnh<?php endif; ?></td>
                <td class="text-end text-nowrap fw-semibold <?= (int) $entry['points_delta'] < 0 ? 'text-danger' : 'text-success' ?>"><?= (int) $entry['points_delta'] > 0 ? '+' : '' ?><?= e(loyalty_format_points($entry['points_delta'])) ?></td>
                <td class="text-end text-nowrap"><?= e(loyalty_format_points($entry['balance_after'])) ?></td>
                <td><?= e($entry['reason']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$history): ?><tr><td colspan="5" class="text-center text-muted py-4">Bạn chưa có điểm. Đặt sân và hoàn tất thanh toán để bắt đầu tích điểm.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php if ($pageCount > 1): ?><div class="card-footer d-flex justify-content-between align-items-center"><span class="small text-muted">Trang <?= $page ?> / <?= $pageCount ?></span><div class="d-flex gap-2"><?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="loyalty.php?page=<?= $page - 1 ?>">Trang trước</a><?php endif; ?><?php if ($page < $pageCount): ?><a class="btn btn-sm btn-outline-secondary" href="loyalty.php?page=<?= $page + 1 ?>">Trang sau</a><?php endif; ?></div></div><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
