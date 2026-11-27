<?php
declare(strict_types=1);

/** Đơn dịch vụ và tồn kho dùng chung một giao dịch khi giữ hoặc xuất hàng. */
final class ServiceInventoryManager
{
    public static function available(array $service): int
    {
        return max(0, (int) $service['stock_quantity'] - (int) $service['stock_reserved']);
    }

    public static function movementLabel(string $type): string
    {
        return match ($type) {
            'receive' => 'Nhập kho',
            'reserve' => 'Giữ hàng cho khách',
            'release' => 'Trả hàng đã giữ',
            'issue' => 'Xuất phục vụ',
            default => 'Không xác định',
        };
    }

    public static function assertTransaction(PDO $pdo): void
    {
        if (!$pdo->inTransaction()) {
            throw new LogicException('Stock changes require an active transaction.');
        }
    }

    public static function recordMovement(PDO $pdo, array $service, ?int $orderId, int $actorId, string $type, int $quantity, string $requestKey, ?int $unitCost = null, string $supplier = '', string $notes = ''): int
    {
        self::assertTransaction($pdo);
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

    public static function receiveInventory(PDO $pdo, array $actor, array $input): int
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
            $id = self::recordMovement($pdo, $service, null, (int) $actor['id'], 'receive', $quantity, $requestKey, $unitCost, $supplier, $notes);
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

    public static function reserveOrder(PDO $pdo, array $service, int $quantity, int $orderId, int $actorId): void
    {
        self::assertTransaction($pdo);
        if ((int) $service['track_stock'] !== 1) {
            return;
        }
        if ($quantity < 1 || self::available($service) < $quantity) {
            throw new RuntimeException('Không đủ hàng. ' . $service['name'] . ' còn có thể gọi ' . self::available($service) . ' đơn vị.');
        }
        $service['stock_reserved'] = (int) $service['stock_reserved'] + $quantity;
        $statement = $pdo->prepare('UPDATE services SET stock_reserved = ? WHERE id = ?');
        $statement->execute([$service['stock_reserved'], (int) $service['id']]);
        self::recordMovement($pdo, $service, $orderId, $actorId, 'reserve', $quantity, 'reserve:' . $orderId);
    }

    public static function finishOrder(PDO $pdo, array $order, int $actorId, bool $delivered, string $notes = ''): void
    {
        self::assertTransaction($pdo);
        $quantity = (int) ($order['inventory_quantity'] ?? 0);
        if ($quantity === 0) {
            return;
        }
        $statement = $pdo->prepare('SELECT id, code, name, track_stock, stock_quantity, stock_reserved FROM services WHERE id = ? FOR UPDATE');
        $statement->execute([(int) $order['service_id']]);
        $service = $statement->fetch();
        if (!$service || (int) $service['stock_reserved'] < $quantity
            || ($delivered && (int) $service['stock_quantity'] < $quantity)) {
            throw new RuntimeException('Số lượng tồn kho không khớp yêu cầu. Vui lòng liên hệ quản trị viên để kiểm tra.');
        }

        // Nếu mã dịch vụ trùng SKU, đây là hàng hóa lấy từ kho trung tâm.
        $productStatement = $pdo->prepare('SELECT * FROM warehouse_products WHERE sku = ? FOR UPDATE');
        $productStatement->execute([(string) $service['code']]);
        $product = $productStatement->fetch();

        if ($product) {
            if ($delivered && (int) $product['allow_rent'] === 1 && (int) $product['allow_sale'] === 0) {
                // Cho thuê: không giảm tài sản sở hữu; chuyển số lượng sang đang thuê.
                if ((int) $product['stock_quantity'] - (int) $product['rented_quantity'] < $quantity) {
                    throw new RuntimeException('Không đủ dụng cụ còn trống để cho thuê. Vui lòng kiểm tra kho.');
                }
                $bookingId = (int) ($order['booking_id'] ?? 0);
                $bookingStatement = $pdo->prepare(
                    'SELECT b.end_at, cu.full_name, cu.phone FROM bookings b JOIN customers cu ON cu.id = b.customer_id WHERE b.id = ?'
                );
                $bookingStatement->execute([$bookingId]);
                $booking = $bookingStatement->fetch();
                if (!$booking) {
                    throw new RuntimeException('Không tìm thấy thông tin khách thuê để lập phiếu dụng cụ.');
                }
                $rentalCode = 'DV' . date('ymdHis') . strtoupper(bin2hex(random_bytes(2)));
                $rentalStatement = $pdo->prepare(
                    "INSERT INTO warehouse_rentals (rental_code, customer_name, customer_phone, created_by, rented_at, due_at, deposit_amount, rental_amount, note, status)
                     VALUES (?, ?, ?, ?, NOW(), ?, 0, 0, ?, 'renting')"
                );
                $rentalStatement->execute([
                    $rentalCode, $booking['full_name'], $booking['phone'], $actorId,
                    $booking['end_at'], 'Tạo từ yêu cầu dịch vụ #' . (int) $order['id'],
                ]);
                $rentalId = (int) $pdo->lastInsertId();
                $itemStatement = $pdo->prepare(
                    'INSERT INTO warehouse_rental_items (rental_id, product_id, quantity, hourly_rate, hours_count, line_total) VALUES (?, ?, ?, 0, 1, 0)'
                );
                $itemStatement->execute([$rentalId, (int) $product['id'], $quantity]);
                $newRented = (int) $product['rented_quantity'] + $quantity;
                $updateProduct = $pdo->prepare('UPDATE warehouse_products SET rented_quantity = ? WHERE id = ?');
                $updateProduct->execute([$newRented, (int) $product['id']]);
                $movement = $pdo->prepare(
                    "INSERT INTO warehouse_movements (product_id, actor_id, movement_type, quantity, stock_after, rented_after, reference_code, note)
                     VALUES (?, ?, 'rent', ?, ?, ?, ?, ?)"
                );
                $movement->execute([
                    (int) $product['id'], $actorId, $quantity, (int) $product['stock_quantity'],
                    $newRented, $rentalCode, 'Cho thuê từ yêu cầu dịch vụ #' . (int) $order['id'],
                ]);
                $product['rented_quantity'] = $newRented;
            } elseif ($delivered) {
                // Bán/tiêu hao: xuất khỏi tồn kho trung tâm.
                if ((int) $product['stock_quantity'] - (int) $product['rented_quantity'] < $quantity) {
                    throw new RuntimeException('Kho trung tâm không còn đủ số lượng để phục vụ yêu cầu này.');
                }
                $newStock = (int) $product['stock_quantity'] - $quantity;
                $updateProduct = $pdo->prepare('UPDATE warehouse_products SET stock_quantity = ? WHERE id = ?');
                $updateProduct->execute([$newStock, (int) $product['id']]);
                $movement = $pdo->prepare(
                    "INSERT INTO warehouse_movements (product_id, actor_id, movement_type, quantity, stock_after, rented_after, reference_code, note)
                     VALUES (?, ?, 'sale', ?, ?, ?, ?, ?)"
                );
                $movement->execute([
                    (int) $product['id'], $actorId, -$quantity, $newStock,
                    (int) $product['rented_quantity'], 'DV' . (int) $order['id'],
                    'Xuất kho theo yêu cầu dịch vụ #' . (int) $order['id'],
                ]);
                $product['stock_quantity'] = $newStock;
            }

            $pendingStatement = $pdo->prepare(
                "SELECT COALESCE(SUM(inventory_quantity), 0) FROM service_orders
                 WHERE service_id = ? AND status = 'pending' AND id <> ?"
            );
            $pendingStatement->execute([(int) $service['id'], (int) $order['id']]);
            $pendingQuantity = (int) $pendingStatement->fetchColumn();
            $service['stock_quantity'] = (int) $product['stock_quantity'];
            $service['stock_reserved'] = min(
                (int) $product['stock_quantity'],
                (int) $product['rented_quantity'] + $pendingQuantity
            );
        } else {
            $service['stock_reserved'] = (int) $service['stock_reserved'] - $quantity;
            if ($delivered) {
                $service['stock_quantity'] = (int) $service['stock_quantity'] - $quantity;
            }
        }

        $statement = $pdo->prepare('UPDATE services SET stock_quantity = ?, stock_reserved = ? WHERE id = ?');
        $statement->execute([$service['stock_quantity'], $service['stock_reserved'], (int) $service['id']]);
        $type = $delivered ? 'issue' : 'release';
        self::recordMovement($pdo, $service, (int) $order['id'], $actorId, $type, $quantity, $type . ':' . (int) $order['id'], null, '', $notes);
    }

    public static function cancelPendingBooking(PDO $pdo, int $bookingId, int $actorId, bool $automatic = false): void
    {
        self::assertTransaction($pdo);
        if ($actorId < 1) {
            throw new RuntimeException('Không xác định được người xử lý hủy dịch vụ.');
        }
        $statement = $pdo->prepare(
            "SELECT id, booking_id, service_id, inventory_quantity FROM service_orders
             WHERE booking_id = ? AND status = 'pending' ORDER BY service_id, id FOR UPDATE"
        );
        $statement->execute([$bookingId]);
        $orders = $statement->fetchAll();
        foreach ($orders as $order) {
            self::finishOrder($pdo, $order, $actorId, false, $automatic ? 'Tự động trả hàng giữ: lượt đặt hết thời hạn giữ sân chờ thanh toán.' : '');
        }
        $statement = $pdo->prepare("UPDATE service_orders SET status = 'cancelled', handled_by = ? WHERE booking_id = ? AND status = 'pending'");
        $statement->execute([$automatic ? null : $actorId, $bookingId]);
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Chờ phục vụ',
            'delivered' => 'Đã phục vụ',
            'cancelled' => 'Đã hủy',
            default => 'Không xác định',
        };
    }

