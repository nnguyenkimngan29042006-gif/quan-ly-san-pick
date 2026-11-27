<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_customer();

$user = current_user();
$userId = (int) $user['id'];
$customerId = (int) $user['customer_id'];

$profileStatement = $pdo->prepare("
    SELECT u.id, u.username, u.full_name, u.customer_id, u.created_at,
           c.phone, c.email
    FROM users u
    JOIN customers c ON c.id = u.customer_id
    WHERE u.id = ? AND u.customer_id = ? AND u.role = 'customer' AND u.is_active = 1
    LIMIT 1
");
$profileStatement->execute([$userId, $customerId]);
$profile = $profileStatement->fetch();
if (!$profile) {
    http_response_code(403);
    exit('Không tìm thấy hồ sơ của tài khoản này.');
}

$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$nameValue = $action === 'profile' && is_string($_POST['full_name'] ?? null) ? trim($_POST['full_name']) : $profile['full_name'];
$phoneValue = $action === 'profile' && is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : $profile['phone'];
$emailValue = $action === 'profile' && is_string($_POST['email'] ?? null) ? trim($_POST['email']) : (string) ($profile['email'] ?? '');
$profileError = null;
$passwordError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if ($action === 'profile') {
            if ($nameValue === '' || mb_strlen($nameValue) > 150) {
                throw new RuntimeException('Họ tên là bắt buộc và không được quá 150 ký tự.');
            }
            $digits = preg_replace('/\D+/', '', $phoneValue);
            if ($phoneValue === '' || mb_strlen($phoneValue) > 30 ||
                !preg_match('/^\+?[0-9][0-9 .-]*$/', $phoneValue) ||
                $digits === null || strlen($digits) < 9 || strlen($digits) > 15) {
                throw new RuntimeException('Hãy nhập số điện thoại hợp lệ từ 9 đến 15 chữ số.');
            }
            if ($emailValue !== '' && (mb_strlen($emailValue) > 190 || !filter_var($emailValue, FILTER_VALIDATE_EMAIL))) {
                throw new RuntimeException('Email không hợp lệ hoặc quá 190 ký tự.');
            }

            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT id, customer_id FROM users WHERE id = ? AND role = 'customer' AND is_active = 1 FOR UPDATE");
            $lock->execute([$userId]);
            $lockedUser = $lock->fetch();
            if (!$lockedUser || (int) $lockedUser['customer_id'] !== $customerId) {
                throw new RuntimeException('Hồ sơ tài khoản đã thay đổi. Hãy đăng nhập lại.');
            }
            $customerLock = $pdo->prepare('SELECT id FROM customers WHERE id = ? FOR UPDATE');
            $customerLock->execute([$customerId]);
            if (!$customerLock->fetchColumn()) {
                throw new RuntimeException('Không tìm thấy hồ sơ khách hàng.');
            }
            $updateCustomer = $pdo->prepare('UPDATE customers SET full_name = ?, phone = ?, email = ? WHERE id = ?');
            $updateCustomer->execute([$nameValue, $phoneValue, $emailValue !== '' ? $emailValue : null, $customerId]);
            $updateUser = $pdo->prepare("UPDATE users SET full_name = ? WHERE id = ? AND customer_id = ? AND role = 'customer'");
            $updateUser->execute([$nameValue, $userId, $customerId]);
            $pdo->commit();

            $_SESSION['user']['full_name'] = $nameValue;
            set_flash('success', 'Đã cập nhật thông tin cá nhân.');
            redirect('account.php');
        }

        if ($action === 'password') {
            $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
            $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
            $confirmation = is_string($_POST['password_confirmation'] ?? null) ? $_POST['password_confirmation'] : '';
            if ($currentPassword === '') {
                throw new RuntimeException('Hãy nhập mật khẩu hiện tại.');
            }
            if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
                throw new RuntimeException('Mật khẩu mới cần từ 8 đến 72 byte.');
            }
            if ($newPassword !== $confirmation) {
                throw new RuntimeException('Hai lần nhập mật khẩu mới chưa khớp.');
            }

            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT customer_id, password_hash FROM users WHERE id = ? AND role = 'customer' AND is_active = 1 FOR UPDATE");
            $lock->execute([$userId]);
            $lockedUser = $lock->fetch();
            if (!$lockedUser || (int) $lockedUser['customer_id'] !== $customerId) {
                throw new RuntimeException('Hồ sơ tài khoản đã thay đổi. Hãy đăng nhập lại.');
            }
            if (!password_verify($currentPassword, $lockedUser['password_hash'])) {
                throw new RuntimeException('Mật khẩu hiện tại không đúng.');
            }
            $updatePassword = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND customer_id = ? AND role = 'customer'");
            $updatePassword->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId, $customerId]);
            $pdo->commit();

            session_regenerate_id(true);
            set_flash('success', 'Đã đổi mật khẩu.');
            redirect('account.php');
        }

        throw new RuntimeException('Thao tác không hợp lệ.');
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Customer account update failed: ' . $exception->getMessage());
        $message = $exception->getCode() === '23000'
            ? 'Số điện thoại hoặc email đã có người sử dụng.'
            : 'Chưa thể cập nhật tài khoản. Hãy thử lại.';
        if ($action === 'password') {
            $passwordError = $message;
        } else {
            $profileError = $message;
        }
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($action === 'password') {
            $passwordError = $exception->getMessage();
        } else {
            $profileError = $exception->getMessage();
        }
    }
}

