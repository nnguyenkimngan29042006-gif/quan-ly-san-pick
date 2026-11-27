<?php
declare(strict_types=1);

function service_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Chờ phục vụ',
        'delivered' => 'Đã phục vụ',
        'cancelled' => 'Đã hủy',
        default => 'Không xác định',
    };
}

function service_status_class(string $status): string
{
    return match ($status) {
        'pending' => 'warning',
        'delivered' => 'success',
        'cancelled' => 'secondary',
        default => 'secondary',
    };
}

function service_assert_actor(array $actor, array $booking): void
{
    if ((int) ($actor['id'] ?? 0) < 1 || !in_array($actor['role'] ?? '', ['admin', 'staff', 'customer'], true)) {
        throw new RuntimeException('Tài khoản không có quyền sử dụng chức năng này.');
    }
    if (($actor['role'] ?? '') === 'customer'
        && ((int) ($actor['customer_id'] ?? 0) < 1
            || (int) $booking['customer_id'] !== (int) $actor['customer_id'])) {
        throw new RuntimeException('Không tìm thấy lượt đặt sân của bạn.');
    }
}

function service_assert_same_request(array $order, int $bookingId, array $actor, int $serviceId, int $quantity, string $notes): void
{
    if ((int) $order['booking_id'] !== $bookingId
        || (int) $order['created_by'] !== (int) $actor['id']
        || (int) $order['service_id'] !== $serviceId
        || (int) $order['quantity'] !== $quantity
        || (string) ($order['notes'] ?? '') !== $notes) {
        throw new RuntimeException('Mã yêu cầu đã được sử dụng. Hãy tải lại trang để gọi dịch vụ mới.');
    }
}

function order_service(PDO $pdo, int $bookingId, array $actor, array $input): int
{
    $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT);
    $notes = is_string($input['notes'] ?? null) ? trim($input['notes']) : '';
    $requestKey = is_string($input['request_key'] ?? null) ? $input['request_key'] : '';
    if ($bookingId < 1 || !$serviceId || $serviceId < 1 || $quantity === false || $quantity < 1 || $quantity > 99
        || mb_strlen($notes) > 500 || !preg_match('/^[a-f0-9]{32}$/D', $requestKey)
        || (isset($input['notes']) && !is_string($input['notes']))) {
        throw new RuntimeException('Chọn dịch vụ, số lượng từ 1 đến 99 và ghi chú không quá 500 ký tự.');
    }

    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
        $statement->execute([$bookingId]);
        $booking = $statement->fetch();
        if (!$booking) {
            throw new RuntimeException('Không tìm thấy lượt đặt sân.');
        }
        service_assert_actor($actor, $booking);
        booking_assert_not_expired($pdo, $booking);

        $statement = $pdo->prepare('SELECT id, booking_id, created_by, service_id, quantity, notes FROM service_orders WHERE request_key = ?');
        $statement->execute([$requestKey]);
        $previous = $statement->fetch();
        if ($previous) {
            service_assert_same_request($previous, $bookingId, $actor, $serviceId, $quantity, $notes);
            $pdo->commit();
            return (int) $previous['id'];
        }
        if (!in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)
            || new DateTimeImmutable($booking['end_at']) <= new DateTimeImmutable('now')) {
            throw new RuntimeException('Chỉ có thể gọi dịch vụ cho lượt đặt đang hoạt động và chưa hết giờ.');
        }

        $statement = $pdo->prepare('SELECT id, name, unit, price, is_active, track_stock, stock_quantity, stock_reserved FROM services WHERE id = ? FOR UPDATE');
        $statement->execute([$serviceId]);
        $service = $statement->fetch();
        if (!$service || (int) $service['is_active'] !== 1) {
            throw new RuntimeException('Dịch vụ này đang tạm ngừng. Hãy chọn dịch vụ khác.');
        }
        $available = (int) $service['track_stock'] === 1 ? inventory_available($service) : null;
        if ($available !== null && $available < $quantity) {
            if ($available === 0) {
                throw new RuntimeException($service['name'] . ' đã hết hàng. Hãy chọn dịch vụ khác.');
            }
            throw new RuntimeException('Không đủ hàng. ' . $service['name'] . ' còn ' . $available . ' ' . $service['unit'] . ' có thể gọi.');
        }
        $inventoryQuantity = (int) $service['track_stock'] === 1 ? $quantity : 0;
        $unitPrice = (float) $service['price'];
        $totalAmount = round($unitPrice * $quantity, 0);
        if ($unitPrice < 0 || $totalAmount > 9999999999) {
            throw new RuntimeException('Số tiền dịch vụ vượt giới hạn cho phép.');
        }
        $statement = $pdo->prepare(
            "INSERT INTO service_orders
                (booking_id, service_id, created_by, service_name, unit, quantity, unit_price, total_amount, status, notes, request_key, inventory_quantity)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?)"
        );
        $statement->execute([
            $bookingId, $serviceId, (int) $actor['id'], $service['name'], $service['unit'],
            $quantity, $unitPrice, $totalAmount, $notes !== '' ? $notes : null, $requestKey, $inventoryQuantity,
        ]);
        $id = (int) $pdo->lastInsertId();
        inventory_reserve_order($pdo, $service, $quantity, $id, (int) $actor['id']);
        $pdo->commit();
        return $id;
    } catch (Throwable $exception) {
        booking_finish_failed_action($pdo, $exception);
        if ($exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
            throw new RuntimeException('Mã yêu cầu đã được sử dụng. Hãy tải lại trang để gọi dịch vụ mới.');
        }
        throw $exception;
    }
}

