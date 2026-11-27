<?php
declare(strict_types=1);

require_once __DIR__ . '/loyalty_actions.php';

function booking_membership(PDO $pdo, int $customerId, bool $forUpdate = false): array { return MembershipManager::bookingMembership($pdo, $customerId, $forUpdate); }
function booking_price(int|float|string $hourlyRate, int $minutes, array $membership): array { return MembershipManager::bookingPrice($hourlyRate, $minutes, $membership); }
function booking_price_snapshot(array $booking): array { return MembershipManager::bookingPriceSnapshot($booking); }

function booking_price_for_range(int|float|string $hourlyRate, DateTimeImmutable $start, DateTimeImmutable $end, array $membership): array { return MembershipManager::bookingPriceForRange($hourlyRate, $start, $end, $membership); }
