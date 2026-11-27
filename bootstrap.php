<?php
declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/inventory_actions.php';
require_once __DIR__ . '/includes/membership_pricing.php';

require_once __DIR__ . '/includes/booking_expiry.php';
require_once __DIR__ . '/includes/booking_actions.php';
require_once __DIR__ . '/includes/payment_proof_actions.php';
require_once __DIR__ . '/includes/booking_draft.php';
require_once __DIR__ . '/includes/service_actions.php';
require_once __DIR__ . '/includes/refund_actions.php';

// Expiry is enforced even when the customer's browser is closed.
expire_unpaid_bookings($pdo);
