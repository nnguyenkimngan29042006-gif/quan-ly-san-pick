<?php
declare(strict_types=1);

function report_filters(array $input): array
{
    $text = static fn(string $key, string $fallback): string => is_string($input[$key] ?? null) ? $input[$key] : $fallback;
    $period = $text('period', isset($input['start_date']) ? 'custom' : 'month');
    if (!in_array($period, ['day', 'month', 'custom'], true)) {
        $period = 'month';
    }
    $day = $text('date', date('Y-m-d'));
    if (!valid_date($day)) {
        $day = date('Y-m-d');
    }
    $month = $text('month', date('Y-m'));
    if (!preg_match('/^\d{4}-\d{2}$/D', $month) || !valid_date($month . '-01')) {
        $month = date('Y-m');
    }
    $start = $text('start_date', date('Y-m-01'));
    $end = $text('end_date', date('Y-m-d'));
    if (!valid_date($start)) {
        $start = date('Y-m-01');
    }
    if (!valid_date($end)) {
        $end = date('Y-m-d');
    }
    if ($period === 'day') {
        $start = $end = $day;
    } elseif ($period === 'month') {
        $start = $month . '-01';
        $end = (new DateTimeImmutable($start))->format('Y-m-t');
    } elseif ($start > $end) {
        [$start, $end] = [$end, $start];
    }
    $group = $period === 'custom' ? $text('group', 'day') : 'day';
    if (!in_array($group, ['day', 'month'], true)) {
        $group = 'day';
    }
    $method = $text('method', '');
    if (!in_array($method, ['', 'cash', 'transfer', 'card', 'other'], true)) {
        $method = '';
    }
    $courtId = filter_var($input['court_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    return [
        'period' => $period, 'date' => $day, 'month' => $month,
        'start_date' => $start, 'end_date' => $end,
        'end_exclusive' => (new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d'),
        'group' => $group, 'court_id' => $courtId, 'method' => $method,
    ];
}

function report_query(array $filters, array $overrides = []): string
{
    unset($filters['end_exclusive']);
    return http_build_query(array_replace($filters, $overrides));
}

function report_load(PDO $pdo, array $filters): array
{
    $sql = 'SELECT p.id, p.booking_id, p.amount, p.method, p.reference, p.paid_at,
                   b.start_at AS booking_start, c.code AS court_code, c.name AS court_name,
                   cu.full_name AS customer_name, u.full_name AS staff_name
            FROM payments p
            JOIN bookings b ON b.id = p.booking_id
            JOIN courts c ON c.id = b.court_id
            JOIN customers cu ON cu.id = b.customer_id
            JOIN users u ON u.id = p.created_by
            WHERE p.paid_at >= ? AND p.paid_at < ?';
    $parameters = [$filters['start_date'], $filters['end_exclusive']];
    if ($filters['court_id']) {
        $sql .= ' AND b.court_id = ?';
        $parameters[] = $filters['court_id'];
    }
    if ($filters['method'] !== '') {
        $sql .= ' AND p.method = ?';
        $parameters[] = $filters['method'];
    }
    $statement = $pdo->prepare($sql . ' ORDER BY p.paid_at DESC, p.id DESC');
    $statement->execute($parameters);
    $payments = $statement->fetchAll();
    $totalCents = 0;
    $bookingIds = [];
    $buckets = [];
    $byMethod = array_fill_keys(['cash', 'transfer', 'card', 'other'], 0);
    foreach ($payments as $payment) {
        $cents = (int) round((float) $payment['amount'] * 100);
        $totalCents += $cents;
        $bookingIds[(int) $payment['booking_id']] = true;
        $key = substr($payment['paid_at'], 0, $filters['group'] === 'month' ? 7 : 10);
        if (!isset($buckets[$key])) {
            $buckets[$key] = ['period' => $key, 'count' => 0, 'amount_cents' => 0];
        }
        $buckets[$key]['count']++;
        $buckets[$key]['amount_cents'] += $cents;
        $byMethod[$payment['method']] = ($byMethod[$payment['method']] ?? 0) + $cents;
    }
    ksort($buckets);
    return [
        'payments' => $payments, 'total' => $totalCents / 100,
        'booking_count' => count($bookingIds), 'buckets' => array_values($buckets),
        'by_method' => $byMethod,
    ];
}

function report_period_label(string $key, string $group): string
{
    return $group === 'month'
        ? date('m/Y', strtotime($key . '-01'))
        : date('d/m/Y', strtotime($key));
}
