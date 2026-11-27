<?php
declare(strict_types=1);

require_once __DIR__ . '/classes/ServiceInventoryManager.php';

function service_status_label(string $status): string{
    return ServiceInventoryManager::statusLabel($status);
}

function service_status_class(string $status): string{
    return ServiceInventoryManager::statusClass($status);
}

function service_assert_actor(array $actor, array $booking): void{
    ServiceInventoryManager::assertActor($actor, $booking);
}

function service_assert_same_request(array $order, int $bookingId, array $actor, int $serviceId, int $quantity, string $notes): void{
    ServiceInventoryManager::assertSameRequest($order, $bookingId, $actor, $serviceId, $quantity, $notes);
}

function order_service(PDO $pdo, int $bookingId, array $actor, array $input): int{
    return ServiceInventoryManager::orderService($pdo, $bookingId, $actor, $input);
}

function cancel_service_order(PDO $pdo, int $orderId, array $actor): void{
    ServiceInventoryManager::cancelServiceOrder($pdo, $orderId, $actor);
}

function mark_service_delivered(PDO $pdo, int $orderId, array $actor): void{
    ServiceInventoryManager::markServiceDelivered($pdo, $orderId, $actor);
}
