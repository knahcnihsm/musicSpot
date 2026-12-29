<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

$songId = (int) ($_POST['song_id'] ?? 0);
$userId = (int) $_SESSION['user_id'];

if ($songId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid song_id']);
    exit;
}

$stmt = $conn->prepare('INSERT INTO play_history (user_id, song_id) VALUES (?, ?)');
$stmt->bind_param('ii', $userId, $songId);
$ok = $stmt->execute();
$stmt->close();

echo json_encode(['ok' => $ok]);
