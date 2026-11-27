<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Phương thức không được hỗ trợ.');
}
verify_csrf();
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    set_flash('danger', 'Lượt đặt không hợp lệ.');
    redirect('bookings.php');
}
try {
    cancel_booking($pdo, $id);
    set_flash('success', 'Đã hủy lượt đặt và các yêu cầu dịch vụ chưa phục vụ.');
} catch (PDOException $exception) {
    error_log('Booking cancellation failed: ' . $exception->getMessage());
    set_flash('danger', 'Không thể hủy lượt đặt. Hãy thử lại.');
} catch (RuntimeException $exception) {
    set_flash('danger', $exception->getMessage());
}
redirect('booking_view.php?id=' . $id);
