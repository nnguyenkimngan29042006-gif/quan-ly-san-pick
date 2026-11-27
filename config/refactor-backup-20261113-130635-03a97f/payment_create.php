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
    verify_manual_payment_request((int) $bookingId, $requestKey);
    $pdo->beginTransaction();
    $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
    $statement->execute([$bookingId]);
    $booking = $statement->fetch();
    if (!$booking || booking_closed($booking['status'])) {
        throw new RuntimeException('Không thể thanh toán cho lượt đặt này.');
    }
    booking_assert_not_expired($pdo, $booking);
    if (payment_proof_pending($pdo, (int) $bookingId)) {
        throw new RuntimeException('Khách có ảnh chuyển khoản đang chờ duyệt. Hãy xử lý ảnh trước khi ghi nhận khoản thu khác.');
    }
    $totals = booking_totals($pdo, (int) $bookingId);
    $remaining = $totals['due'];
    if ($amount > $remaining + 0.009) {
        throw new RuntimeException('Số tiền vượt quá phần còn phải thu (' . format_money(max(0, $remaining)) . ').');
    }
    $statement = $pdo->prepare('INSERT INTO payments (booking_id, created_by, amount, method, reference, paid_at) VALUES (?, ?, ?, ?, ?, NOW())');
    $statement->execute([$bookingId, current_user()['id'], $amount, $method, $reference ?: null]);
    $paymentId = (int) $pdo->lastInsertId();
    $awardedPoints = loyalty_award_payment($pdo, $paymentId);
    $confirmed = confirm_booking_after_payment($pdo, $booking);
    $pdo->commit();
    unset($_SESSION['_manual_payment_requests'][$requestKey]);
    set_flash('success', 'Đã ghi nhận thanh toán.' . ($confirmed ? ' Lượt đặt sân đã được xác nhận.' : '') . ($awardedPoints > 0 ? ' Khách được cộng ' . loyalty_format_points($awardedPoints) . ' điểm thành viên.' : ''));
} catch (PDOException $exception) {
    booking_finish_failed_action($pdo, $exception);
    error_log('Payment insert failed: ' . $exception->getMessage());
    set_flash('danger', 'Không thể ghi nhận thanh toán. Hãy thử lại.');
} catch (RuntimeException $exception) {
    booking_finish_failed_action($pdo, $exception);
    if ($exception instanceof PDOException) {
        error_log('Payment insert failed: ' . $exception->getMessage());
        set_flash('danger', 'Không thể ghi nhận thanh toán. Hãy thử lại.');
    } else {
        set_flash('danger', $exception->getMessage());
    }
}
redirect('booking_view.php?id=' . (int) $bookingId);
