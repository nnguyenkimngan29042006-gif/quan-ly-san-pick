<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Phương thức không được hỗ trợ.');
}
verify_csrf();
$bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
$amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_INT);
$method = is_string($_POST['method'] ?? null) ? $_POST['method'] : '';
$reference = is_string($_POST['reference'] ?? null) ? trim($_POST['reference']) : '';
$requestKey = is_string($_POST['request_key'] ?? null) ? $_POST['request_key'] : '';
if (!$bookingId || $amount === false || $amount <= 0 || $amount > 9999999999 || !in_array($method, ['cash', 'transfer', 'card', 'other'], true) || mb_strlen($reference) > 120) {
    set_flash('danger', 'Thông tin thanh toán không hợp lệ.');
    redirect($bookingId ? 'booking_view.php?id=' . (int) $bookingId : 'bookings.php');
}

try {
    $result = PaymentManager::recordManualPayment(
        $pdo, (int) $bookingId, current_user(), (int) $amount, $method, $reference, $requestKey
    );
    set_flash('success', 'Đã ghi nhận thanh toán.'
        . ($result['confirmed'] ? ' Lượt đặt sân đã được xác nhận.' : '')
        . ($result['awarded_points'] > 0 ? ' Khách được cộng ' . loyalty_format_points($result['awarded_points']) . ' điểm thành viên.' : ''));
} catch (PDOException $exception) {
    error_log('Payment insert failed: ' . $exception->getMessage());
    set_flash('danger', 'Không thể ghi nhận thanh toán. Hãy thử lại.');
} catch (RuntimeException $exception) {
    set_flash('danger', $exception->getMessage());
}
redirect('booking_view.php?id=' . (int) $bookingId);
