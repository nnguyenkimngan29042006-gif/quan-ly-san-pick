<?php
require_once __DIR__ . '/bootstrap.php';
require_staff();

$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'pending';
if (!in_array($status, ['', 'pending', 'delivered', 'cancelled'], true)) {
    $status = 'pending';
}
$date = is_string($_GET['date'] ?? null) ? trim($_GET['date']) : '';
if ($date !== '' && !valid_date($date)) {
    $date = '';
}
$courtId = filter_var($_GET['court'] ?? 0, FILTER_VALIDATE_INT);
$courtId = $courtId && $courtId > 0 ? $courtId : 0;
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = $page && $page > 0 ? min($page, 1000000) : 1;
$filterParameters = ['status' => $status, 'date' => $date, 'court' => $courtId];
$filterUrl = 'service_orders.php?' . http_build_query($filterParameters + ['page' => $page]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    try {
        if (!$orderId || $orderId < 1) {
            throw new RuntimeException('Yêu cầu dịch vụ không hợp lệ.');
        }
        if ($action === 'deliver') {
            mark_service_delivered($pdo, $orderId, current_user());
            set_flash('success', 'Đã xác nhận phục vụ dịch vụ.');
        } elseif ($action === 'cancel') {
            cancel_service_order($pdo, $orderId, current_user());
            set_flash('success', 'Đã hủy yêu cầu dịch vụ, trả lượng hàng đã giữ và cập nhật số tiền của lượt đặt.');
        } else {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }
    } catch (PDOException $exception) {
        error_log('Service order update failed: ' . $exception->getMessage());
        set_flash('danger', 'Không thể cập nhật yêu cầu dịch vụ. Hãy tải lại trang và thử lại.');
    } catch (RuntimeException $exception) {
        set_flash('danger', $exception->getMessage());
    }
    redirect($filterUrl);
}