function cancel_service_order(PDO $pdo, int $orderId, array $actor): void
{
    if ($orderId < 1) {
        throw new RuntimeException('Yêu cầu dịch vụ không hợp lệ.');
    }
    $statement = $pdo->prepare('SELECT booking_id FROM service_orders WHERE id = ?');
    $statement->execute([$orderId]);
    $bookingId = (int) $statement->fetchColumn();
    if ($bookingId < 1) {
        throw new RuntimeException('Không tìm thấy yêu cầu dịch vụ.');
    }
    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
        $statement->execute([$bookingId]);
        $booking = $statement->fetch();
        if (!$booking) {
            throw new RuntimeException('Không tìm thấy lượt đặt sân.');
        }
        service_assert_actor($actor, $booking);
        booking_assert_not_expired($pdo, $booking);
        $statement = $pdo->prepare('SELECT id, service_id, inventory_quantity, status, total_amount FROM service_orders WHERE id = ? AND booking_id = ? FOR UPDATE');
        $statement->execute([$orderId, $bookingId]);
        $order = $statement->fetch();
        if (!$order || $order['status'] !== 'pending') {
            throw new RuntimeException('Chỉ có thể hủy dịch vụ đang chờ phục vụ.');
        }
        if (payment_proof_pending($pdo, $bookingId)) {
            throw new RuntimeException('Ảnh chuyển khoản đang chờ đối soát. Hãy xử lý ảnh trước khi hủy dịch vụ.');
        }
        $totals = booking_totals($pdo, $bookingId);
        $newTotal = (float) $totals['total'] - (float) $order['total_amount'];
        if ((float) $totals['paid'] > $newTotal + 0.009) {
            throw new RuntimeException('Dịch vụ đã nằm trong số tiền thanh toán. Vui lòng liên hệ quản lý để xử lý.');
        }
        inventory_finish_order($pdo, $order, (int) $actor['id'], false);
        $statement = $pdo->prepare("UPDATE service_orders SET status = 'cancelled', handled_by = ? WHERE id = ?");
        $statement->execute([(int) $actor['id'], $orderId]);
        refresh_booking_payment_state($pdo, $booking);
        $pdo->commit();
    } catch (Throwable $exception) {
        booking_finish_failed_action($pdo, $exception);
        throw $exception;
    }
}

function mark_service_delivered(PDO $pdo, int $orderId, array $actor): void
{
    if ((int) ($actor['id'] ?? 0) < 1 || !in_array($actor['role'] ?? '', ['admin', 'staff'], true)) {
        throw new RuntimeException('Chỉ nhân viên và quản trị viên được xác nhận phục vụ.');
    }
    if ($orderId < 1) {
        throw new RuntimeException('Yêu cầu dịch vụ không hợp lệ.');
    }
    $statement = $pdo->prepare('SELECT booking_id FROM service_orders WHERE id = ?');
    $statement->execute([$orderId]);
    $bookingId = (int) $statement->fetchColumn();
    if ($bookingId < 1) {
        throw new RuntimeException('Không tìm thấy yêu cầu dịch vụ.');
    }
    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
        $statement->execute([$bookingId]);
        $booking = $statement->fetch();
        if (!$booking || !in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)) {
            throw new RuntimeException('Không thể phục vụ cho lượt đặt đã hủy hoặc đã hoàn thành.');
        }
        booking_assert_not_expired($pdo, $booking);
        $statement = $pdo->prepare('SELECT id, service_id, inventory_quantity, status FROM service_orders WHERE id = ? AND booking_id = ? FOR UPDATE');
        $statement->execute([$orderId, $bookingId]);
        $order = $statement->fetch();
        if (!$order || $order['status'] !== 'pending') {
            throw new RuntimeException('Yêu cầu dịch vụ đã được xử lý. Hãy tải lại danh sách.');
        }
        inventory_finish_order($pdo, $order, (int) $actor['id'], true);
        $statement = $pdo->prepare("UPDATE service_orders SET status = 'delivered', handled_by = ? WHERE id = ?");
        $statement->execute([(int) $actor['id'], $orderId]);
        refresh_booking_payment_state($pdo, $booking);
        $pdo->commit();
    } catch (Throwable $exception) {
        booking_finish_failed_action($pdo, $exception);
        throw $exception;
    }
}
