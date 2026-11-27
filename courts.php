<?php
require_once __DIR__ . '/bootstrap.php';
require_staff();

$error = null;
$editing = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin(); // Nhân viên chỉ xem danh sách sân, không được thay đổi sân hoặc giá.
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'toggle') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) {
                throw new RuntimeException('Sân không hợp lệ.');
            }
            $statement = $pdo->prepare('UPDATE courts SET is_active = 1 - is_active WHERE id = ?');
            $statement->execute([$id]);
            set_flash('success', 'Đã cập nhật trạng thái sân.');
            redirect('courts.php');
        }

        if ($action !== 'save') {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $name = trim((string) ($_POST['name'] ?? ''));
        $type = trim((string) ($_POST['court_type'] ?? ''));
        $rate = filter_var($_POST['hourly_rate'] ?? null, FILTER_VALIDATE_INT);
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($code === '' || $name === '' || $type === '' || $rate === false || $rate <= 0) {
            throw new RuntimeException('Hãy nhập mã sân, tên sân, loại sân và giá thuê hợp lệ.');
        }
        if (mb_strlen($code) > 30 || mb_strlen($name) > 100 || mb_strlen($type) > 80) {
            throw new RuntimeException('Một trong các trường thông tin vượt quá độ dài cho phép.');
        }

        if ($id) {
            $statement = $pdo->prepare('UPDATE courts SET code = ?, name = ?, court_type = ?, hourly_rate = ?, is_active = ?, notes = ? WHERE id = ?');
            $statement->execute([$code, $name, $type, $rate, $isActive, $notes ?: null, $id]);
        } else {
            $statement = $pdo->prepare('INSERT INTO courts (code, name, court_type, hourly_rate, is_active, notes) VALUES (?, ?, ?, ?, ?, ?)');
            $statement->execute([$code, $name, $type, $rate, $isActive, $notes ?: null]);
        }
        set_flash('success', $id ? 'Đã cập nhật sân.' : 'Đã thêm sân mới.');
        redirect('courts.php');
    } catch (PDOException $exception) {
        if ((string) $exception->getCode() === '23000') {
            $error = 'Mã sân này đã được sử dụng.';
        } else {
            error_log('Court save failed: ' . $exception->getMessage());
            $error = 'Không thể lưu thông tin sân. Hãy thử lại.';
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$editId = current_user()['role'] === 'admin' ? filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) : null;
if ($editId) {
    $statement = $pdo->prepare('SELECT * FROM courts WHERE id = ?');
    $statement->execute([$editId]);
    $editing = $statement->fetch() ?: null;
}
$courts = $pdo->query("
    SELECT c.*, (SELECT COUNT(*) FROM bookings b WHERE b.court_id = c.id) AS booking_count
    FROM courts c ORDER BY c.code
")->fetchAll();

$pageTitle = 'Quản lý sân';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1>Quản lý sân</h1><div class="text-muted">Thông tin sân và giá thuê theo giờ</div></div></div>
<div class="row g-4">
    <?php if (current_user()['role'] === 'admin'): ?>
    <div class="col-12 col-xl-4">
        <section class="card form-card">
            <div class="card-body p-4">
                <h2 class="h5 mb-3"><?= $editing ? 'Cập nhật sân' : 'Thêm sân mới' ?></h2>
                <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
                <form method="post" action="courts.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
                    <div class="mb-3"><label class="form-label" for="code">Mã sân</label><input class="form-control" id="code" name="code" maxlength="30" required value="<?= e($editing['code'] ?? $_POST['code'] ?? '') ?>"></div>
                    <div class="mb-3"><label class="form-label" for="name">Tên sân</label><input class="form-control" id="name" name="name" maxlength="100" required value="<?= e($editing['name'] ?? $_POST['name'] ?? '') ?>"></div>
                    <div class="mb-3"><label class="form-label" for="court_type">Loại sân</label><input class="form-control" id="court_type" name="court_type" maxlength="80" placeholder="Pickleball trong nhà, ngoài trời" required value="<?= e($editing['court_type'] ?? $_POST['court_type'] ?? '') ?>"></div>
                    <div class="mb-3"><label class="form-label" for="hourly_rate">Giá thuê / giờ (₫)</label><input class="form-control" id="hourly_rate" name="hourly_rate" type="number" min="1" step="1" required value="<?= e($editing ? (int) $editing['hourly_rate'] : ($_POST['hourly_rate'] ?? '')) ?>"></div>
                    <div class="mb-3"><label class="form-label" for="notes">Ghi chú</label><textarea class="form-control" id="notes" name="notes" rows="2"><?= e($editing['notes'] ?? $_POST['notes'] ?? '') ?></textarea></div>
                    <div class="form-check mb-3"><input class="form-check-input" id="is_active" name="is_active" type="checkbox" value="1" <?= (int) ($editing['is_active'] ?? 1) === 1 ? 'checked' : '' ?>><label class="form-check-label" for="is_active">Đang hoạt động</label></div>
                    <button class="btn btn-success" type="submit"><?= $editing ? 'Lưu thay đổi' : 'Thêm sân' ?></button>
                    <?php if ($editing): ?> <a class="btn btn-outline-secondary" href="courts.php">Hủy sửa</a><?php endif; ?>
                </form>
            </div>
        </section>
    </div>
    <?php else: ?>
    <div class="col-12"><div class="alert alert-info">Bạn đang đăng nhập với quyền Nhân viên. Bạn có thể xem danh sách sân; chỉ Admin (Chủ sân) mới được thêm, sửa hoặc thay đổi giá sân.</div></div>
    <?php endif; ?>
    <div class="col-12 <?= current_user()['role'] === 'admin' ? 'col-xl-8' : '' ?>">
        <section class="card">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Mã sân</th><th>Tên sân</th><th>Loại</th><th>Giá/giờ</th><th>Trạng thái</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($courts as $court): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($court['code']) ?></td><td><?= e($court['name']) ?></td><td><?= e($court['court_type']) ?></td><td><?= e(format_money($court['hourly_rate'])) ?></td>
                            <td><span class="badge text-bg-<?= (int) $court['is_active'] === 1 ? 'success' : 'secondary' ?>"><?= (int) $court['is_active'] === 1 ? 'Hoạt động' : 'Tạm ngừng' ?></span></td>
                            <td class="text-end text-nowrap"><?php if (current_user()['role'] === 'admin'): ?><a class="btn btn-sm btn-outline-primary" href="courts.php?edit=<?= (int) $court['id'] ?>">Sửa</a>
                                <form method="post" action="courts.php" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $court['id'] ?>"><button class="btn btn-sm btn-outline-secondary" type="submit"><?= (int) $court['is_active'] === 1 ? 'Ngừng' : 'Mở lại' ?></button></form><?php else: ?><span class="text-muted small">Chỉ xem</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$courts): ?><tr><td colspan="6" class="text-center text-muted py-4">Chưa có sân nào.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
