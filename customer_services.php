<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_customer();
require_once __DIR__ . '/includes/warehouse_service_sync.php';
sync_warehouse_catalog_services($pdo);

$customerId = (int) (current_user()['customer_id'] ?? 0);
if ($customerId < 1) {
    http_response_code(403);
    exit('Tài khoản chưa được liên kết với hồ sơ khách hàng.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    try {
        if (($_POST['action'] ?? null) !== 'order_service' || $bookingId < 1) {
            throw new RuntimeException('Hãy chọn lượt đặt sân trước khi gọi dịch vụ.');
        }
        order_service($pdo, $bookingId, current_user(), [
            'service_id' => $_POST['service_id'] ?? null,
            'quantity' => $_POST['quantity'] ?? null,
            'notes' => $_POST['notes'] ?? null,
            'request_key' => $_POST['request_key'] ?? null,
        ]);
        set_flash('success', 'Đã gửi yêu cầu dịch vụ. Bạn có thể theo dõi trong chi tiết lượt đặt.');
        redirect('my_booking.php?id=' . $bookingId);
    } catch (PDOException $exception) {
        error_log('Customer service catalogue action failed: ' . $exception->getMessage());
        set_flash('danger', 'Chưa thể gọi dịch vụ. Hãy tải lại trang và thử lại.');
    } catch (RuntimeException $exception) {
        set_flash('danger', $exception->getMessage());
    }
    redirect('customer_services.php' . ($bookingId > 0 ? '?booking_id=' . $bookingId : ''));
}

