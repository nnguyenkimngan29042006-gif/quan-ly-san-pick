<?php
declare(strict_types=1);

function booking_totals(PDO $pdo, int $bookingId): array
{
    $statement = $pdo->prepare("SELECT b.total_amount AS court,
        COALESCE((SELECT SUM(o.total_amount) FROM service_orders o WHERE o.booking_id = b.id AND o.status <> 'cancelled'), 0) AS services,
        COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.booking_id = b.id), 0) AS paid
        FROM bookings b WHERE b.id = ?");
    $statement->execute([$bookingId]);
    $row = $statement->fetch();
    if (!$row) {
        throw new RuntimeException('Không tìm thấy lượt đặt sân.');
    }
    $court = (float) $row['court'];
    $services = (float) $row['services'];
    $paid = (float) $row['paid'];
    $total = $court + $services;
    return ['court' => $court, 'services' => $services, 'total' => $total, 'paid' => $paid, 'due' => max(0, $total - $paid)];
}

function create_customer_booking(PDO $pdo, array $user, array $input): int
{
    if (($user['role'] ?? '') !== 'customer' || empty($user['customer_id'])) {
        throw new RuntimeException('Vui lòng đăng nhập bằng tài khoản khách hàng.');
    }
    $courtId = filter_var($input['court_id'] ?? null, FILTER_VALIDATE_INT);
    $startInput = is_string($input['start_at'] ?? null) ? $input['start_at'] : '';
    $endInput = is_string($input['end_at'] ?? null) ? $input['end_at'] : '';
    $notes = is_string($input['notes'] ?? null) ? trim($input['notes']) : '';
    if (!$courtId || $courtId < 1 || mb_strlen($notes) > 1000) {
        throw new RuntimeException('Hãy chọn sân và nhập ghi chú không quá 1.000 ký tự.');
    }
    $start = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $startInput);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $endInput);
    if (!$start || !$end || $start->format('Y-m-d\TH:i') !== $startInput || $end->format('Y-m-d\TH:i') !== $endInput) {
        throw new RuntimeException('Ngày giờ đặt sân không hợp lệ.');
    }
    if ($start <= new DateTimeImmutable('now')) {
        throw new RuntimeException('Vui lòng chọn thời gian bắt đầu trong tương lai.');
    }
    $minutes = booking_range_minutes($start, $end);
    try {
        $pdo->beginTransaction();
        $accountStatement = $pdo->prepare('SELECT role, customer_id, is_active FROM users WHERE id = ? FOR UPDATE');
        $accountStatement->execute([(int) $user['id']]);
        $account = $accountStatement->fetch();
        if (!$account || $account['role'] !== 'customer' || !(int) $account['is_active'] || empty($account['customer_id'])) {
            throw new RuntimeException('Quyền tài khoản đã thay đổi. Vui lòng đăng nhập lại.');
        }
        $statement = $pdo->prepare('SELECT id, hourly_rate, is_active FROM courts WHERE id = ? FOR UPDATE');
        $statement->execute([$courtId]);
        $court = $statement->fetch();
        if (!$court || !(int) $court['is_active']) {
            throw new RuntimeException('Sân không tồn tại hoặc đang tạm ngừng nhận lịch.');
        }
        expire_unpaid_bookings($pdo, (int) $courtId);
        $statement = $pdo->prepare("SELECT id FROM bookings WHERE court_id = ? AND status NOT IN ('cancelled', 'expired') AND start_at < ? AND end_at > ? LIMIT 1 FOR UPDATE");
        $statement->execute([$courtId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
        if ($statement->fetchColumn()) {
            throw new RuntimeException('Khung giờ này vừa có người đặt. Hãy chọn thời gian khác.');
        }
        $rate = (string) $court['hourly_rate'];
        $membership = booking_membership($pdo, (int) $account['customer_id'], true);
        $price = booking_price($rate, $minutes, $membership);
        $statement = $pdo->prepare("INSERT INTO bookings
            (customer_id, court_id, created_by, booking_source, start_at, end_at, status, payment_deadline_at, hourly_rate,
             membership_tier, discount_percent, subtotal_amount, discount_amount, total_amount, notes)
            VALUES (?, ?, ?, 'customer', ?, ?, 'awaiting_payment', DATE_ADD(NOW(), INTERVAL 10 MINUTE), ?, ?, ?, ?, ?, ?, ?)");
        $statement->execute([
            (int) $account['customer_id'], $courtId, (int) $user['id'],
            $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $rate,
            $price['membership_tier'], $price['discount_percent'], $price['subtotal_amount'],
            $price['discount_amount'], $price['total_amount'], $notes ?: null,
        ]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
        return $id;
    } catch (Throwable $exception) {
        booking_finish_failed_action($pdo, $exception);
        throw $exception;
    }
}

function cancel_booking(PDO $pdo, int $bookingId, ?int $customerId = null): void
{
    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
        $statement->execute([$bookingId]);
        $booking = $statement->fetch();
        if (!$booking || ($customerId !== null && (int) $booking['customer_id'] !== $customerId)) {
            throw new RuntimeException('Không tìm thấy lượt đặt sân.');
        }
        booking_assert_not_expired($pdo, $booking);
        if (!in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)) {
            throw new RuntimeException('Lượt đặt đã hoàn thành hoặc đã hủy.');
        }
        if ($customerId !== null && strtotime($booking['start_at']) <= time()) {
            throw new RuntimeException('Lượt đặt đã bắt đầu. Vui lòng liên hệ nhân viên để được hỗ trợ.');
        }
        $pendingProof = $pdo->prepare("SELECT COUNT(*) FROM payment_proofs WHERE booking_id = ? AND status = 'pending'");
        $pendingProof->execute([$bookingId]);
        if ((int) $pendingProof->fetchColumn() > 0) {
            throw new RuntimeException('Ảnh chuyển khoản đang chờ đối soát. Quản lý cần duyệt hoặc từ chối trước khi hủy sân.');
        }
        $totals = booking_totals($pdo, $bookingId);
        $statement = $pdo->prepare("SELECT COUNT(*) FROM service_orders WHERE booking_id = ? AND status = 'delivered'");
        $statement->execute([$bookingId]);
        if ($totals['paid'] > 0 || (int) $statement->fetchColumn() > 0) {
            throw new RuntimeException('Lượt đặt đã thanh toán hoặc đã dùng dịch vụ, không thể hủy tự động. Vui lòng liên hệ nhân viên.');
        }
        inventory_cancel_pending_booking($pdo, $bookingId, (int) (current_user()['id'] ?? 0));
        $statement = $pdo->prepare("UPDATE bookings SET status = 'cancelled', payment_deadline_at = NULL WHERE id = ?");
        $statement->execute([$bookingId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        booking_finish_failed_action($pdo, $exception);
        throw $exception;
    }
}
