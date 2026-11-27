<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$scriptDirectory = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
$scriptDirectory = rtrim($scriptDirectory, '/');
if ($scriptDirectory === '.' || $scriptDirectory === '/') {
    $scriptDirectory = '';
}
$appBasePath = preg_replace('#/public$#', '', $scriptDirectory) ?? $scriptDirectory;
$error = null;
$valid = false;

$findValidToken = static function (PDO $pdo, string $plainToken): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/D', $plainToken)) {
        return null;
    }
    $query = $pdo->prepare(
        'SELECT id, user_id FROM password_reset_tokens
         WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1'
    );
    $query->execute([hash('sha256', $plainToken)]);
    $record = $query->fetch();
    return $record ?: null;
};

$valid = $findValidToken($pdo, $token) !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmation = is_string($_POST['password_confirmation'] ?? null) ? $_POST['password_confirmation'] : '';

    $record = $findValidToken($pdo, $token);
    if ($record === null) {
        $valid = false;
        $error = 'Liên kết đặt lại mật khẩu đã hết hạn, không tồn tại hoặc đã được sử dụng. Vui lòng yêu cầu liên kết mới.';
    } elseif (mb_strlen($password, 'UTF-8') < 6 || mb_strlen($password, 'UTF-8') > 20) {
        $valid = true;
        $error = 'Mật khẩu mới phải có độ dài từ 6 đến 20 ký tự.';
    } elseif ($password !== $confirmation) {
        $valid = true;
        $error = 'Xác nhận mật khẩu không khớp. Vui lòng nhập lại.';
    } else {
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare(
                'SELECT id, user_id FROM password_reset_tokens
                 WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
                 LIMIT 1 FOR UPDATE'
            );
            $lock->execute([hash('sha256', $token)]);
            $lockedRecord = $lock->fetch();

            if (!$lockedRecord) {
                throw new RuntimeException('Liên kết đặt lại mật khẩu đã hết hạn hoặc đã được sử dụng. Vui lòng yêu cầu liên kết mới.');
            }

            $update = $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ? AND is_active = 1');
            $update->execute([password_hash($password, PASSWORD_DEFAULT), (int) $lockedRecord['user_id']]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Tài khoản không còn hoạt động. Vui lòng liên hệ quản trị viên.');
            }

            $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE id = ?')
                ->execute([(int) $lockedRecord['id']]);
            // Invalidate any other outstanding reset links for this account.
            $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
                ->execute([(int) $lockedRecord['user_id']]);
            $pdo->commit();

            set_flash('success', 'Đặt lại mật khẩu thành công. Hãy đăng nhập bằng mật khẩu mới.');
            redirect('login.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'Không thể cập nhật mật khẩu lúc này. Vui lòng thử lại.';
            $valid = $findValidToken($pdo, $token) !== null;
        }
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đặt lại mật khẩu | PickleHub</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Roboto:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= e($appBasePath) ?>/assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f0edff;font-family:Roboto,"Segoe UI",Arial,sans-serif;color:#263449}
        .recovery{width:min(100%,520px);padding:34px 34px 30px;background:#fff;border-radius:20px;box-shadow:0 14px 28px rgba(34,35,75,.16)}
        .recovery-icon{width:64px;height:64px;margin:0 auto 16px;display:grid;place-items:center;border-radius:50%;background:#eef1ff;color:#6247ff}
        .recovery-icon.error{background:#ffe7e7;color:#ff4d4f}
        .recovery-icon svg{width:31px;height:31px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
        h1{margin:0 0 9px;text-align:center;color:#30394a;font-family:Montserrat,Roboto,sans-serif;font-size:25px;font-weight:700;letter-spacing:-.02em}
        .intro{margin:0 0 22px;text-align:center;color:#8290a3;font-size:13px;line-height:1.55}
        label{display:block;margin:0 0 7px;color:#526071;font-size:13px;font-weight:500}
        .password-wrap{position:relative;margin-bottom:15px}
        .password-wrap .form-control{height:46px;padding:0 44px 0 42px;border:1px solid #e1e6ef;border-radius:10px;font-size:14px}
        .password-wrap .form-control:focus{border-color:#7c6cff;box-shadow:0 0 0 3px rgba(105,83,255,.1)}
        .lock{position:absolute;left:13px;top:50%;transform:translateY(-50%);width:17px;height:17px;color:#9aa8bb}
        .eye{position:absolute;right:9px;top:50%;transform:translateY(-50%);width:30px;height:30px;border:0;background:transparent;color:#8794a7;cursor:pointer}
        .eye svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.8}
        .submit{width:100%;height:47px;margin-top:4px;border:0;border-radius:9px;color:#fff;font-weight:600;font-size:14px;background:linear-gradient(100deg,#2864f0,#9635e9);cursor:pointer}
        .back{display:block;margin-top:18px;text-align:center;color:#5a6ba0;text-decoration:none;font-size:13px;font-weight:600}
        .notice{padding:11px 13px;border-radius:10px;font-size:13px;line-height:1.5;margin:0 0 16px}
        .notice.error{color:#b42318;background:#fff0ef;border:1px solid #ffd0cc}
        .invalid{text-align:center}
        .invalid p{margin:0 0 18px;color:#78869a;font-size:13px;line-height:1.6}
        .retry{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:0 20px;border-radius:9px;color:#fff;text-decoration:none;font-size:13px;font-weight:600;background:linear-gradient(100deg,#2864f0,#9635e9)}
        @media(max-width:480px){.recovery{padding:29px 22px 25px}}
    </style>
</head>
<body>
<main class="recovery">
    <?php if ($valid): ?>
        <div class="recovery-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg>
        </div>
        <h1>Đặt lại mật khẩu</h1>
        <p class="intro">Nhập mật khẩu mới của bạn để hoàn tất quá trình đặt lại.</p>
        <?php if ($error): ?><div class="notice error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= e($appBasePath) ?>/resetPassword.php">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <label for="password">Mật khẩu mới</label>
            <div class="password-wrap">
                <svg class="lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                <input class="form-control" type="password" id="password" name="password" minlength="6" maxlength="20" required autocomplete="new-password" placeholder="Nhập mật khẩu mới">
                <button class="eye" type="button" data-eye="password" aria-label="Hiện mật khẩu"><svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button>
            </div>
            <label for="password_confirmation">Xác nhận mật khẩu</label>
            <div class="password-wrap">
                <svg class="lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                <input class="form-control" type="password" id="password_confirmation" name="password_confirmation" minlength="6" maxlength="20" required autocomplete="new-password" placeholder="Nhập lại mật khẩu mới">
                <button class="eye" type="button" data-eye="password_confirmation" aria-label="Hiện mật khẩu"><svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button>
            </div>
            <button class="submit" type="submit">Đặt lại mật khẩu</button>
        </form>
    <?php else: ?>
        <div class="recovery-icon error" aria-hidden="true">
            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 4h.01"/></svg>
        </div>
        <h1>Liên kết không hợp lệ</h1>
        <div class="invalid">
            <p><?= e($error ?? 'Liên kết đặt lại mật khẩu đã hết hạn hoặc không tồn tại. Vui lòng yêu cầu liên kết mới.') ?></p>
            <a class="retry" href="<?= e($appBasePath) ?>/forgot_password.php">Yêu cầu lại liên kết</a>
        </div>
    <?php endif; ?>
    <a class="back" href="<?= e($appBasePath) ?>/login.php">Quay lại đăng nhập</a>
</main>
<script>
document.querySelectorAll('[data-eye]').forEach(button => {
    button.addEventListener('click', () => {
        const field = document.getElementById(button.dataset.eye);
        if (!field) return;
        const show = field.type === 'password';
        field.type = show ? 'text' : 'password';
        button.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
    });
});
</script>
</body>
</html>
