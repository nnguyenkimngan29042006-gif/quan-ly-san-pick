<?php
declare(strict_types=1);

require_once __DIR__ . '/loyalty_actions.php';
require_once __DIR__ . '/classes/PaymentManager.php';

// API cũ cho các trang đang chạy; nghiệp vụ chính nằm trong PaymentManager.
function payment_proof_status_label(string $status): string { return PaymentManager::proofStatusLabel($status); }
function payment_proof_status_class(string $status): string { return PaymentManager::proofStatusClass($status); }
function payment_proof_reference(int $bookingId): string { return PaymentManager::transferReference($bookingId); }
function payment_proof_pending(PDO $pdo, int $bookingId): ?array { return PaymentManager::pendingProof($pdo, $bookingId); }
function payment_proof_history(PDO $pdo, int $bookingId): array { return PaymentManager::proofHistory($pdo, $bookingId); }
function payment_proof_assert_actor(PDO $pdo, array $actor, array $booking, bool $staffOnly = false): void { PaymentManager::assertActor($pdo, $actor, $booking, $staffOnly); }
function payment_proof_store_image(array $upload): array { return PaymentManager::storeProofImage($upload); }
function submit_payment_proof(PDO $pdo, int $bookingId, array $actor, array $input, array $upload): int { return PaymentManager::submitProof($pdo, $bookingId, $actor, $input, $upload); }
function confirm_booking_after_payment(PDO $pdo, array $booking): bool { return PaymentManager::confirmBookingAfterPayment($pdo, $booking); }
function review_payment_proof(PDO $pdo, int $proofId, array $actor, string $action, string $note = ''): array { return PaymentManager::reviewProof($pdo, $proofId, $actor, $action, $note); }
function manual_payment_request_key(int $bookingId): string { return PaymentManager::createManualPaymentRequest($bookingId); }
function verify_manual_payment_request(int $bookingId, string $requestKey): void { PaymentManager::verifyManualPaymentRequest($bookingId, $requestKey); }
