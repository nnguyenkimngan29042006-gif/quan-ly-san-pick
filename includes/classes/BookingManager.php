<?php
declare(strict_types=1);

/** A customer's payment hold can expire while a locked booking is being edited. */
final class BookingHoldExpired extends RuntimeException {}

/**
 * Coordinates reservations, their ten-minute payment holds and login drafts.
 * The booking row is locked before a payment state change; creating a booking
 * locks the court so competing requests cannot reserve the same time slot.
 */
final class BookingManager
{
    public static function isClosed(string $status): bool
    {
        return in_array($status, ['cancelled', 'expired'], true);
    }

    /** Caller locks the booking first to avoid a stale payment snapshot. */
    public static function paymentFacts(PDO $pdo, int $bookingId): array
    {
        inventory_assert_transaction($pdo);
        $statement = $pdo->prepare('SELECT amount FROM payments WHERE booking_id = ? ORDER BY id FOR UPDATE');
        $statement->execute([$bookingId]);
        $paid = array_sum(array_map('floatval', $statement->fetchAll(PDO::FETCH_COLUMN)));
        $statement = $pdo->prepare("SELECT id FROM payment_proofs WHERE booking_id = ? AND status = 'pending' LIMIT 1 FOR UPDATE");
        $statement->execute([$bookingId]);
        $proofPending = (bool) $statement->fetchColumn();
        $statement = $pdo->prepare("SELECT id FROM service_orders WHERE booking_id = ? AND status = 'delivered' LIMIT 1 FOR UPDATE");
        $statement->execute([$bookingId]);
        return ['paid' => $paid, 'proof_pending' => $proofPending, 'delivered' => (bool) $statement->fetchColumn()];
    }

    public static function expireLockedBooking(PDO $pdo, array $booking): bool
    {
        inventory_assert_transaction($pdo);
        if ($booking['status'] !== 'awaiting_payment' || ($booking['booking_source'] ?? '') !== 'customer'
            || empty($booking['payment_deadline_at'])) return false;
        $now = (string) $pdo->query('SELECT NOW()')->fetchColumn();
        if ($booking['payment_deadline_at'] > $now) return false;
        $facts = self::paymentFacts($pdo, (int) $booking['id']);
        if ($facts['proof_pending'] || $facts['delivered']) return false;
        if ($facts['paid'] > 0) {
            $already = $pdo->prepare('SELECT id FROM refund_requests WHERE booking_id = ? LIMIT 1 FOR UPDATE');
            $already->execute([(int) $booking['id']]);
            if (!$already->fetchColumn()) {
                $pdo->prepare("INSERT INTO refund_requests(booking_id,customer_id,requested_amount,reason,status) VALUES(?,?,?,'Tự động hết hạn phần thanh toán còn lại; cần đối soát khoản đã thu.','pending')")
                    ->execute([(int)$booking['id'],(int)$booking['customer_id'],$facts['paid']]);
            }
        }
        inventory_cancel_pending_booking($pdo, (int) $booking['id'], (int) $booking['created_by'], true);
        $statement = $pdo->prepare("UPDATE bookings SET status = 'expired', expired_at = NOW() WHERE id = ? AND status = 'awaiting_payment'");
        $statement->execute([(int) $booking['id']]);
        return $statement->rowCount() === 1;
    }

    public static function assertNotExpired(PDO $pdo, array $booking): void
    {
        if ($booking['status'] === 'expired' || self::expireLockedBooking($pdo, $booking)) {
            throw new BookingHoldExpired('Đã hết thời hạn giữ sân chờ thanh toán. Khung giờ đã được trả lại; vui lòng chọn sân và đặt lại.');
        }
    }