    public static function statusClass(string $status): string
    {
        return match ($status) {
            'pending' => 'warning',
            'delivered' => 'success',
            'cancelled' => 'secondary',
            default => 'secondary',
        };
    }

    public static function assertActor(array $actor, array $booking): void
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

    public static function assertSameRequest(array $order, int $bookingId, array $actor, int $serviceId, int $quantity, string $notes): void
    {
        if ((int) $order['booking_id'] !== $bookingId
            || (int) $order['created_by'] !== (int) $actor['id']
            || (int) $order['service_id'] !== $serviceId
            || (int) $order['quantity'] !== $quantity
            || (string) ($order['notes'] ?? '') !== $notes) {
            throw new RuntimeException('Mã yêu cầu đã được sử dụng. Hãy tải lại trang để gọi dịch vụ mới.');
        }
    }

    public static function orderService(PDO $pdo, int $bookingId, array $actor, array $input): int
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
            self::assertActor($actor, $booking);
            booking_assert_not_expired($pdo, $booking);
    
            $statement = $pdo->prepare('SELECT id, booking_id, created_by, service_id, quantity, notes FROM service_orders WHERE request_key = ?');
            $statement->execute([$requestKey]);
            $previous = $statement->fetch();
            if ($previous) {
                self::assertSameRequest($previous, $bookingId, $actor, $serviceId, $quantity, $notes);
                $pdo->commit();
                return (int) $previous['id'];
            }
            if (!in_array($booking['status'], ['awaiting_payment', 'pending', 'confirmed'], true)
                || new DateTimeImmutable($booking['end_at']) <= new DateTimeImmutable('now')) {
                throw new RuntimeException('Chỉ có thể gọi dịch vụ cho lượt đặt đang hoạt động và chưa hết giờ.');
            }
    
