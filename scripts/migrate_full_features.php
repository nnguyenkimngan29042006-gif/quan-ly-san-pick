<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
require_admin();
try {
    $pdo->beginTransaction();
    $pdo->exec("CREATE TABLE IF NOT EXISTS monthly_groups (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        customer_id BIGINT UNSIGNED NOT NULL,
        court_id BIGINT UNSIGNED NOT NULL,
        month_key CHAR(7) NOT NULL,
        group_code VARCHAR(32) NOT NULL UNIQUE,
        total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        status ENUM('awaiting_payment','pending','confirmed','cancelled','expired') NOT NULL DEFAULT 'awaiting_payment',
        payment_deadline_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_monthly_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
        CONSTRAINT fk_monthly_court FOREIGN KEY (court_id) REFERENCES courts(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS monthly_group_bookings (
        group_id BIGINT UNSIGNED NOT NULL,
        booking_id BIGINT UNSIGNED NOT NULL UNIQUE,
        PRIMARY KEY(group_id, booking_id),
        CONSTRAINT fk_mgb_group FOREIGN KEY(group_id) REFERENCES monthly_groups(id) ON DELETE CASCADE,
        CONSTRAINT fk_mgb_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS refund_requests (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        booking_id BIGINT UNSIGNED NOT NULL,
        customer_id BIGINT UNSIGNED NOT NULL,
        requested_amount DECIMAL(12,2) NOT NULL,
        refunded_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        reason VARCHAR(500) NOT NULL,
        status ENUM('pending','approved','rejected','refunded') NOT NULL DEFAULT 'pending',
        refund_method VARCHAR(80) NULL,
        transaction_reference VARCHAR(120) NULL,
        reviewed_by BIGINT UNSIGNED NULL,
        reviewed_at DATETIME NULL,
        refunded_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_refund_status(status,created_at),
        CONSTRAINT fk_refund_booking FOREIGN KEY(booking_id) REFERENCES bookings(id),
        CONSTRAINT fk_refund_customer FOREIGN KEY(customer_id) REFERENCES customers(id),
        CONSTRAINT fk_refund_reviewer FOREIGN KEY(reviewed_by) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
        setting_value TEXT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT IGNORE INTO app_settings(setting_key,setting_value) VALUES
        ('venue_address',''),('google_maps_embed_url',''),('bank_account_name',''),('bank_account_number',''),('bank_name','')");
    $pdo->commit();
    echo 'OK: Đã tạo bảng lịch tháng, yêu cầu hoàn tiền và cài đặt bản đồ. Không xóa dữ liệu cũ.';
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Full feature migration: ' . $e->getMessage());
    http_response_code(500);
    exit('Migration thất bại. Kiểm tra log PHP và sao lưu database trước khi thử lại.');
}
