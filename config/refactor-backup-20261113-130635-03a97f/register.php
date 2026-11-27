<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if (current_user() !== null) {
    require_login();
    redirect(booking_draft_after_login($pdo, current_user()));
}

if ((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() === 0) {
    redirect('setup.php');
}

function normalize_registration_phone(string $value): ?string
{
    if ($value === '' || mb_strlen($value) > 30 || !preg_match('/^\+?[0-9 .()\-]+$/D', $value)) {
        return null;
    }
    $phone = preg_replace('/[ .()\-]+/', '', $value);
    if ($phone === null) {
        return null;
    }
    if (str_starts_with($phone, '+84')) {
        $phone = '0' . substr($phone, 3);
    } elseif (str_starts_with($phone, '84')) {
        $phone = '0' . substr($phone, 2);
    }
    return preg_match('/^0(?:3[2-9]|5[25689]|7[06-9]|8[1-9]|9[0-9])[0-9]{7}$/D', $phone)
        ? $phone
        : null;
}

$fullName = is_string($_POST['full_name'] ?? null) ? trim($_POST['full_name']) : '';
$phone = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
$username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
$confirmation = is_string($_POST['password_confirmation'] ?? null) ? $_POST['password_confirmation'] : '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if ($fullName === '' || mb_strlen($fullName) > 150) {
            throw new RuntimeException('Họ tên là bắt buộc và không được quá 150 ký tự.');
        }
        $normalizedPhone = normalize_registration_phone($phone);
        if ($normalizedPhone === null) {
            throw new RuntimeException('Hãy nhập số di động Việt Nam hợp lệ, ví dụ 0912345678 hoặc +84912345678.');
        }
        $phone = $normalizedPhone;
        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $username)) {
            throw new RuntimeException('Tên đăng nhập cần 3–60 ký tự gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.');
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            throw new RuntimeException('Mật khẩu cần từ 8 đến 72 byte.');
        }
        if ($password !== $confirmation) {
            throw new RuntimeException('Hai lần nhập mật khẩu chưa khớp.');
        }

        $pdo->beginTransaction();
        $check = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $check->execute([$username]);
        if ($check->fetchColumn()) {
            throw new RuntimeException('Tên đăng nhập này đã được sử dụng.');
        }

        // Luôn tạo hồ sơ khách mới; số điện thoại trùng danh bạ không cấp quyền vào hồ sơ cũ.
        $customerStatement = $pdo->prepare('INSERT INTO customers (full_name, phone) VALUES (?, ?)');
        $customerStatement->execute([$fullName, $phone]);
        $customerId = (int) $pdo->lastInsertId();

        $userStatement = $pdo->prepare("INSERT INTO users (username, full_name, password_hash, role, customer_id, is_active) VALUES (?, ?, ?, 'customer', ?, 1)");
        $userStatement->execute([$username, $fullName, password_hash($password, PASSWORD_DEFAULT), $customerId]);
        $userId = (int) $pdo->lastInsertId();
        $pdo->commit();

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => $userId,
            'username' => $username,
            'full_name' => $fullName,
            'role' => 'customer',
            'customer_id' => $customerId,
        ];
        set_flash('success', 'Đăng ký thành công. Chào mừng bạn đến với sân pickleball!');
        redirect(booking_draft_after_login($pdo, current_user()));
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === '23000') {
            $error = 'Tên đăng nhập đã có người sử dụng. Hãy chọn tên khác.';
        } else {
            error_log('Customer registration failed: ' . $exception->getMessage());
            $error = 'Chưa thể tạo tài khoản. Hãy thử lại sau.';
        }
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    }
}

$pageTitle = 'Đăng ký khách hàng';
require __DIR__ . '/includes/header.php';
?>
<div class="portal-page">
    <nav class="portal-breadcrumb" aria-label="Đường dẫn"><a href="explore.php">Khám phá sân</a><span aria-hidden="true">/</span><span>Đăng ký</span></nav>
    <div class="portal-list-heading portal-page-heading">
        <div><span class="portal-kicker">TÀI KHOẢN KHÁCH</span><h1>Đăng ký để đặt sân</h1><p>Tạo tài khoản riêng để đặt sân, theo dõi lịch chơi và gọi dịch vụ.</p></div>
    </div>
    <div class="portal-reserve-grid">
        <section class="portal-panel portal-form-panel">
            <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="register.php">
                <?= csrf_field() ?>
                <div class="portal-section-title"><span>01</span><div><h2>Thông tin của bạn</h2><p>Nhân viên dùng thông tin này để liên hệ khi xác nhận sân.</p></div></div>
                <div class="row g-3 mb-4">
                    <div class="col-12"><label class="form-label" for="full_name">Họ tên</label><input class="form-control form-control-lg" id="full_name" name="full_name" required maxlength="150" autocomplete="name" value="<?= e($fullName) ?>"></div>
                    <div class="col-12"><label class="form-label" for="phone">Số điện thoại Việt Nam</label><input class="form-control" id="phone" name="phone" type="tel" inputmode="tel" required maxlength="30" autocomplete="tel" aria-describedby="phoneHelp" value="<?= e($phone) ?>"><div id="phoneHelp" class="form-text">Nhập số di động 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09; có thể dùng +84 và dấu cách.</div></div>
                </div>
                <div class="portal-section-title"><span>02</span><div><h2>Tài khoản đăng nhập</h2><p>Chỉ bạn mới xem được các lượt đặt của mình.</p></div></div>
                <div class="row g-3">
                    <div class="col-12"><label class="form-label" for="username">Tên đăng nhập</label><input class="form-control" id="username" name="username" required minlength="3" maxlength="60" pattern="[A-Za-z0-9._-]{3,60}" autocomplete="username" value="<?= e($username) ?>"><div class="form-text">Dùng chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.</div></div>
                    <div class="col-12 col-md-6"><label class="form-label" for="password">Mật khẩu</label><input class="form-control" id="password" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
                    <div class="col-12 col-md-6"><label class="form-label" for="password_confirmation">Nhập lại mật khẩu</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password"></div>
                </div>
                <button class="btn btn-success btn-lg w-100 mt-4" type="submit">Tạo tài khoản khách <span aria-hidden="true">↗</span></button>
                <p class="text-center text-muted small mt-3 mb-0">Đã có tài khoản? <a class="text-success fw-semibold" href="login.php">Đăng nhập</a></p>
            </form>
        </section>
        <aside class="portal-reserve-aside">
            <section class="portal-panel">
                <span class="portal-kicker">ĐẶT SÂN THUẬN TIỆN</span>
                <h2>Chơi theo cách của bạn</h2>
                <ol class="portal-steps">
                    <li><strong>Xem sân và giờ đã có lịch</strong><span>Chọn ngày, tìm sân phù hợp và xem giá thuê.</span></li>
                    <li><strong>Đặt sân bằng tài khoản riêng</strong><span>Gửi yêu cầu và theo dõi trạng thái xác nhận.</span></li>
                    <li><strong>Gọi thêm dịch vụ</strong><span>Chọn đồ uống hoặc dịch vụ khác ngay trong lượt đặt.</span></li>
                </ol>
            </section>
            <section class="portal-tip"><strong>Thanh toán sau khi đặt sân</strong><span>Sau khi gửi yêu cầu, bạn có thể quét QR và tải ảnh giao dịch để quản lý xác nhận.</span></section>
        </aside>
    </div>
</div>
<script src="assets/js/register.js" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
