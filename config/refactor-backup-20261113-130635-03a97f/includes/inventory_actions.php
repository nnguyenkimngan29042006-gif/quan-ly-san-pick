<?php
declare(strict_types=1);

function inventory_available(array $service): int
{
    return max(0, (int) $service['stock_quantity'] - (int) $service['stock_reserved']);
}

function inventory_movement_label(string $type): string
{
    return match ($type) {
        'receive' => 'Nhập kho',
        'reserve' => 'Giữ hàng cho khách',
        'release' => 'Trả hàng đã giữ',
        'issue' => 'Xuất phục vụ',
        default => 'Không xác định',
    };
}

function inventory_assert_transaction(PDO $pdo): void
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Stock changes require an active transaction.');
    }
}

function inventory_record(PDO $pdo, array $service, ?int $orderId, int $actorId, string $type, int $quantity, string $requestKey, ?int $unitCost = null, string $supplier = '', string $notes = ''): int
{
    inventory_assert_transaction($pdo);
    $statement = $pdo->prepare(
        'INSERT INTO inventory_movements
         (service_id, service_order_id, created_by, movement_type, quantity, stock_after, reserved_after,
          unit_cost, supplier, notes, request_key)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([
        (int) $service['id'], $orderId, $actorId, $type, $quantity,
        (int) $service['stock_quantity'], (int) $service['stock_reserved'],
        $unitCost, $supplier !== '' ? $supplier : null, $notes !== '' ? $notes : null, $requestKey,
    ]);
    return (int) $pdo->lastInsertId();
}

function receive_inventory(PDO $pdo, array $actor, array $input): int
{
    if ((int) ($actor['id'] ?? 0) < 1 || !in_array($actor['role'] ?? '', ['admin', 'staff'], true)) {
        throw new RuntimeException('Chỉ nhân viên và quản trị viên được nhập kho.');
    }
    $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT);
    $costInput = is_string($input['unit_cost'] ?? null) ? trim($input['unit_cost']) : '';
    $unitCost = $costInput === '' ? null : filter_var($costInput, FILTER_VALIDATE_INT);
    $supplier = is_string($input['supplier'] ?? null) ? trim($input['supplier']) : '';
    $notes = is_string($input['notes'] ?? null) ? trim($input['notes']) : '';
    $requestKey = is_string($input['request_key'] ?? null) ? $input['request_key'] : '';
    if (!$serviceId || $serviceId < 1 || $quantity === false || $quantity < 1 || $quantity > 1000000
        || $unitCost === false || ($unitCost !== null && ($unitCost < 0 || $unitCost > 100000000))
        || mb_strlen($supplier) > 150 || mb_strlen($notes) > 500
        || !preg_match('/^[a-f0-9]{32}$/D', $requestKey)
        || (isset($input['supplier']) && !is_string($input['supplier']))
        || (isset($input['notes']) && !is_string($input['notes']))
        || (isset($input['unit_cost']) && !is_string($input['unit_cost']))) {
        throw new RuntimeException('Chọn mặt hàng, số lượng từ 1 đến 1.000.000; giá nhập từ 0 đến 100.000.000 đồng, nhà cung cấp tối đa 150 ký tự và ghi chú tối đa 500 ký tự.');
    }
    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT id, name, track_stock, stock_quantity, stock_reserved FROM services WHERE id = ? FOR UPDATE');
        $statement->execute([$serviceId]);
        $service = $statement->fetch();
        if (!$service) {
            throw new RuntimeException('Không tìm thấy mặt hàng cần nhập kho.');
        }
        $statement = $pdo->prepare('SELECT * FROM inventory_movements WHERE request_key = ?');
        $statement->execute([$requestKey]);
        $previous = $statement->fetch();
        if ($previous) {
            $previousCost = $previous['unit_cost'] === null ? null : (int) $previous['unit_cost'];
            if ($previous['movement_type'] !== 'receive'
                || (int) $previous['service_id'] !== $serviceId
                || (int) $previous['created_by'] !== (int) $actor['id']
                || (int) $previous['quantity'] !== $quantity || $previousCost !== $unitCost
                || (string) ($previous['supplier'] ?? '') !== $supplier
                || (string) ($previous['notes'] ?? '') !== $notes) {
                throw new RuntimeException('Phiếu này đã được sử dụng. Hãy tải lại trang để tạo phiếu nhập mới.');
            }
            $pdo->commit();
            return (int) $previous['id'];
        }
        if ((int) $service['track_stock'] !== 1) {
            throw new RuntimeException('Mặt hàng này chưa bật theo dõi tồn kho. Vào Dịch vụ để bật trước khi nhập.');
        }
        if ((int) $service['stock_quantity'] + $quantity > 1000000) {
            throw new RuntimeException('Tồn kho sau nhập không được vượt 1.000.000 đơn vị.');
        }
        $service['stock_quantity'] = (int) $service['stock_quantity'] + $quantity;
        $statement = $pdo->prepare('UPDATE services SET stock_quantity = ? WHERE id = ?');
        $statement->execute([$service['stock_quantity'], $serviceId]);
        $id = inventory_record($pdo, $service, null, (int) $actor['id'], 'receive', $quantity, $requestKey, $unitCost, $supplier, $notes);
        $pdo->commit();
        return $id;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
            throw new RuntimeException('Phiếu này đã được sử dụng. Hãy tải lại trang để tạo phiếu nhập mới.');
        }
        throw $exception;
    }
}

