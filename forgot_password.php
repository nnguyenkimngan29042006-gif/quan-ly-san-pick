<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/mailer.php';

$message = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $error = 'Vui lòng nhập địa chỉ email đúng định dạng.';
    } else {
        // Do not reveal whether an email is registered. Only create a token for an active account.
        $stmt = $pdo->prepare('SELECT id, full_name, email FROM users WHERE email = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            try {
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);

                // A newly requested link invalidates older, unused links for the same account.
                $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
                    ->execute([(int) $user['id']]);
                $pdo->prepare(
                    'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 2 MINUTE))'
                )->execute([(int) $user['id'], $tokenHash]);

                // Build the URL from the currently running project folder. This avoids stale
                // PICKLEHUB_APP_URL values pointing to another local project.
                $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                $scheme = $https ? 'https' : 'http';
                $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
                if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/D', $host)) {
                    $host = 'localhost';
                }
                $scriptDirectory = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
                $scriptDirectory = rtrim($scriptDirectory, '/');
                if ($scriptDirectory === '.' || $scriptDirectory === '/') {
                    $scriptDirectory = '';
                }
                $baseUrl = $scheme . '://' . $host . $scriptDirectory;
                $link = $baseUrl . '/public/resetPassword.php?action=reset_password&token=' . rawurlencode($token);

                $subject = 'Đặt lại mật khẩu PickleHub';
                $body = "Xin chào {$user['full_name']},\r\n\r\n"
                    . "Bạn vừa yêu cầu đặt lại mật khẩu cho tài khoản PickleHub.\r\n"
                    . "Nhấn vào liên kết bên dưới trong vòng 2 phút. Liên kết chỉ sử dụng được một lần:\r\n\r\n"
                    . $link . "\r\n\r\n"
                    . "Nếu bạn không thực hiện yêu cầu này, hãy bỏ qua email. Không chia sẻ liên kết này với người khác.";

                if (!picklehub_send_mail((string) $user['email'], $subject, $body)) {
                    // The unsent token must not remain usable.
                    $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE token_hash = ?')
                        ->execute([$tokenHash]);
                    error_log('PickleHub password reset email could not be sent. Check SMTP settings in config/mail.local.php.');
                }
            } catch (Throwable $exception) {
                error_log('PickleHub password reset request failed: ' . $exception->getMessage());
            }
        }

        // Same response whether the account exists or not, to prevent account enumeration.
        $message = 'Nếu email thuộc tài khoản đang hoạt động, PickleHub sẽ gửi liên kết đặt lại mật khẩu. Vui lòng kiểm tra hộp thư đến và thư mục Spam.';
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quên mật khẩu | PickleHub</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Roboto:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f0edff;font-family:Roboto,"Segoe UI",Arial,sans-serif;color:#263449}
        .recovery{width:min(100%,520px);padding:38px 34px 32px;background:#fff;border-radius:20px;box-shadow:0 14px 28px rgba(34,35,75,.16)}
        .recovery-icon{width:64px;height:64px;margin:0 auto 16px;display:grid;place-items:center;border-radius:50%;background:#eef1ff;color:#6247ff}
        .recovery-icon svg{width:30px;height:30px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
        h1{margin:0 0 10px;text-align:center;color:#12366f;font-family:Montserrat,Roboto,sans-serif;font-size:clamp(27px,5vw,38px);font-weight:800;letter-spacing:-.035em}
        .intro{margin:0 0 24px;text-align:center;color:#718096;font-size:14px;line-height:1.55}
        label{display:block;margin:0 0 8px;font-size:14px;font-weight:700;color:#3d4a5e}
        .form-control{height:48px;border:1px solid #dce4f0;border-radius:11px;padding:0 14px;font-size:15px}
        .form-control:focus{border-color:#7c6cff;box-shadow:0 0 0 3px rgba(105,83,255,.12)}
        .submit{width:100%;height:49px;margin-top:18px;border:0;border-radius:10px;color:#fff;font-weight:700;background:linear-gradient(100deg,#2864f0,#9635e9);cursor:pointer}
        .back{display:block;margin-top:20px;text-align:center;color:#5267a1;text-decoration:none;font-size:14px;font-weight:600}
        .notice{padding:12px 14px;border-radius:10px;font-size:14px;line-height:1.5;margin-bottom:18px}
        .notice.error{color:#b42318;background:#fff0ef;border:1px solid #ffd0cc}
        .notice.success{color:#245b43;background:#effaf3;border:1px solid #ccebd7}
        @media(max-width:480px){.recovery{padding:30px 22px 26px}}
    </style>
</head>
<body>
<main class="recovery">
    <div class="recovery-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg>
    </div>
    <h1>Quên mật khẩu?</h1>
    <p class="intro">Nhập email đã đăng ký để nhận liên kết đặt lại mật khẩu.</p>
    <?php if ($error): ?><div class="notice error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($message): ?><div class="notice success" role="status"><?= e($message) ?></div><?php endif; ?>
    <form method="post" action="forgot_password.php">
        <?= csrf_field() ?>
        <label for="email">Địa chỉ email</label>
        <input class="form-control" id="email" name="email" type="email" required maxlength="190" autocomplete="email" placeholder="example@email.com" value="<?= e((string) ($_POST['email'] ?? '')) ?>">
        <button class="submit" type="submit">Gửi yêu cầu đặt lại mật khẩu</button>
    </form>
    <a class="back" href="login.php">← Quay lại đăng nhập</a>
</main>
</body>
</html>
