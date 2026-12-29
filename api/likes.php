<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

function encodeMediaUrl(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    $encoded = array_map('rawurlencode', $parts);
    return implode('/', $encoded);
}

function formatDuration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0:00';
    }
    $mins = floor($seconds / 60);
    $secs = $seconds % 60;
    return $mins . ':' . str_pad((string) $secs, 2, '0', STR_PAD_LEFT);
}

$userId = (int) $_SESSION['user_id'];

// Ensure liked_songs table exists
$checkTable = $conn->query("SHOW TABLES LIKE 'liked_songs'");
if (!$checkTable || $checkTable->num_rows === 0) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'The liked_songs table does not exist yet. Please import database/liked_songs.sql in phpMyAdmin.',
    ]);
    exit;
}

// GET: list liked songs or check a single song_id
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['song_id'])) {
        $songId = (int) $_GET['song_id'];
        if ($songId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid song_id']);
            exit;
        }
        $stmt = $conn->prepare('SELECT id FROM liked_songs WHERE user_id = ? AND song_id = ? LIMIT 1');
        $stmt->bind_param('ii', $userId, $songId);
        $stmt->execute();
        $stmt->store_result();
        $liked = $stmt->num_rows > 0;
        $stmt->close();

        echo json_encode(['ok' => true, 'song_id' => $songId, 'liked' => $liked]);
        exit;
    }

    // Check which songs this user has hidden from friends
    $hasHiddenSongs = ($r = $conn->query("SHOW TABLES LIKE 'hidden_songs'")) && $r->num_rows > 0;
    $hiddenSongIds = [];
    if ($hasHiddenSongs) {
        $hsStmt = $conn->prepare('SELECT song_id FROM hidden_songs WHERE user_id = ?');
        $hsStmt->bind_param('i', $userId);
        $hsStmt->execute();
        $hsRes = $hsStmt->get_result();
        while ($hsRow = $hsRes->fetch_assoc()) {
            $hiddenSongIds[(int) $hsRow['song_id']] = true;
        }
        $hsStmt->close();
    }

    $stmt = $conn->prepare(
        'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
                l.created_at AS liked_at
         FROM liked_songs l
         INNER JOIN songs s ON s.id = l.song_id
         WHERE l.user_id = ?
         ORDER BY l.created_at DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();

    $songs = [];
    $likedIds = [];
    while ($row = $res->fetch_assoc()) {
        $id = (int) $row['id'];
        $likedIds[] = $id;
        $songs[] = [
            'id'         => $id,
            'title'      => $row['title'],
            'artist'     => $row['artist'],
            'album'      => $row['album'] ?? '',
            'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl($row['cover_path']) : '',
            'audio_url'  => encodeMediaUrl($row['audio_path']),
            'duration'   => (int) $row['duration'],
            'duration_f' => formatDuration((int) $row['duration']),
            'is_hidden'  => isset($hiddenSongIds[$id]),
        ];
    }
    $stmt->close();

    echo json_encode([
        'ok' => true,
        'count' => count($songs),
        'liked_ids' => $likedIds,
        'songs' => $songs,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// POST: toggle, like, or unlike a song
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $songId = (int) ($_POST['song_id'] ?? 0);
    $action = strtolower(trim((string) ($_POST['action'] ?? 'toggle')));

    if ($songId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid song_id']);
        exit;
    }

    // Validate song exists
    $songCheck = $conn->prepare('SELECT id FROM songs WHERE id = ? LIMIT 1');
    $songCheck->bind_param('i', $songId);
    $songCheck->execute();
    $songCheck->store_result();
    if ($songCheck->num_rows === 0) {
        $songCheck->close();
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Song not found']);
        exit;
    }
    $songCheck->close();

    // Check current like state
    $check = $conn->prepare('SELECT id FROM liked_songs WHERE user_id = ? AND song_id = ? LIMIT 1');
    $check->bind_param('ii', $userId, $songId);
    $check->execute();
    $check->store_result();
    $currentlyLiked = $check->num_rows > 0;
    $check->close();

    $newLiked = $currentlyLiked;
    $message = '';

    if ($action === 'unlike' || ($action === 'toggle' && $currentlyLiked)) {
        $del = $conn->prepare('DELETE FROM liked_songs WHERE user_id = ? AND song_id = ?');
        $del->bind_param('ii', $userId, $songId);
        $del->execute();
        $del->close();
        $newLiked = false;
        $message = 'Removed from Liked Songs';
    } elseif ($action === 'like' || ($action === 'toggle' && !$currentlyLiked)) {
        $ins = $conn->prepare('INSERT IGNORE INTO liked_songs (user_id, song_id) VALUES (?, ?)');
        $ins->bind_param('ii', $userId, $songId);
        $ins->execute();
        $ins->close();
        $newLiked = true;
        $message = 'Added to Liked Songs';
    }

    // Return updated total count
    $cntStmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM liked_songs WHERE user_id = ?');
    $cntStmt->bind_param('i', $userId);
    $cntStmt->execute();
    $count = (int) ($cntStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $cntStmt->close();

    echo json_encode([
        'ok' => true,
        'song_id' => $songId,
        'liked' => $newLiked,
        'count' => $count,
        'message' => $message,
    ]);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
