<?php
declare(strict_types=1);

require_once __DIR__ . '/classes/MembershipManager.php';

// API cũ cho các trang và migration; nghiệp vụ nằm trong MembershipManager.
function loyalty_tiers(): array { return MembershipManager::tiers(); }
function loyalty_tier(int $points): array { return MembershipManager::tier($points); }
function loyalty_format_points(int|string $points): string { return MembershipManager::formatPoints($points); }
function loyalty_money_minor(int|float|string $amount): int { return MembershipManager::moneyMinor($amount); }
function loyalty_minor_decimal(int $minor): string { return MembershipManager::minorDecimal($minor); }
function loyalty_lock_account(PDO $pdo, int $customerId): array { return MembershipManager::lockAccount($pdo, $customerId); }
function loyalty_sync_booking(PDO $pdo, int $bookingId): int { return MembershipManager::syncBooking($pdo, $bookingId); }
function loyalty_award_payment(PDO $pdo, int $paymentId): int { return MembershipManager::awardPayment($pdo, $paymentId); }
function loyalty_customer_summary(PDO $pdo, int $customerId): array { return MembershipManager::customerSummary($pdo, $customerId); }
function loyalty_history(PDO $pdo, int $customerId, int $limit = 20, int $offset = 0): array { return MembershipManager::history($pdo, $customerId, $limit, $offset); }
function loyalty_adjust_points(PDO $pdo, int $customerId, array $actor, int $delta, string $reason, string $requestKey): int { return MembershipManager::adjustPoints($pdo, $customerId, $actor, $delta, $reason, $requestKey); }
