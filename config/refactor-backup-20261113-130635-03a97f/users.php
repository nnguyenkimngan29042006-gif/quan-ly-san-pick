<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

$error = null;
$editId = filter_var($_GET['edit'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $editId = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
}
$values = ['id' => 0, 'username' => '', 'full_name' => '', 'phone' => '', 'email' => '', 'role' => 'staff', 'is_active' => 1];
if ($editId > 0) {
    $statement = $pdo->prepare('SELECT u.id, u.username, u.full_name, u.role, u.is_active, c.phone, c.email FROM users u LEFT JOIN customers c ON c.id = u.customer_id WHERE u.id = ?');
    $statement->execute([$editId]);
    $row = $statement->fetch();
    if (!$row) {
        http_response_code(404);
        exit('Không tìm thấy tài khoản.');
    }
    $values = $row;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_role') {
    verify_csrf();
    $newRole = is_string($_POST['role'] ?? null) ? trim($_POST['role']) : '';
    try {
        if ($editId <= 0 || !in_array($newRole, ['admin', 'staff', 'customer'], true)) {
            throw new RuntimeException('Hãy chọn tài khoản và vai trò hợp lệ.');
        }
        if ($editId === (int) current_user()['id'] && $newRole !== 'admin') {
            throw new RuntimeException('Không thể hạ quyền tài khoản đang sử dụng.');
        }
        $pdo->beginTransaction();
        $lockedAccounts = $pdo->query('SELECT id, role, is_active, customer_id FROM users ORDER BY id FOR UPDATE')->fetchAll();
        $existing = null;
        $activeAdmins = 0;
        $actingAdminIsActive = false;
        foreach ($lockedAccounts as $account) {
            if ((int) $account['id'] === (int) current_user()['id'] && $account['role'] === 'admin' && (int) $account['is_active'] === 1) {
                $actingAdminIsActive = true;
            }
            if ($account['role'] === 'admin' && (int) $account['is_active'] === 1) {
                $activeAdmins++;
            }
            if ((int) $account['id'] === $editId) {
                $existing = $account;
            }
        }
        if (!$actingAdminIsActive) {
            throw new RuntimeException('Quyền quản trị của bạn đã thay đổi. Vui lòng tải lại trang.');
        }
        if ($existing === null) {
            throw new RuntimeException('Tài khoản không còn tồn tại.');
        }
        if ($newRole === 'customer' && $existing['customer_id'] === null) {
            throw new RuntimeException('Tài khoản này chưa có hồ sơ khách. Hãy mở Sửa quyền và nhập số điện thoại trước.');
        }
        if ($existing['role'] === 'admin' && (int) $existing['is_active'] === 1
            && $newRole !== 'admin' && $activeAdmins <= 1) {
            throw new RuntimeException('Cần giữ ít nhất một quản trị viên đang hoạt động.');
        }
        $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$newRole, $editId]);
        $pdo->commit();
        set_flash('success', 'Đã cập nhật quyền truy cập của tài khoản.');
        redirect('users.php');
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Account role change failed: ' . $exception->getMessage());
        $error = 'Không thể đổi quyền tài khoản. Hãy thử lại sau.';
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'change_role') {
    verify_csrf();
    foreach (['username', 'full_name', 'phone', 'email', 'role'] as $field) {
        $values[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
    }
    $values['id'] = $editId;
    $values['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    try {
        if (($_POST['action'] ?? '') !== 'save' || !preg_match('/^[A-Za-z0-9._-]{3,60}$/D', $values['username'])
            || $values['full_name'] === '' || mb_strlen($values['full_name']) > 150
            || !in_array($values['role'], ['admin', 'staff', 'customer'], true)) {
            throw new RuntimeException('Hãy nhập tên đăng nhập, họ tên và vai trò hợp lệ.');
        }
        if ((!$editId || $password !== '') && (strlen($password) < 8 || strlen($password) > 72)) {
            throw new RuntimeException('Mật khẩu phải từ 8 đến 72 byte.');
        }
        if ($values['phone'] !== '' && !preg_match('/^[0-9+(). -]{8,30}$/D', $values['phone'])) {
            throw new RuntimeException('Số điện thoại không hợp lệ.');
        }
        if ($values['email'] !== '' && (mb_strlen($values['email']) > 190 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL))) {
            throw new RuntimeException('Email không hợp lệ.');
        }
        if ($editId === (int) current_user()['id'] && ($values['role'] !== 'admin' || !$values['is_active'])) {
            throw new RuntimeException('Không thể khóa hoặc hạ quyền tài khoản đang sử dụng.');
        }
        $pdo->beginTransaction();
        $lockedAccounts = $pdo->query('SELECT id, role, is_active, customer_id FROM users ORDER BY id FOR UPDATE')->fetchAll();
        $existing = null;
        $activeAdmins = 0;
        $actingAdminIsActive = false;
        foreach ($lockedAccounts as $account) {
            if ((int) $account['id'] === (int) current_user()['id'] && $account['role'] === 'admin' && (int) $account['is_active'] === 1) {
                $actingAdminIsActive = true;
            }
            if ($account['role'] === 'admin' && (int) $account['is_active'] === 1) {
                $activeAdmins++;
            }
            if ((int) $account['id'] === $editId) {
                $existing = $account;
            }
        }
        if (!$actingAdminIsActive) {
            throw new RuntimeException('Quyền quản trị của bạn đã thay đổi. Vui lòng tải lại trang.');
        }
        if ($editId && !$existing) {
            throw new RuntimeException('Tài khoản không còn tồn tại.');
        }
        if ($existing && $existing['role'] === 'admin' && (int) $existing['is_active'] === 1
            && ($values['role'] !== 'admin' || !$values['is_active']) && $activeAdmins <= 1) {
            throw new RuntimeException('Cần giữ ít nhất một quản trị viên đang hoạt động.');
        }
        $customerId = $existing['customer_id'] ?? null;
        if ($values['role'] === 'customer' || $customerId !== null) {
            if ($values['phone'] === '') {
                throw new RuntimeException('Tài khoản có hồ sơ khách hàng cần số điện thoại.');
            }
            if ($customerId === null) {
                $statement = $pdo->prepare('INSERT INTO customers (full_name, phone, email) VALUES (?, ?, ?)');
                $statement->execute([$values['full_name'], $values['phone'], $values['email'] ?: null]);
                $customerId = (int) $pdo->lastInsertId();
            } else {
                $statement = $pdo->prepare('UPDATE customers SET full_name = ?, phone = ?, email = ? WHERE id = ?');
                $statement->execute([$values['full_name'], $values['phone'], $values['email'] ?: null, $customerId]);
            }
        }
        if ($editId) {
            $sql = 'UPDATE users SET username = ?, full_name = ?, role = ?, is_active = ?, customer_id = ?';
            $parameters = [$values['username'], $values['full_name'], $values['role'], $values['is_active'], $customerId];
            if ($password !== '') {
                $sql .= ', password_hash = ?';
                $parameters[] = password_hash($password, PASSWORD_DEFAULT);
            }
            $sql .= ' WHERE id = ?';
            $parameters[] = $editId;
            $pdo->prepare($sql)->execute($parameters);
        } else {
            $statement = $pdo->prepare('INSERT INTO users (username, full_name, password_hash, role, is_active, customer_id) VALUES (?, ?, ?, ?, ?, ?)');
            $statement->execute([$values['username'], $values['full_name'], password_hash($password, PASSWORD_DEFAULT), $values['role'], $values['is_active'], $customerId]);
        }
        $pdo->commit();
        set_flash('success', $editId ? 'Đã cập nhật tài khoản và quyền truy cập.' : 'Đã tạo tài khoản.');
        redirect('users.php');
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Account administration failed: ' . $exception->getMessage());
        $error = (int) ($exception->errorInfo[1] ?? 0) === 1062 ? 'Tên đăng nhập đã tồn tại.' : 'Không thể lưu tài khoản. Hãy kiểm tra thông tin và thử lại.';
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    }
}
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$roleFilter = is_string($_GET['role'] ?? null) ? $_GET['role'] : '';
$where = [];
$parameters = [];
if ($search !== '') {
    $where[] = '(u.username LIKE ? OR u.full_name LIKE ?)';
    $parameters = ['%' . $search . '%', '%' . $search . '%'];
}
if (in_array($roleFilter, ['admin', 'staff', 'customer'], true)) {
    $where[] = 'u.role = ?';
    $parameters[] = $roleFilter;
}
$sql = 'SELECT u.id, u.username, u.full_name, u.role, u.is_active, u.customer_id, u.last_login_at, c.phone FROM users u LEFT JOIN customers c ON c.id = u.customer_id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$statement = $pdo->prepare($sql . ' ORDER BY u.id DESC');
$statement->execute($parameters);
$accounts = $statement->fetchAll();
$pageTitle = 'Tài khoản và phân quyền';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1>Tài khoản và phân quyền</h1><div class="text-muted">Quản lý khách hàng, nhân viên và quản trị viên</div></div></div>
<div class="row g-4">
    <div class="col-12 col-xl-4"><section class="card"><div class="card-body p-4">
        <h2 class="h5 mb-3"><?= $editId ? 'Cập nhật tài khoản' : 'Tạo tài khoản' ?></h2>
        <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="users.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $editId ?>">
            <div class="mb-3"><label for="username" class="form-label">Tên đăng nhập</label><input class="form-control" id="username" name="username" required minlength="3" maxlength="60" value="<?= e($values['username']) ?>"></div>
            <div class="mb-3"><label for="full_name" class="form-label">Họ tên</label><input class="form-control" id="full_name" name="full_name" required maxlength="150" value="<?= e($values['full_name']) ?>"></div>
            <div class="mb-3"><label for="password" class="form-label">Mật khẩu <?= $editId ? '(để trống nếu không đổi)' : '(ít nhất 8 ký tự)' ?></label><input class="form-control" id="password" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" <?= $editId ? '' : 'required' ?>></div>
            <div class="mb-3"><label for="role" class="form-label">Vai trò</label><select class="form-select" id="role" name="role"><?php foreach (['customer', 'staff', 'admin'] as $role): ?><option value="<?= e($role) ?>" <?= $values['role'] === $role ? 'selected' : '' ?>><?= e(role_label($role)) ?></option><?php endforeach; ?></select></div>
            <div class="mb-3"><label for="phone" class="form-label">Điện thoại khách hàng</label><input class="form-control" id="phone" name="phone" maxlength="30" value="<?= e($values['phone'] ?? '') ?>"><div class="form-text">Bắt buộc khi tài khoản có vai trò hoặc hồ sơ khách hàng.</div></div>
            <div class="mb-3"><label for="email" class="form-label">Email</label><input class="form-control" id="email" name="email" type="email" maxlength="190" value="<?= e($values['email'] ?? '') ?>"></div>
            <div class="form-check mb-3"><input class="form-check-input" id="is_active" name="is_active" type="checkbox" value="1" <?= (int) $values['is_active'] ? 'checked' : '' ?>><label class="form-check-label" for="is_active">Tài khoản đang hoạt động</label></div>
            <button class="btn btn-success" type="submit">Lưu tài khoản</button> <a class="btn btn-outline-secondary" href="users.php">Tạo mới</a>
        </form>
    </div></section></div>
    <div class="col-12 col-xl-8"><section class="card">
        <div class="card-body border-bottom"><form method="get" class="row g-2">
            <div class="col-sm-6"><input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Tìm tên hoặc tài khoản" aria-label="Tìm tài khoản"></div>
            <div class="col-sm-4"><select class="form-select" name="role" aria-label="Lọc vai trò"><option value="">Tất cả vai trò</option><?php foreach (['admin', 'staff', 'customer'] as $role): ?><option value="<?= e($role) ?>" <?= $roleFilter === $role ? 'selected' : '' ?>><?= e(role_label($role)) ?></option><?php endforeach; ?></select></div>
            <div class="col-sm-2"><button class="btn btn-outline-success w-100">Lọc</button></div>
        </form></div>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Tài khoản</th><th>Vai trò</th><th>Trạng thái</th><th>Đăng nhập gần nhất</th><th></th></tr></thead><tbody>
        <?php foreach ($accounts as $account): ?><tr>
            <td><strong><?= e($account['full_name']) ?></strong><div class="small text-muted"><?= e($account['username']) ?><?= $account['phone'] ? ' · ' . e($account['phone']) : '' ?></div></td>
            <td><?php if ((int) $account['id'] === (int) current_user()['id']): ?><strong><?= e(role_label($account['role'])) ?></strong><div class="small text-muted">Tài khoản đang sử dụng</div><?php else: ?><form method="post" action="users.php" class="d-flex gap-2" style="min-width:230px"><?= csrf_field() ?><input type="hidden" name="action" value="change_role"><input type="hidden" name="id" value="<?= (int) $account['id'] ?>"><select class="form-select form-select-sm" name="role" aria-label="Vai trò của <?= e($account['username']) ?>"><?php foreach (['customer', 'staff', 'admin'] as $role): ?><option value="<?= e($role) ?>" <?= $account['role'] === $role ? 'selected' : '' ?> <?= $role === 'customer' && $account['customer_id'] === null ? 'disabled' : '' ?>><?= e(role_label($role)) ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-outline-success text-nowrap" type="submit">Lưu quyền</button></form><?php endif; ?></td><td><span class="badge text-bg-<?= (int) $account['is_active'] ? 'success' : 'secondary' ?>"><?= (int) $account['is_active'] ? 'Hoạt động' : 'Đã khóa' ?></span></td>
            <td><?= e(format_datetime($account['last_login_at'])) ?></td><td><a class="btn btn-sm btn-outline-primary" href="users.php?edit=<?= (int) $account['id'] ?>">Sửa thông tin</a></td>
        </tr><?php endforeach; ?>
        <?php if (!$accounts): ?><tr><td colspan="5" class="text-center text-muted py-4">Không có tài khoản phù hợp.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
