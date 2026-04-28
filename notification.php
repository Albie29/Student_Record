<?php
header('Content-Type: application/json; charset=utf-8');

$host = '127.0.0.1';
$user = 'root';
$pass = '';
$db   = 'student_list';
$port = 3306;

$mysqli = new mysqli($host, $user, $pass, $db, $port);
if ($mysqli->connect_error) {
    http_response_code(500);
    echo json_encode(['error' => 'DB connect error: ' . $mysqli->connect_error]);
    exit;
}

$action = $_REQUEST['action'] ?? 'list';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'mark_all_read') {
    $mysqli->query("UPDATE notifications SET is_read = 1 WHERE is_read = 0");
    echo json_encode(['success' => true]);
    $mysqli->close();
    exit;
}

if ($action === 'list') {
    // unread count
    $res = $mysqli->query("SELECT COUNT(*) AS cnt FROM notifications WHERE is_read = 0");
    $row = $res ? $res->fetch_assoc() : ['cnt' => 0];
    $unread = (int)$row['cnt'];
    if ($res) $res->free();

    // latest notifications (limit 10)
    $list = [];
    $q = $mysqli->query("SELECT id, type, message, DATE_FORMAT(created_at, '%Y-%m-%d %h:%i:%s %p') AS created_at, is_read FROM notifications ORDER BY created_at DESC LIMIT 10");
    if ($q) {
        while ($r = $q->fetch_assoc()) $list[] = $r;
        $q->free();
    }

    echo json_encode(['unread_count' => $unread, 'notifications' => $list]);
    $mysqli->close();
    exit;
}

echo json_encode(['error' => 'invalid_action']);
$mysqli->close();