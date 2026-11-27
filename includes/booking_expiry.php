<?php
declare(strict_types=1);

require_once __DIR__ . '/classes/BookingManager.php';

function booking_closed(string $status): bool
{
    return BookingManager::isClosed($status);
}

function booking_payment_facts(PDO $pdo, int $bookingId): array
{
    return BookingManager::paymentFacts($pdo, $bookingId);
}

function expire_locked_booking(PDO $pdo, array $booking): bool
{
    return BookingManager::expireLockedBooking($pdo, $booking);
}

function booking_assert_not_expired(PDO $pdo, array $booking): void
{
    BookingManager::assertNotExpired($pdo, $booking);
}

function expire_unpaid_bookings(PDO $pdo, ?int $courtId = null): int
{
    return BookingManager::expireUnpaidBookings($pdo, $courtId);
}

function refresh_booking_payment_state(PDO $pdo, array $booking): bool
{
    return BookingManager::refreshPaymentState($pdo, $booking);
}

function booking_finish_failed_action(PDO $pdo, Throwable $exception): void
{
    BookingManager::finishFailedAction($pdo, $exception);
}
