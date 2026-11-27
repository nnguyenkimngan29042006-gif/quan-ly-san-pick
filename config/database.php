<?php
declare(strict_types=1);

$dbHost = getenv('PICKLEHUB_DB_HOST') ?: getenv('BADMINTON_DB_HOST') ?: '127.0.0.1';
$dbName = getenv('PICKLEHUB_DB_NAME') ?: 'picklehub_rieng';
$dbUser = getenv('PICKLEHUB_DB_USER') ?: getenv('BADMINTON_DB_USER') ?: 'root';
$dbPassword = getenv('PICKLEHUB_DB_PASSWORD') !== false ? (string) getenv('PICKLEHUB_DB_PASSWORD')
    : (getenv('BADMINTON_DB_PASSWORD') !== false ? (string) getenv('BADMINTON_DB_PASSWORD') : '');
$dbPort = (int) (getenv('PICKLEHUB_DB_PORT') ?: getenv('BADMINTON_DB_PORT') ?: 3306);

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('Không thể kết nối cơ sở dữ liệu. Hãy kiểm tra cấu hình trong config/database.php.');
}
