<?php
declare(strict_types=1);

/** Đăng nhập, đọc phiên và kiểm tra quyền của từng vai trò. */
final class AuthManager
{
    public static function currentUser(): ?array
    {
        return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'admin' => 'Quản trị viên / Chủ sân',
            'staff' => 'Nhân viên',
            'customer' => 'Khách hàng',
            default => 'Tài khoản',
        };
    }

    public static function userHome(?array $user = null): string
    {
        $role = ($user ?? self::currentUser())['role'] ?? '';
        return match ($role) {
            'admin' => 'dashboard.php',
            'staff' => 'courts.php',
            default => 'explore.php',
        };
    }

    public static function requireLogin(PDO $pdo): void
    {
        $sessionUser = self::currentUser();
        if ($sessionUser === null) {
            set_flash('warning', 'Vui lòng đăng nhập để tiếp tục.');
            redirect('login.php');
        }

        $statement = $pdo->prepare('SELECT id, username, full_name, role, customer_id, is_active FROM users WHERE id = ?');
        $statement->execute([(int) ($sessionUser['id'] ?? 0)]);
        $databaseUser = $statement->fetch();
        if (!$databaseUser || (int) $databaseUser['is_active'] !== 1 ||
            !in_array($databaseUser['role'], ['admin', 'staff', 'customer'], true)) {
            unset($_SESSION['user']);
            session_regenerate_id(true);
            set_flash('warning', 'Tài khoản đã bị khóa hoặc không còn tồn tại.');
            redirect('login.php');
        }

        $_SESSION['user'] = [
            'id' => (int) $databaseUser['id'],
            'username' => $databaseUser['username'],
            'full_name' => $databaseUser['full_name'],
            'role' => $databaseUser['role'],
            'customer_id' => $databaseUser['customer_id'] === null ? null : (int) $databaseUser['customer_id'],
        ];
    }

    public static function requireStaff(PDO $pdo): void
    {
        self::requireLogin($pdo);
        if (!in_array(self::currentUser()['role'] ?? '', ['admin', 'staff'], true)) {
            http_response_code(403);
            exit('Bạn không có quyền truy cập khu vực quản lý.');
        }
    }

    public static function requireCustomer(PDO $pdo): void
    {
        self::requireLogin($pdo);
        $user = self::currentUser();
        if (($user['role'] ?? '') !== 'customer' || empty($user['customer_id'])) {
            http_response_code(403);
            exit('Tài khoản này không có quyền truy cập khu vực khách hàng.');
        }
    }

    public static function requireAdmin(PDO $pdo): void
    {
        self::requireLogin($pdo);
        if ((self::currentUser()['role'] ?? '') !== 'admin') {
            http_response_code(403);
            exit('Bạn không có quyền truy cập chức năng này.');
        }
    }

    /** Kiểm tra mật khẩu đã băm và tạo phiên cho cả ba vai trò. */
    public static function login(PDO $pdo, string $username, string $password): bool
    {
        $username = trim($username);
        if ($username === '' || $password === '' || strlen($username) > 60 || strlen($password) > 72) {
            return false;
        }
        $statement = $pdo->prepare('SELECT id, username, full_name, password_hash, role, customer_id, is_active FROM users WHERE username = ? LIMIT 1');
        $statement->execute([$username]);
        $user = $statement->fetch();
        if (!$user || (int) $user['is_active'] !== 1 || !password_verify($password, $user['password_hash'])) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'username' => $user['username'],
            'full_name' => $user['full_name'],
            'role' => $user['role'],
            'customer_id' => $user['customer_id'] === null ? null : (int) $user['customer_id'],
        ];
        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
        return true;
    }

    /** Chuẩn hóa số di động Việt Nam về dạng 10 chữ số bắt đầu bằng 0. */
    public static function normalizeVietnamesePhone(string $value): ?string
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
        return preg_match('/^(?:09|08|03|07|05)[0-9]{8}$/D', $phone)
            ? $phone
            : null;
    }

    /** Tạo hồ sơ khách và tài khoản trong cùng transaction. */
    public static function registerCustomer(PDO $pdo, string $fullName, string $phone, string $username, string $password, string $confirmation): array
    {
        $fullName = trim($fullName);
        $username = trim($username);
        if ($fullName === '' || mb_strlen($fullName) > 150) {
            throw new RuntimeException('Họ tên là bắt buộc và không được quá 150 ký tự.');
        }
        $phone = self::normalizeVietnamesePhone(trim($phone));
        if ($phone === null) {
            throw new RuntimeException('Hãy nhập số di động Việt Nam hợp lệ, ví dụ 0912345678 hoặc +84912345678.');
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/D', $username)) {
            throw new RuntimeException('Tên đăng nhập cần 3–60 ký tự gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.');
        }
        if (mb_strlen($password, 'UTF-8') < 6 || mb_strlen($password, 'UTF-8') > 20) {
            throw new RuntimeException('Mật khẩu cần từ 6 đến 20 ký tự.');
        }
        if ($password !== $confirmation) {
            throw new RuntimeException('Hai lần nhập mật khẩu chưa khớp.');
        }

        try {
            $pdo->beginTransaction();
            $check = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $check->execute([$username]);
            if ($check->fetchColumn()) {
                throw new RuntimeException('Tên đăng nhập này đã được sử dụng.');
            }
            // Mỗi đăng ký sở hữu một hồ sơ mới, kể cả khi số điện thoại trùng danh bạ.
            $customerStatement = $pdo->prepare('INSERT INTO customers (full_name, phone) VALUES (?, ?)');
            $customerStatement->execute([$fullName, $phone]);
            $customerId = (int) $pdo->lastInsertId();
            $userStatement = $pdo->prepare("INSERT INTO users (username, full_name, password_hash, role, customer_id, is_active) VALUES (?, ?, ?, 'customer', ?, 1)");
            $userStatement->execute([$username, $fullName, password_hash($password, PASSWORD_DEFAULT), $customerId]);
            $userId = (int) $pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => $userId,
            'username' => $username,
            'full_name' => $fullName,
            'role' => 'customer',
            'customer_id' => $customerId,
        ];
        return $_SESSION['user'];
    }

    /** Quản trị viên đổi vai trò; khóa danh sách để luôn còn ít nhất một admin. */
    public static function changeRole(PDO $pdo, int $actorId, int $targetId, string $newRole): void
    {
        if ($targetId < 1 || !in_array($newRole, ['admin', 'staff', 'customer'], true)) {
            throw new RuntimeException('Hãy chọn tài khoản và vai trò hợp lệ.');
        }
        if ($targetId === $actorId && $newRole !== 'admin') {
            throw new RuntimeException('Không thể hạ quyền tài khoản đang sử dụng.');
        }
        try {
            $pdo->beginTransaction();
            $lockedAccounts = $pdo->query('SELECT id, role, is_active, customer_id FROM users ORDER BY id FOR UPDATE')->fetchAll();
            $existing = null;
            $activeAdmins = 0;
            $actingAdminIsActive = false;
            foreach ($lockedAccounts as $account) {
                if ((int) $account['id'] === $actorId && $account['role'] === 'admin' && (int) $account['is_active'] === 1) {
                    $actingAdminIsActive = true;
                }
                if ($account['role'] === 'admin' && (int) $account['is_active'] === 1) {
                    $activeAdmins++;
                }
                if ((int) $account['id'] === $targetId) {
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
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$newRole, $targetId]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
