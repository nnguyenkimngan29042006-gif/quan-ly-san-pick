<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

$date = (string) ($_GET['date'] ?? date('Y-m-d'));
if (!valid_date($date)) {
    $date = date('Y-m-d');
}
$courtId = filter_var($_GET['court_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$status = (string) ($_GET['status'] ?? '');
$statuses = ['awaiting_payment', 'pending', 'confirmed', 'completed', 'cancelled', 'expired'];
if ($status !== '' && !in_array($status, $statuses, true)) {
    $status = '';
}

// Timeline runs from 06:00 to 22:00. Bookings crossing midnight are clipped to this day.
$dayStart = new DateTimeImmutable($date . ' 06:00:00');
$dayEnd = new DateTimeImmutable($date . ' 22:00:00');
$timelineStart = 6 * 60;
$timelineEnd = 22 * 60;
$hourHeight = 64;
$totalTimelineHeight = ($timelineEnd - $timelineStart) / 60 * $hourHeight;

$courts = $pdo->query('SELECT id, code, name, is_active FROM courts ORDER BY code')->fetchAll();
$sql = "
    SELECT b.id, b.court_id, b.customer_id, b.start_at, b.end_at, b.status, b.total_amount,
           c.code AS court_code, c.name AS court_name, cu.full_name AS customer_name, cu.phone
    FROM bookings b
    JOIN courts c ON c.id = b.court_id
    JOIN customers cu ON cu.id = b.customer_id
    WHERE b.start_at < ? AND b.end_at > ?
";
$parameters = [$date . ' 22:00:00', $date . ' 06:00:00'];
if ($courtId) {
    $sql .= ' AND b.court_id = ?';
    $parameters[] = $courtId;
}
if ($status !== '') {
    $sql .= ' AND b.status = ?';
    $parameters[] = $status;
} else {
    $sql .= " AND b.status NOT IN ('cancelled', 'expired')";
}
$sql .= ' ORDER BY c.code, b.start_at';
$statement = $pdo->prepare($sql);
$statement->execute($parameters);
$bookings = $statement->fetchAll();
$grouped = [];
foreach ($bookings as $booking) {
    $grouped[(int) $booking['court_id']][] = $booking;
}

$visibleCourts = array_values(array_filter(
    $courts,
    static fn(array $court): bool => !$courtId || (int) $court['id'] === $courtId
));
$bookingCount = count($bookings);
$pageTitle = 'Lịch sân';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading schedule-page-heading">
    <div>
        <h1>Lịch đặt sân</h1>
        <div class="text-muted">Theo dõi lịch đặt theo từng sân và khung giờ</div>
    </div>
    <a class="btn btn-success" href="booking_form.php">＋ Tạo lượt đặt</a>
</div>

<section class="card schedule-filter-card mb-3">
    <div class="card-body">
        <form class="row g-2 align-items-end" method="get">
            <div class="col-12 col-sm-4 col-lg-3">
                <label class="form-label" for="date">Ngày xem lịch</label>
                <input class="form-control" id="date" name="date" type="date" value="<?= e($date) ?>">
            </div>
            <div class="col-12 col-sm-4 col-lg-3">
                <label class="form-label" for="court_id">Sân</label>
                <select class="form-select" id="court_id" name="court_id">
                    <option value="0">Tất cả sân</option>
                    <?php foreach ($courts as $court): ?>
                        <option value="<?= (int) $court['id'] ?>" <?= $courtId === (int) $court['id'] ? 'selected' : '' ?>><?= e($court['code']) ?> · <?= e($court['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-sm-4 col-lg-3">
                <label class="form-label" for="status">Trạng thái</label>
                <select class="form-select" id="status" name="status">
                    <option value="">Tất cả trạng thái</option>
                    <?php foreach ($statuses as $value): ?>
                        <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e(booking_status_label($value)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-auto"><button class="btn btn-outline-success w-100">Lọc lịch</button></div>
            <div class="col-6 col-lg-auto"><a class="btn btn-outline-secondary w-100" href="schedule.php">Đặt lại</a></div>
        </form>
    </div>
</section>

<div class="schedule-summary-row mb-3">
    <div><strong><?= count($visibleCourts) ?></strong><span>Sân hiển thị</span></div>
    <div><strong><?= $bookingCount ?></strong><span>Lượt đặt trong ngày</span></div>
    <div><strong><?= e(date('d/m/Y', strtotime($date))) ?></strong><span>Ngày đang xem</span></div>
</div>

<section class="card schedule-timeline-card">
    <div class="schedule-timeline-titlebar">
        <div>
            <h2>Lịch sân ngày <?= e(date('d/m/Y', strtotime($date))) ?></h2>
            <p>Khung giờ 06:00 – 22:00 · Nhấn vào lịch đặt để xem chi tiết</p>
        </div>
        <div class="schedule-count-pill"><?= $bookingCount ?> lượt đặt</div>
    </div>

    <?php if (!$visibleCourts): ?>
        <div class="schedule-empty">Chưa có sân trong hệ thống.</div>
    <?php else: ?>
        <div class="schedule-timeline-scroll" aria-label="Lịch đặt theo trục thời gian">
            <div class="schedule-timeline" style="--court-count: <?= count($visibleCourts) ?>; --hour-height: <?= $hourHeight ?>px; --timeline-height: <?= (int) $totalTimelineHeight ?>px;">
                <div class="schedule-corner">Thời gian</div>
                <?php foreach ($visibleCourts as $court): ?>
                    <div class="schedule-court-heading">
                        <strong><?= e($court['code']) ?></strong>
                        <span><?= e($court['name']) ?></span>
                        <?php if ((int) $court['is_active'] !== 1): ?><small class="schedule-court-paused">Tạm ngừng</small><?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <div class="schedule-time-axis" style="height: <?= (int) $totalTimelineHeight ?>px">
                    <?php for ($hour = 6; $hour <= 22; $hour++): ?>
                        <div class="schedule-time-label" style="top: <?= ($hour - 6) * $hourHeight ?>px"><?= sprintf('%02d:00', $hour) ?></div>
                    <?php endfor; ?>
                </div>

                <?php foreach ($visibleCourts as $court): ?>
                    <div class="schedule-court-lane" style="height: <?= (int) $totalTimelineHeight ?>px">
                        <?php foreach ($grouped[(int) $court['id']] ?? [] as $booking): ?>
                            <?php
                            $bookingStart = new DateTimeImmutable($booking['start_at']);
                            $bookingEnd = new DateTimeImmutable($booking['end_at']);
                            $visibleStart = $bookingStart < $dayStart ? $dayStart : $bookingStart;
                            $visibleEnd = $bookingEnd > $dayEnd ? $dayEnd : $bookingEnd;
                            $startMinutes = ((int) $visibleStart->format('H')) * 60 + (int) $visibleStart->format('i');
                            $endMinutes = ((int) $visibleEnd->format('H')) * 60 + (int) $visibleEnd->format('i');
                            $top = max(0, ($startMinutes - $timelineStart) / 60 * $hourHeight);
                            $height = max(34, ($endMinutes - $startMinutes) / 60 * $hourHeight - 5);
                            $statusClass = match ((string) $booking['status']) {
                                'confirmed' => 'is-confirmed',
                                'completed' => 'is-completed',
                                'awaiting_payment', 'pending' => 'is-pending',
                                default => 'is-other',
                            };
                            ?>
                            <a class="schedule-event <?= e($statusClass) ?>"
                               href="booking_view.php?id=<?= (int) $booking['id'] ?>"
                               style="top: <?= number_format($top, 2, '.', '') ?>px; height: <?= number_format($height, 2, '.', '') ?>px;"
                               title="<?= e($booking['customer_name']) ?> · <?= e(date('H:i', strtotime($booking['start_at']))) ?>–<?= e(date('H:i', strtotime($booking['end_at']))) ?>">
                                <span class="schedule-event-time"><?= e(date('H:i', strtotime($booking['start_at']))) ?> – <?= e(date('H:i', strtotime($booking['end_at']))) ?></span>
                                <strong><?= e($booking['customer_name']) ?></strong>
                                <span class="schedule-event-meta">Mã #<?= (int) $booking['id'] ?> · <?= e(booking_status_label($booking['status'])) ?></span>
                            </a>
                        <?php endforeach; ?>
                        <?php if ((int) $court['is_active'] !== 1): ?><div class="schedule-lane-paused">Sân đang tạm ngừng</div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="schedule-legend">
        <span><i class="legend-dot confirmed"></i> Đã xác nhận</span>
        <span><i class="legend-dot pending"></i> Chờ xác nhận / thanh toán</span>
        <span><i class="legend-dot completed"></i> Đã hoàn thành</span>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
