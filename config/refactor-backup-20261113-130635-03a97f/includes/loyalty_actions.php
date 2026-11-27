<?php
declare(strict_types=1);

function loyalty_tiers(): array
{
    return [
        ['key' => 'regular', 'label' => 'Khách thường', 'threshold' => 0, 'discount_percent' => 0, 'class' => 'secondary'],
        ['key' => 'silver', 'label' => 'Bạc', 'threshold' => 500, 'discount_percent' => 5, 'class' => 'secondary'],
        ['key' => 'gold', 'label' => 'Vàng', 'threshold' => 2000, 'discount_percent' => 10, 'class' => 'warning text-dark'],
        ['key' => 'diamond', 'label' => 'Kim cương', 'threshold' => 5000, 'discount_percent' => 18, 'class' => 'info text-dark'],
    ];
}

function loyalty_tier(int $points): array
{
    $points = max(0, $points);
    $tiers = loyalty_tiers();
    $index = 0;
    foreach ($tiers as $i => $tier) {
        if ($points >= $tier['threshold']) {
            $index = $i;
        }
    }
    $current = $tiers[$index];
    $next = $tiers[$index + 1] ?? null;
    $current['next'] = $next;
    $current['remaining'] = $next === null ? 0 : max(0, $next['threshold'] - $points);
    $current['progress'] = $next === null ? 100 : min(100, (int) floor(($points - $current['threshold']) * 100 / ($next['threshold'] - $current['threshold'])));
    return $current;
}

function loyalty_format_points(int|string $points): string
{
    return number_format((int) $points, 0, ',', '.');
}

function loyalty_money_minor(int|float|string $amount): int
{
    $value = (string) $amount;
    if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/D', $value, $matches)) {
        throw new RuntimeException('Số tiền tính điểm không hợp lệ.');
    }
    return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
}

function loyalty_minor_decimal(int $minor): string
{
    return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
}

function loyalty_lock_account(PDO $pdo, int $customerId): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Cập nhật điểm cần thực hiện trong transaction.');
    }
    $statement = $pdo->prepare('INSERT INTO loyalty_accounts (customer_id) VALUES (?) ON DUPLICATE KEY UPDATE customer_id = VALUES(customer_id)');
    $statement->execute([$customerId]);
    $statement = $pdo->prepare('SELECT points_balance, earned_points FROM loyalty_accounts WHERE customer_id = ? FOR UPDATE');
    $statement->execute([$customerId]);
    $account = $statement->fetch();
    if (!$account) {
        throw new RuntimeException('Không tìm thấy tài khoản điểm của khách.');
    }
    return $account;
}

/**
 * The booking row serializes payments; the account row serializes points across bookings.
 * Payments cover the court fee first. Fractions below 1,000 VND carry within the booking.
 */
