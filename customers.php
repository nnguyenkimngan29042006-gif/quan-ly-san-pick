<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

$error = null;
$editing = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if (($_POST['action'] ?? '') !== 'save') {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($name === '' || $phone === '') {
            throw new RuntimeException('Họ tên và số điện thoại là bắt buộc.');
        }
        if (mb_strlen($name) > 150 || mb_strlen($phone) > 30 || ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190))) {
            throw new RuntimeException('Hãy kiểm tra độ dài họ tên, số điện thoại và định dạng email.');
        }
        if ($id) {
            $statement = $pdo->prepare('UPDATE customers SET full_name = ?, phone = ?, email = ?, notes = ? WHERE id = ?');
            $statement->execute([$name, $phone, $email ?: null, $notes ?: null, $id]);
        } else {
            $statement = $pdo->prepare('INSERT INTO customers (full_name, phone, email, notes) VALUES (?, ?, ?, ?)');
            $statement->execute([$name, $phone, $email ?: null, $notes ?: null]);
        }
        set_flash('success', $id ? 'Đã cập nhật khách hàng.' : 'Đã thêm khách hàng.');
        redirect('customers.php');
    } catch (PDOException $exception) {
        error_log('Customer save failed: ' . $exception->getMessage());
        $error = 'Không thể lưu khách hàng. Hãy thử lại.';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
if ($editId) {
    $statement = $pdo->prepare('SELECT * FROM customers WHERE id = ?');
    $statement->execute([$editId]);
    $editing = $statement->fetch() ?: null;
}
$search = trim((string) ($_GET['q'] ?? ''));
$statement = $pdo->prepare("
    SELECT cu.*, (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = cu.id) AS booking_count
    FROM customers cu
    WHERE (? = '' OR cu.full_name LIKE ? OR cu.phone LIKE ? OR cu.email LIKE ?)
    ORDER BY cu.full_name
");
$like = '%' . $search . '%';
$statement->execute([$search, $like, $like, $like]);
$customers = $statement->fetchAll();

$pageTitle = 'Khách hàng';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1>Khách hàng</h1><div class="text-muted">Danh bạ khách đặt sân</div></div></div>
<div class="row g-4">
    <div class="col-12 col-xl-4">
        <section class="card"><div class="card-body p-4">
            <h2 class="h5 mb-3"><?= $editing ? 'Cập nhật khách hàng' : 'Thêm khách hàng' ?></h2>
            <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="customers.php">
                <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
                <div class="mb-3"><label class="form-label" for="full_name">Họ tên</label><input class="form-control" id="full_name" name="full_name" maxlength="150" required value="<?= e($editing['full_name'] ?? $_POST['full_name'] ?? '') ?>"></div>
                <div class="mb-3"><label class="form-label" for="phone">Số điện thoại</label><input class="form-control" id="phone" name="phone" maxlength="30" required value="<?= e($editing['phone'] ?? $_POST['phone'] ?? '') ?>"></div>
                <div class="mb-3"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" maxlength="190" value="<?= e($editing['email'] ?? $_POST['email'] ?? '') ?>"></div>
                <div class="mb-3"><label class="form-label" for="notes">Ghi chú</label><textarea class="form-control" id="notes" name="notes" rows="2"><?= e($editing['notes'] ?? $_POST['notes'] ?? '') ?></textarea></div>
                <button class="btn btn-success" type="submit"><?= $editing ? 'Lưu thay đổi' : 'Thêm khách hàng' ?></button>
                <?php if ($editing): ?> <a class="btn btn-outline-secondary" href="customers.php">Hủy sửa</a><?php endif; ?>
            </form>
        </div></section>
    </div>
    <div class="col-12 col-xl-8">
        <section class="card">
            <div class="card-body border-bottom"><form class="row g-2" method="get"><div class="col"><input class="form-control" name="q" placeholder="Tìm theo tên, điện thoại hoặc email" value="<?= e($search) ?>"></div><div class="col-auto"><button class="btn btn-outline-success">Tìm kiếm</button></div></form></div>
            <div class="table-responsive"><table class="table table-hover mb-0">
                <thead><tr><th>Khách hàng</th><th>Điện thoại</th><th>Email</th><th>Lượt đặt</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($customers as $customer): ?>
                    <tr><td class="fw-semibold"><?= e($customer['full_name']) ?></td><td><?= e($customer['phone']) ?></td><td><?= e($customer['email'] ?: '—') ?></td><td><?= (int) $customer['booking_count'] ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="customers.php?edit=<?= (int) $customer['id'] ?>">Sửa</a></td></tr>
                <?php endforeach; ?>
                <?php if (!$customers): ?><tr><td colspan="5" class="text-center text-muted py-4">Không tìm thấy khách hàng.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </section>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