$pageTitle = 'Tài khoản của tôi';
require __DIR__ . '/includes/header.php';
?>
<div class="portal-page">
    <div class="portal-list-heading portal-page-heading">
        <div><span class="portal-kicker">TÀI KHOẢN KHÁCH</span><h1>Thông tin của tôi</h1><p>Cập nhật liên hệ để nhân viên hỗ trợ và xác nhận lượt đặt của bạn.</p></div>
    </div>
    <div class="portal-reserve-grid">
        <section class="portal-panel portal-form-panel">
            <div class="portal-section-title"><span>01</span><div><h2>Hồ sơ khách hàng</h2><p>Tài khoản được tạo ngày <?= e(format_datetime($profile['created_at'], 'd/m/Y')) ?>.</p></div></div>
            <?php if ($profileError): ?><div class="alert alert-danger" role="alert"><?= e($profileError) ?></div><?php endif; ?>
            <form method="post" action="account.php">
                <?= csrf_field() ?><input type="hidden" name="action" value="profile">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label" for="username">Tên đăng nhập</label><input class="form-control" id="username" type="text" value="<?= e($profile['username']) ?>" readonly><div class="form-text">Tên đăng nhập không thay đổi tại trang này.</div></div>
                    <div class="col-12"><label class="form-label" for="full_name">Họ tên</label><input class="form-control" id="full_name" name="full_name" maxlength="150" autocomplete="name" required value="<?= e($nameValue) ?>"></div>
                    <div class="col-12 col-md-6"><label class="form-label" for="phone">Số điện thoại</label><input class="form-control" id="phone" name="phone" type="tel" maxlength="30" autocomplete="tel" required value="<?= e($phoneValue) ?>"></div>
                    <div class="col-12 col-md-6"><label class="form-label" for="email">Email (không bắt buộc)</label><input class="form-control" id="email" name="email" type="email" maxlength="190" autocomplete="email" value="<?= e($emailValue) ?>"></div>
                </div>
                <button class="btn btn-success mt-4" type="submit">Lưu thông tin</button>
            </form>
        </section>
        <aside class="portal-reserve-aside">
            <section class="portal-panel portal-form-panel">
                <div class="portal-section-title"><span>02</span><div><h2>Đổi mật khẩu</h2><p>Nhập mật khẩu hiện tại để đổi sang mật khẩu mới.</p></div></div>
                <?php if ($passwordError): ?><div class="alert alert-danger" role="alert"><?= e($passwordError) ?></div><?php endif; ?>
                <form method="post" action="account.php">
                    <?= csrf_field() ?><input type="hidden" name="action" value="password">
                    <div class="mb-3"><label class="form-label" for="current_password">Mật khẩu hiện tại</label><input class="form-control" id="current_password" name="current_password" type="password" autocomplete="current-password" required></div>
                    <div class="mb-3"><label class="form-label" for="new_password">Mật khẩu mới</label><input class="form-control" id="new_password" name="new_password" type="password" minlength="8" autocomplete="new-password" required></div>
                    <div class="mb-3"><label class="form-label" for="password_confirmation">Nhập lại mật khẩu mới</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required></div>
                    <button class="btn btn-outline-success" type="submit">Đổi mật khẩu</button>
                </form>
            </section>
            <section class="portal-tip"><strong>Quyền riêng tư của bạn</strong><span>Chỉ tài khoản này và nhân viên quản lý sân có thể xem hồ sơ khách hàng của bạn.</span></section>
        </aside>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
