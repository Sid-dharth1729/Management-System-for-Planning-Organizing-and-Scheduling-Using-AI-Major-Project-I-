<?php
/**
 * Notifications JSON API Endpoint
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'success'       => true,
        'unread_count'  => get_unread_notification_count($conn, $userId),
        'notifications' => get_recent_notifications($conn, $userId, 5),
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw   = file_get_contents('php://input');
    $json  = json_decode($raw, true);
    $token = $_POST['csrf_token'] ?? ($json['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

    if (!verify_csrf($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
        exit;
    }

    $action = $_POST['action'] ?? ($json['action'] ?? '');

    if ($action === 'mark_all_read') {
        $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true, 'unread_count' => 0]);
        exit;
    }

    if ($action === 'mark_read') {
        $notifId = (int) ($_POST['notification_id'] ?? ($json['notification_id'] ?? 0));
        $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $stmt->bind_param('ii', $notifId, $userId);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true, 'unread_count' => get_unread_notification_count($conn, $userId)]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unsupported action.']);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
