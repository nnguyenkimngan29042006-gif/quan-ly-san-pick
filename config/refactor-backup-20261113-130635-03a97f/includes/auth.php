<?php
declare(strict_types=1);

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function role_label(string $role): string
{
    return match ($role) {
        'admin' => 'Quản trị viên',
        'staff' => 'Nhân viên',
        'customer' => 'Khách hàng',
        default => 'Tài khoản',
    };
}

function user_home(?array $user = null): string
{
    $role = ($user ?? current_user())['role'] ?? '';
    return match ($role) {
        'admin' => 'dashboard.php',
        'staff' => 'courts.php',
        default => 'explore.php',
    };
}

function require_login(): void
{
    $sessionUser = current_user();
    if ($sessionUser === null) {
        set_flash('warning', 'Vui lòng đăng nhập để tiếp tục.');
        redirect('login.php');
    }

    global $pdo;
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

function require_staff(): void
{
    require_login();
    if (!in_array(current_user()['role'] ?? '', ['admin', 'staff'], true)) {
        http_response_code(403);
        exit('Bạn không có quyền truy cập khu vực quản lý.');
    }
}

function require_customer(): void
{
    require_login();
    $user = current_user();
    if (($user['role'] ?? '') !== 'customer' || empty($user['customer_id'])) {
        http_response_code(403);
        exit('Tài khoản này không có quyền truy cập khu vực khách hàng.');
    }
}

function require_admin(): void
{
    require_login();
    if ((current_user()['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Bạn không có quyền truy cập chức năng này.');
    }
}
