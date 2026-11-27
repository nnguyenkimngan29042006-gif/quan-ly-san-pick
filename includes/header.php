<?php
$pageTitle = $pageTitle ?? APP_NAME;
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$user = current_user();
$role = (string) ($user['role'] ?? '');
$isStaff = in_array($role, ['admin', 'staff'], true);
$isCustomer = $role === 'customer';
$brandTarget = $user ? user_home($user) : 'explore.php';
$styleVersion = (string) filemtime(__DIR__ . '/../assets/css/style.css');
$portalStyleVersion = (string) filemtime(__DIR__ . '/../assets/css/portal.css');
$sportStyleVersion = (string) filemtime(__DIR__ . '/../assets/css/sport.css');

$navSections = [];
if ($role === 'admin') {
    $navSections = [
        ['label' => 'QUẢN LÝ SÂN', 'items' => [
            ['href' => 'dashboard.php', 'label' => 'Tổng quan', 'icon' => '▦', 'active' => $currentPage === 'dashboard.php'],
            ['href' => 'courts.php', 'label' => 'Sân', 'icon' => '▣', 'active' => $currentPage === 'courts.php'],
            ['href' => 'customers.php', 'label' => 'Khách hàng', 'icon' => '◉', 'active' => $currentPage === 'customers.php'],
            ['href' => 'bookings.php', 'label' => 'Đặt sân', 'icon' => '▤', 'active' => in_array($currentPage, ['bookings.php', 'booking_form.php', 'booking_view.php', 'booking_cancel.php', 'payment_create.php'], true)],
            ['href' => 'refunds.php', 'label' => 'Hoàn tiền', 'icon' => '↩', 'active' => $currentPage === 'refunds.php'],
            ['href' => 'venue_settings.php', 'label' => 'Địa chỉ / Google Maps', 'icon' => '⌖', 'active' => $currentPage === 'venue_settings.php'],
            ['href' => 'payment_proofs.php', 'label' => 'Duyệt chuyển khoản', 'icon' => '₫', 'active' => $currentPage === 'payment_proofs.php'],
            ['href' => 'schedule.php', 'label' => 'Lịch sân', 'icon' => '▧', 'active' => $currentPage === 'schedule.php'],
            ['href' => 'explore.php', 'label' => 'Bảng giờ sân', 'icon' => '◷', 'active' => $currentPage === 'explore.php'],
        ]],
        ['label' => 'DỊCH VỤ VÀ KHO', 'items' => [
            ['href' => 'services.php', 'label' => 'Dịch vụ', 'icon' => '◇', 'active' => $currentPage === 'services.php'],
            ['href' => 'warehouse.php', 'label' => 'Kho hàng tổng hợp', 'icon' => '▥', 'active' => $currentPage === 'warehouse.php'],
            ['href' => 'inventory.php', 'label' => 'Kho dịch vụ đặt sân', 'icon' => '▤', 'active' => $currentPage === 'inventory.php'],
            ['href' => 'service_orders.php', 'label' => 'Đơn dịch vụ', 'icon' => '☷', 'active' => $currentPage === 'service_orders.php'],
        ]],
        ['label' => 'ĐIỂM THƯỞNG', 'items' => [
            ['href' => 'rewards.php', 'label' => 'Quản lý điểm thưởng', 'icon' => '★', 'active' => $currentPage === 'rewards.php'],
        ]],
        ['label' => 'THỐNG KÊ', 'items' => [
            ['href' => 'reports.php', 'label' => 'Báo cáo doanh thu', 'icon' => '▤', 'active' => in_array($currentPage, ['reports.php', 'reports_export.php'], true)],
        ]],
    ];
    if ($role === 'admin') {
        $navSections[] = ['label' => 'HỆ THỐNG', 'items' => [
            ['href' => 'users.php', 'label' => 'Phân quyền tài khoản', 'icon' => '⚙', 'active' => $currentPage === 'users.php'],
        ]];
    }
} elseif ($role === 'staff') {
    $navSections = [
        ['label' => 'QUẢN LÝ SÂN', 'items' => [
            ['href' => 'courts.php', 'label' => 'Sân', 'icon' => '▣', 'active' => $currentPage === 'courts.php'],
            ['href' => 'explore.php', 'label' => 'Lịch sân & xem đặt chỗ', 'icon' => '▧', 'active' => in_array($currentPage, ['explore.php', 'staff_booking_view.php'], true)],
        ]],
        ['label' => 'DỊCH VỤ VÀ KHO', 'items' => [
            ['href' => 'services.php', 'label' => 'Dịch vụ', 'icon' => '◇', 'active' => $currentPage === 'services.php'],
            ['href' => 'service_orders.php', 'label' => 'Yêu cầu dịch vụ', 'icon' => '☷', 'active' => $currentPage === 'service_orders.php'],
            ['href' => 'inventory.php', 'label' => 'Kho hàng / Nhập kho', 'icon' => '▥', 'active' => $currentPage === 'inventory.php'],
        ]],
    ];
} elseif ($isCustomer) {
    $navSections = [['label' => 'TÀI KHOẢN KHÁCH', 'items' => [
        ['href' => 'explore.php', 'label' => 'Xem và đặt sân', 'icon' => '▦', 'active' => in_array($currentPage, ['explore.php', 'reserve.php'], true)],
        ['href' => 'monthly_bookings.php', 'label' => 'Lịch cố định theo tháng', 'icon' => '▦', 'active' => in_array($currentPage, ['monthly_bookings.php', 'monthly_group.php'], true)],
        ['href' => 'my_bookings.php', 'label' => 'Lịch đặt của tôi', 'icon' => '▧', 'active' => in_array($currentPage, ['my_bookings.php', 'my_booking.php', 'booking_checkout.php'], true)],
        ['href' => 'customer_services.php', 'label' => 'Dịch vụ', 'icon' => '◇', 'active' => $currentPage === 'customer_services.php'],
        ['href' => 'loyalty.php', 'label' => 'Điểm thành viên', 'icon' => '★', 'active' => $currentPage === 'loyalty.php'],
        ['href' => 'account.php', 'label' => 'Tài khoản của tôi', 'icon' => '⚙', 'active' => $currentPage === 'account.php'],
    ]]];
}
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/pickleball.svg?v=<?= (int) filemtime(__DIR__ . '/../assets/images/pickleball.svg') ?>">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= e($styleVersion) ?>" rel="stylesheet">
    <link href="assets/css/portal.css?v=<?= e($portalStyleVersion) ?>" rel="stylesheet">
    <link href="assets/css/sport.css?v=<?= e($sportStyleVersion) ?>" rel="stylesheet">
    <link href="assets/css/picklehub-theme.css?v=<?= e((string) filemtime(__DIR__ . '/../assets/css/picklehub-theme.css')) ?>" rel="stylesheet">
    <?php if (in_array($role, ['admin', 'staff'], true)): ?>
    <link href="assets/css/admin-sport-refresh.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/admin-sport-refresh.css') ?>" rel="stylesheet">
    <?php elseif ($role === 'customer'): ?>
    <link href="assets/css/customer-sport-refresh.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/customer-sport-refresh.css') ?>" rel="stylesheet">
    <?php endif; ?>
    <link href="assets/css/reference-sport-ui.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/reference-sport-ui.css') ?>" rel="stylesheet">
    <?php if ($currentPage === 'explore.php'): ?>
    <link href="assets/css/booking.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/booking.css') ?>" rel="stylesheet">
    <?php endif; ?>
    <?php if ($currentPage === 'dashboard.php'): ?>
    <link href="assets/css/dashboard.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>" rel="stylesheet">
    <?php endif; ?>
    <?php if ($currentPage === 'schedule.php'): ?>
    <link href="assets/css/schedule-timeline.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/schedule-timeline.css') ?>" rel="stylesheet">
    <?php endif; ?>
    <link href="assets/css/interaction-scroll-fix.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/interaction-scroll-fix.css') ?>" rel="stylesheet">
    <?php if ($role === 'customer'): ?>
    <link href="assets/css/customer-clean-ui.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/customer-clean-ui.css') ?>" rel="stylesheet">
    <?php endif; ?>
