<?php
require_once __DIR__ . '/bootstrap.php';

if ((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0) {
    redirect(current_user() ? user_home() : 'login.php');
}
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
    http_response_code(403);
    exit('Hãy mở trang cài đặt trên máy chủ bằng địa chỉ localhost.');
}

$error = null;
$username = '';
$fullName = '';
$email = '';
$created = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $fullName = is_string($_POST['full_name'] ?? null) ? trim($_POST['full_name']) : '';
    $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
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
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            throw new RuntimeException('Vui lòng nhập email hợp lệ để sử dụng chức năng quên mật khẩu.');
        }
        $emailCheck = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $emailCheck->execute([$email]);
        if ($emailCheck->fetchColumn()) {
            throw new RuntimeException('Email này đã được sử dụng cho tài khoản khác.');
        }
        if (mb_strlen($password, 'UTF-8') < 6 || mb_strlen($password, 'UTF-8') > 20) {
            throw new RuntimeException('Mật khẩu cần từ 6 đến 20 ký tự.');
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
        if ((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0) {
            throw new RuntimeException('Tài khoản đầu tiên đã được tạo. Hãy chuyển sang trang đăng nhập.');
        }
        $statement = $pdo->prepare("INSERT INTO users (username, full_name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 'admin', 1)");
        $statement->execute([$username, $fullName, $email, password_hash($password, PASSWORD_DEFAULT)]);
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
        set_flash('success', 'Đã tạo tài khoản Admin (Chủ sân). Bạn có thể đăng nhập ngay.');
        redirect('login.php');
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Cài đặt lần đầu | <?= e(APP_NAME) ?></title>
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/style.css')) ?>" rel="stylesheet">
    <link href="assets/css/sport.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/sport.css')) ?>" rel="stylesheet">
    <link href="assets/css/picklehub-theme.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/picklehub-theme.css')) ?>" rel="stylesheet">
</head>
<body class="login-page">
<section class="card login-card"><div class="card-body p-4 p-md-5">
    <div class="text-center mb-4"><div class="display-5 mb-2"><?= pickleball_icon(56) ?></div><h1 class="h3">Tạo tài khoản Admin (Chủ sân)</h1><p class="text-muted mb-0">Tài khoản này quản lý toàn bộ hệ thống <?= e(APP_NAME) ?></p></div>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="setup.php">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label" for="full_name">Họ tên</label><input class="form-control" id="full_name" name="full_name" required maxlength="150" autocomplete="name" value="<?= e($fullName) ?>"></div>
        <div class="mb-3"><label class="form-label" for="email">Email (dùng để khôi phục mật khẩu)</label><input class="form-control" id="email" name="email" type="email" required maxlength="190" autocomplete="email" value="<?= e($email) ?>"></div>
        <div class="mb-3"><label class="form-label" for="username">Tên đăng nhập</label><input class="form-control" id="username" name="username" required minlength="3" maxlength="60" autocomplete="username" value="<?= e($username) ?>"></div>
        <div class="mb-3"><label class="form-label" for="password">Mật khẩu (từ 6 đến 20 ký tự)</label><input class="form-control" id="password" name="password" type="password" required minlength="6" maxlength="20" autocomplete="new-password"></div>
        <div class="mb-4"><label class="form-label" for="password_confirmation">Nhập lại mật khẩu</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" required minlength="6" maxlength="20" autocomplete="new-password"></div>
        <button class="btn btn-success btn-lg w-100" type="submit">Tạo tài khoản và bắt đầu</button>
    </form>
    <p class="small text-muted mt-3 mb-0">Trang này tự đóng sau khi tài khoản đầu tiên được tạo.</p>
</div></section>
</body>
</html>
