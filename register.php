<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
if (current_user()) { require_login(); redirect(user_home(current_user())); }
$fullName = $email = $phone = $username = '';
$error = null;
$success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirmation = (string)($_POST['password_confirmation'] ?? '');
    try {
        if ($fullName === '' || mb_strlen($fullName) > 150) throw new RuntimeException('Vui lòng nhập họ và tên (tối đa 150 ký tự).');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) throw new RuntimeException('Email không đúng định dạng.');
        if ($phone === '') throw new RuntimeException('Vui lòng nhập số điện thoại.');
        if (!preg_match('/^(?:09|08|03|07|05)[0-9]{8}$/D', $phone)) throw new RuntimeException('Số điện thoại phải gồm đúng 10 chữ số và bắt đầu bằng 09, 08, 03, 07 hoặc 05.');
        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/D', $username)) throw new RuntimeException('Username gồm 3–60 ký tự: chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.');
        if ($password === '') throw new RuntimeException('Vui lòng nhập mật khẩu.');
        if (mb_strlen($password, 'UTF-8') < 6 || mb_strlen($password, 'UTF-8') > 20) throw new RuntimeException('Mật khẩu phải có độ dài từ 6 đến 20 ký tự.');
        if ($confirmation === '') throw new RuntimeException('Vui lòng xác nhận mật khẩu.');
        if ($password !== $confirmation) throw new RuntimeException('Xác nhận mật khẩu không khớp.');
        $checkUsername = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $checkUsername->execute([$username]);
        if ($checkUsername->fetchColumn()) throw new RuntimeException('Username đã tồn tại. Vui lòng chọn tên đăng nhập khác.');

        $checkEmail = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $checkEmail->execute([$email]);
        if ($checkEmail->fetchColumn()) throw new RuntimeException('Email này đã được sử dụng bởi tài khoản khác.');

        // Tài khoản tự đăng ký là Khách hàng; hồ sơ customers và users được tạo cùng transaction.
        $pdo->beginTransaction();
        try {
            $customerStmt = $pdo->prepare('INSERT INTO customers (full_name, phone, email) VALUES (?, ?, ?)');
            $customerStmt->execute([$fullName, $phone, $email]);
            $customerId = (int) $pdo->lastInsertId();

            $userStmt = $pdo->prepare("INSERT INTO users (username, full_name, email, phone, password_hash, role, customer_id, is_active) VALUES (?, ?, ?, ?, ?, 'customer', ?, 1)");
            $userStmt->execute([$username, $fullName, $email, $phone, password_hash($password, PASSWORD_DEFAULT), $customerId]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        set_flash('success', 'Đăng ký tài khoản Khách hàng thành công! Vui lòng đăng nhập để đặt sân.');
        redirect('login.php');
    } catch (PDOException $ex) {
        error_log('Registration error: '.$ex->getMessage());
        $error = $ex->getCode() === '23000' ? 'Username hoặc email đã tồn tại.' : 'Không thể tạo tài khoản lúc này. Vui lòng thử lại.';
    } catch (RuntimeException $ex) { $error = $ex->getMessage(); }
}
$loginCourtPhoto = court_illustration(1);
$sportStyleVersion = (string) filemtime(__DIR__ . '/assets/css/sport.css');
$authScriptVersion = (string) filemtime(__DIR__ . '/assets/js/auth.js');
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng ký | <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/pickleball.svg?v=<?= (int) filemtime(__DIR__ . '/assets/images/pickleball.svg') ?>">
    <meta name="color-scheme" content="light">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Roboto:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/style.css')) ?>" rel="stylesheet">
    <link href="assets/css/sport.css?v=<?= e($sportStyleVersion) ?>" rel="stylesheet">
    <link href="assets/css/picklehub-theme.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/picklehub-theme.css')) ?>" rel="stylesheet">
    <link href="assets/css/auth-reference.css?v=20261127-validation2" rel="stylesheet">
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
    <section class="auth-panel auth-panel--register" aria-labelledby="registerTitle">
        <div class="auth-panel-content">
            <div class="auth-heading">
                <span class="auth-overline">PICKLEHUB · SPORT MANAGEMENT</span>
                <h1 id="registerTitle">Tạo tài khoản</h1>
                <p>Tạo tài khoản hoặc đăng nhập để trải nghiệm</p>
            </div>
            <nav class="auth-tabs" aria-label="Tài khoản">
                <a href="login.php">Đăng nhập</a>
                <a class="is-active" href="register.php" aria-current="page">Đăng ký</a>
            </nav>
            <?php if ($error): ?><div class="auth-message auth-message--error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="register.php" class="auth-form auth-register-form" novalidate>
                <?= csrf_field() ?>
                <div class="auth-field"><label for="full_name">Họ và tên <span class="auth-required">*</span></label><div class="auth-input-wrap"><input id="full_name" name="full_name" required maxlength="150" autocomplete="name" placeholder="Nhập họ và tên" value="<?= e($fullName) ?>"></div></div>
                <div class="auth-field"><label for="email">Email <span class="auth-required">*</span></label><div class="auth-input-wrap"><input id="email" name="email" type="email" required maxlength="190" autocomplete="email" placeholder="example@email.com" value="<?= e($email) ?>"></div></div>
                <div class="auth-field"><label for="phone">Số điện thoại <span class="auth-required">*</span></label><div class="auth-input-wrap"><input id="phone" name="phone" type="tel" inputmode="numeric" maxlength="10" minlength="10" pattern="0(9|8|3|7|5)[0-9]{8}" required autocomplete="tel" placeholder="09xxxxxxxx" value="<?= e($phone) ?>"></div></div>
                <div class="auth-field"><label for="username">Username <span class="auth-required">*</span></label><div class="auth-input-wrap"><input id="username" name="username" required minlength="3" maxlength="60" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Tạo tên đăng nhập" value="<?= e($username) ?>"></div></div>
                <div class="auth-field"><label for="password">Mật khẩu <span class="auth-required">*</span></label><div class="auth-input-wrap auth-input-wrap--password"><input id="password" name="password" type="password" required minlength="6" maxlength="20" autocomplete="new-password" placeholder="Từ 6 đến 20 ký tự"><button class="auth-password-toggle" type="button" data-toggle-password="password" aria-controls="password" aria-label="Hiện mật khẩu" hidden>◉</button></div></div>
                <div class="auth-field"><label for="password_confirmation">Xác nhận mật khẩu <span class="auth-required">*</span></label><div class="auth-input-wrap auth-input-wrap--password"><input id="password_confirmation" name="password_confirmation" type="password" required minlength="6" maxlength="20" autocomplete="new-password" placeholder="Nhập lại mật khẩu"><button class="auth-password-toggle" type="button" data-toggle-password="password_confirmation" aria-controls="password_confirmation" aria-label="Hiện mật khẩu" hidden>◉</button></div></div>
                <button class="auth-submit" type="submit">Tạo tài khoản <span aria-hidden="true">↗</span></button>
            </form>
            <p class="auth-register">Đã có tài khoản? <a href="login.php">Đăng nhập ngay</a></p>
        </div>
        <p class="auth-copyright">© <?= date('Y') ?> · <?= e(APP_NAME) ?></p>
    </section>
</main>
<script src="assets/js/register.js?v=20261127-validation2" defer></script>
<script>
document.querySelectorAll('[data-toggle-password]').forEach(btn => {
 const input=document.getElementById(btn.dataset.togglePassword); if(!input)return;
 btn.hidden=false; btn.addEventListener('click',()=>{const show=input.type==='password';input.type=show?'text':'password';btn.setAttribute('aria-label',show?'Ẩn mật khẩu':'Hiện mật khẩu');});
});
</script>
</body>
</html>
