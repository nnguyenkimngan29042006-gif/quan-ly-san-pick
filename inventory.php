<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_staff();

$textInput = static fn (array $input, string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
$serviceId = filter_var($_GET['service'] ?? 0, FILTER_VALIDATE_INT);
$serviceId = $serviceId && $serviceId > 0 ? $serviceId : 0;
$movementType = $textInput($_GET, 'type');
if (!in_array($movementType, ['', 'receive', 'reserve', 'release', 'issue'], true)) {
    $movementType = '';
}
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = $page && $page > 0 ? min($page, 1000000) : 1;
$error = null;
$form = [
    'service_id' => $serviceId, 'quantity' => '', 'unit_cost' => '', 'supplier' => '',
    'notes' => '', 'request_key' => bin2hex(random_bytes(16)),
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $form = [
        'service_id' => filter_var($_POST['service_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0,
        'quantity' => $textInput($_POST, 'quantity'),
        'unit_cost' => $textInput($_POST, 'unit_cost'),
        'supplier' => $textInput($_POST, 'supplier'),
        'notes' => $textInput($_POST, 'notes'),
        'request_key' => $textInput($_POST, 'request_key'),
    ];
    try {
        if ($textInput($_POST, 'action') !== 'receive') {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }
        $receiptId = receive_inventory($pdo, current_user(), $_POST);
        set_flash('success', 'Đã ghi nhận phiếu nhập #' . $receiptId . ' và cập nhật tồn kho.');
        redirect('inventory.php?service=' . (int) $form['service_id']);
    } catch (PDOException $exception) {
        error_log('Inventory receiving failed: ' . $exception->getMessage());
        $error = 'Không thể ghi nhận phiếu nhập. Hãy tải lại trang và thử lại.';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
    if (!preg_match('/^[a-f0-9]{32}$/D', $form['request_key'])) {
        $form['request_key'] = bin2hex(random_bytes(16));
    }
}

$stockServices = $pdo->query('SELECT id, code, name, unit, is_active, stock_quantity, stock_reserved FROM services WHERE track_stock = 1 ORDER BY code')->fetchAll();
$stockItemCount = count($stockServices);
$lowStockCount = 0;
$reservedItemCount = 0;
foreach ($stockServices as $service) {
    if (inventory_available($service) <= 5) {
        $lowStockCount++;
    }
    if ((int) $service['stock_reserved'] > 0) {
        $reservedItemCount++;
    }
}
$where = [];
$parameters = [];
if ($serviceId > 0) {
    $where[] = 'm.service_id = ?';
    $parameters[] = $serviceId;
}
if ($movementType !== '') {
    $where[] = 'm.movement_type = ?';
    $parameters[] = $movementType;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$statement = $pdo->prepare('SELECT COUNT(*) FROM inventory_movements m' . $whereSql);
$statement->execute($parameters);
$totalRows = (int) $statement->fetchColumn();
$perPage = 30;
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$statement = $pdo->prepare(
    'SELECT m.*, s.code, s.name, s.unit, u.full_name AS actor_name, so.booking_id
     FROM inventory_movements m
     JOIN services s ON s.id = m.service_id
     JOIN users u ON u.id = m.created_by
     LEFT JOIN service_orders so ON so.id = m.service_order_id'
    . $whereSql . ' ORDER BY m.created_at DESC, m.id DESC LIMIT ? OFFSET ?'
);
$bindingIndex = 1;
foreach ($parameters as $parameter) {
    $statement->bindValue($bindingIndex++, $parameter, is_int($parameter) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$statement->bindValue($bindingIndex++, $perPage, PDO::PARAM_INT);
$statement->bindValue($bindingIndex, ($page - 1) * $perPage, PDO::PARAM_INT);
$statement->execute();
$movements = $statement->fetchAll();
$historyServices = $pdo->query('SELECT id, code, name FROM services WHERE track_stock = 1 OR EXISTS (SELECT 1 FROM inventory_movements m WHERE m.service_id = services.id) ORDER BY code')->fetchAll();
$filterParameters = ['service' => $serviceId, 'type' => $movementType];

$pageTitle = 'Kho hàng';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
    <div><h1>Kho hàng</h1><div class="text-muted">Nhập hàng và theo dõi lượng trong kho, lượng đang giữ cho khách, lượng còn có thể gọi</div></div>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-success" href="services.php">Danh mục dịch vụ</a><a class="btn btn-outline-success" href="service_orders.php">Yêu cầu phục vụ</a></div>
</div>
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4"><div class="card"><div class="card-body"><div class="text-muted">Mặt hàng theo dõi kho</div><strong class="fs-3"><?= $stockItemCount ?></strong></div></div></div>
    <div class="col-12 col-md-4"><div class="card"><div class="card-body"><div class="text-muted">Sắp hết (còn không quá 5 đơn vị)</div><strong class="fs-3 text-warning"><?= $lowStockCount ?></strong></div></div></div>
    <div class="col-12 col-md-4"><div class="card"><div class="card-body"><div class="text-muted">Mặt hàng đang giữ cho khách</div><strong class="fs-3"><?= $reservedItemCount ?></strong></div></div></div>
</div>
<div class="row g-4 mb-4">
    <div class="col-12 col-xl-8">
        <section class="card">
            <div class="card-body border-bottom"><h2 class="h5 mb-1">Tồn kho từng mặt hàng</h2><p class="d-md-none small text-muted mb-2">Vuốt ngang bảng để xem đủ số lượng và nút nhập hàng.</p><p class="small text-muted mb-0">Còn có thể gọi = trong kho − đang giữ. Khách gọi hàng sẽ giữ số lượng; phục vụ thì xuất kho, hủy yêu cầu thì trả lại số lượng đã giữ.</p></div>
            <div class="table-responsive" tabindex="0" aria-label="Tồn kho từng mặt hàng; cuộn ngang để xem đủ các cột"><table class="table table-hover align-middle mb-0 inventory-stock-table">
                <thead><tr><th>Mặt hàng</th><th class="text-end">Tồn kho thực tế</th><th class="text-end">Đang giữ cho khách</th><th class="text-end">Còn có thể bán</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($stockServices as $service): ?>
                    <tr>
                        <td><strong><?= e($service['name']) ?></strong><div class="small text-muted"><?= e($service['code']) ?> · <?= e($service['unit']) ?><?= (int) $service['is_active'] === 0 ? ' · Tạm ngừng bán' : '' ?></div></td>
                        <td class="text-end text-nowrap"><strong class="fs-5"><?= (int) $service['stock_quantity'] ?></strong> <span class="small text-muted"><?= e($service['unit']) ?></span></td>
                        <td class="text-end text-nowrap"><?= (int) $service['stock_reserved'] ?> <span class="small text-muted"><?= e($service['unit']) ?></span></td>
                        <td class="text-end"><span class="badge text-bg-<?= inventory_available($service) === 0 ? 'danger' : (inventory_available($service) <= 5 ? 'warning' : 'success') ?>"><?= inventory_available($service) ?> <?= e($service['unit']) ?></span></td>
                        <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-success" href="inventory.php?service=<?= (int) $service['id'] ?>#receiveStock">Nhập hàng</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$stockServices): ?><tr><td colspan="5" class="text-center text-muted py-5">Chưa có mặt hàng theo dõi kho.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </section>
    </div>    <div class="col-12 col-xl-4">
        <section class="card" id="receiveStock"><div class="card-body p-4">
            <h2 class="h5">Tạo phiếu nhập kho</h2>
            <p class="small text-muted">Nhập đúng số lượng thực nhận. Giá nhập dùng để theo dõi chi phí hàng, không cộng vào doanh thu thu tiền của khách.</p>
            <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
            <?php if (!$stockServices): ?>
                <div class="alert alert-info">Chưa có mặt hàng theo dõi kho. Vào <a href="services.php">Dịch vụ</a>, bật <strong>Theo dõi tồn kho</strong> cho nước, bóng pickleball hoặc thêm mặt hàng mới rồi nhập số lượng thực tế.</div>
            <?php else: ?>
                <form method="post" action="inventory.php">
                    <?= csrf_field() ?><input type="hidden" name="action" value="receive"><input type="hidden" name="request_key" value="<?= e($form['request_key']) ?>">
                    <div class="mb-3"><label class="form-label" for="receive_service_id">Mặt hàng</label><select class="form-select" id="receive_service_id" name="service_id" required><option value="">Chọn mặt hàng</option><?php foreach ($stockServices as $service): ?><option value="<?= (int) $service['id'] ?>" <?= (int) $form['service_id'] === (int) $service['id'] ? 'selected' : '' ?>><?= e($service['code']) ?> · <?= e($service['name']) ?> (<?= e($service['unit']) ?>)</option><?php endforeach; ?></select></div>
                    <div class="mb-3"><label class="form-label" for="receive_quantity">Số lượng nhập</label><input class="form-control" id="receive_quantity" name="quantity" type="number" min="1" max="1000000" step="1" required value="<?= e($form['quantity']) ?>"></div>
                    <div class="mb-3"><label class="form-label" for="receive_unit_cost">Giá nhập / đơn vị (₫, tùy chọn)</label><input class="form-control" id="receive_unit_cost" name="unit_cost" type="number" min="0" max="100000000" step="1" value="<?= e($form['unit_cost']) ?>"></div>
                    <div class="mb-3"><label class="form-label" for="receive_supplier">Nhà cung cấp (tùy chọn)</label><input class="form-control" id="receive_supplier" name="supplier" maxlength="150" value="<?= e($form['supplier']) ?>"></div>
                    <div class="mb-3"><label class="form-label" for="receive_notes">Ghi chú / số hóa đơn (tùy chọn)</label><textarea class="form-control" id="receive_notes" name="notes" rows="2" maxlength="500"><?= e($form['notes']) ?></textarea></div>
                    <button class="btn btn-success w-100" type="submit">Ghi nhận nhập kho</button>
                </form>
            <?php endif; ?>
        </div></section>
    </div>

</div>
<section class="card">
    <div class="card-body border-bottom">
        <h2 class="h5 mb-3">Lịch sử nhập, giữ và xuất kho</h2>
        <form method="get" action="inventory.php" class="row g-3 align-items-end">
            <div class="col-12 col-md-5"><label class="form-label" for="history_service">Mặt hàng</label><select class="form-select" id="history_service" name="service"><option value="0">Tất cả mặt hàng</option><?php foreach ($historyServices as $service): ?><option value="<?= (int) $service['id'] ?>" <?= $serviceId === (int) $service['id'] ? 'selected' : '' ?>><?= e($service['code']) ?> · <?= e($service['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-md-4"><label class="form-label" for="history_type">Loại phiếu</label><select class="form-select" id="history_type" name="type"><option value="">Tất cả</option><?php foreach (['receive', 'reserve', 'release', 'issue'] as $type): ?><option value="<?= e($type) ?>" <?= $movementType === $type ? 'selected' : '' ?>><?= e(inventory_movement_label($type)) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-md-3 d-flex gap-2"><button class="btn btn-success" type="submit">Lọc</button><a class="btn btn-outline-secondary" href="inventory.php">Đặt lại</a></div>
        </form>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Phiếu / Thời điểm</th><th>Mặt hàng</th><th>Loại</th><th class="text-end">Số lượng</th><th>Sau thao tác</th><th>Giá nhập / Đơn vị</th><th>Người ghi / Ghi chú</th></tr></thead>
        <tbody>
        <?php foreach ($movements as $movement): ?>
            <tr>
                <td class="text-nowrap"><strong>#<?= (int) $movement['id'] ?></strong><div class="small text-muted"><?= e(format_datetime($movement['created_at'])) ?></div></td>
                <td><strong><?= e($movement['name']) ?></strong><div class="small text-muted"><?= e($movement['code']) ?></div><?php if ($movement['booking_id']): ?><?php if ((current_user()['role'] ?? '') === 'admin'): ?><a class="small" href="booking_view.php?id=<?= (int) $movement['booking_id'] ?>">Lượt đặt #<?= (int) $movement['booking_id'] ?></a><?php else: ?><span class="small text-muted">Lượt đặt #<?= (int) $movement['booking_id'] ?></span><?php endif; ?><?php endif; ?></td>
                <td><?= e(inventory_movement_label($movement['movement_type'])) ?></td>
                <td class="text-end text-nowrap fw-semibold"><?= (int) $movement['quantity'] ?> <?= e($movement['unit']) ?></td>
                <td class="small text-nowrap">Trong kho <?= (int) $movement['stock_after'] ?><br>Giữ <?= (int) $movement['reserved_after'] ?><br>Còn <?= max(0, (int) $movement['stock_after'] - (int) $movement['reserved_after']) ?></td>
                <td class="text-nowrap"><?= $movement['unit_cost'] === null ? '—' : e(format_money($movement['unit_cost'])) ?><?php if ($movement['supplier']): ?><div class="small text-muted"><?= e($movement['supplier']) ?></div><?php endif; ?></td>
                <td><div><?= e($movement['actor_name']) ?></div><?php if ($movement['notes']): ?><div class="small text-muted"><?= nl2br(e($movement['notes'])) ?></div><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$movements): ?><tr><td colspan="7" class="text-center text-muted py-5">Chưa có phiếu kho phù hợp.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <div class="card-body border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?= $totalRows ?> phiếu · Trang <?= $page ?>/<?= $totalPages ?></span>
        <?php if ($totalPages > 1): ?><nav aria-label="Phân trang phiếu kho"><ul class="pagination pagination-sm mb-0"><li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e('inventory.php?' . http_build_query($filterParameters + ['page' => max(1, $page - 1)])) ?>">Trước</a></li><li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e('inventory.php?' . http_build_query($filterParameters + ['page' => min($totalPages, $page + 1)])) ?>">Sau</a></li></ul></nav><?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
