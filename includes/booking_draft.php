<?php
declare(strict_types=1);

require_once __DIR__ . '/classes/BookingManager.php';

function booking_draft_has_range(array $input): bool
{
    return BookingManager::draftHasRange($input);
}

function booking_draft_fields(array $input): array
{
    return BookingManager::draftFields($input);
}

function booking_draft_validate(PDO $pdo, array $input): array
{
    return BookingManager::validateDraft($pdo, $input);
}

function booking_draft_save(array $draft): void
{
    BookingManager::saveDraft($draft);
}

function booking_draft_clear(): void
{
    BookingManager::clearDraft();
}

function booking_draft_after_login(PDO $pdo, array $user): string
{
    return BookingManager::afterLogin($pdo, $user);
}
