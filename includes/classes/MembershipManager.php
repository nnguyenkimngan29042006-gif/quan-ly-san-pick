<?php
declare(strict_types=1);

/** Hạng thành viên, giá ưu đãi và tích điểm từ thanh toán tiền sân. */
final class MembershipManager
{
    public static function tiers(): array
    {
        return [
            ['key' => 'regular', 'label' => 'Khách thường', 'threshold' => 0, 'discount_percent' => 0, 'class' => 'secondary'],
            ['key' => 'silver', 'label' => 'Bạc', 'threshold' => 500, 'discount_percent' => 5, 'class' => 'secondary'],
            ['key' => 'gold', 'label' => 'Vàng', 'threshold' => 2000, 'discount_percent' => 10, 'class' => 'warning text-dark'],
            ['key' => 'diamond', 'label' => 'Kim cương', 'threshold' => 5000, 'discount_percent' => 18, 'class' => 'info text-dark'],
        ];
    }
    
    public static function tier(int $points): array
    {
        $points = max(0, $points);
        $tiers = self::tiers();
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
    
    public static function formatPoints(int|string $points): string
    {
        return number_format((int) $points, 0, ',', '.');
    }
    
    public static function moneyMinor(int|float|string $amount): int
    {
        $value = (string) $amount;
        if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/D', $value, $matches)) {
            throw new RuntimeException('Số tiền tính điểm không hợp lệ.');
        }
        return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
    }
    
    public static function minorDecimal(int $minor): string
    {
        return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
    
    public static function lockAccount(PDO $pdo, int $customerId): array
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
    public static function syncBooking(PDO $pdo, int $bookingId): int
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
        $courtMinor = self::moneyMinor($booking['total_amount']);
        $coveredMinor = 0;
        $account = self::lockAccount($pdo, (int) $booking['customer_id']);
        $balance = (int) $account['points_balance'];
        $earned = (int) $account['earned_points'];
        $newPoints = 0;
        $insert = $pdo->prepare("INSERT INTO loyalty_entries
            (customer_id, booking_id, payment_id, created_by, entry_type, points_delta, balance_after, eligible_amount, reason, request_key)
            VALUES (?, ?, ?, ?, 'payment', ?, ?, ?, ?, ?)");
        foreach ($payments as $payment) {
            $previousCovered = $coveredMinor;
            $coveredMinor = min($courtMinor, $coveredMinor + self::moneyMinor($payment['amount']));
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
                    $points, $after, self::minorDecimal($eligibleMinor), $reason, 'payment:' . $payment['id'],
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
    
    public static function awardPayment(PDO $pdo, int $paymentId): int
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
        return self::syncBooking($pdo, $bookingId);
    }
    
    public static function customerSummary(PDO $pdo, int $customerId): array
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
        $customer['tier'] = self::tier((int) $customer['points_balance']);
        return $customer;
    }
    
    public static function history(PDO $pdo, int $customerId, int $limit = 20, int $offset = 0): array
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
    
    public static function adjustPoints(PDO $pdo, int $customerId, array $actor, int $delta, string $reason, string $requestKey): int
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
            $account = self::lockAccount($pdo, $customerId);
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
                throw new RuntimeException('Không thể trừ quá số dư hiện có (' . self::formatPoints($balance) . ' điểm).');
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
    
    public static function bookingMembership(PDO $pdo, int $customerId, bool $forUpdate = false): array
    {
        if ($customerId < 1) {
            throw new RuntimeException('Khách hàng không hợp lệ.');
        }
        if ($forUpdate) {
            $account = self::lockAccount($pdo, $customerId);
            $points = (int) $account['points_balance'];
        } else {
            $statement = $pdo->prepare('SELECT points_balance FROM loyalty_accounts WHERE customer_id = ?');
            $statement->execute([$customerId]);
            $points = (int) ($statement->fetchColumn() ?: 0);
        }
        $tier = self::tier($points);
        return [
            'membership_tier' => $tier['key'],
            'membership_label' => $tier['label'],
            'discount_percent' => (int) $tier['discount_percent'],
            'points_balance' => $points,
        ];
    }
    
    /** Return the court price snapshot in decimal money strings; services are separate. */
    public static function bookingPrice(int|float|string $hourlyRate, int $minutes, array $membership): array
    {
        if ($minutes < 1 || $minutes > 1440) {
            throw new RuntimeException('Thời lượng đặt sân không hợp lệ.');
        }
        $rate = (string) $hourlyRate;
        if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', $rate, $match)) {
            throw new RuntimeException('Giá thuê sân không hợp lệ.');
        }
        $rateMinor = (int) $match[1] * 100 + (int) str_pad($match[2] ?? '', 2, '0');
        $percent = filter_var($membership['discount_percent'] ?? null, FILTER_VALIDATE_INT);
        if ($percent === false || $percent < 0 || $percent > 100) {
            throw new RuntimeException('Mức giảm giá thành viên không hợp lệ.');
        }
        $tier = (string) ($membership['membership_tier'] ?? '');
        $labels = array_column(self::tiers(), 'label', 'key');
        if (!array_key_exists($tier, $labels)) {
            throw new RuntimeException('Hạng thành viên không hợp lệ.');
        }
        // All court charges and discounts are rounded to whole VND, as in the existing booking flow.
        $subtotal = intdiv($rateMinor * $minutes + 3000, 6000);
        $discount = intdiv($subtotal * $percent + 50, 100);
        $total = $subtotal - $discount;
        if ($subtotal > 9999999999 || $discount > 9999999999 || $total > 9999999999) {
            throw new RuntimeException('Tổng tiền thuê sân vượt giới hạn lưu trữ.');
        }
        return [
            'membership_tier' => $tier,
            'membership_label' => $labels[$tier],
            'discount_percent' => $percent,
            'subtotal_amount' => $subtotal . '.00',
            'discount_amount' => $discount . '.00',
            'total_amount' => $total . '.00',
        ];
    }
    