$where = [];
$parameters = [];
if ($status !== '') {
    $where[] = 'so.status = ?';
    $parameters[] = $status;
}
if ($date !== '') {
    $where[] = 'b.start_at >= ? AND b.start_at < DATE_ADD(?, INTERVAL 1 DAY)';
    array_push($parameters, $date, $date);
}
if ($courtId > 0) {
    $where[] = 'b.court_id = ?';
    $parameters[] = $courtId;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$statement = $pdo->prepare('SELECT COUNT(*) FROM service_orders so JOIN bookings b ON b.id = so.booking_id' . $whereSql);
$statement->execute($parameters);
$totalOrders = (int) $statement->fetchColumn();
$perPage = 30;
$totalPages = max(1, (int) ceil($totalOrders / $perPage));
$page = min($page, $totalPages);
$filterUrl = 'service_orders.php?' . http_build_query($filterParameters + ['page' => $page]);

$statement = $pdo->prepare(
    'SELECT so.*, b.start_at, b.end_at, b.status AS booking_status, c.code AS court_code, c.name AS court_name,
            cu.full_name AS customer_name, cu.phone, u.full_name AS requested_by_name, hu.full_name AS handled_by_name
     FROM service_orders so
     JOIN bookings b ON b.id = so.booking_id
     JOIN courts c ON c.id = b.court_id
     JOIN customers cu ON cu.id = b.customer_id
     JOIN users u ON u.id = so.created_by
     LEFT JOIN users hu ON hu.id = so.handled_by'
    . $whereSql . ' ORDER BY so.created_at DESC, so.id DESC LIMIT ? OFFSET ?'
);
$bindingIndex = 1;
foreach ($parameters as $parameter) {
    $statement->bindValue($bindingIndex++, $parameter, is_int($parameter) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$statement->bindValue($bindingIndex++, $perPage, PDO::PARAM_INT);
$statement->bindValue($bindingIndex, ($page - 1) * $perPage, PDO::PARAM_INT);
$statement->execute();
$orders = $statement->fetchAll();
$courts = $pdo->query('SELECT id, code, name FROM courts ORDER BY code')->fetchAll();
$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM service_orders WHERE status = 'pending'")->fetchColumn();

$pageTitle = 'Yêu cầu dịch vụ';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
    <div><h1>Yêu cầu dịch vụ <span class="badge text-bg-warning fs-6 align-middle"><?= $pendingCount ?> chờ phục vụ</span></h1><div class="text-muted">Tiếp nhận yêu cầu từ khách và cập nhật trạng thái phục vụ</div></div>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-success" href="inventory.php">Kho hàng</a><a class="btn btn-outline-success" href="services.php">Danh mục dịch vụ</a></div>
</div>
<div class="alert alert-light border">Tiền dịch vụ đang chờ hoặc đã phục vụ được cộng vào hóa đơn của lượt đặt. Hàng theo dõi kho được giữ khi khách gọi và xuất khỏi kho khi bấm <strong>Đã phục vụ</strong>. Hủy yêu cầu sẽ trả lượng hàng đã giữ.</div>
<section class="card">
    <div class="card-body border-bottom">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-12 col-md-3"><label class="form-label" for="status">Trạng thái dịch vụ</label><select class="form-select" id="status" name="status"><option value="" <?= $status === '' ? 'selected' : '' ?>>Tất cả</option><?php foreach (['pending', 'delivered', 'cancelled'] as $value): ?><option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e(service_status_label($value)) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-sm-6 col-md-3"><label class="form-label" for="date">Ngày sử dụng sân</label><input class="form-control" id="date" name="date" type="date" value="<?= e($date) ?>"></div>
            <div class="col-12 col-sm-6 col-md-3"><label class="form-label" for="court">Sân</label><select class="form-select" id="court" name="court"><option value="0">Tất cả sân</option><?php foreach ($courts as $court): ?><option value="<?= (int) $court['id'] ?>" <?= $courtId === (int) $court['id'] ? 'selected' : '' ?>><?= e($court['code']) ?> · <?= e($court['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-md-3 d-flex gap-2"><button class="btn btn-success" type="submit">Lọc yêu cầu</button><a class="btn btn-outline-secondary" href="service_orders.php">Đặt lại</a></div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Yêu cầu</th><th>Khách hàng</th><th>Sân / Lượt đặt</th><th>Dịch vụ</th><th>Thành tiền</th><th>Trạng thái / Thao tác</th></tr></thead>
            <tbody>
            <?php foreach ($orders as $order): ?>
                <tr>
                    <td><div class="fw-semibold">#<?= (int) $order['id'] ?></div><div class="small text-muted text-nowrap"><?= e(format_datetime($order['created_at'])) ?></div><div class="small text-muted">Gọi bởi <?= e($order['requested_by_name']) ?></div></td>
                    <td><div class="fw-semibold"><?= e($order['customer_name']) ?></div><div class="small text-muted"><?= e($order['phone']) ?></div></td>
                    <td><div><?= e($order['court_code']) ?> · <?= e($order['court_name']) ?></div><div class="small text-muted text-nowrap"><?= e(format_datetime($order['start_at'])) ?>–<?= e(format_booking_end_time($order['start_at'], $order['end_at'])) ?></div><?php if ((current_user()['role'] ?? '') === 'admin'): ?><a class="small" href="booking_view.php?id=<?= (int) $order['booking_id'] ?>">Lượt đặt #<?= (int) $order['booking_id'] ?></a><?php else: ?><span class="small text-muted">Lượt đặt #<?= (int) $order['booking_id'] ?></span><?php endif; ?><div class="small text-muted"><?= e(booking_status_label($order['booking_status'])) ?></div></td>
                    <td><div class="fw-semibold"><?= e($order['service_name']) ?></div><div class="small"><?= (int) $order['quantity'] ?> <?= e($order['unit']) ?> × <?= e(format_money($order['unit_price'])) ?></div><?php if ((int) $order['inventory_quantity'] > 0): ?><div class="small text-muted"><?= $order['status'] === 'pending' ? 'Đã giữ hàng trong kho' : ($order['status'] === 'delivered' ? 'Đã xuất kho' : 'Đã trả lượng hàng giữ') ?></div><?php endif; ?><?php if ($order['notes']): ?><div class="small text-muted mt-1"><?= nl2br(e($order['notes'])) ?></div><?php endif; ?></td>
                    <td class="fw-semibold text-nowrap"><?= e(format_money($order['total_amount'])) ?></td>
                    <td>
                        <span class="badge text-bg-<?= e(service_status_class($order['status'])) ?>"><?= e(service_status_label($order['status'])) ?></span>
                        <?php if ($order['handled_by_name']): ?><div class="small text-muted mt-1"><?= e($order['handled_by_name']) ?></div><?php endif; ?>
                        <?php if ($order['status'] === 'pending'): ?>
                            <form method="post" action="<?= e($filterUrl) ?>" class="d-flex flex-wrap gap-2 mt-2">
                                <?= csrf_field() ?><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <?php if (in_array($order['booking_status'], ['awaiting_payment', 'pending', 'confirmed'], true)): ?><button class="btn btn-sm btn-success" type="submit" name="action" value="deliver">Đã phục vụ</button><?php endif; ?>
                                <button class="btn btn-sm btn-outline-danger" type="submit" name="action" value="cancel">Hủy yêu cầu</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$orders): ?><tr><td colspan="6" class="text-center text-muted py-5">Không có yêu cầu phù hợp. Các dịch vụ khách gọi sẽ xuất hiện tại đây.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-body border-top d-flex flex-wrap justify-content-between gap-2 align-items-center">
        <div class="small text-muted"><?= $totalOrders ?> yêu cầu · Trang <?= $page ?>/<?= $totalPages ?></div>
        <?php if ($totalPages > 1): ?>
            <nav aria-label="Phân trang yêu cầu dịch vụ"><ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e('service_orders.php?' . http_build_query($filterParameters + ['page' => max(1, $page - 1)])) ?>">Trước</a></li>
                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e('service_orders.php?' . http_build_query($filterParameters + ['page' => min($totalPages, $page + 1)])) ?>">Sau</a></li>
            </ul></nav>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