function loyalty_sync_booking(PDO $pdo, int $bookingId): int
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Ghi điểm và ghi thanh toán phải ở cùng transaction.');
    }
    $statement = $pdo->prepare('SELECT id, customer_id, total_amount FROM bookings WHERE id = ? FOR UPDATE');
    $statement->execute([$bookingId]);
    $booking = $statement->fetch();
    if (!$booking) {
        throw new RuntimeException('Không tìm thấy lượt đặt để ghi điểm.');
    }
    $statement = $pdo->prepare('SELECT id, created_by, amount FROM payments WHERE booking_id = ? ORDER BY id FOR UPDATE');
    $statement->execute([$bookingId]);
    $payments = $statement->fetchAll();
    $courtMinor = loyalty_money_minor($booking['total_amount']);
    $coveredMinor = 0;
    $account = loyalty_lock_account($pdo, (int) $booking['customer_id']);
    $balance = (int) $account['points_balance'];
    $earned = (int) $account['earned_points'];
    $newPoints = 0;
    $insert = $pdo->prepare("INSERT INTO loyalty_entries
        (customer_id, booking_id, payment_id, created_by, entry_type, points_delta, balance_after, eligible_amount, reason, request_key)
        VALUES (?, ?, ?, ?, 'payment', ?, ?, ?, ?, ?)");
    foreach ($payments as $payment) {
        $previousCovered = $coveredMinor;
        $coveredMinor = min($courtMinor, $coveredMinor + loyalty_money_minor($payment['amount']));
        $eligibleMinor = $coveredMinor - $previousCovered;
        $points = intdiv($coveredMinor, 100000) - intdiv($previousCovered, 100000);
        if ($balance > PHP_INT_MAX - $points || $earned > PHP_INT_MAX - $points) {
            throw new RuntimeException('Số dư điểm vượt giới hạn lưu trữ.');
        }
        $after = $balance + $points;
        $reason = $eligibleMinor > 0
            ? 'Tích điểm từ tiền thuê sân đã thanh toán.'
            : 'Khoản thu sau khi tiền sân đã đủ; không phát sinh điểm thuê sân.';
        try {
            $insert->execute([
                (int) $booking['customer_id'], $bookingId, (int) $payment['id'], (int) $payment['created_by'],
                $points, $after, loyalty_minor_decimal($eligibleMinor), $reason, 'payment:' . $payment['id'],
            ]);
            $balance = $after;
            $earned += $points;
            $newPoints += $points;
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
            $existing = $pdo->prepare('SELECT customer_id, booking_id FROM loyalty_entries WHERE payment_id = ? FOR UPDATE');
            $existing->execute([(int) $payment['id']]);
            $entry = $existing->fetch();
            if (!$entry || (int) $entry['customer_id'] !== (int) $booking['customer_id'] || (int) $entry['booking_id'] !== $bookingId) {
                throw new RuntimeException('Hồ sơ điểm của thanh toán không khớp khách hàng. Vui lòng liên hệ quản trị viên.');
            }
        }
    }
    $statement = $pdo->prepare('UPDATE loyalty_accounts SET points_balance = ?, earned_points = ? WHERE customer_id = ?');
    $statement->execute([$balance, $earned, (int) $booking['customer_id']]);
    return $newPoints;
}

function loyalty_award_payment(PDO $pdo, int $paymentId): int
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Ghi điểm và ghi thanh toán phải ở cùng transaction.');
    }
    $statement = $pdo->prepare('SELECT booking_id FROM payments WHERE id = ?');
    $statement->execute([$paymentId]);
    $bookingId = (int) $statement->fetchColumn();
    if ($bookingId < 1) {
        throw new RuntimeException('Không tìm thấy thanh toán để ghi điểm.');
    }
    return loyalty_sync_booking($pdo, $bookingId);
}

