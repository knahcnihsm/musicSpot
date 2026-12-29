<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

// Require login; user ID always comes from the session
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please log in first.']);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/moods.php';

$me = (int) $_SESSION['user_id'];
$action = strtolower(trim((string) ($_REQUEST['action'] ?? 'get')));

function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function requirePost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJson(['ok' => false, 'error' => 'POST request required.'], 405);
    }
}

// Fetch the logged-in user's mood tags for one song
function getSongMoods(mysqli $conn, int $userId, int $songId): array
{
    $stmt = $conn->prepare('SELECT mood FROM song_moods WHERE user_id = ? AND song_id = ? ORDER BY mood ASC');
    $stmt->bind_param('ii', $userId, $songId);
    $stmt->execute();
    $res = $stmt->get_result();

    $moods = [];
    while ($row = $res->fetch_assoc()) {
        $moods[] = (string) $row['mood'];
    }
    $stmt->close();

    return $moods;
}

if (!hasMoodsTable($conn)) {
    sendJson([
        'ok' => false,
        'error' => 'The song_moods table is missing. Import database/song_moods.sql in phpMyAdmin.',
    ], 500);
}

// ------------------------------------------------------------------
// GET: moods tagged on one song for the logged-in user
// ------------------------------------------------------------------
if ($action === 'get') {
    $songId = (int) ($_REQUEST['song_id'] ?? 0);
    if ($songId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid song ID.'], 400);
    }

    sendJson([
        'ok' => true,
        'song_id' => $songId,
        'moods' => getSongMoods($conn, $me, $songId),
    ]);
}

// ------------------------------------------------------------------
// ADD: tag one song with a mood (POST only)
// ------------------------------------------------------------------
if ($action === 'add') {
    requirePost();
    $songId = (int) ($_POST['song_id'] ?? 0);
    $mood = normalizeMood((string) ($_POST['mood'] ?? ''));

    if ($songId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid song ID.'], 400);
    }
    if ($mood === null) {
        sendJson(['ok' => false, 'error' => 'Invalid mood selected.'], 400);
    }

    // Verify song exists
    $sc = $conn->prepare('SELECT id FROM songs WHERE id = ? LIMIT 1');
    $sc->bind_param('i', $songId);
    $sc->execute();
    $sc->store_result();
    if ($sc->num_rows === 0) {
        $sc->close();
        sendJson(['ok' => false, 'error' => 'Song not found.'], 404);
    }
    $sc->close();

    $ins = $conn->prepare('INSERT IGNORE INTO song_moods (user_id, song_id, mood) VALUES (?, ?, ?)');
    $ins->bind_param('iis', $me, $songId, $mood);
    $ins->execute();
    $ins->close();

    sendJson([
        'ok' => true,
        'song_id' => $songId,
        'mood' => $mood,
        'moods' => getSongMoods($conn, $me, $songId),
        'message' => 'Added to ' . $mood,
    ]);
}

// ------------------------------------------------------------------
// REMOVE: remove a mood tag from one song (POST only)
// ------------------------------------------------------------------
if ($action === 'remove') {
    requirePost();
    $songId = (int) ($_POST['song_id'] ?? 0);
    $mood = normalizeMood((string) ($_POST['mood'] ?? ''));

    if ($songId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid song ID.'], 400);
    }
    if ($mood === null) {
        sendJson(['ok' => false, 'error' => 'Invalid mood selected.'], 400);
    }

    $del = $conn->prepare('DELETE FROM song_moods WHERE user_id = ? AND song_id = ? AND mood = ?');
    $del->bind_param('iis', $me, $songId, $mood);
    $del->execute();
    $del->close();

    sendJson([
        'ok' => true,
        'song_id' => $songId,
        'mood' => $mood,
        'moods' => getSongMoods($conn, $me, $songId),
        'message' => 'Removed from ' . $mood,
    ]);
}

// ------------------------------------------------------------------
// BULK ADD: tag multiple songs with one mood (POST only)
// ------------------------------------------------------------------
if ($action === 'bulk_add') {
    requirePost();
    $mood = normalizeMood((string) ($_POST['mood'] ?? ''));
    if ($mood === null) {
        sendJson(['ok' => false, 'error' => 'Please pick a valid mood.'], 400);
    }

    // Accept either song_ids[] array or comma-separated string
    $rawIds = $_POST['song_ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = explode(',', (string) $rawIds);
    }

    $songIds = [];
    foreach ($rawIds as $val) {
        $id = (int) $val;
        if ($id > 0) {
            $songIds[$id] = $id;
        }
    }
    $songIds = array_slice(array_values($songIds), 0, 500);

    if (empty($songIds)) {
        sendJson(['ok' => false, 'error' => 'Please select at least one song.'], 400);
    }

    // Keep only song IDs that actually exist in the songs table
    $placeholders = implode(',', array_fill(0, count($songIds), '?'));
    $types = str_repeat('i', count($songIds));
    $chk = $conn->prepare("SELECT id FROM songs WHERE id IN ({$placeholders})");
    $chk->bind_param($types, ...$songIds);
    $chk->execute();
    $res = $chk->get_result();

    $validIds = [];
    while ($row = $res->fetch_assoc()) {
        $validIds[] = (int) $row['id'];
    }
    $chk->close();

    if (empty($validIds)) {
        sendJson(['ok' => false, 'error' => 'Selected songs were not found.'], 404);
    }

    $ins = $conn->prepare('INSERT IGNORE INTO song_moods (user_id, song_id, mood) VALUES (?, ?, ?)');
    $addedCount = 0;
    foreach ($validIds as $sid) {
        $ins->bind_param('iis', $me, $sid, $mood);
        $ins->execute();
        if ($ins->affected_rows > 0) {
            $addedCount++;
        }
    }
    $ins->close();

    sendJson([
        'ok' => true,
        'mood' => $mood,
        'song_ids' => $validIds,
        'added_count' => $addedCount,
        'message' => $addedCount > 0
            ? 'Tagged ' . $addedCount . ($addedCount === 1 ? ' song' : ' songs') . ' as ' . $mood . '.'
            : 'Selected songs are already tagged as ' . $mood . '.',
    ]);
}

sendJson(['ok' => false, 'error' => 'Unknown action.'], 400);
