<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
if (current_user() !== null) {
    require_login();
}

$today = date('Y-m-d');
$dateInput = $_GET['date'] ?? $today;
$date = is_string($dateInput) && valid_date($dateInput) && $dateInput >= $today ? $dateInput : $today;
$day = new DateTimeImmutable($date);
$previousDate = $date > $today ? $day->modify('-1 day')->format('Y-m-d') : null;
$nextDate = $day->modify('+1 day')->format('Y-m-d');
$weekdayNames = ['Chủ nhật', 'Thứ hai', 'Thứ ba', 'Thứ tư', 'Thứ năm', 'Thứ sáu', 'Thứ bảy'];
$weekday = $weekdayNames[(int) $day->format('w')];
$displayDate = $day->format('d/m/Y');

$courtId = filter_var($_GET['court_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$courts = $pdo->query('SELECT id, code, name, court_type, hourly_rate FROM courts WHERE is_active = 1 ORDER BY code')->fetchAll();
$visibleCourts = array_values(array_filter(
    $courts,
    static fn (array $court): bool => $courtId === 0 || (int) $court['id'] === $courtId
));

$bookings = $pdo->prepare("
    SELECT id, court_id, start_at, end_at, status
    FROM bookings
    WHERE start_at < DATE_ADD(?, INTERVAL 1 DAY)
      AND end_at > ?
      AND status NOT IN ('cancelled', 'expired')
    ORDER BY court_id, start_at
");
$bookings->execute([$date, $date]);
$bookingsByCourt = [];
foreach ($bookings->fetchAll() as $booking) {
    $bookingsByCourt[(int) $booking['court_id']][] = $booking;
}

$openingMinutes = (int) substr(OPENING_TIME, 0, 2) * 60 + (int) substr(OPENING_TIME, 3, 2);
$closingMinutes = (int) substr(CLOSING_TIME, 0, 2) * 60 + (int) substr(CLOSING_TIME, 3, 2);
$gridStart = (int) ceil($openingMinutes / 30) * 30;
$gridEnd = (int) floor($closingMinutes / 30) * 30;
$slotCount = max(0, intdiv(max(0, $gridEnd - $gridStart), 30));
$now = date('Y-m-d H:i:s');
$role = current_user()['role'] ?? '';
$readOnly = $role === 'staff';
$actionPage = $role === 'admin' ? 'booking_form.php' : ($readOnly ? '' : 'reserve.php');
$timelineMembership = $role === 'customer'
    ? booking_membership($pdo, (int) current_user()['customer_id'])
    : ['membership_tier' => 'regular', 'membership_label' => 'Khách thường', 'discount_percent' => 0];

function timeline_clock(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

if (isset($_GET['slots'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    ob_start();
    require __DIR__ . '/includes/timeline_rows.php';
    $html = ob_get_clean();
    echo json_encode(['html' => $html], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}
$pageTitle = 'Lịch sân trực quan';
require __DIR__ . '/includes/header.php';
?>
<div class="timeline-page">
    <?php require __DIR__ . '/includes/sports_banner.php'; ?>
    <div class="venue-facts" aria-label="Thông tin nhanh">
        <div><span class="venue-fact-icon" aria-hidden="true">▦</span><span><strong><?= count($courts) ?> sân cùng một khu</strong><small>Chọn sân phù hợp với bạn</small></span></div>
        <div><span class="venue-fact-icon" aria-hidden="true">◷</span><span><strong><?= e(OPENING_TIME) ?>–<?= e(CLOSING_TIME) ?></strong><small>Đặt linh hoạt từ 30 phút</small></span></div>
        <div><span class="venue-fact-icon" aria-hidden="true">☆</span><span><strong>Ra sân, tích điểm</strong><small>Ưu đãi theo hạng thành viên</small></span></div>
    </div>
    <section class="booking-workspace" id="bookingPanel" aria-labelledby="bookingTitle">
    <section class="timeline-intro">
        <div>
            <span class="timeline-eyebrow">ĐẶT SÂN PICKLEBALL</span>
            <h1 id="bookingTitle"><?= $readOnly ? 'Xem lịch theo sân' : 'Lên lịch cho trận tới.' ?></h1>
            <p><?= $readOnly ? 'Nhân viên xem lịch; quản trị viên tạo và duyệt đặt sân.' : 'Chọn ngày, chạm giờ trống. Hẹn nhau trên sân!' ?></p>
        </div>
        <form method="get" action="explore.php" class="timeline-filter" aria-label="Chọn ngày và sân">
            <label for="timelineDate">Ngày chơi</label>
            <div class="timeline-date-controls">
                <?php if ($previousDate !== null): ?>
                    <a class="timeline-date-arrow" href="explore.php?date=<?= e($previousDate) ?>&amp;court_id=<?= (int) $courtId ?>" aria-label="Ngày trước">‹</a>
                <?php else: ?>
                    <span class="timeline-date-arrow timeline-date-arrow--disabled" aria-label="Đang là ngày hôm nay">‹</span>
                <?php endif; ?>
                <input type="date" name="date" id="timelineDate" min="<?= e($today) ?>" value="<?= e($date) ?>" required>
                <a class="timeline-date-arrow" href="explore.php?date=<?= e($nextDate) ?>&amp;court_id=<?= (int) $courtId ?>" aria-label="Ngày sau">›</a>
            </div>
            <label for="timelineCourt">Lọc sân</label>
            <div class="timeline-filter-bottom">
                <select id="timelineCourt" name="court_id">
                    <option value="0">Tất cả sân</option>
                    <?php foreach ($courts as $court): ?>
                        <option value="<?= (int) $court['id'] ?>" <?= (int) $court['id'] === $courtId ? 'selected' : '' ?>><?= e($court['code']) ?> · <?= e($court['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">Xem lịch</button>
            </div>
        </form>
    </section>
    <?php if ($role === '' || $role === 'customer'): ?>
        <ol class="booking-steps" aria-label="Các bước đặt sân">
            <li><span aria-hidden="true">01</span> Chọn sân &amp; giờ</li>
            <li><span aria-hidden="true">02</span> Quét QR, gửi ảnh</li>
            <li><span aria-hidden="true">03</span> Chờ quản lý xác nhận</li>
        </ol>
    <?php endif; ?>

    <?php if ($role === 'customer'): ?>
        <div class="alert alert-success py-2"><strong><?= e($timelineMembership['membership_label']) ?></strong> · <?= (int) $timelineMembership['discount_percent'] > 0 ? 'Giảm ' . (int) $timelineMembership['discount_percent'] . '% tiền thuê sân. Giá dự kiến bên dưới đã tính ưu đãi của bạn.' : 'Tích điểm từ tiền sân đã thanh toán để lên hạng Bạc và được giảm 5%.' ?> <a href="loyalty.php" class="alert-link">Xem quyền lợi</a></div>
    <?php endif; ?>

    <div class="timeline-toolbar">
        <div class="timeline-legend" aria-label="Chú giải trạng thái">
            <span><i class="timeline-key timeline-key--free" aria-hidden="true"></i>Trống</span>
            <span><i class="timeline-key timeline-key--awaiting" aria-hidden="true"></i>Chờ thanh toán</span>
            <span><i class="timeline-key timeline-key--pending" aria-hidden="true"></i>Chờ xác nhận</span>
            <span><i class="timeline-key timeline-key--booked" aria-hidden="true"></i>Đã xác nhận</span>
            <span><i class="timeline-key timeline-key--past" aria-hidden="true"></i>Đã qua</span>
            <span><i class="timeline-key timeline-key--selected" aria-hidden="true"></i>Đang chọn</span>
        </div>
        <a href="#courtPrices" class="timeline-price-link">Xem sân và bảng giá ↓</a>
    </div>

    <div class="timeline-heading">
        <div>
            <span class="timeline-kicker"><?= e($weekday) ?> · <?= e($displayDate) ?></span>
            <h2>Lịch trống theo sân</h2>
        </div>
        <span class="timeline-count"><i aria-hidden="true"></i> Cập nhật mỗi 10 giây · <?= count($visibleCourts) ?> sân</span>
    </div>
    <p class="timeline-help">Mỗi ô <strong>30 phút</strong> · Chạm để chọn, chạm lại để bỏ. Chọn các ô liền nhau trên cùng sân; vuốt ngang để xem thêm giờ.</p>

    <?php if (!$visibleCourts): ?>
        <section class="portal-empty">
            <div class="portal-empty-icon" aria-hidden="true"><?= pickleball_icon(48) ?></div>
            <h3>Chưa có sân phù hợp</h3>
            <p>Hãy chọn sân khác hoặc xem tất cả sân đang hoạt động.</p>
            <a class="btn btn-outline-success" href="explore.php?date=<?= e($date) ?>">Xem tất cả sân</a>
        </section>
    <?php elseif ($slotCount < 1): ?>
        <section class="portal-empty"><h3>Chưa có khung giờ đặt sân</h3><p>Hãy kiểm tra lại giờ hoạt động trong cấu hình.</p></section>
    <?php else: ?>
        <div class="timeline-jumps" aria-label="Chuyển nhanh trên bảng giờ">
            <button type="button" data-jump-minute="<?= $gridStart ?>">Đầu ngày</button>
            <button type="button" data-jump-minute="660">Trưa</button>
            <button type="button" data-jump-minute="900">Chiều</button>
            <button type="button" data-jump-minute="1140">Tối</button>
        </div>
        <div class="timeline-scroll" id="timelineScroll" tabindex="0" aria-label="Bảng lịch sân; cuộn ngang để xem các giờ tiếp theo">
            <table class="timeline-table" id="courtTimeline" style="--timeline-slots: <?= $slotCount ?>" data-date="<?= e($date) ?>" data-grid-start="<?= $gridStart ?>" data-action="<?= e($actionPage) ?>" data-read-only="<?= $readOnly ? '1' : '0' ?>" data-discount-percent="<?= (int) $timelineMembership['discount_percent'] ?>" data-membership-label="<?= e($timelineMembership['membership_label']) ?>">
                <caption class="visually-hidden">Lịch sân ngày <?= e($displayDate) ?>, <?= e(timeline_clock($gridStart)) ?> đến <?= e(timeline_clock($gridEnd)) ?>; mỗi ô là 30 phút.</caption>
                <colgroup><col class="timeline-court-column"><col span="<?= $slotCount ?>"></colgroup>
                <thead><tr>
                    <th class="timeline-court-heading" scope="col">Sân / Giờ</th>
                    <?php for ($index = 0; $index < $slotCount; $index++): ?>
                        <th class="timeline-time-heading" scope="col">
                            <span class="timeline-time-label"><?= e(timeline_clock($gridStart + $index * 30)) ?></span>
                            <?php if ($index === $slotCount - 1): ?><span class="timeline-time-end" aria-hidden="true"><?= e(timeline_clock($gridEnd)) ?></span><?php endif; ?>
                        </th>
                    <?php endfor; ?>
                </tr></thead>
                <tbody>
                    <?php require __DIR__ . '/includes/timeline_rows.php'; ?>
                </tbody>
            </table>
        </div>
        <section class="timeline-selection" id="timelineSelection" aria-live="polite">
            <div>
                <span class="timeline-selection-label">KHUNG GIỜ ĐANG CHỌN</span>
                <h3 id="timelineSelectionTitle">Chạm vào ô trống trên bảng</h3>
                <p id="timelineSelectionDetail">Mỗi ô là 30 phút. Chọn 1 ô trống để đặt 30 phút hoặc nhiều ô liền nhau trên cùng sân để chơi lâu hơn.</p>
                <p id="timelineSelectionDiscount" class="text-success mt-1"></p>
            </div>
            <div class="timeline-selection-actions">
                <strong id="timelineSelectionPrice" aria-label="Tiền sân dự kiến">—</strong>
                <a class="btn btn-success disabled" id="timelineContinue" <?= $readOnly ? 'hidden' : '' ?> aria-disabled="true" tabindex="-1">Tiếp tục đặt sân</a>
            </div>
        </section>
        <p class="portal-disclaimer">Giờ trống chỉ là thông tin tại thời điểm xem. Hệ thống kiểm tra lại khi gửi yêu cầu đặt sân.</p>
    <?php endif; ?>

    <noscript><p class="mt-3">Bật JavaScript để chọn giờ trên bảng, hoặc <a href="<?= e($actionPage) ?>?date=<?= e($date) ?>">mở biểu mẫu đặt sân</a>.</p></noscript>
    </section>

    <section class="timeline-prices" id="courtPrices">
        <div class="timeline-heading">
            <div><span class="timeline-kicker">KHU SÂN &amp; BẢNG GIÁ</span><h2>Chọn sân. Hẹn một trận hay.</h2></div>
            <span class="venue-price-note">Giá theo giờ · Có thể đặt 30 phút</span>
        </div>
        <?php if (!$courts): ?>
            <p>Chưa có sân đang hoạt động.</p>
        <?php else: ?>
            <div class="venue-showcase">
                <?php $courtPhoto = court_illustration(); ?>
                <figure class="court-photo venue-photo">
                    <div class="venue-photo-frame">
                        <img src="<?= e($courtPhoto['src']) ?>" alt="Ảnh tham khảo ba sân pickleball liền nhau trong cùng một khu" width="1920" height="1440" loading="lazy" decoding="async">
                        <span class="venue-photo-label">PICKLEBALL · CÙNG SÂN, CÙNG ĐAM MÊ</span>
                    </div>
                    <figcaption><?= court_photo_credit($courtPhoto) ?></figcaption>
                </figure>
                <div class="venue-court-list">
                    <?php foreach ($courts as $courtIndex => $court):
                        $courtPrice = booking_price($court['hourly_rate'], 60, $timelineMembership);
                        $halfHourPrice = booking_price($court['hourly_rate'], 30, $timelineMembership);
                    ?>
                        <article class="venue-court-card">
                            <span class="venue-court-number" aria-hidden="true"><?= sprintf('%02d', $courtIndex + 1) ?></span>
                            <div class="venue-court-info">
                                <span class="timeline-price-code"><?= e($court['code']) ?></span>
                                <h3><?= e($court['name']) ?></h3>
                                <p><?= e($court['court_type']) ?></p>
                                <?php if ((int) $timelineMembership['discount_percent'] > 0): ?><small class="venue-discount">Đã giảm <?= (int) $timelineMembership['discount_percent'] ?>% theo hạng <?= e($timelineMembership['membership_label']) ?></small><?php endif; ?>
                            </div>
                            <div class="venue-court-price">
                                <strong><?= e(format_money($courtPrice['total_amount'])) ?><small>/giờ</small></strong>
                                <span><?= e(format_money($halfHourPrice['total_amount'])) ?> / 30 phút</span>
                            </div>
                            <a class="venue-court-action" href="explore.php?date=<?= e($date) ?>&amp;court_id=<?= (int) $court['id'] ?>#bookingPanel" aria-label="Xem lịch <?= e($court['name']) ?>">Chọn sân <span aria-hidden="true">↗</span></a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>
    <?php if ($role === '' || $role === 'customer'): ?>
    <section class="venue-membership" aria-labelledby="venueMembershipTitle">
        <div><span class="timeline-kicker">CHƠI ĐỀU, THÊM QUYỀN LỢI</span><h2 id="venueMembershipTitle">Mỗi trận đấu, một bước lên hạng.</h2><p>Tích điểm từ tiền thuê sân đã thanh toán. Tài khoản mới bắt đầu ở hạng Khách thường.</p></div>
        <div class="venue-tier-list" aria-label="Mức giảm tiền sân theo hạng">
            <?php foreach (loyalty_tiers() as $tier): if ($tier['key'] === 'regular') continue; ?>
                <div class="venue-tier venue-tier--<?= e($tier['key']) ?>"><span><?= e($tier['label']) ?></span><strong>−<?= (int) $tier['discount_percent'] ?>%</strong><small>tiền thuê sân</small></div>
            <?php endforeach; ?>
        </div>
        <a href="<?= $role === 'customer' ? 'loyalty.php' : 'register.php' ?>" class="venue-membership-link"><?= $role === 'customer' ? 'Xem điểm & quyền lợi của bạn' : 'Đăng ký để tích điểm' ?> <span aria-hidden="true">↗</span></a>
    </section>
    <?php endif; ?>
    <div class="venue-contact"><div><strong>Cần tư vấn giờ chơi?</strong><span>Nhắn Zalo hoặc gọi để được hỗ trợ.</span></div><a href="https://zalo.me/0368667983" target="_blank" rel="noopener noreferrer">Tư vấn qua Zalo <span aria-hidden="true">↗</span></a><a href="tel:0368667983">0368 667 983</a></div>
</div>
<script src="assets/js/court-photos.js?v=<?= (int) filemtime(__DIR__ . '/assets/js/court-photos.js') ?>" defer></script>
<script src="assets/js/timeline.js?v=<?= (int) filemtime(__DIR__ . '/assets/js/timeline.js') ?>" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