    public static function expireUnpaidBookings(PDO $pdo, ?int $courtId = null): int
    {
        $sql = "SELECT id FROM bookings WHERE booking_source = 'customer' AND status = 'awaiting_payment'
            AND payment_deadline_at <= NOW()";
        $params = [];
        if ($courtId !== null) { $sql .= ' AND court_id = ?'; $params[] = $courtId; }
        $sql .= ' ORDER BY id';
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        $ids = $statement->fetchAll(PDO::FETCH_COLUMN);
        $expired = 0;
        foreach ($ids as $id) {
            $ownsTransaction = !$pdo->inTransaction();
            try {
                if ($ownsTransaction) $pdo->beginTransaction();
                $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
                $statement->execute([(int) $id]);
                $booking = $statement->fetch();
                if ($booking && self::expireLockedBooking($pdo, $booking)) $expired++;
                if ($ownsTransaction) $pdo->commit();
            } catch (Throwable $exception) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                throw $exception;
            }
        }
        return $expired;
    }

    /** Run after changing a proof or payment while the booking row is locked. */
    public static function refreshPaymentState(PDO $pdo, array $booking): bool
    {
        inventory_assert_transaction($pdo);
        if (self::isClosed($booking['status']) || $booking['status'] === 'completed') return false;
        $facts = self::paymentFacts($pdo, (int) $booking['id']);
        $status = $booking['status'];
        $deadline = null;
        if ($facts['paid'] + 0.009 >= (float) $booking['total_amount']) {
            $status = 'confirmed';
        } elseif (($booking['booking_source'] ?? 'staff') === 'customer' && $status !== 'confirmed') {
            if ($facts['proof_pending']) {
                $status = 'pending';
            } else {
                $status = 'awaiting_payment';
                if (!$facts['delivered']) {
                    if ($facts['paid'] > 0) {
                        $deadlineStatement = $pdo->prepare('SELECT DATE_SUB(?, INTERVAL 24 HOUR)');
                        $deadlineStatement->execute([$booking['start_at']]);
                        $deadline = (string)$deadlineStatement->fetchColumn();
                    } else {
                        $deadline = $booking['payment_deadline_at'] ?? null;
                        if ($deadline === null) {
                            $deadlineStatement = $pdo->prepare("SELECT CASE WHEN DATE(?) = CURDATE() THEN LEAST(DATE_ADD(NOW(), INTERVAL 15 MINUTE), ?) ELSE LEAST(DATE_ADD(NOW(), INTERVAL 24 HOUR), ?) END");
                            $deadlineStatement->execute([$booking['start_at'], $booking['start_at'], $booking['start_at']]);
                            $deadline = (string) $deadlineStatement->fetchColumn();
                        }
                    }
                }
            }
        }
        $statement = $pdo->prepare('UPDATE bookings SET status = ?, payment_deadline_at = ? WHERE id = ?');
        $statement->execute([$status, $deadline, (int) $booking['id']]);
        return $status === 'confirmed' && $booking['status'] !== 'confirmed';
    }

    /** Preserve an expired hold when the caller rolls back an unsuccessful edit. */
    public static function finishFailedAction(PDO $pdo, Throwable $exception): void
    {
        if (!$pdo->inTransaction()) return;
        if ($exception instanceof BookingHoldExpired) $pdo->commit();
        else $pdo->rollBack();
    }

    public static function totals(PDO $pdo, int $bookingId): array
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

    public static function createForCustomer(PDO $pdo, array $user, array $input): int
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
            self::expireUnpaidBookings($pdo, (int) $courtId);
            $statement = $pdo->prepare("SELECT id FROM bookings WHERE court_id = ? AND status NOT IN ('cancelled', 'expired') AND start_at < ? AND end_at > ? LIMIT 1 FOR UPDATE");
            $statement->execute([$courtId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
            if ($statement->fetchColumn()) {
                throw new RuntimeException('Khung giờ này vừa có người đặt. Hãy chọn thời gian khác.');
            }
            $rate = (string) $court['hourly_rate'];
            $membership = booking_membership($pdo, (int) $account['customer_id'], true);
            $price = booking_price_for_range($rate, $start, $end, $membership);
            $statement = $pdo->prepare("INSERT INTO bookings
                (customer_id, court_id, created_by, booking_source, start_at, end_at, status, payment_deadline_at, hourly_rate,
                 membership_tier, discount_percent, subtotal_amount, discount_amount, total_amount, notes)
                VALUES (?, ?, ?, 'customer', ?, ?, 'awaiting_payment', CASE WHEN DATE(?) = CURDATE() THEN LEAST(DATE_ADD(NOW(), INTERVAL 15 MINUTE), ?) ELSE LEAST(DATE_ADD(NOW(), INTERVAL 24 HOUR), ?) END, ?, ?, ?, ?, ?, ?, ?)");
            $statement->execute([
                (int) $account['customer_id'], $courtId, (int) $user['id'],
                $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'),
                $start->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s'), $rate,
                $price['membership_tier'], $price['discount_percent'], $price['subtotal_amount'],
                $price['discount_amount'], $price['total_amount'], $notes ?: null,
            ]);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            return $id;
        } catch (Throwable $exception) {
            self::finishFailedAction($pdo, $exception);
            throw $exception;
        }
    }

    public static function cancel(PDO $pdo, int $bookingId, ?int $customerId = null): void
    {
        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
            $statement->execute([$bookingId]);
            $booking = $statement->fetch();
            if (!$booking || ($customerId !== null && (int) $booking['customer_id'] !== $customerId)) {
                throw new RuntimeException('Không tìm thấy lượt đặt sân.');
            }
            self::assertNotExpired($pdo, $booking);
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
            $totals = self::totals($pdo, $bookingId);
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
            self::finishFailedAction($pdo, $exception);
            throw $exception;
        }
    }

    public static function draftHasRange(array $input): bool
    {
        return array_key_exists('start_at', $input) || array_key_exists('end_at', $input);
    }

    public static function draftFields(array $input): array
    {
        return [
            'court_id' => filter_var($input['court_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0,
            'start_at' => is_string($input['start_at'] ?? null) ? substr($input['start_at'], 0, 16) : '',
            'end_at' => is_string($input['end_at'] ?? null) ? substr($input['end_at'], 0, 16) : '',
        ];
    }

    public static function validateDraft(PDO $pdo, array $input): array
    {
        self::expireUnpaidBookings($pdo);
        $draft = self::draftFields($input);
        $startInput = is_string($input['start_at'] ?? null) ? $input['start_at'] : '';
        $endInput = is_string($input['end_at'] ?? null) ? $input['end_at'] : '';
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $startInput)
            || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $endInput)) {
            throw new RuntimeException('Ngày giờ đã chọn không hợp lệ. Hãy chọn lại trên lịch sân.');
        }
        $start = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $startInput);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $endInput);
        if ($draft['court_id'] < 1 || !$start || !$end
            || $start->format('Y-m-d\TH:i') !== $startInput || $end->format('Y-m-d\TH:i') !== $endInput) {
            throw new RuntimeException('Lựa chọn sân hoặc ngày giờ không hợp lệ. Hãy chọn lại trên lịch sân.');
        }
        if ($start <= new DateTimeImmutable('now')) {
            throw new RuntimeException('Khung giờ bạn chọn đã qua. Hãy chọn một khung giờ trong tương lai.');
        }
        if (isset($input['date']) && (!is_string($input['date']) || $input['date'] !== $start->format('Y-m-d'))) {
            throw new RuntimeException('Ngày chơi không khớp với khung giờ đã chọn. Hãy chọn lại trên lịch sân.');
        }
        booking_range_minutes($start, $end);
        $statement = $pdo->prepare('SELECT id FROM courts WHERE id = ? AND is_active = 1');
        $statement->execute([$draft['court_id']]);
        if (!$statement->fetchColumn()) {
            throw new RuntimeException('Sân đã tạm ngừng hoặc không còn tồn tại. Hãy chọn sân khác.');
        }
        $statement = $pdo->prepare("SELECT id FROM bookings WHERE court_id = ? AND status NOT IN ('cancelled', 'expired') AND start_at < ? AND end_at > ? LIMIT 1");
        $statement->execute([$draft['court_id'], $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
        if ($statement->fetchColumn()) {
            throw new RuntimeException('Khung giờ này đã có người đặt. Hãy chọn khung giờ khác trên lịch sân.');
        }
        $draft['date'] = $start->format('Y-m-d');
        return $draft;
    }

    public static function saveDraft(array $draft): void
    {
        $_SESSION['booking_draft'] = [
            'fields' => self::draftFields($draft),
            'expires_at' => time() + 30 * 60,
        ];
    }

    public static function clearDraft(): void
    {
        unset($_SESSION['booking_draft']);
    }

    public static function afterLogin(PDO $pdo, array $user): string
    {
        $saved = $_SESSION['booking_draft'] ?? null;
        self::clearDraft();
        if (($user['role'] ?? '') !== 'customer' || !is_array($saved)) {
            return user_home($user);
        }
        if (!is_int($saved['expires_at'] ?? null) || $saved['expires_at'] <= time() || !is_array($saved['fields'] ?? null)) {
            set_flash('warning', 'Lựa chọn sân đã hết hạn sau 30 phút. Vui lòng chọn lại khung giờ trên lịch sân.');
            return 'explore.php';
        }
        try {
            $draft = self::validateDraft($pdo, $saved['fields']);
            return 'reserve.php?' . http_build_query($draft, '', '&', PHP_QUERY_RFC3986);
        } catch (PDOException $exception) {
            error_log('Booking draft check failed: ' . $exception->getMessage());
            set_flash('warning', 'Chưa thể kiểm tra lại khung giờ đã chọn. Vui lòng chọn lại trên lịch sân.');
        } catch (RuntimeException $exception) {
            set_flash('warning', $exception->getMessage());
        }
        return 'explore.php';
    }
}
