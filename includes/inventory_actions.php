<?php
declare(strict_types=1);

require_once __DIR__ . '/classes/ServiceInventoryManager.php';

function inventory_available(array $service): int{
    return ServiceInventoryManager::available($service);
}

function inventory_movement_label(string $type): string{
    return ServiceInventoryManager::movementLabel($type);
}

function inventory_assert_transaction(PDO $pdo): void{
    ServiceInventoryManager::assertTransaction($pdo);
}

function inventory_record(PDO $pdo, array $service, ?int $orderId, int $actorId, string $type, int $quantity, string $requestKey, ?int $unitCost = null, string $supplier = '', string $notes = ''): int{
    return ServiceInventoryManager::recordMovement($pdo, $service, $orderId, $actorId, $type, $quantity, $requestKey, $unitCost, $supplier, $notes);
}

function receive_inventory(PDO $pdo, array $actor, array $input): int{
    return ServiceInventoryManager::receiveInventory($pdo, $actor, $input);
}

function inventory_reserve_order(PDO $pdo, array $service, int $quantity, int $orderId, int $actorId): void{
    ServiceInventoryManager::reserveOrder($pdo, $service, $quantity, $orderId, $actorId);
}

function inventory_finish_order(PDO $pdo, array $order, int $actorId, bool $delivered, string $notes = ''): void{
    ServiceInventoryManager::finishOrder($pdo, $order, $actorId, $delivered, $notes);
}

function inventory_cancel_pending_booking(PDO $pdo, int $bookingId, int $actorId, bool $automatic = false): void{
    ServiceInventoryManager::cancelPendingBooking($pdo, $bookingId, $actorId, $automatic);
}
