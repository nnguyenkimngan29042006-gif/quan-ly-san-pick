<?php
declare(strict_types=1);
function refund_estimate(PDO $pdo, array $booking): float {
    $paid = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE booking_id = ?');
    $paid->execute([(int)$booking['id']]);
    $paidAmount = (float)$paid->fetchColumn();
    $services = $pdo->prepare("SELECT COALESCE(SUM(o.total_amount),0) FROM service_orders o WHERE o.booking_id=? AND o.status='cancelled'");
    $services->execute([(int)$booking['id']]);
    $unserved = (float)$services->fetchColumn();
    $hours = (strtotime((string)$booking['start_at']) - time()) / 3600;
    $percent = $hours >= 24 ? 1.0 : ($hours >= 6 ? 0.5 : 0.0);
    return min($paidAmount, round(((float)$booking['total_amount'] * $percent) + $unserved, 2));
}
