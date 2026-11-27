<?php
require_once __DIR__ . '/bootstrap.php';
if (current_user()) {
    require_login();
    redirect(booking_draft_after_login($pdo, current_user()));
}
$error = null;
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (strlen($username) > 60 || strlen($password) > 72 || $username === '' || $password === '') {
        $error = 'Tên đăng nhập hoặc mật khẩu không đúng.';
    } else {
        $statement = $pdo->prepare('SELECT id, username, full_name, password_hash, role, customer_id, is_active FROM users WHERE username = ? LIMIT 1');
        $statement->execute([$username]);
        $user = $statement->fetch();
        if ($user && (int) $user['is_active'] === 1 && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int) $user['id'],
                'username' => $user['username'],
                'full_name' => $user['full_name'],
                'role' => $user['role'],
                'customer_id' => $user['customer_id'] === null ? null : (int) $user['customer_id'],
            ];
            $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
            redirect(booking_draft_after_login($pdo, current_user()));
        }
        $error = 'Tên đăng nhập hoặc mật khẩu không đúng, hoặc tài khoản đã bị khóa.';
    }
}
$flash = get_flash();
$loginCourtPhoto = court_illustration(1);
$sportStyleVersion = (string) filemtime(__DIR__ . '/assets/css/sport.css');
$authScriptVersion = (string) filemtime(__DIR__ . '/assets/js/auth.js');
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập | <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/pickleball.svg?v=<?= (int) filemtime(__DIR__ . '/assets/images/pickleball.svg') ?>">
    <meta name="color-scheme" content="light">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/style.css')) ?>" rel="stylesheet">
    <link href="assets/css/sport.css?v=<?= e($sportStyleVersion) ?>" rel="stylesheet">
</head>
<body class="auth-page">
<main class="auth-shell">
    <section class="auth-story" aria-label="Đặt sân pickleball">
        <a class="auth-brand" href="explore.php">
            <span class="auth-mark" aria-hidden="true"><?= pickleball_icon(40) ?></span>
            <span><?= e(APP_NAME) ?><small>Đặt sân &amp; dịch vụ</small></span>
        </a>
        <div class="auth-story-copy">
            <span class="auth-eyebrow"><i aria-hidden="true"></i> HẸN NHAU TRÊN SÂN</span>
            <h2>Ra sân hết mình.<br><span>Vui trọn từng pha bóng.</span></h2>
            <p>Chọn giờ chơi, đặt sân và gọi dịch vụ.<br>Mọi thứ sẵn sàng cho trận đấu tiếp theo.</p>
        </div>
        <figure class="auth-court-photo">
            <img src="<?= e($loginCourtPhoto['src']) ?>" width="1200" height="720" alt="Ảnh minh họa sân pickleball">
            <figcaption><?= court_photo_credit($loginCourtPhoto) ?></figcaption>
        </figure>
        <div class="auth-story-footer"><span>ĐẶT SÂN</span><i aria-hidden="true"></i><span>DỊCH VỤ</span><i aria-hidden="true"></i><span>ĐIỂM THƯỞNG</span></div>
    </section>
    <section class="auth-panel" aria-labelledby="loginTitle">
        <a class="auth-back" href="explore.php"><span aria-hidden="true">←</span> Xem lịch sân</a>
        <div class="auth-panel-content">
            <div class="auth-heading">
                <span class="auth-overline">SẴN SÀNG CHO TRẬN TIẾP THEO?</span>
                <h1 id="loginTitle">Chào mừng trở lại!</h1>
                <p>Đăng nhập để đặt sân và bắt đầu cuộc chơi.</p>
            </div>
            <?php if ($flash): ?><div class="auth-message alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="auth-message auth-message--error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="login.php" class="auth-form">
                <?= csrf_field() ?>
                <div class="auth-field">
                    <label for="username">Tên đăng nhập</label>
                    <div class="auth-input-wrap">
                        <svg class="auth-input-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20v-2a7 7 0 0 1 14 0v2"/></svg>
                        <input id="username" name="username" required maxlength="60" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Nhập tên đăng nhập" value="<?= e($username) ?>">
                    </div>
                </div>
                <div class="auth-field">
                    <label for="password">Mật khẩu</label>
                    <div class="auth-input-wrap auth-input-wrap--password">
                        <svg class="auth-input-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg>
                        <input id="password" name="password" type="password" required maxlength="72" autocomplete="current-password" placeholder="Nhập mật khẩu">
                        <button class="auth-password-toggle" type="button" aria-controls="password" aria-pressed="false" aria-label="Hiện mật khẩu" hidden>Hiện</button>
                    </div>
                </div>
                <button class="auth-submit" type="submit">Đăng nhập <span aria-hidden="true">↗</span></button>
            </form>
            <p class="auth-register">Chưa có tài khoản? <a href="register.php">Đăng ký ngay</a></p>
            <div class="auth-staff-note"><span aria-hidden="true">◈</span><p>Quản trị viên và nhân viên đăng nhập bằng tài khoản được cấp để vào khu vực quản lý.</p></div>
        </div>
        <p class="auth-copyright">© <?= date('Y') ?> · <?= e(APP_NAME) ?></p>
    </section>
</main>
<script src="assets/js/court-photos.js?v=<?= (int) filemtime(__DIR__ . '/assets/js/court-photos.js') ?>" defer></script>
<script src="assets/js/auth.js?v=<?= e($authScriptVersion) ?>" defer></script>
</body>
</html>