    /** Calculate a booking across the tariff windows described in the project specification.
     * The booking interval is split into 30-minute blocks so crossing a price boundary
     * (for example 17:30–18:30) is charged at the correct rate for each half-hour.
     */
    public static function bookingPriceForRange(int|float|string $hourlyRate, DateTimeImmutable $start, DateTimeImmutable $end, array $membership): array
    {
        if ($end <= $start) {
            throw new RuntimeException('Thời gian kết thúc phải sau thời gian bắt đầu.');
        }
        $minutes = (int) (($end->getTimestamp() - $start->getTimestamp()) / 60);
        if ($minutes < 30 || $minutes > 1440 || $minutes % 30 !== 0) {
            throw new RuntimeException('Thời lượng đặt sân phải theo bước 30 phút và không quá 24 giờ.');
        }
        $rate = (string) $hourlyRate;
        if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', $rate, $match)) {
            throw new RuntimeException('Giá thuê sân không hợp lệ.');
        }
        $baseMinor = (int) $match[1] * 100 + (int) str_pad($match[2] ?? '', 2, '0');
        $subtotalMinor = 0;
        $cursor = $start;
        while ($cursor < $end) {
            $hour = (int) $cursor->format('G');
            $adjustment = 0;
            if ($hour >= 1 && $hour < 4) {
                $adjustment = -50000;
            } elseif ($hour >= 4 && $hour < 7) {
                $adjustment = -30000;
            } elseif ($hour >= 18 && $hour < 22) {
                $adjustment = 50000;
            }
            $segmentRateMinor = max(0, $baseMinor + $adjustment * 100);
            $subtotalMinor += intdiv($segmentRateMinor, 2);
            $cursor = $cursor->modify('+30 minutes');
        }
        $percent = filter_var($membership['discount_percent'] ?? null, FILTER_VALIDATE_INT);
        if ($percent === false || $percent < 0 || $percent > 100) {
            throw new RuntimeException('Mức giảm giá thành viên không hợp lệ.');
        }
        $tier = (string) ($membership['membership_tier'] ?? '');
        $labels = array_column(self::tiers(), 'label', 'key');
        if (!array_key_exists($tier, $labels)) {
            throw new RuntimeException('Hạng thành viên không hợp lệ.');
        }
        $subtotal = intdiv($subtotalMinor + 50, 100);
        $discount = intdiv($subtotal * $percent + 50, 100);
        $total = $subtotal - $discount;
        if ($subtotal > 9999999999 || $discount > 9999999999 || $total > 9999999999) {
            throw new RuntimeException('Tổng tiền thuê sân vượt giới hạn lưu trữ.');
        }
        return [
            'membership_tier' => $tier,
            'membership_label' => $labels[$tier],
            'discount_percent' => $percent,
            'subtotal_amount' => $subtotal . '.00',
            'discount_amount' => $discount . '.00',
            'total_amount' => $total . '.00',
        ];
    }

    /** Use the booking's saved tier and amounts, including migrated historical charges. */
    public static function bookingPriceSnapshot(array $booking): array
    {
        $labels = array_column(self::tiers(), 'label', 'key');
        $tier = (string) ($booking['membership_tier'] ?? 'regular');
        if (!array_key_exists($tier, $labels)) {
            $tier = 'regular';
        }
        return [
            'membership_tier' => $tier,
            'membership_label' => $labels[$tier],
            'discount_percent' => (int) ($booking['discount_percent'] ?? 0),
            'subtotal_amount' => (string) ($booking['subtotal_amount'] ?? $booking['total_amount'] ?? '0.00'),
            'discount_amount' => (string) ($booking['discount_amount'] ?? '0.00'),
            'total_amount' => (string) ($booking['total_amount'] ?? '0.00'),
        ];
    }
}