</head>
<body class="<?= $user ? 'app-private app-role-' . e($role) : 'app-public' ?>">
<?php if ($user): ?>
<div class="app-shell">
    <aside class="app-sidebar" id="appSidebar" aria-label="Menu chính">
        <div class="app-sidebar-head">
            <a class="app-sidebar-brand" href="<?= e($brandTarget) ?>"><span class="app-brand-icon" aria-hidden="true"><?= pickleball_icon() ?></span><span><strong><?= e(APP_NAME) ?></strong><small><?= $isStaff ? 'Khu vực quản lý' : 'Khu vực khách hàng' ?></small></span></a>
            <button class="app-sidebar-close" type="button" data-sidebar-close aria-label="Đóng menu">×</button>
        </div>
        <nav class="app-sidebar-nav" aria-label="Các chức năng">
            <?php foreach ($navSections as $section): ?>
                <div class="app-nav-section">
                    <div class="app-nav-caption"><?= e($section['label']) ?></div>
                    <?php foreach ($section['items'] as $item): ?>
                        <a class="app-nav-link <?= $item['active'] ? 'active' : '' ?>" href="<?= e($item['href']) ?>" <?= $item['active'] ? 'aria-current="page"' : '' ?>><span class="app-nav-icon" aria-hidden="true"><?= e($item['icon']) ?></span><span><?= e($item['label']) ?></span></a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <div class="app-sidebar-account">
            <div class="app-account-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) ($user['full_name'] ?? 'T'), 0, 1))) ?></div>
            <div class="app-account-detail"><strong><?= e($user['full_name'] ?? '') ?></strong><small><?= e(role_label($role)) ?></small></div>
            <form method="post" action="logout.php" class="app-logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="app-logout-button">Đăng xuất</button>
            </form>
        </div>
    </aside>
    <button class="app-sidebar-backdrop" type="button" data-sidebar-close aria-label="Đóng menu"></button>
    <div class="app-main-area">
        <header class="app-mobile-bar">
            <button class="app-menu-toggle" type="button" data-sidebar-open aria-controls="appSidebar" aria-expanded="false" aria-label="Mở menu">☰</button>
            <a href="<?= e($brandTarget) ?>"><?= pickleball_icon(26) ?> <?= e(APP_NAME) ?></a>
        </header>
<?php else: ?>
<nav class="navbar navbar-expand-lg navbar-dark app-navbar">
    <div class="container-fluid px-lg-4">
        <a class="navbar-brand fw-semibold" href="explore.php"><?= pickleball_icon() ?> <?= e(APP_NAME) ?></a>
        <div class="public-quick-nav" aria-label="Liên kết nhanh">
            <a href="explore.php#bookingPanel">Đặt sân</a>
            <a href="explore.php#courtPrices">Bảng giá</a>
            <a href="venue_map.php">Bản đồ</a>
            <a href="tel:0368667983">Hotline 0368 667 983</a>
        </div>
        <div class="d-flex flex-wrap gap-2 ms-auto">
            <a class="btn btn-sm btn-outline-light" href="login.php">Đăng nhập</a>
            <a class="btn btn-sm btn-light" href="register.php">Đăng ký khách</a>
        </div>
    </div>
</nav>
<div class="app-main-area app-main-area--public">
<?php endif; ?>
<main class="container-fluid app-content px-3 px-lg-4 py-4">
    <?php if ($flash = get_flash()): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>
