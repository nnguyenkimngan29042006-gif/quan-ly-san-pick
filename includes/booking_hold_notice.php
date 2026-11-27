<?php if (($booking['booking_source'] ?? '') === 'customer'):
    $holdPage = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'booking_checkout.php' ? 'booking_checkout.php' : ((current_user()['role'] ?? '') === 'admin' ? 'booking_view.php' : 'my_booking.php');
    $holdNow = (int) $pdo->query('SELECT UNIX_TIMESTAMP(NOW())')->fetchColumn();
    $holdDeadline = !empty($booking['payment_deadline_at']) ? strtotime($booking['payment_deadline_at']) : 0;
?>
<?php if ($booking['status'] === 'expired'): ?>
    <div class="alert alert-secondary booking-hold"><strong>Đã hết hạn thanh toán</strong><p class="mb-0 mt-1">Lượt đặt đã hết thời hạn giữ sân chờ thanh toán và được gỡ khỏi lịch sân. Bạn có thể <a href="explore.php" class="alert-link">chọn khung giờ mới</a>.</p></div>
<?php elseif (in_array($booking['status'], ['awaiting_payment', 'pending'], true)): ?>
    <div class="alert <?= $booking['status'] === 'pending' ? 'alert-warning' : 'alert-info' ?> booking-hold"
        data-booking-watch data-booking-id="<?= (int) $booking['id'] ?>" data-booking-status="<?= e($booking['status']) ?>"
        data-deadline="<?= (int) $holdDeadline ?>" data-server-now="<?= $holdNow ?>"
        data-reload-url="<?= e($holdPage) ?>?id=<?= (int) $booking['id'] ?>">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2"><strong><?= e(booking_status_label($booking['status'])) ?></strong>
            <?php if ($booking['status'] === 'awaiting_payment' && $holdDeadline > 0): ?><strong class="booking-hold-clock" data-hold-clock role="timer" aria-label="Thời gian giữ sân còn lại"><?= gmdate('i:s', max(0, $holdDeadline - $holdNow)) ?></strong><?php endif; ?>
        </div>
        <p class="mb-0 mt-2" data-hold-message><?php if ($booking['status'] === 'pending'): ?>Đã nhận ảnh chuyển khoản. Sân được giữ trong lúc quản lý kiểm tra; bạn chưa cần chuyển thêm tiền.
        <?php elseif ($holdDeadline > 0): ?>Hoàn tất chuyển khoản và gửi ảnh trước <?= e(date('H:i:s', $holdDeadline)) ?>. Hạn giữ sân được tính 15 phút trong ngày hoặc tối đa 24 giờ với ngày chơi tương lai.
        <?php else: ?>Lượt đặt còn khoản cần thanh toán. Vui lòng kiểm tra số tiền còn lại trong hóa đơn.<?php endif; ?></p>
    </div>
<?php endif; ?>
<?php endif; ?>
