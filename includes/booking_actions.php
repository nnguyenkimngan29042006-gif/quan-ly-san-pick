<?php
declare(strict_types=1);

require_once __DIR__ . '/classes/BookingManager.php';

function booking_totals(PDO $pdo, int $bookingId): array
{
    return BookingManager::totals($pdo, $bookingId);
}

function create_customer_booking(PDO $pdo, array $user, array $input): int
{
    return BookingManager::createForCustomer($pdo, $user, $input);
}

function cancel_booking(PDO $pdo, int $bookingId, ?int $customerId = null): void
{
    BookingManager::cancel($pdo, $bookingId, $customerId);
}
