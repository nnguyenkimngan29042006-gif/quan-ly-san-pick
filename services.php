<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_staff();
require_once __DIR__ . '/includes/warehouse_service_sync.php';
sync_warehouse_catalog_services($pdo);

$error = null;
$form = ['id' => 0, 'code' => '', 'name' => '', 'unit' => 'chai', 'price' => '', 'is_active' => 1, 'track_stock' => 1, 'description' => ''];
$textInput = static fn (array $input, string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $textInput($_POST, 'action');
    if ($action === 'save') {
        $form = [
            'id' => filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT),
            'code' => strtoupper($textInput($_POST, 'code')),
            'name' => $textInput($_POST, 'name'),
            'unit' => $textInput($_POST, 'unit'),
            'price' => $textInput($_POST, 'price'),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'track_stock' => isset($_POST['track_stock']) ? 1 : 0,
            'description' => $textInput($_POST, 'description'),
        ];
    }
    try {
        if ($action === 'set_active') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $active = filter_var($_POST['is_active'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1 || !in_array($active, [0, 1], true)) {
                throw new RuntimeException('Dịch vụ hoặc trạng thái không hợp lệ.');
            }
            $statement = $pdo->prepare('SELECT id FROM services WHERE id = ?');
            $statement->execute([$id]);
            if (!$statement->fetchColumn()) {
                throw new RuntimeException('Không tìm thấy dịch vụ.');
            }
            $statement = $pdo->prepare('UPDATE services SET is_active = ? WHERE id = ?');
            $statement->execute([$active, $id]);
            set_flash('success', $active ? 'Đã mở lại dịch vụ.' : 'Đã tạm ngừng dịch vụ.');
            redirect('services.php');
        }
        if ($action !== 'save') {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }
        $price = filter_var($form['price'], FILTER_VALIDATE_INT);
        if ($form['id'] === false || $form['id'] < 0
            || !preg_match('/^[A-Z0-9._-]{1,30}$/D', $form['code'])
            || $form['name'] === '' || mb_strlen($form['name']) > 120
            || $form['unit'] === '' || mb_strlen($form['unit']) > 30
            || $price === false || $price < 0 || $price > 100000000
            || mb_strlen($form['description']) > 1000) {
            throw new RuntimeException('Nhập mã dịch vụ gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới; tên tối đa 120 ký tự, đơn vị tối đa 30 ký tự và giá từ 0 đến 100.000.000 đồng.');
        }
        $pdo->beginTransaction();
        if ($form['id'] > 0) {
            $statement = $pdo->prepare('SELECT id, unit, track_stock, stock_quantity, stock_reserved FROM services WHERE id = ? FOR UPDATE');
            $statement->execute([$form['id']]);
            $existing = $statement->fetch();
            if (!$existing) {
                throw new RuntimeException('Không tìm thấy dịch vụ cần cập nhật.');
            }
            if ($form['track_stock'] === 0
                && ((int) $existing['stock_quantity'] > 0 || (int) $existing['stock_reserved'] > 0)) {
                throw new RuntimeException('Mặt hàng còn tồn kho hoặc đang giữ cho khách. Chỉ có thể tắt theo dõi khi đã hết hàng và không còn yêu cầu giữ hàng.');
            }
            if ($form['unit'] !== $existing['unit']
                && ((int) $existing['stock_quantity'] > 0 || (int) $existing['stock_reserved'] > 0)) {
                throw new RuntimeException('Không thể đổi đơn vị khi mặt hàng còn tồn kho hoặc đang giữ cho khách.');
            }
            if ($form['unit'] !== $existing['unit']) {
                $statement = $pdo->prepare('SELECT 1 FROM inventory_movements WHERE service_id = ? LIMIT 1');
                $statement->execute([$form['id']]);
                if ($statement->fetchColumn()) {
                    throw new RuntimeException('Mặt hàng đã có lịch sử nhập/xuất kho nên không thể đổi đơn vị. Hãy tạo mặt hàng mới với đơn vị mới.');
                }
            }
            $statement = $pdo->prepare('UPDATE services SET code = ?, name = ?, unit = ?, price = ?, is_active = ?, track_stock = ?, description = ? WHERE id = ?');
            $statement->execute([
                $form['code'], $form['name'], $form['unit'], $price, $form['is_active'], $form['track_stock'],
                $form['description'] !== '' ? $form['description'] : null, $form['id'],
            ]);
        } else {
            $statement = $pdo->prepare('INSERT INTO services (code, name, unit, price, is_active, track_stock, description) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([
                $form['code'], $form['name'], $form['unit'], $price, $form['is_active'], $form['track_stock'],
                $form['description'] !== '' ? $form['description'] : null,
            ]);
        }
        $pdo->commit();
        set_flash('success', $form['id'] > 0 ? 'Đã cập nhật dịch vụ. Giá và đơn vị của các yêu cầu cũ được giữ nguyên.' : 'Đã thêm dịch vụ mới. Mặt hàng theo dõi kho bắt đầu từ 0; vào Kho hàng để nhập số lượng thực tế.');
        redirect('services.php');
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
            $error = 'Mã dịch vụ này đã được sử dụng.';
        } else {
            error_log('Service save failed: ' . $exception->getMessage());
            $error = 'Không thể lưu dịch vụ. Hãy thử lại.';
        }
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    }
} elseif (isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    $statement = $pdo->prepare('SELECT * FROM services WHERE id = ?');
    $statement->execute([$editId && $editId > 0 ? $editId : 0]);
    $existingService = $statement->fetch();
    if (!$existingService) {
        set_flash('warning', 'Không tìm thấy dịch vụ cần chỉnh sửa.');
        redirect('services.php');
    }
    $form = $existingService;
    $form['price'] = (string) (int) $form['price'];
}

