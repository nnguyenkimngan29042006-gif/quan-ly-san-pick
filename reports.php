<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();
require_once __DIR__ . '/includes/report_data.php';

$filters = report_filters($_GET);
$report = report_load($pdo, $filters);
$payments = $report['payments'];
$courts = $pdo->query('SELECT id, code, name FROM courts ORDER BY code')->fetchAll();
$methodNames = ['cash' => 'Tiền mặt', 'transfer' => 'Chuyển khoản', 'card' => 'Thẻ', 'other' => 'Khác'];
$periodNames = ['day' => 'Theo ngày', 'month' => 'Theo tháng', 'custom' => 'Khoảng ngày'];
$maxBucket = max(array_merge([1], array_column($report['buckets'], 'amount_cents')));
$pageTitle = 'Báo cáo doanh thu';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
    <div><h1>Báo cáo doanh thu</h1><p class="text-muted mb-0">Theo dõi số tiền đã thu theo ngày, tháng hoặc khoảng thời gian.</p></div>
</div>
<nav class="nav nav-pills gap-2 mb-3" aria-label="Loại báo cáo">
    <?php foreach ($periodNames as $value => $label): ?>
        <a class="nav-link <?= $filters['period'] === $value ? 'active bg-success' : 'text-success bg-white border' ?>"
           <?= $filters['period'] === $value ? 'aria-current="page"' : '' ?>
           href="reports.php?<?= e(report_query($filters, ['period' => $value])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<section class="card mb-4"><div class="card-body">
    <form class="row g-3 align-items-end" method="get">
        <input type="hidden" name="period" value="<?= e($filters['period']) ?>">
        <?php if ($filters['period'] === 'day'): ?>
            <div class="col-12 col-sm-6 col-xl-3"><label class="form-label" for="date">Ngày báo cáo</label><input class="form-control" id="date" name="date" type="date" required value="<?= e($filters['date']) ?>"></div>
        <?php elseif ($filters['period'] === 'month'): ?>
            <div class="col-12 col-sm-6 col-xl-3"><label class="form-label" for="month">Tháng báo cáo</label><input class="form-control" id="month" name="month" type="month" required value="<?= e($filters['month']) ?>"></div>
        <?php else: ?>
            <div class="col-12 col-sm-6 col-xl-2"><label class="form-label" for="start_date">Từ ngày</label><input class="form-control" id="start_date" name="start_date" type="date" required value="<?= e($filters['start_date']) ?>"></div>
            <div class="col-12 col-sm-6 col-xl-2"><label class="form-label" for="end_date">Đến ngày</label><input class="form-control" id="end_date" name="end_date" type="date" required value="<?= e($filters['end_date']) ?>"></div>
        <?php endif; ?>
        <div class="col-12 col-sm-6 col-xl-3"><label class="form-label" for="court_id">Sân</label><select class="form-select" id="court_id" name="court_id">
            <option value="0">Tất cả sân</option>
            <?php foreach ($courts as $court): ?><option value="<?= (int) $court['id'] ?>" <?= $filters['court_id'] === (int) $court['id'] ? 'selected' : '' ?>><?= e($court['code']) ?> · <?= e($court['name']) ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-12 col-sm-6 col-xl-3"><label class="form-label" for="method">Phương thức thu</label><select class="form-select" id="method" name="method">
            <option value="">Tất cả phương thức</option>
            <?php foreach ($methodNames as $value => $label): ?><option value="<?= e($value) ?>" <?= $filters['method'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div>
        <?php if ($filters['period'] === 'custom'): ?>
            <div class="col-12 col-sm-6 col-xl-2"><label class="form-label" for="group">Tổng hợp</label><select class="form-select" id="group" name="group"><option value="day" <?= $filters['group'] === 'day' ? 'selected' : '' ?>>Theo ngày</option><option value="month" <?= $filters['group'] === 'month' ? 'selected' : '' ?>>Theo tháng</option></select></div>
        <?php else: ?><input type="hidden" name="group" value="day"><?php endif; ?>
        <div class="col-auto"><button class="btn btn-success" type="submit">Xem báo cáo</button></div>
    </form>
</div></section>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <p class="mb-0 text-muted"><?= e(date('d/m/Y', strtotime($filters['start_date']))) ?> – <?= e(date('d/m/Y', strtotime($filters['end_date']))) ?> · Tính theo thời điểm thu tiền</p>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-sm btn-outline-success" href="reports_export.php?<?= e(report_query($filters, ['format' => 'summary'])) ?>">CSV tổng hợp</a>
        <a class="btn btn-sm btn-outline-secondary" href="reports_export.php?<?= e(report_query($filters, ['format' => 'detail'])) ?>">CSV chi tiết</a>
    </div>
</div>
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4"><div class="stat-card"><div class="stat-label">Tổng tiền đã thu</div><div class="stat-value"><?= e(format_money($report['total'])) ?></div></div></div>
    <div class="col-6 col-md-4"><div class="stat-card"><div class="stat-label">Số giao dịch</div><div class="stat-value"><?= count($payments) ?></div></div></div>
    <div class="col-6 col-md-4"><div class="stat-card"><div class="stat-label">Lượt đặt có thanh toán</div><div class="stat-value"><?= (int) $report['booking_count'] ?></div></div></div>
</div>
<div class="row g-3 mb-4">
    <?php foreach ($methodNames as $method => $label): ?>
        <div class="col-6 col-xl-3"><div class="card h-100"><div class="card-body"><div class="small text-muted mb-1"><?= e($label) ?></div><div class="fw-semibold"><?= e(format_money($report['by_method'][$method] / 100)) ?></div></div></div></div>
    <?php endforeach; ?>
</div>
<?php if ($filters['period'] !== 'day'): ?>
<section class="card mb-4">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between gap-2"><h2 class="h6 mb-0">Tổng hợp theo <?= $filters['group'] === 'month' ? 'tháng' : 'ngày' ?></h2><span class="small text-muted">Hiển thị các kỳ có phát sinh thu tiền</span></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th><?= $filters['group'] === 'month' ? 'Tháng' : 'Ngày' ?></th><th class="text-end">Giao dịch</th><th class="text-end">Doanh thu</th><th class="d-none d-sm-table-cell" style="width:35%">Mức thu</th></tr></thead>
        <tbody>
        <?php foreach ($report['buckets'] as $bucket): ?>
            <tr><td><?= e(report_period_label($bucket['period'], $filters['group'])) ?></td><td class="text-end"><?= (int) $bucket['count'] ?></td><td class="text-end fw-semibold"><?= e(format_money($bucket['amount_cents'] / 100)) ?></td><td class="d-none d-sm-table-cell"><div class="progress" role="img" aria-label="<?= e(format_money($bucket['amount_cents'] / 100)) ?>" style="height:10px"><div class="progress-bar bg-success" style="width:<?= round($bucket['amount_cents'] / $maxBucket * 100, 2) ?>%"></div></div></td></tr>
        <?php endforeach; ?>
        <?php if (!$report['buckets']): ?><tr><td colspan="4" class="text-center text-muted py-4">Chưa có khoản thu trong kỳ này.</td></tr><?php endif; ?>
        </tbody>
        <tfoot><tr><th>Tổng cộng</th><th class="text-end"><?= count($payments) ?></th><th class="text-end"><?= e(format_money($report['total'])) ?></th><th class="d-none d-sm-table-cell"></th></tr></tfoot>
    </table></div>
</section>
<?php endif; ?>
<details class="card" <?= $filters['period'] === 'day' ? 'open' : '' ?>>
    <summary class="card-header bg-white fw-semibold">Chi tiết <?= count($payments) ?> giao dịch</summary>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Ngày thu</th><th>Lượt đặt</th><th>Sân</th><th>Khách hàng</th><th>Phương thức</th><th>Mã giao dịch</th><th>Người ghi nhận</th><th class="text-end">Số tiền</th></tr></thead>
        <tbody><?php foreach ($payments as $payment): ?>
            <tr><td class="text-nowrap"><?= e(format_datetime($payment['paid_at'])) ?></td><td><a href="booking_view.php?id=<?= (int) $payment['booking_id'] ?>">#<?= (int) $payment['booking_id'] ?></a></td><td><?= e($payment['court_code']) ?> · <?= e($payment['court_name']) ?></td><td><?= e($payment['customer_name']) ?></td><td><?= e($methodNames[$payment['method']] ?? 'Khác') ?></td><td><?= e($payment['reference'] ?: '—') ?></td><td><?= e($payment['staff_name']) ?></td><td class="text-end text-nowrap"><?= e(format_money($payment['amount'])) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$payments): ?><tr><td colspan="8" class="text-center text-muted py-4">Không có thanh toán trong kỳ này.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</details>
<?php require __DIR__ . '/includes/footer.php'; ?>
