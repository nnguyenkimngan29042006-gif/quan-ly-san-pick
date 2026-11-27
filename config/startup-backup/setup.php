<?php
require_once __DIR__ . '/bootstrap.php';

if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    redirect(current_user() ? 'dashboard.php' : 'login.php');
}
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
    http_response_code(403);
    exit('Hãy mở trang cài đặt trên máy chủ bằng địa chỉ localhost.');
}

$error = null;
$username = '';
$fullName = '';
$created = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $fullName = is_string($_POST['full_name'] ?? null) ? trim($_POST['full_name']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmation = is_string($_POST['password_confirmation'] ?? null) ? $_POST['password_confirmation'] : '';
    $lockAcquired = false;
    try {
        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $username)) {
            throw new RuntimeException('Tên đăng nhập cần 3–60 ký tự gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.');
        }
        if ($fullName === '' || mb_strlen($fullName) > 150) {
            throw new RuntimeException('Hãy nhập họ tên không quá 150 ký tự.');
        }
        if (strlen($password) < 10 || strlen($password) > 72) {
            throw new RuntimeException('Mật khẩu cần từ 10 đến 72 byte.');
        }
        if ($password !== $confirmation) {
            throw new RuntimeException('Hai lần nhập mật khẩu chưa khớp.');
        }
        $lockName = $dbName . ':first_admin';
        $lockStatement = $pdo->prepare('SELECT GET_LOCK(?, 5)');
        $lockStatement->execute([$lockName]);
        if ((int) $lockStatement->fetchColumn() !== 1) {
            throw new RuntimeException('Có lượt cài đặt khác đang diễn ra. Hãy thử lại sau.');
        }
        $lockAcquired = true;
        $pdo->beginTransaction();
        if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
            throw new RuntimeException('Tài khoản đầu tiên đã được tạo. Hãy chuyển sang trang đăng nhập.');
        }
        $statement = $pdo->prepare("INSERT INTO users (username, full_name, password_hash, role, is_active) VALUES (?, ?, ?, 'admin', 1)");
        $statement->execute([$username, $fullName, password_hash($password, PASSWORD_DEFAULT)]);
        $pdo->commit();
        $created = true;
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Initial setup failed: ' . $exception->getMessage());
        $error = 'Không thể tạo tài khoản. Hãy kiểm tra database và thử lại.';
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } finally {
        if ($lockAcquired) {
            $releaseStatement = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $releaseStatement->execute([$lockName]);
        }
    }
    if ($created) {
        session_regenerate_id(true);
        set_flash('success', 'Đã tạo tài khoản quản trị viên. Bạn có thể đăng nhập ngay.');
        redirect('login.php');
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cài đặt lần đầu | <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="login-page">
<section class="card login-card"><div class="card-body p-4 p-md-5">
    <div class="text-center mb-4"><div class="display-5 mb-2">🏸</div><h1 class="h3">Tạo tài khoản quản trị</h1><p class="text-muted mb-0">Cài đặt lần đầu cho <?= e(APP_NAME) ?></p></div>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="setup.php">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label" for="full_name">Họ tên</label><input class="form-control" id="full_name" name="full_name" required maxlength="150" autocomplete="name" value="<?= e($fullName) ?>"></div>
        <div class="mb-3"><label class="form-label" for="username">Tên đăng nhập</label><input class="form-control" id="username" name="username" required minlength="3" maxlength="60" autocomplete="username" value="<?= e($username) ?>"></div>
        <div class="mb-3"><label class="form-label" for="password">Mật khẩu (ít nhất 10 ký tự)</label><input class="form-control" id="password" name="password" type="password" required minlength="10" autocomplete="new-password"></div>
        <div class="mb-4"><label class="form-label" for="password_confirmation">Nhập lại mật khẩu</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" required minlength="10" autocomplete="new-password"></div>
        <button class="btn btn-success btn-lg w-100" type="submit">Tạo tài khoản và bắt đầu</button>
    </form>
    <p class="small text-muted mt-3 mb-0">Trang này tự đóng sau khi tài khoản đầu tiên được tạo.</p>
</div></section>
</body>
</html>
