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
    if (AuthManager::login($pdo, $username, $password)) {
        redirect(booking_draft_after_login($pdo, current_user()));
    }
    $error = 'Tên đăng nhập hoặc mật khẩu không đúng, hoặc tài khoản đã bị khóa.';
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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Roboto:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/style.css')) ?>" rel="stylesheet">
    <link href="assets/css/sport.css?v=<?= e($sportStyleVersion) ?>" rel="stylesheet">
    <link href="assets/css/picklehub-theme.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/picklehub-theme.css')) ?>" rel="stylesheet">
    <link href="assets/css/auth-reference.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/auth-reference.css')) ?>" rel="stylesheet">
</head>
<body class="auth-page">
<main class="auth-shell">
    <section class="auth-story" aria-label="Đặt sân pickleball">
        <a class="auth-brand" href="explore.php" aria-label="PickleHub - Trang chủ">
            <img class="auth-brand-logo" src="assets/images/logo.png?v=<?= (int) filemtime(__DIR__ . '/assets/images/logo.png') ?>" alt="PickleHub - Đặt sân và dịch vụ" width="760" height="180">
        </a>
        <div class="auth-story-copy">
            <h2>Hệ thống quản lý sân<br><span>Pickleball</span> trực tuyến</h2>
            <p>Đặt sân nhanh chóng – Chơi thể thao dễ dàng!</p>
            <div class="auth-feature-row" aria-label="Tính năng nổi bật">
                <div class="auth-feature"><span class="auth-feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M4 9.5h16M8 13h2m4 0h2M8 17h2"/></svg></span><b>Đặt sân<br>trực tuyến</b></div>
                <div class="auth-feature"><span class="auth-feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m13.5 2-9 12h6l-1 8 10-13h-6z"/></svg></span><b>Thanh toán<br>nhanh chóng</b></div>
                <div class="auth-feature"><span class="auth-feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 4h8v5a4 4 0 0 1-8 0zM8 7H4v2a4 4 0 0 0 4 4m8-6h4v2a4 4 0 0 1-4 4m-4 0v4m-4 3h8m-6-3h4"/></svg></span><b>Trải nghiệm<br>thể thao tuyệt vời</b></div>
            </div>
        </div>
        <figure class="auth-court-photo">
            <img src="<?= e($loginCourtPhoto['src']) ?>" width="1200" height="720" alt="Ảnh minh họa sân pickleball">
            <figcaption><?= court_photo_credit($loginCourtPhoto) ?></figcaption>
        </figure>
        <div class="auth-sport-decor" aria-hidden="true">
            <svg class="auth-paddles" viewBox="0 0 330 170" role="presentation">
                <g transform="translate(18 20) rotate(-23 75 70)">
                    <rect x="28" y="8" width="94" height="112" rx="42" fill="#173b70" stroke="#a8e52a" stroke-width="7"/>
                    <path d="M75 116v42" stroke="#173b70" stroke-width="18" stroke-linecap="round"/>
                    <path d="M75 116v42" stroke="#50b7e9" stroke-width="4" stroke-linecap="round"/>
                    <circle cx="55" cy="42" r="3" fill="#8eb5dc"/><circle cx="75" cy="35" r="3" fill="#8eb5dc"/><circle cx="95" cy="42" r="3" fill="#8eb5dc"/>
                </g>
                <g transform="translate(135 22) rotate(19 75 70)">
                    <rect x="28" y="8" width="94" height="112" rx="42" fill="#102e59" stroke="#35b8e8" stroke-width="7"/>
                    <path d="M75 116v42" stroke="#102e59" stroke-width="18" stroke-linecap="round"/>
                    <path d="M75 116v42" stroke="#8be020" stroke-width="4" stroke-linecap="round"/>
                    <circle cx="55" cy="42" r="3" fill="#8eb5dc"/><circle cx="75" cy="35" r="3" fill="#8eb5dc"/><circle cx="95" cy="42" r="3" fill="#8eb5dc"/>
                </g>
            </svg>
            <span class="auth-ball" aria-hidden="true"></span>
        </div>
        <div class="auth-story-footer"><span>ĐẶT SÂN</span><i aria-hidden="true"></i><span>DỊCH VỤ</span><i aria-hidden="true"></i><span>ĐIỂM THƯỞNG</span></div>
    </section>
    <section class="auth-panel" aria-labelledby="loginTitle">
        <a class="auth-back" href="explore.php"><span aria-hidden="true">←</span> Xem lịch sân</a>
        <div class="auth-panel-content">
            <div class="auth-racket-mark" aria-hidden="true"><img src="assets/images/racket-mark-transparent.png?v=<?= (int) filemtime(__DIR__ . '/assets/images/racket-mark-transparent.png') ?>" alt=""></div>
            <div class="auth-heading">
                <span class="auth-overline">PICKLEHUB · SPORT MANAGEMENT</span>
                <h1 id="loginTitle">Đăng nhập</h1>
                <p>Truy cập hệ thống quản lý sân Pickleball</p>
            </div>
            <nav class="auth-tabs" aria-label="Tài khoản">
                <a class="is-active" href="login.php" aria-current="page">Đăng nhập</a>
                <a href="register.php">Đăng ký</a>
            </nav>
            <?php if ($flash): ?><div class="auth-message alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div><?php endif; ?>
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
                        <button class="auth-password-toggle" type="button" aria-controls="password" aria-pressed="false" aria-label="Hiện mật khẩu" title="Hiện mật khẩu" hidden>
                            <svg class="eye-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <button class="auth-submit" type="submit">Đăng nhập <span aria-hidden="true">↗</span></button>
            </form>
            <p class="auth-register">Chưa có tài khoản? <a href="register.php">Đăng ký ngay</a></p>
            <a class="auth-forgot" href="forgot_password.php">
                <span aria-hidden="true">🔒</span> Quên mật khẩu?
            </a>
        </div>
        <p class="auth-copyright">© <?= date('Y') ?> · <?= e(APP_NAME) ?></p>
    </section>
</main>
<script src="assets/js/court-photos.js?v=<?= (int) filemtime(__DIR__ . '/assets/js/court-photos.js') ?>" defer></script>
<script src="assets/js/auth.js?v=<?= e($authScriptVersion) ?>" defer></script>
</body>
</html>
