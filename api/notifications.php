<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $body['action'] ?? ($_GET['action'] ?? '');

// Mark a notification as read
if ($action === 'mark_read') {
    $id = intval($body['id'] ?? 0);
    if ($id) {
        $conn->query("UPDATE notifications SET is_read = 1 WHERE id = $id");
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Invalid ID']);
    }
    exit();
}

// Mark all as read for current user
if ($action === 'mark_all_read') {
    $conn->query("UPDATE notifications SET is_read = 1 WHERE user_id = $current_user_id OR user_id IS NULL");
    echo json_encode(['status' => 'success']);
    exit();
}

// Get unread count (for badge in sidebar)
if ($action === 'get_count') {
    $result = $conn->query("SELECT COUNT(*) as c FROM notifications WHERE (user_id = $current_user_id OR user_id IS NULL) AND is_read = 0");
    $count  = $result->fetch_assoc()['c'];
    echo json_encode(['status' => 'success', 'count' => $count]);
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
?>