            $statement = $pdo->prepare('SELECT id, code, name, unit, price, is_active, track_stock, stock_quantity, stock_reserved FROM services WHERE id = ? FOR UPDATE');
            $statement->execute([$serviceId]);
            $service = $statement->fetch();
            if (!$service || (int) $service['is_active'] !== 1) {
                throw new RuntimeException('Dịch vụ này đang tạm ngừng. Hãy chọn dịch vụ khác.');
            }
            $available = (int) $service['track_stock'] === 1 ? self::available($service) : null;
            if ($available !== null && $available < $quantity) {
                if ($available === 0) {
                    throw new RuntimeException($service['name'] . ' đã hết hàng. Hãy chọn dịch vụ khác.');
                }
                throw new RuntimeException('Không đủ hàng. ' . $service['name'] . ' còn ' . $available . ' ' . $service['unit'] . ' có thể gọi.');
            }
            $inventoryQuantity = (int) $service['track_stock'] === 1 ? $quantity : 0;
            $unitPrice = (float) $service['price'];
            $productModeStatement = $pdo->prepare('SELECT allow_sale, allow_rent FROM warehouse_products WHERE sku = ? LIMIT 1');
            $productModeStatement->execute([(string) $service['code']]);
            $productMode = $productModeStatement->fetch();
            $rentOnly = $productMode && (int) $productMode['allow_rent'] === 1 && (int) $productMode['allow_sale'] === 0;
            $rentalHours = $rentOnly
                ? max(0.5, (strtotime((string) $booking['end_at']) - strtotime((string) $booking['start_at'])) / 3600)
                : 1.0;
            $totalAmount = round($unitPrice * $quantity * $rentalHours, 0);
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
            self::reserveOrder($pdo, $service, $quantity, $id, (int) $actor['id']);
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

    public static function cancelServiceOrder(PDO $pdo, int $orderId, array $actor): void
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
            self::assertActor($actor, $booking);
            booking_assert_not_expired($pdo, $booking);
            $statement = $pdo->prepare('SELECT id, booking_id, service_id, inventory_quantity, status, total_amount FROM service_orders WHERE id = ? AND booking_id = ? FOR UPDATE');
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
            self::finishOrder($pdo, $order, (int) $actor['id'], false);
            $statement = $pdo->prepare("UPDATE service_orders SET status = 'cancelled', handled_by = ? WHERE id = ?");
            $statement->execute([(int) $actor['id'], $orderId]);
            refresh_booking_payment_state($pdo, $booking);
            $pdo->commit();
        } catch (Throwable $exception) {
            booking_finish_failed_action($pdo, $exception);
            throw $exception;
        }
    }

    public static function markServiceDelivered(PDO $pdo, int $orderId, array $actor): void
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
            $statement = $pdo->prepare('SELECT id, booking_id, service_id, inventory_quantity, status FROM service_orders WHERE id = ? AND booking_id = ? FOR UPDATE');
            $statement->execute([$orderId, $bookingId]);
            $order = $statement->fetch();
            if (!$order || $order['status'] !== 'pending') {
                throw new RuntimeException('Yêu cầu dịch vụ đã được xử lý. Hãy tải lại danh sách.');
            }
            self::finishOrder($pdo, $order, (int) $actor['id'], true);
            $statement = $pdo->prepare("UPDATE service_orders SET status = 'delivered', handled_by = ? WHERE id = ?");
            $statement->execute([(int) $actor['id'], $orderId]);
            refresh_booking_payment_state($pdo, $booking);
            $pdo->commit();
        } catch (Throwable $exception) {
            booking_finish_failed_action($pdo, $exception);
            throw $exception;
        }
    }
}
