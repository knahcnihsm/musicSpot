<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

// Require login; always read the current user ID from the session
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please log in first.']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

$me = (int) $_SESSION['user_id'];
$action = strtolower(trim((string) ($_REQUEST['action'] ?? '')));

// Helper to send JSON and stop
function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Read-only GET: return IDs of songs hidden by the logged-in user (for 3-dot menu label)
if ($action === 'hidden_ids') {
    $ids = [];
    $tblCheck = $conn->query("SHOW TABLES LIKE 'hidden_songs'");
    if ($tblCheck && $tblCheck->num_rows > 0) {
        $stmt = $conn->prepare('SELECT song_id FROM hidden_songs WHERE user_id = ?');
        $stmt->bind_param('i', $me);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['song_id'];
        }
        $stmt->close();
    }
    sendJson(['ok' => true, 'hidden_ids' => $ids]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'error' => 'POST request required.'], 405);
}

// ------------------------------------------------------------------
// 1. Toggle global "Show my liked songs to friends"
// ------------------------------------------------------------------
if ($action === 'toggle_all_friends') {
    $colCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'show_liked_songs'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        sendJson(['ok' => false, 'error' => 'Privacy schema missing. Import database/privacy.sql in phpMyAdmin.'], 500);
    }

    // Read current value
    $sel = $conn->prepare('SELECT show_liked_songs FROM users WHERE id = ? LIMIT 1');
    $sel->bind_param('i', $me);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();
    $sel->close();

    if (!$row) {
        sendJson(['ok' => false, 'error' => 'User not found.'], 404);
    }

    $newVal = ((int) $row['show_liked_songs'] === 1) ? 0 : 1;
    $upd = $conn->prepare('UPDATE users SET show_liked_songs = ? WHERE id = ?');
    $upd->bind_param('ii', $newVal, $me);
    $upd->execute();
    $upd->close();

    sendJson([
        'ok' => true,
        'show_liked_songs' => ($newVal === 1),
        'message' => $newVal === 1
            ? 'Liked songs are now visible to friends.'
            : 'Liked songs are now hidden from all friends.',
    ]);
}

// ------------------------------------------------------------------
// 2. Toggle liked songs visibility for ONE accepted friend
// ------------------------------------------------------------------
if ($action === 'toggle_friend') {
    $friendId = (int) ($_POST['friend_id'] ?? 0);
    if ($friendId <= 0 || $friendId === $me) {
        sendJson(['ok' => false, 'error' => 'Invalid friend.'], 400);
    }

    $tblCheck = $conn->query("SHOW TABLES LIKE 'liked_hidden_friends'");
    if (!$tblCheck || $tblCheck->num_rows === 0) {
        sendJson(['ok' => false, 'error' => 'Privacy schema missing. Import database/privacy.sql in phpMyAdmin.'], 500);
    }

    // Verify accepted friendship in either direction
    $chk = $conn->prepare(
        "SELECT id FROM friendships
         WHERE status = 'accepted'
           AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
         LIMIT 1"
    );
    $chk->bind_param('iiii', $me, $friendId, $friendId, $me);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows === 0) {
        $chk->close();
        sendJson(['ok' => false, 'error' => 'You can only change privacy for accepted friends.'], 403);
    }
    $chk->close();

    // Check if currently hidden
    $sel = $conn->prepare('SELECT 1 FROM liked_hidden_friends WHERE user_id = ? AND friend_id = ? LIMIT 1');
    $sel->bind_param('ii', $me, $friendId);
    $sel->execute();
    $sel->store_result();
    $isHidden = $sel->num_rows > 0;
    $sel->close();

    if ($isHidden) {
        // Show liked songs to this friend again
        $del = $conn->prepare('DELETE FROM liked_hidden_friends WHERE user_id = ? AND friend_id = ?');
        $del->bind_param('ii', $me, $friendId);
        $del->execute();
        $del->close();
        $showToFriend = true;
    } else {
        // Hide liked songs from this friend
        $ins = $conn->prepare('INSERT IGNORE INTO liked_hidden_friends (user_id, friend_id) VALUES (?, ?)');
        $ins->bind_param('ii', $me, $friendId);
        $ins->execute();
        $ins->close();
        $showToFriend = false;
    }

    sendJson([
        'ok' => true,
        'friend_id' => $friendId,
        'show_liked_songs' => $showToFriend,
        'message' => $showToFriend
            ? 'This friend can now see your liked songs.'
            : 'Your liked songs are now hidden from this friend.',
    ]);
}

// ------------------------------------------------------------------
// 3. Toggle hiding ONE song from all friends (works even if not liked)
// ------------------------------------------------------------------
if ($action === 'toggle_song') {
    $songId = (int) ($_POST['song_id'] ?? 0);
    if ($songId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid song.'], 400);
    }

    $tblCheck = $conn->query("SHOW TABLES LIKE 'hidden_songs'");
    if (!$tblCheck || $tblCheck->num_rows === 0) {
        sendJson(['ok' => false, 'error' => 'Privacy schema missing. Import database/privacy.sql in phpMyAdmin.'], 500);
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

    // Check if currently hidden
    $sel = $conn->prepare('SELECT 1 FROM hidden_songs WHERE user_id = ? AND song_id = ? LIMIT 1');
    $sel->bind_param('ii', $me, $songId);
    $sel->execute();
    $sel->store_result();
    $isHidden = $sel->num_rows > 0;
    $sel->close();

    if ($isHidden) {
        $del = $conn->prepare('DELETE FROM hidden_songs WHERE user_id = ? AND song_id = ?');
        $del->bind_param('ii', $me, $songId);
        $del->execute();
        $del->close();
        $nowHidden = false;
    } else {
        $ins = $conn->prepare('INSERT IGNORE INTO hidden_songs (user_id, song_id) VALUES (?, ?)');
        $ins->bind_param('ii', $me, $songId);
        $ins->execute();
        $ins->close();
        $nowHidden = true;
    }

    sendJson([
        'ok' => true,
        'song_id' => $songId,
        'is_hidden' => $nowHidden,
        'message' => $nowHidden
            ? 'Song hidden from friends.'
            : 'Song is now visible to friends.',
    ]);
}

sendJson(['ok' => false, 'error' => 'Unknown action.'], 400);