$q = $textInput($_GET, 'q');
if (mb_strlen($q) > 100) {
    $q = mb_substr($q, 0, 100);
}
$statement = $pdo->prepare('SELECT * FROM services WHERE code LIKE ? OR name LIKE ? ORDER BY is_active DESC, code');
$statement->execute(['%' . $q . '%', '%' . $q . '%']);
$services = $statement->fetchAll();

$pageTitle = 'Dịch vụ';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
    <div><h1>Dịch vụ tại sân</h1><div class="text-muted">Quản lý mặt hàng, giá bán và dịch vụ khách gọi cùng lượt đặt</div></div>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-success" href="warehouse.php">Kho hàng tổng hợp</a><a class="btn btn-outline-success" href="inventory.php">Kho dịch vụ</a><a class="btn btn-outline-success" href="service_orders.php">Yêu cầu phục vụ</a></div>
</div>
<div class="row g-4">
    <div class="col-12 col-xl-4">
        <section class="card"><div class="card-body p-4">
            <h2 class="h5 mb-3"><?= (int) $form['id'] > 0 ? 'Chỉnh sửa dịch vụ' : 'Thêm dịch vụ' ?></h2>
            <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="services.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
                <div class="mb-3"><label class="form-label" for="code">Mã dịch vụ</label><input class="form-control" id="code" name="code" maxlength="30" pattern="[A-Za-z0-9._-]{1,30}" required placeholder="NUOC_SUOI" value="<?= e($form['code']) ?>"></div>
                <div class="mb-3"><label class="form-label" for="name">Tên dịch vụ</label><input class="form-control" id="name" name="name" maxlength="120" required placeholder="Nước suối" value="<?= e($form['name']) ?>"></div>
                <div class="row g-3 mb-3">
                    <div class="col-5"><label class="form-label" for="unit">Đơn vị</label><input class="form-control" id="unit" name="unit" maxlength="30" required placeholder="chai" value="<?= e($form['unit']) ?>"></div>
                    <div class="col-7"><label class="form-label" for="price">Đơn giá bán (₫)</label><input class="form-control" id="price" name="price" type="number" min="0" max="100000000" step="1" required value="<?= e($form['price']) ?>"></div>
                </div>
                <div class="mb-3"><label class="form-label" for="description">Mô tả</label><textarea class="form-control" id="description" name="description" rows="3" maxlength="1000"><?= e($form['description'] ?? '') ?></textarea></div>
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="track_stock" name="track_stock" value="1" <?= (int) $form['track_stock'] === 1 ? 'checked' : '' ?>><label class="form-check-label" for="track_stock">Theo dõi tồn kho cho mặt hàng này</label></div>
                <p class="small text-muted">Bật cho hàng tiêu hao như nước, bóng pickleball. Bỏ chọn cho dịch vụ như thuê vợt pickleball. Số lượng chỉ được tăng bằng phiếu nhập kho.</p>
                <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= (int) $form['is_active'] === 1 ? 'checked' : '' ?>><label class="form-check-label" for="is_active">Cho phép khách gọi dịch vụ</label></div>
                <div class="d-flex gap-2"><button class="btn btn-success" type="submit"><?= (int) $form['id'] > 0 ? 'Lưu thay đổi' : 'Thêm dịch vụ' ?></button><?php if ((int) $form['id'] > 0): ?><a class="btn btn-outline-secondary" href="services.php">Hủy sửa</a><?php endif; ?></div>
            </form>
        </div></section>
    </div>
    <div class="col-12 col-xl-8">
        <section class="card">
            <div class="card-body border-bottom">
                <form method="get" class="d-flex gap-2">
                    <label class="visually-hidden" for="q">Tìm dịch vụ</label><input class="form-control" id="q" name="q" maxlength="100" placeholder="Tìm theo tên hoặc mã dịch vụ" value="<?= e($q) ?>">
                    <button class="btn btn-outline-success" type="submit">Tìm</button>
                    <?php if ($q !== ''): ?><a class="btn btn-outline-secondary" href="services.php">Xóa lọc</a><?php endif; ?>
                </form>
            </div>
            <div class="table-responsive"><table class="table table-hover mb-0">
                <thead><tr><th>Dịch vụ</th><th>Đơn giá</th><th>Tồn kho</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
                <tbody>
                <?php foreach ($services as $service): ?>
                    <tr>
                        <td><div class="fw-semibold"><?= e($service['name']) ?></div><div class="small text-muted"><?= e($service['code']) ?><?php if ($service['description']): ?> · <?= e($service['description']) ?><?php endif; ?></div></td>
                        <td class="text-nowrap"><?= e(format_money($service['price'])) ?><div class="small text-muted">/ <?= e($service['unit']) ?></div></td>
                        <td><?php if ((int) $service['track_stock'] === 1): ?><div class="fw-semibold <?= inventory_available($service) < 1 ? 'text-danger' : '' ?>">Còn <?= inventory_available($service) ?> <?= e($service['unit']) ?></div><div class="small text-muted">Trong kho <?= (int) $service['stock_quantity'] ?> · Giữ <?= (int) $service['stock_reserved'] ?></div><?php else: ?><span class="small text-muted">Không theo dõi kho</span><?php endif; ?></td>
                        <td><span class="badge text-bg-<?= (int) $service['is_active'] === 1 ? 'success' : 'secondary' ?>"><?= (int) $service['is_active'] === 1 ? 'Đang phục vụ' : 'Tạm ngừng' ?></span></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="services.php?edit=<?= (int) $service['id'] ?>">Sửa</a>
                            <?php if ((int) $service['track_stock'] === 1): ?><a class="btn btn-sm btn-outline-success" href="inventory.php?service=<?= (int) $service['id'] ?>">Nhập kho</a><?php endif; ?>
                            <form method="post" action="services.php" class="d-inline">
                                <?= csrf_field() ?><input type="hidden" name="action" value="set_active"><input type="hidden" name="id" value="<?= (int) $service['id'] ?>"><input type="hidden" name="is_active" value="<?= (int) $service['is_active'] === 1 ? 0 : 1 ?>">
                                <button class="btn btn-sm btn-outline-secondary" type="submit"><?= (int) $service['is_active'] === 1 ? 'Ngừng' : 'Mở lại' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$services): ?><tr><td colspan="5" class="text-center text-muted py-5">Chưa có dịch vụ phù hợp. Thêm dịch vụ để khách có thể gọi khi đặt sân.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </section>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
