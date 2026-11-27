<?php
declare(strict_types=1);

final class BookingHoldExpired extends RuntimeException {}

function booking_closed(string $status): bool
{
    return in_array($status, ['cancelled', 'expired'], true);
}

// Caller locks the booking first. Locking reads avoid stale payment snapshots.
function booking_payment_facts(PDO $pdo, int $bookingId): array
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

function expire_locked_booking(PDO $pdo, array $booking): bool
{
    inventory_assert_transaction($pdo);
    if ($booking['status'] !== 'awaiting_payment' || ($booking['booking_source'] ?? '') !== 'customer'
        || empty($booking['payment_deadline_at'])) return false;
    $now = (string) $pdo->query('SELECT NOW()')->fetchColumn();
    if ($booking['payment_deadline_at'] > $now) return false;
    $facts = booking_payment_facts($pdo, (int) $booking['id']);
    if ($facts['paid'] > 0 || $facts['proof_pending'] || $facts['delivered']) return false;
    inventory_cancel_pending_booking($pdo, (int) $booking['id'], (int) $booking['created_by'], true);
    $statement = $pdo->prepare("UPDATE bookings SET status = 'expired', expired_at = NOW() WHERE id = ? AND status = 'awaiting_payment'");
    $statement->execute([(int) $booking['id']]);
    return $statement->rowCount() === 1;
}

function booking_assert_not_expired(PDO $pdo, array $booking): void
{
    if ($booking['status'] === 'expired' || expire_locked_booking($pdo, $booking)) {
        throw new BookingHoldExpired('Đã hết 10 phút chờ thanh toán. Khung giờ đã được trả lại; vui lòng chọn sân và đặt lại.');
    }
}

function expire_unpaid_bookings(PDO $pdo, ?int $courtId = null): int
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
            if ($booking && expire_locked_booking($pdo, $booking)) $expired++;
            if ($ownsTransaction) $pdo->commit();
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }
    return $expired;
}

// Run after changing a proof/payment, while the booking row is still locked.
function refresh_booking_payment_state(PDO $pdo, array $booking): bool
{
    inventory_assert_transaction($pdo);
    if (booking_closed($booking['status']) || $booking['status'] === 'completed') return false;
    $facts = booking_payment_facts($pdo, (int) $booking['id']);
    $status = $booking['status'];
    $deadline = null;
    if ($facts['paid'] + 0.009 >= (float) $booking['total_amount']) {
        $status = 'confirmed';
    } elseif (($booking['booking_source'] ?? 'staff') === 'customer' && $status !== 'confirmed') {
        if ($facts['proof_pending']) {
            $status = 'pending';
        } else {
            $status = 'awaiting_payment';
            if ($facts['paid'] <= 0 && !$facts['delivered']) {
                $deadline = $booking['payment_deadline_at'] ?? null;
                if ($deadline === null) $deadline = (string) $pdo->query('SELECT DATE_ADD(NOW(), INTERVAL 10 MINUTE)')->fetchColumn();
            }
        }
    }
    $statement = $pdo->prepare('UPDATE bookings SET status = ?, payment_deadline_at = ? WHERE id = ?');
    $statement->execute([$status, $deadline, (int) $booking['id']]);
    return $status === 'confirmed' && $booking['status'] !== 'confirmed';
}

function booking_finish_failed_action(PDO $pdo, Throwable $exception): void
{
    if (!$pdo->inTransaction()) return;
    if ($exception instanceof BookingHoldExpired) $pdo->commit();
    else $pdo->rollBack();
}