function loyalty_customer_summary(PDO $pdo, int $customerId): array
{
    $statement = $pdo->prepare("SELECT c.id, c.full_name, c.phone,
        COALESCE(a.points_balance, 0) AS points_balance, COALESCE(a.earned_points, 0) AS earned_points,
        COALESCE((SELECT SUM(e.eligible_amount) FROM loyalty_entries e WHERE e.customer_id = c.id AND e.entry_type = 'payment'), 0) AS court_paid
        FROM customers c LEFT JOIN loyalty_accounts a ON a.customer_id = c.id WHERE c.id = ?");
    $statement->execute([$customerId]);
    $customer = $statement->fetch();
    if (!$customer) {
        throw new RuntimeException('Không tìm thấy hồ sơ khách hàng.');
    }
    $customer['tier'] = loyalty_tier((int) $customer['points_balance']);
    return $customer;
}

function loyalty_history(PDO $pdo, int $customerId, int $limit = 20, int $offset = 0): array
{
    $statement = $pdo->prepare("SELECT e.*, u.full_name AS actor_name, p.paid_at
        FROM loyalty_entries e LEFT JOIN users u ON u.id = e.created_by LEFT JOIN payments p ON p.id = e.payment_id
        WHERE e.customer_id = ? AND (e.points_delta <> 0 OR e.eligible_amount > 0)
        ORDER BY e.id DESC LIMIT ? OFFSET ?");
    $statement->bindValue(1, $customerId, PDO::PARAM_INT);
    $statement->bindValue(2, max(1, min(100, $limit)), PDO::PARAM_INT);
    $statement->bindValue(3, max(0, $offset), PDO::PARAM_INT);
    $statement->execute();
    return $statement->fetchAll();
}

function loyalty_adjust_points(PDO $pdo, int $customerId, array $actor, int $delta, string $reason, string $requestKey): int
{
    $reason = trim($reason);
    if ($customerId < 1 || $delta === 0 || $delta < -1000000 || $delta > 1000000
        || mb_strlen($reason) < 3 || mb_strlen($reason) > 500 || !preg_match('/^[a-f0-9]{32}$/D', $requestKey)) {
        throw new RuntimeException('Nhập số điểm từ 1 đến 1.000.000 và lý do từ 3 đến 500 ký tự.');
    }
    if ($pdo->inTransaction()) {
        throw new LogicException('Điều chỉnh điểm cần transaction riêng.');
    }
    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT role, is_active FROM users WHERE id = ?');
        $statement->execute([(int) ($actor['id'] ?? 0)]);
        $user = $statement->fetch();
        if (!$user || $user['role'] !== 'admin' || (int) $user['is_active'] !== 1) {
            throw new RuntimeException('Chỉ quản trị viên đang hoạt động được cộng hoặc trừ điểm.');
        }
        $statement = $pdo->prepare('SELECT id FROM customers WHERE id = ?');
        $statement->execute([$customerId]);
        if (!$statement->fetchColumn()) {
            throw new RuntimeException('Không tìm thấy khách hàng.');
        }
        $account = loyalty_lock_account($pdo, $customerId);
        $balance = (int) $account['points_balance'];
        $statement = $pdo->prepare("INSERT INTO loyalty_entries
            (customer_id, created_by, entry_type, points_delta, balance_after, eligible_amount, reason, request_key)
            VALUES (?, ?, 'adjustment', ?, ?, 0, ?, ?)");
        try {
            $statement->execute([$customerId, (int) $actor['id'], $delta, $balance, $reason, 'adjust:' . $requestKey]);
            $id = (int) $pdo->lastInsertId();
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
            $statement = $pdo->prepare('SELECT id, customer_id, created_by, points_delta, reason FROM loyalty_entries WHERE request_key = ? FOR UPDATE');
            $statement->execute(['adjust:' . $requestKey]);
            $previous = $statement->fetch();
            if (!$previous || (int) $previous['customer_id'] !== $customerId || (int) $previous['created_by'] !== (int) $actor['id']
                || (int) $previous['points_delta'] !== $delta || $previous['reason'] !== $reason) {
                throw new RuntimeException('Biểu mẫu này đã được sử dụng. Hãy tải lại trang.');
            }
            $pdo->commit();
            return (int) $previous['id'];
        }
        if ($delta < 0 && $balance < -$delta) {
            throw new RuntimeException('Không thể trừ quá số dư hiện có (' . loyalty_format_points($balance) . ' điểm).');
        }
        if ($delta > 0 && $balance > PHP_INT_MAX - $delta) {
            throw new RuntimeException('Số dư điểm vượt giới hạn lưu trữ.');
        }
        $after = $balance + $delta;
        $statement = $pdo->prepare('UPDATE loyalty_entries SET balance_after = ? WHERE id = ?');
        $statement->execute([$after, $id]);
        $statement = $pdo->prepare('UPDATE loyalty_accounts SET points_balance = ? WHERE customer_id = ?');
        $statement->execute([$after, $customerId]);
        $pdo->commit();
        return $id;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
