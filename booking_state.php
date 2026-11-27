<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$user = current_user();
if (!$user) { http_response_code(401); echo json_encode(['error' => 'Vui lòng đăng nhập lại.']); exit; }
require_login();
$user = current_user();
if (!in_array($user['role'], ['admin', 'customer'], true)) { http_response_code(403); echo json_encode(['error' => 'Không có quyền truy cập.']); exit; }
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$sql = 'SELECT id, status, UNIX_TIMESTAMP(payment_deadline_at) AS deadline, UNIX_TIMESTAMP(NOW()) AS server_now FROM bookings WHERE id = ?';
$params = [$id];
if ($user['role'] === 'customer') { $sql .= ' AND customer_id = ?'; $params[] = (int) $user['customer_id']; }
$statement = $pdo->prepare($sql); $statement->execute($params); $state = $statement->fetch();
if (!$state) { http_response_code(404); echo json_encode(['error' => 'Không tìm thấy lượt đặt.']); exit; }
echo json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
