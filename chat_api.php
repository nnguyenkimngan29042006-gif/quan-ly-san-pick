<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function chat_json(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$user = current_user();
if (!$user) chat_json(['ok'=>false,'message'=>'Vui lòng đăng nhập lại.'], 401);
$uid = (int)$user['id'];
$role = (string)$user['role'];
if (!in_array($role, ['admin','customer'], true)) chat_json(['ok'=>false,'message'=>'Chức năng chat chỉ dành cho khách hàng và quản trị viên.'], 403);

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS chat_conversations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        customer_user_id BIGINT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uq_chat_customer (customer_user_id),
        CONSTRAINT fk_chat_customer_user FOREIGN KEY (customer_user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS chat_messages (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        conversation_id BIGINT UNSIGNED NOT NULL,
        sender_user_id BIGINT UNSIGNED NOT NULL,
        message TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_chat_messages_conversation (conversation_id, id),
        CONSTRAINT fk_chat_message_conversation FOREIGN KEY (conversation_id) REFERENCES chat_conversations(id) ON DELETE CASCADE,
        CONSTRAINT fk_chat_message_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
    if ($action === 'threads' && $role === 'admin') {
        $stmt = $pdo->query("SELECT c.id, u.full_name, u.username, c.updated_at,
            (SELECT message FROM chat_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) last_message
            FROM chat_conversations c JOIN users u ON u.id=c.customer_user_id
            ORDER BY c.updated_at DESC LIMIT 100");
        chat_json(['ok'=>true,'threads'=>$stmt->fetchAll()]);
    }

    if ($action === 'messages') {
        $conversationId = (int)($_GET['conversation_id'] ?? 0);
        if ($role === 'customer') {
            $stmt = $pdo->prepare('SELECT id FROM chat_conversations WHERE customer_user_id=?');
            $stmt->execute([$uid]);
            $own = $stmt->fetchColumn();
            if (!$own) chat_json(['ok'=>true,'conversation_id'=>null,'messages'=>[]]);
            $conversationId = (int)$own;
        }
        if ($conversationId < 1) chat_json(['ok'=>true,'messages'=>[]]);
        $check = $pdo->prepare('SELECT customer_user_id FROM chat_conversations WHERE id=?');
        $check->execute([$conversationId]); $owner = $check->fetchColumn();
        if (!$owner || ($role === 'customer' && (int)$owner !== $uid)) chat_json(['ok'=>false,'message'=>'Không tìm thấy cuộc trò chuyện.'], 404);
        $stmt = $pdo->prepare("SELECT m.id,m.sender_user_id,m.message,DATE_FORMAT(m.created_at,'%d/%m %H:%i') sent_at,u.full_name sender_name
            FROM chat_messages m JOIN users u ON u.id=m.sender_user_id WHERE m.conversation_id=? ORDER BY m.id ASC LIMIT 300");
        $stmt->execute([$conversationId]);
        chat_json(['ok'=>true,'conversation_id'=>$conversationId,'messages'=>$stmt->fetchAll()]);
    }

    if ($action === 'send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = (string)($_POST['_csrf'] ?? '');
        if (!hash_equals(csrf_token(), $token)) chat_json(['ok'=>false,'message'=>'Phiên đã hết hạn. Hãy tải lại trang.'], 419);
        $message = trim((string)($_POST['message'] ?? ''));
        if ($message === '' || mb_strlen($message) > 2000) chat_json(['ok'=>false,'message'=>'Tin nhắn không được để trống và tối đa 2.000 ký tự.'], 422);
        $conversationId = (int)($_POST['conversation_id'] ?? 0);
        if ($role === 'customer') {
            $stmt = $pdo->prepare('SELECT id FROM chat_conversations WHERE customer_user_id=?');
            $stmt->execute([$uid]); $existing = $stmt->fetchColumn();
            if ($existing) $conversationId = (int)$existing;
            else {
                $stmt = $pdo->prepare('INSERT INTO chat_conversations(customer_user_id) VALUES(?)');
                $stmt->execute([$uid]); $conversationId = (int)$pdo->lastInsertId();
            }
        } else {
            $stmt = $pdo->prepare('SELECT id FROM chat_conversations WHERE id=?');
            $stmt->execute([$conversationId]);
            if (!$stmt->fetchColumn()) chat_json(['ok'=>false,'message'=>'Hãy chọn cuộc trò chuyện của khách hàng.'], 422);
        }
        $stmt = $pdo->prepare('INSERT INTO chat_messages(conversation_id,sender_user_id,message) VALUES(?,?,?)');
        $stmt->execute([$conversationId,$uid,$message]);
        $pdo->prepare('UPDATE chat_conversations SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$conversationId]);
        chat_json(['ok'=>true,'conversation_id'=>$conversationId]);
    }
    chat_json(['ok'=>false,'message'=>'Yêu cầu không hợp lệ.'], 400);
} catch (Throwable $e) {
    error_log('PickleHub chat API: '.$e->getMessage());
    chat_json(['ok'=>false,'message'=>'Không thể tải trò chuyện. Kiểm tra kết nối cơ sở dữ liệu hoặc nhật ký PHP.'], 500);
}
