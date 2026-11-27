<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$statement = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE DATE(start_at) = ? AND status NOT IN ('cancelled', 'expired')");
$statement->execute([$today]);
$todayBookings = (int) $statement->fetchColumn();
$activeCourts = (int) $pdo->query('SELECT COUNT(*) FROM courts WHERE is_active = 1')->fetchColumn();
$statement = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE paid_at >= ? AND paid_at < DATE_ADD(?, INTERVAL 1 DAY)');
$statement->execute([$today, $today]);
$todayRevenue = (float) $statement->fetchColumn();
$statement = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE paid_at >= ? AND paid_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)');
$statement->execute([$monthStart]);
$monthRevenue = (float) $statement->fetchColumn();
$statement = $pdo->prepare("
    SELECT b.id, b.start_at, b.end_at, b.status, c.name AS court_name, cu.full_name AS customer_name
    FROM bookings b
    JOIN courts c ON c.id = b.court_id
    JOIN customers cu ON cu.id = b.customer_id
    WHERE b.start_at >= NOW() AND b.status IN ('awaiting_payment', 'pending', 'confirmed')
    ORDER BY b.start_at
    LIMIT 8
");
$statement->execute();
$upcoming = $statement->fetchAll();

$pendingServices = (int) $pdo->query("SELECT COUNT(*) FROM service_orders WHERE status = 'pending'")->fetchColumn();
$pendingReceipts = (int) $pdo->query("SELECT COUNT(*) FROM payment_proofs WHERE status = 'pending'")->fetchColumn();
$lowStockItems = (int) $pdo->query('SELECT COUNT(*) FROM services WHERE track_stock = 1 AND is_active = 1 AND stock_quantity - stock_reserved <= 5')->fetchColumn();
$quickTasks = [
    ['count' => $pendingReceipts, 'title' => 'Duyệt chuyển khoản', 'hint' => 'Ảnh giao dịch chờ đối soát', 'href' => 'payment_proofs.php', 'tone' => 'payment'],
    ['count' => $pendingServices, 'title' => 'Yêu cầu dịch vụ', 'hint' => 'Đơn khách đang chờ phục vụ', 'href' => 'service_orders.php', 'tone' => 'service'],
    ['count' => $lowStockItems, 'title' => 'Kiểm tra kho hàng', 'hint' => 'Mặt hàng sắp hết hoặc hết', 'href' => 'inventory.php', 'tone' => 'stock'],
];
$pageTitle = 'Tổng quan';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
    <div>
        <h1>Tổng quan</h1>
        <div class="text-muted">Hoạt động sân pickleball · <?= e(date('d/m/Y')) ?></div>
    </div>
    <a class="btn btn-success" href="booking_form.php">＋ Tạo lượt đặt sân</a>
</div>

<section class="dashboard-tasks" aria-labelledby="dashboardTasksTitle">
    <div class="dashboard-section-title"><div><span class="dashboard-kicker">ĐIỀU HÀNH HÔM NAY</span><h2 id="dashboardTasksTitle">Việc cần xử lý</h2></div><span><?= $pendingReceipts + $pendingServices + $lowStockItems ?> việc cần kiểm tra</span></div>
    <div class="dashboard-task-grid">
        <?php foreach ($quickTasks as $task): ?>
            <a class="dashboard-task-card dashboard-task-card--<?= e($task['tone']) ?>" href="<?= e($task['href']) ?>">
                <span class="dashboard-task-icon" aria-hidden="true">
                    <?php if ($task['tone'] === 'payment'): ?>
                        <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 9h18M7 15h4"/></svg>
                    <?php elseif ($task['tone'] === 'service'): ?>
                        <svg viewBox="0 0 24 24"><path d="M9 3h6M10 3v4l-4 4v9h12v-9l-4-4V3M9 13h6M9 17h6"/></svg>
                    <?php else: ?>
                        <svg viewBox="0 0 24 24"><path d="M3 8 12 3l9 5v11l-9 4-9-4zM3 8l9 4 9-4M12 12v11"/></svg>
                    <?php endif; ?>
                </span>
                <span class="dashboard-task-main"><strong><?= (int) $task['count'] ?></strong><span><?= e($task['title']) ?></span><small><?= e($task['hint']) ?></small></span>
                <span class="dashboard-task-arrow" aria-hidden="true">↗</span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<section class="dashboard-metrics" aria-labelledby="dashboardMetricsTitle">
    <div class="dashboard-section-title"><div><span class="dashboard-kicker">SỐ LIỆU HOẠT ĐỘNG</span><h2 id="dashboardMetricsTitle">Nhịp sân hôm nay</h2></div><span><?= e(date('d/m/Y')) ?></span></div>
    <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card dashboard-stat-card"><div class="dashboard-stat-head"><span class="stat-label">Lượt đặt hôm nay</span><span aria-hidden="true">01 / 04</span></div><div class="stat-value"><?= $todayBookings ?></div><small>Lượt đang giữ lịch trong ngày</small></div></div>
    <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card dashboard-stat-card"><div class="dashboard-stat-head"><span class="stat-label">Sân đang hoạt động</span><span aria-hidden="true">02 / 04</span></div><div class="stat-value"><?= $activeCourts ?></div><small>Sân đang mở để nhận đặt lịch</small></div></div>
    <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card dashboard-stat-card"><div class="dashboard-stat-head"><span class="stat-label">Đã thu hôm nay</span><span aria-hidden="true">03 / 04</span></div><div class="stat-value fs-4"><?= e(format_money($todayRevenue)) ?></div><small>Thanh toán đã ghi nhận</small></div></div>
    <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card dashboard-stat-card"><div class="dashboard-stat-head"><span class="stat-label">Đã thu tháng này</span><span aria-hidden="true">04 / 04</span></div><div class="stat-value fs-4"><?= e(format_money($monthRevenue)) ?></div><small>Từ đầu tháng đến hiện tại</small></div></div>
    </div>
</section>

<section class="card">
    <div class="card-header bg-white border-0 pt-4 px-4 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0">Lượt đặt sắp tới</h2>
        <a href="bookings.php" class="btn btn-sm btn-outline-success">Xem tất cả</a>
    </div>
    <?php if (!$upcoming): ?>
        <div class="dashboard-empty"><span class="dashboard-empty-icon" aria-hidden="true"><?= pickleball_icon(56) ?></span><div><strong>Chưa có lượt đặt sắp tới</strong><p>Khi có khách đặt sân, lịch gần nhất sẽ xuất hiện tại đây.</p></div><a class="btn btn-outline-success" href="explore.php">Xem lịch sân</a></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Thời gian</th><th>Sân</th><th>Khách hàng</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($upcoming as $booking): ?>
                <tr>
                    <td><?= e(format_datetime($booking['start_at'])) ?>–<?= e(format_booking_end_time($booking['start_at'], $booking['end_at'])) ?></td>
                    <td><?= e($booking['court_name']) ?></td>
                    <td><?= e($booking['customer_name']) ?></td>
                    <td><span class="badge text-bg-<?= e(booking_status_class($booking['status'])) ?>"><?= e(booking_status_label($booking['status'])) ?></span></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="booking_view.php?id=<?= (int) $booking['id'] ?>">Chi tiết</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
