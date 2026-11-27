<?php
declare(strict_types=1);

require_once __DIR__ . '/classes/AuthManager.php';

// Tên hàm cũ giữ cho các trang hiện tại; nghiệp vụ nằm trong AuthManager.
function current_user(): ?array { return AuthManager::currentUser(); }
function role_label(string $role): string { return AuthManager::roleLabel($role); }
function user_home(?array $user = null): string { return AuthManager::userHome($user); }

function require_login(): void
{
    global $pdo;
    AuthManager::requireLogin($pdo);
}

function require_staff(): void
{
    global $pdo;
    AuthManager::requireStaff($pdo);
}

function require_customer(): void
{
    global $pdo;
    AuthManager::requireCustomer($pdo);
}

function require_admin(): void
{
    global $pdo;
    AuthManager::requireAdmin($pdo);
}
