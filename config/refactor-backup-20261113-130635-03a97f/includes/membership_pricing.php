<?php
declare(strict_types=1);

require_once __DIR__ . '/loyalty_actions.php';

/** Read the current tier. Lock/create its account row when saving inside a transaction. */
function booking_membership(PDO $pdo, int $customerId, bool $forUpdate = false): array
{
    if ($customerId < 1) {
        throw new RuntimeException('Khách hàng không hợp lệ.');
    }
    if ($forUpdate) {
        $account = loyalty_lock_account($pdo, $customerId);
        $points = (int) $account['points_balance'];
    } else {
        $statement = $pdo->prepare('SELECT points_balance FROM loyalty_accounts WHERE customer_id = ?');
        $statement->execute([$customerId]);
        $points = (int) ($statement->fetchColumn() ?: 0);
    }
    $tier = loyalty_tier($points);
    return [
        'membership_tier' => $tier['key'],
        'membership_label' => $tier['label'],
        'discount_percent' => (int) $tier['discount_percent'],
        'points_balance' => $points,
    ];
}

/** Return the court price snapshot in decimal money strings; services are separate. */
function booking_price(int|float|string $hourlyRate, int $minutes, array $membership): array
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
    $labels = array_column(loyalty_tiers(), 'label', 'key');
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

/** Use the booking's saved tier and amounts, including migrated historical charges. */
function booking_price_snapshot(array $booking): array
{
    $labels = array_column(loyalty_tiers(), 'label', 'key');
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
