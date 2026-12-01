<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once __DIR__ . '/db.php';

if (!empty($_SESSION['customer_logged_in']) && !empty($_SESSION['customer_id'])) {
    $audience = 'customer';
    $recipientId = (int)$_SESSION['customer_id'];
} elseif (!empty($_SESSION['staff_logged_in']) && !empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'staff') {
    $audience = 'staff';
    $recipientId = (int)$_SESSION['user_id'];
} elseif (!empty($_SESSION['admin_logged_in']) && !empty($_SESSION['user_id'])) {
    $audience = 'admin';
    $recipientId = (int)$_SESSION['user_id'];
} else {
    http_response_code(401);
    echo json_encode(['success'=>false, 'message'=>'Please log in to view notifications.']);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = filter_var($data['notification_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success'=>false, 'message'=>'Invalid notification.']);
            exit;
        }
        $stmt = $conn->prepare('UPDATE website_notification SET is_read=1 WHERE notification_id=? AND audience=? AND recipient_id=?');
        $stmt->bind_param('isi', $id, $audience, $recipientId);
        $stmt->execute();
        echo json_encode(['success'=>true]);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        echo json_encode(['success'=>false, 'message'=>'Use GET or POST.']);
        exit;
    }
    $stmt = $conn->prepare('SELECT notification_id, title, message, is_read, created_at FROM website_notification WHERE audience=? AND recipient_id=? ORDER BY created_at DESC, notification_id DESC LIMIT 30');
    $stmt->bind_param('si', $audience, $recipientId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $unread = 0;
    foreach ($rows as $row) if (!(int)$row['is_read']) $unread++;
    echo json_encode(['success'=>true, 'notifications'=>$rows, 'unread'=>$unread], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Notifications API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success'=>false, 'message'=>'Could not load notifications. Run the supplied database migration.']);
}
?>