function inventory_reserve_order(PDO $pdo, array $service, int $quantity, int $orderId, int $actorId): void
{
    inventory_assert_transaction($pdo);
    if ((int) $service['track_stock'] !== 1) {
        return;
    }
    if ($quantity < 1 || inventory_available($service) < $quantity) {
        throw new RuntimeException('Không đủ hàng. ' . $service['name'] . ' còn có thể gọi ' . inventory_available($service) . ' đơn vị.');
    }
    $service['stock_reserved'] = (int) $service['stock_reserved'] + $quantity;
    $statement = $pdo->prepare('UPDATE services SET stock_reserved = ? WHERE id = ?');
    $statement->execute([$service['stock_reserved'], (int) $service['id']]);
    inventory_record($pdo, $service, $orderId, $actorId, 'reserve', $quantity, 'reserve:' . $orderId);
}

function inventory_finish_order(PDO $pdo, array $order, int $actorId, bool $delivered, string $notes = ''): void
{
    inventory_assert_transaction($pdo);
    $quantity = (int) ($order['inventory_quantity'] ?? 0);
    if ($quantity === 0) {
        return;
    }
    $statement = $pdo->prepare('SELECT id, name, track_stock, stock_quantity, stock_reserved FROM services WHERE id = ? FOR UPDATE');
    $statement->execute([(int) $order['service_id']]);
    $service = $statement->fetch();
    if (!$service || (int) $service['stock_reserved'] < $quantity
        || ($delivered && (int) $service['stock_quantity'] < $quantity)) {
        throw new RuntimeException('Số lượng tồn kho không khớp yêu cầu. Vui lòng liên hệ quản trị viên để kiểm tra.');
    }
    $service['stock_reserved'] = (int) $service['stock_reserved'] - $quantity;
    if ($delivered) {
        $service['stock_quantity'] = (int) $service['stock_quantity'] - $quantity;
    }
    $statement = $pdo->prepare('UPDATE services SET stock_quantity = ?, stock_reserved = ? WHERE id = ?');
    $statement->execute([$service['stock_quantity'], $service['stock_reserved'], (int) $service['id']]);
    $type = $delivered ? 'issue' : 'release';
    inventory_record($pdo, $service, (int) $order['id'], $actorId, $type, $quantity, $type . ':' . (int) $order['id'], null, '', $notes);
}

function inventory_cancel_pending_booking(PDO $pdo, int $bookingId, int $actorId, bool $automatic = false): void
{
    inventory_assert_transaction($pdo);
    if ($actorId < 1) {
        throw new RuntimeException('Không xác định được người xử lý hủy dịch vụ.');
    }
    $statement = $pdo->prepare(
        "SELECT id, service_id, inventory_quantity FROM service_orders
         WHERE booking_id = ? AND status = 'pending' ORDER BY service_id, id FOR UPDATE"
    );
    $statement->execute([$bookingId]);
    $orders = $statement->fetchAll();
    foreach ($orders as $order) {
        inventory_finish_order($pdo, $order, $actorId, false, $automatic ? 'Tự động trả hàng giữ: lượt đặt hết 10 phút chờ thanh toán.' : '');
    }
    $statement = $pdo->prepare("UPDATE service_orders SET status = 'cancelled', handled_by = ? WHERE booking_id = ? AND status = 'pending'");
    $statement->execute([$automatic ? null : $actorId, $bookingId]);
}