$bookingStatement = $pdo->prepare(
    "SELECT b.id, b.start_at, b.end_at, b.status, c.code AS court_code, c.name AS court_name
     FROM bookings b
     JOIN courts c ON c.id = b.court_id
     WHERE b.customer_id = ? AND b.status IN ('awaiting_payment', 'pending', 'confirmed') AND b.end_at > NOW()
     ORDER BY b.start_at ASC, b.id ASC"
);
$bookingStatement->execute([$customerId]);
$activeBookings = $bookingStatement->fetchAll();
$requestedBookingId = filter_var($_GET['booking_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$selectedBooking = null;
foreach ($activeBookings as $booking) {
    if ((int) $booking['id'] === $requestedBookingId) {
        $selectedBooking = $booking;
        break;
    }
}
if ($selectedBooking === null && $activeBookings) {
    $selectedBooking = $activeBookings[0];
}

$services = $pdo->query(
    'SELECT s.id, s.code, s.name, s.unit, s.price, s.description, s.track_stock, s.stock_quantity, s.stock_reserved,
            c.name AS category_name, p.allow_sale, p.allow_rent
     FROM services s
     LEFT JOIN warehouse_products p ON p.sku = s.code
     LEFT JOIN warehouse_categories c ON c.id = p.category_id
     WHERE s.is_active = 1 ORDER BY c.name, s.name, s.id'
)->fetchAll();
$recentStatement = $pdo->prepare(
    'SELECT so.id, so.booking_id, so.service_name, so.unit, so.quantity, so.total_amount, so.status, so.created_at,
            c.code AS court_code
     FROM service_orders so
     JOIN bookings b ON b.id = so.booking_id
     JOIN courts c ON c.id = b.court_id
     WHERE b.customer_id = ?
     ORDER BY so.created_at DESC, so.id DESC LIMIT 8'
);
$recentStatement->execute([$customerId]);
$recentOrders = $recentStatement->fetchAll();

$pageTitle = 'Dịch vụ cho khách';
require __DIR__ . '/includes/header.php';
?>
<div class="portal-page customer-services-page">
    <div class="portal-list-heading portal-page-heading">
        <div><span class="portal-kicker">DỊCH VỤ TẠI SÂN</span><h1>Chọn dịch vụ</h1><p>Xem giá, lượng hàng còn có thể gọi và gửi yêu cầu cho lượt đặt của bạn.</p></div>
        <a class="btn btn-outline-success" href="my_bookings.php">Lịch đặt của tôi</a>
    </div>

    <section class="portal-filter-panel customer-service-booking-picker">
        <div><span class="portal-kicker">BƯỚC 1</span><h2>Chọn lượt đặt sân</h2><p>Dịch vụ sẽ được tính vào hóa đơn của lượt đặt này.</p></div>
        <?php if ($activeBookings): ?>
            <form method="get" action="customer_services.php" class="portal-filter-form">
                <div><label class="form-label" for="booking_id">Lượt đặt đang hoạt động</label><select class="form-select" id="booking_id" name="booking_id">
                    <?php foreach ($activeBookings as $booking): ?>
                        <option value="<?= (int) $booking['id'] ?>" <?= (int) $booking['id'] === (int) $selectedBooking['id'] ? 'selected' : '' ?>>#<?= (int) $booking['id'] ?> · <?= e($booking['court_code']) ?> · <?= e(format_datetime($booking['start_at'])) ?></option>
                    <?php endforeach; ?>
                </select></div>
                <button class="btn btn-success" type="submit">Chọn lượt</button>
            </form>
        <?php else: ?>
            <a class="btn btn-success" href="explore.php">Đặt sân trước</a>
        <?php endif; ?>
    </section>

    <?php if ($selectedBooking): ?>
        <div class="customer-service-selected"><span>Đang gọi cho</span><strong>Lượt #<?= (int) $selectedBooking['id'] ?> · <?= e($selectedBooking['court_name']) ?> · <?= e(format_datetime($selectedBooking['start_at'])) ?></strong></div>
    <?php else: ?>
        <div class="alert alert-info">Bạn có thể xem dịch vụ bên dưới. Hãy đặt sân rồi quay lại để gửi yêu cầu.</div>
    <?php endif; ?>

    <div class="customer-service-section-heading"><div><span class="portal-kicker">BƯỚC 2</span><h2>Danh mục dịch vụ</h2></div><span><?= count($services) ?> dịch vụ</span></div>
    <?php if (!$services): ?>
        <section class="portal-empty"><div class="portal-empty-icon" aria-hidden="true">◇</div><h2>Chưa có dịch vụ</h2><p>Quản lý chưa mở dịch vụ nào để gọi trực tuyến.</p></section>
    <?php else: ?>
        <div class="customer-service-grid">
            <?php foreach ($services as $service):
                $tracksStock = (int) $service['track_stock'] === 1;
                $rentOnly = (int) ($service['allow_rent'] ?? 0) === 1 && (int) ($service['allow_sale'] ?? 0) === 0;
                $available = $tracksStock ? inventory_available($service) : null;
                $outOfStock = $available === 0;
                $canOrder = $selectedBooking !== null && !$outOfStock;
                $maxQuantity = $available === null ? 99 : min(99, $available);
                $serviceId = (int) $service['id'];
            ?>
                <article class="customer-service-card<?= $outOfStock ? ' customer-service-card--sold-out' : '' ?>">
                    <?php $productImage = warehouse_service_image((string) $service['code'], (string) $service['name']); ?>
                    <div class="customer-service-card-top">
                        <?php if ($productImage): ?><img class="customer-service-product-image" src="<?= e($productImage) ?>" alt="<?= e($service['name']) ?>" loading="lazy"><?php else: ?><span class="customer-service-mark" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($service['name'], 0, 1))) ?></span><?php endif; ?>
                        <div class="customer-service-product-meta"><?php if (!empty($service['category_name'])): ?><span class="customer-service-category"><?= e($service['category_name']) ?></span><?php endif; ?><span class="customer-service-code"><?= e($service['code']) ?></span></div>
                    </div>
                    <?php if ($outOfStock): ?><span class="customer-service-sold-out-badge">HẾT HÀNG</span><?php endif; ?>
                    <h3><?= e($service['name']) ?></h3>
                    <p class="customer-service-description"><?= e($service['description'] ?: 'Dịch vụ phục vụ tại sân pickleball.') ?></p>
                    <div class="customer-service-price"><strong><?= e(format_money($service['price'])) ?></strong><span><?= $rentOnly ? '/ giờ / ' . e($service['unit']) : '/ ' . e($service['unit']) ?></span></div>
                    <div class="customer-service-stock <?= $outOfStock ? 'customer-service-stock--empty' : '' ?>">
                        <?= $tracksStock ? ($outOfStock ? 'Đã hết hàng · chưa thể gọi' : 'Còn ' . $available . ' ' . e($service['unit']) . ' có thể gọi') : 'Đang nhận yêu cầu' ?>
                    </div>
                    <?php if ($selectedBooking): ?>
                        <form method="post" action="customer_services.php" class="customer-service-order-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="order_service">
                            <input type="hidden" name="booking_id" value="<?= (int) $selectedBooking['id'] ?>">
                            <input type="hidden" name="service_id" value="<?= $serviceId ?>">
                            <input type="hidden" name="request_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
                            <label for="service-quantity-<?= $serviceId ?>">Số lượng</label>
                            <input class="form-control" id="service-quantity-<?= $serviceId ?>" name="quantity" type="number" min="1" max="<?= max(1, $maxQuantity) ?>" step="1" value="1" required <?= $canOrder ? '' : 'disabled' ?>>
                            <label for="service-notes-<?= $serviceId ?>">Ghi chú (nếu có)</label>
                            <input class="form-control" id="service-notes-<?= $serviceId ?>" name="notes" maxlength="500" placeholder="Ví dụ: mang tới sân trước giờ chơi" <?= $canOrder ? '' : 'disabled' ?>>
                            <button class="btn btn-success" type="submit" <?= $canOrder ? '' : 'disabled' ?>><?= $canOrder ? 'Gọi dịch vụ' : 'Hết hàng · chưa thể gọi' ?></button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="portal-panel customer-service-recent">
        <div class="portal-panel-heading"><div><span class="portal-kicker">THEO DÕI</span><h2>Dịch vụ bạn đã gọi</h2></div></div>
        <?php if (!$recentOrders): ?>
            <div class="portal-empty-inline">Bạn chưa gửi yêu cầu dịch vụ nào.</div>
        <?php else: ?>
            <div class="portal-service-list">
                <?php foreach ($recentOrders as $order): ?>
                    <div class="portal-service-row"><div class="portal-service-row-main"><strong><?= e($order['service_name']) ?> <span>× <?= (int) $order['quantity'] ?> <?= e($order['unit']) ?></span></strong><small>Lượt #<?= (int) $order['booking_id'] ?> · <?= e($order['court_code']) ?> · <?= e(format_datetime($order['created_at'])) ?></small></div><div class="portal-service-row-end"><span class="badge text-bg-<?= e(service_status_class($order['status'])) ?>"><?= e(service_status_label($order['status'])) ?></span><strong><?= e(format_money($order['total_amount'])) ?></strong><a class="small" href="my_booking.php?id=<?= (int) $order['booking_id'] ?>">Xem lượt đặt</a></div></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
