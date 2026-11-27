<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Ho_Chi_Minh');
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/inventory_actions.php';
require __DIR__ . '/../includes/booking_expiry.php';
echo 'Đã giải phóng ' . expire_unpaid_bookings($pdo) . " lượt đặt hết hạn.\n";
