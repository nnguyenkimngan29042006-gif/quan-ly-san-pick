<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_login();
if ((current_user()['role'] ?? '') === 'staff') {
    http_response_code(403);
    exit('Bạn không có quyền xem ảnh thanh toán sân.');
}
$proofId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$statement = $pdo->prepare('SELECT pp.file_name, b.customer_id FROM payment_proofs pp JOIN bookings b ON b.id = pp.booking_id WHERE pp.id = ?');
$statement->execute([$proofId]);
$proof = $statement->fetch();
$actor = current_user();
$isAdmin = ($actor['role'] ?? '') === 'admin';
$isOwner = ($actor['role'] ?? '') === 'customer' && (int) ($actor['customer_id'] ?? 0) > 0 && (int) $actor['customer_id'] === (int) ($proof['customer_id'] ?? 0);
if (!$proof || (!$isAdmin && !$isOwner) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $proof['file_name'])) {
    http_response_code(404);
    exit('Không tìm thấy ảnh thanh toán.');
}
$path = __DIR__ . '/storage/payment-proofs/' . $proof['file_name'];
$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$extension = pathinfo($proof['file_name'], PATHINFO_EXTENSION);
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit('Không tìm thấy ảnh thanh toán.');
}
header('Content-Type: ' . $types[$extension]);
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: inline; filename="anh-thanh-toan-' . $proofId . '.' . $extension . '"');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
session_write_close();
readfile($path);
exit;
