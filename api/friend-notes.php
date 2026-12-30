<?php
ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();

session_start();
header('Content-Type: application/json; charset=utf-8');

function sendJson(array $data, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Catch any uncaught error/exception and always return valid JSON
set_exception_handler(function (Throwable $e): void {
    error_log('[api/friend-notes.php] ' . $e->getMessage());
    sendJson(['ok' => false, 'error' => 'Server error. Please try again.'], 500);
});

// Require login; always read the current user ID from the session
if (!isset($_SESSION['user_id'])) {
    sendJson(['ok' => false, 'error' => 'Please log in first.'], 401);
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/streak.php';
require_once __DIR__ . '/../includes/avatar.php';

$me = (int) $_SESSION['user_id'];
$action = strtolower(trim((string) ($_REQUEST['action'] ?? 'list')));

function encodeMediaUrl(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    return implode('/', array_map('rawurlencode', $parts));
}

function formatDuration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0:00';
    }
    return floor($seconds / 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
}

function formatAgeSeconds(int $diff): string
{
    $diff = max(0, $diff);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    return floor($diff / 86400) . 'd ago';
}

function hasNotificationNoteType(mysqli $conn, string $enumVal): bool
{
    static $allowed = null;
    if ($allowed === null) {
        $allowed = [];
        try {
            $r = $conn->query("SHOW COLUMNS FROM notifications LIKE 'type'");
            if ($r && ($row = $r->fetch_assoc())) {
                $typeStr = (string) ($row['Type'] ?? '');
                if (preg_match_all("/'([^']+)'/", $typeStr, $m)) {
                    $allowed = $m[1];
                }
            }
        } catch (Throwable $e) {
            error_log('[api/friend-notes.php] check notifications.type failed: ' . $e->getMessage());
        }
    }
    return in_array($enumVal, $allowed, true);
}

function tableExists(mysqli $conn, string $table): bool
{
    static $cache = [];
    if (!array_key_exists($table, $cache)) {
        $safe = $conn->real_escape_string($table);
        $r = $conn->query("SHOW TABLES LIKE '{$safe}'");
        $cache[$table] = ($r && $r->num_rows > 0);
    }
    return $cache[$table];
}

function hasNotificationNoteIdCol(mysqli $conn): bool
{
    static $exists = null;
    if ($exists === null) {
        if (!tableExists($conn, 'notifications')) {
            $exists = false;
        } else {
            $r = $conn->query("SHOW COLUMNS FROM notifications LIKE 'note_id'");
            $exists = ($r && $r->num_rows > 0);
        }
    }
    return $exists;
}

function areAcceptedFriends(mysqli $conn, int $userA, int $userB): bool
{
    if ($userA === $userB) {
        return true;
    }
    if (!tableExists($conn, 'friendships')) {
        return false;
    }
    $chk = $conn->prepare(
        "SELECT id FROM friendships
         WHERE status = 'accepted'
           AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
         LIMIT 1"
    );
    $chk->bind_param('iiii', $userA, $userB, $userB, $userA);
    $chk->execute();
    $chk->store_result();
    $ok = $chk->num_rows > 0;
    $chk->close();
    return $ok;
}

// Verify note exists, is active (not deleted, under 24h old), and viewer is owner or accepted friend
function getAccessibleActiveNote(mysqli $conn, int $noteId, int $viewerId): ?array
{
    $stmt = $conn->prepare(
        'SELECT id, user_id, is_deleted,
                (created_at >= NOW() - INTERVAL 24 HOUR) AS is_recent
         FROM friend_notes
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->bind_param('i', $noteId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || (int) $row['is_deleted'] === 1 || (int) $row['is_recent'] !== 1) {
        return null;
    }
    $ownerId = (int) $row['user_id'];
    if ($ownerId !== $viewerId && !areAcceptedFriends($conn, $viewerId, $ownerId)) {
        return null;
    }
    return ['id' => (int) $row['id'], 'user_id' => $ownerId];
}

function getNoteLikeStats(mysqli $conn, int $noteId, int $viewerId): array
{
    if (!tableExists($conn, 'friend_note_likes')) {
        return ['like_count' => 0, 'liked_by_me' => false];
    }
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total,
                SUM(CASE WHEN user_id = ? THEN 1 ELSE 0 END) AS mine
         FROM friend_note_likes
         WHERE note_id = ?'
    );
    $stmt->bind_param('ii', $viewerId, $noteId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return [
        'like_count' => (int) ($row['total'] ?? 0),
        'liked_by_me' => ((int) ($row['mine'] ?? 0) > 0),
    ];
}

// Fetch the user's latest note row (only returns it if under 24h old and not deleted)
function getActiveLatestNote(mysqli $conn, int $userId, int $viewerId): ?array
{
    $avatarColSql = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $stmt = $conn->prepare(
        "SELECT n.id, n.user_id, n.note_text, n.start_time, n.is_deleted, n.created_at,
                (n.created_at >= NOW() - INTERVAL 24 HOUR) AS is_recent,
                TIMESTAMPDIFF(SECOND, n.created_at, NOW()) AS age_seconds,
                u.full_name, u.username{$avatarColSql},
                s.id AS song_id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
         FROM friend_notes n
         INNER JOIN users u ON u.id = n.user_id
         INNER JOIN songs s ON s.id = n.song_id
         WHERE n.user_id = ?
         ORDER BY n.created_at DESC, n.id DESC
         LIMIT 1"
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || (int) $row['is_deleted'] === 1 || (int) $row['is_recent'] !== 1) {
        return null;
    }

    $noteId = (int) $row['id'];
    $likeStats = getNoteLikeStats($conn, $noteId, $viewerId);

    $ageSec = max(0, (int) ($row['age_seconds'] ?? 0));
    if ($ageSec < 60) {
        $timeAgo = 'Just now';
    } elseif ($ageSec < 3600) {
        $timeAgo = floor($ageSec / 60) . 'm ago';
    } else {
        $timeAgo = floor($ageSec / 3600) . 'h ago';
    }

    $dur = (int) $row['duration'];
    return [
        'id' => $noteId,
        'user_id' => (int) $row['user_id'],
        'full_name' => (string) $row['full_name'],
        'username' => (string) $row['username'],
        'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
        'note_text' => (string) ($row['note_text'] ?? ''),
        'start_time' => max(0, (int) ($row['start_time'] ?? 0)),
        'time_ago' => $timeAgo,
        'streak' => getNoteStreak($conn, $userId),
        'like_count' => $likeStats['like_count'],
        'liked_by_me' => $likeStats['liked_by_me'],
        'song' => [
            'id' => (int) $row['song_id'],
            'title' => (string) $row['title'],
            'artist' => (string) $row['artist'],
            'album' => (string) ($row['album'] ?? ''),
            'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
            'audio_url' => encodeMediaUrl((string) $row['audio_path']),
            'duration' => $dur,
            'duration_f' => formatDuration($dur),
        ],
    ];
}

// Check friend_notes table exists before querying
if (!tableExists($conn, 'friend_notes')) {
    sendJson([
        'ok' => false,
        'error' => 'The friend_notes table is missing. Import database/friend_notes.sql in phpMyAdmin.',
    ], 500);
}

// ------------------------------------------------------------------
// LIST: my active note, friends' active notes, and streak counts
// ------------------------------------------------------------------
if ($action === 'list') {
    $myStreak = getNoteStreak($conn, $me);
    $myNote = getActiveLatestNote($conn, $me, $me);

    $meCols = hasAvatarColumn($conn) ? 'full_name, username, avatar_path' : 'full_name, username';
    $meStmt = $conn->prepare("SELECT {$meCols} FROM users WHERE id = ? LIMIT 1");
    $meStmt->bind_param('i', $me);
    $meStmt->execute();
    $meRow = $meStmt->get_result()->fetch_assoc();
    $meStmt->close();

    $streaks = [(string) $me => $myStreak];
    $friendNotes = [];

    if (tableExists($conn, 'friendships')) {
        $fStmt = $conn->prepare(
            "SELECT DISTINCT IF(sender_id = ?, receiver_id, sender_id) AS friend_id
             FROM friendships
             WHERE status = 'accepted' AND (sender_id = ? OR receiver_id = ?)"
        );
        $fStmt->bind_param('iii', $me, $me, $me);
        $fStmt->execute();
        $fRes = $fStmt->get_result();

        $friendIds = [];
        while ($fRow = $fRes->fetch_assoc()) {
            $friendIds[] = (int) $fRow['friend_id'];
        }
        $fStmt->close();

        foreach ($friendIds as $fid) {
            $streaks[(string) $fid] = getNoteStreak($conn, $fid);
            $note = getActiveLatestNote($conn, $fid, $me);
            if ($note !== null) {
                $friendNotes[] = $note;
            }
        }
    }

    sendJson([
        'ok' => true,
        'me' => [
            'user_id' => $me,
            'full_name' => (string) ($meRow['full_name'] ?? ''),
            'username' => (string) ($meRow['username'] ?? ''),
            'avatar_url' => getSafeAvatarUrl($meRow['avatar_path'] ?? null),
            'streak' => $myStreak,
        ],
        'my_note' => $myNote,
        'friend_notes' => $friendNotes,
        'streaks' => $streaks,
    ]);
}

// ------------------------------------------------------------------
// RECENT: up to 10 unique recently played songs for the current user
// ------------------------------------------------------------------
if ($action === 'recent') {
    $songs = [];
    if (tableExists($conn, 'play_history')) {
        $stmt = $conn->prepare(
            'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
                    MAX(ph.played_at) AS last_played_at
             FROM play_history ph
             INNER JOIN songs s ON s.id = ph.song_id
             WHERE ph.user_id = ?
             GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
             ORDER BY last_played_at DESC
             LIMIT 10'
        );
        $stmt->bind_param('i', $me);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $dur = (int) $row['duration'];
            $songs[] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'artist' => (string) $row['artist'],
                'album' => (string) ($row['album'] ?? ''),
                'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
                'audio_url' => encodeMediaUrl((string) $row['audio_path']),
                'duration' => $dur,
                'duration_f' => formatDuration($dur),
            ];
        }
        $stmt->close();
    }
    sendJson(['ok' => true, 'songs' => $songs]);
}

// ------------------------------------------------------------------
// CREATE: song required, text optional (max 60 chars) — POST only
// ------------------------------------------------------------------
if ($action === 'create') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJson(['ok' => false, 'error' => 'POST request required.'], 405);
    }

    $songId = (int) ($_POST['song_id'] ?? 0);
    $noteText = trim((string) ($_POST['note_text'] ?? ''));
    $startTime = (int) ($_POST['start_time'] ?? 0);

    if ($songId <= 0) {
        sendJson(['ok' => false, 'error' => 'Please select a song.'], 400);
    }
    if (mb_strlen($noteText) > 60) {
        sendJson(['ok' => false, 'error' => 'Note text must be 60 characters or fewer.'], 400);
    }

    $sc = $conn->prepare('SELECT id, duration FROM songs WHERE id = ? LIMIT 1');
    $sc->bind_param('i', $songId);
    $sc->execute();
    $songRow = $sc->get_result()->fetch_assoc();
    $sc->close();
    if (!$songRow) {
        sendJson(['ok' => false, 'error' => 'Song not found.'], 404);
    }

    $songDuration = max(0, (int) ($songRow['duration'] ?? 0));
    $maxStart = max(0, $songDuration - 30);
    $startTime = max(0, min($maxStart, $startTime));

    $textParam = $noteText !== '' ? $noteText : null;
    $ins = $conn->prepare('INSERT INTO friend_notes (user_id, song_id, note_text, start_time) VALUES (?, ?, ?, ?)');
    $ins->bind_param('iisi', $me, $songId, $textParam, $startTime);
    $ok = $ins->execute();
    $ins->close();

    if (!$ok) {
        sendJson(['ok' => false, 'error' => 'Could not post note.'], 500);
    }

    sendJson([
        'ok' => true,
        'streak' => getNoteStreak($conn, $me),
        'message' => 'Song note shared!',
    ]);
}

// ------------------------------------------------------------------
// DELETE: soft-delete own note (set is_deleted = 1) — POST only
// ------------------------------------------------------------------
if ($action === 'delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJson(['ok' => false, 'error' => 'POST request required.'], 405);
    }

    $noteId = (int) ($_POST['note_id'] ?? 0);
    if ($noteId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid note.'], 400);
    }

    $upd = $conn->prepare('UPDATE friend_notes SET is_deleted = 1 WHERE id = ? AND user_id = ? AND is_deleted = 0');
    $upd->bind_param('ii', $noteId, $me);
    $upd->execute();
    $affected = $upd->affected_rows;
    $upd->close();

    if ($affected === 0) {
        sendJson(['ok' => false, 'error' => 'Note not found or not allowed.'], 404);
    }

    sendJson([
        'ok' => true,
        'streak' => getNoteStreak($conn, $me),
        'message' => 'Note deleted.',
    ]);
}

// ------------------------------------------------------------------
// LIKE: toggle like on an active note (owner or accepted friend) — POST only
// ------------------------------------------------------------------
if ($action === 'like') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJson(['ok' => false, 'error' => 'POST request required.'], 405);
    }
    if (!tableExists($conn, 'friend_note_likes')) {
        sendJson([
            'ok' => false,
            'error' => 'Reaction tables are missing. Import database/friend_note_reactions.sql in phpMyAdmin.',
        ], 500);
    }

    $noteId = (int) ($_POST['note_id'] ?? 0);
    if ($noteId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid note ID.'], 400);
    }

    $note = getAccessibleActiveNote($conn, $noteId, $me);
    if (!$note) {
        sendJson(['ok' => false, 'error' => 'This note is unavailable or has expired.'], 403);
    }
    $ownerId = (int) $note['user_id'];

    $chk = $conn->prepare('SELECT id FROM friend_note_likes WHERE note_id = ? AND user_id = ? LIMIT 1');
    $chk->bind_param('ii', $noteId, $me);
    $chk->execute();
    $chk->store_result();
    $alreadyLiked = $chk->num_rows > 0;
    $chk->close();

    $hasNotifCol = hasNotificationNoteIdCol($conn);

    if ($alreadyLiked) {
        $del = $conn->prepare('DELETE FROM friend_note_likes WHERE note_id = ? AND user_id = ?');
        $del->bind_param('ii', $noteId, $me);
        $del->execute();
        $del->close();
        $liked = false;

        // Remove the like notification when un-liking (never fail the unlike on notification errors)
        if ($hasNotifCol && $ownerId !== $me && hasNotificationNoteType($conn, 'note_like')) {
            try {
                $nd = $conn->prepare(
                    "DELETE FROM notifications
                     WHERE user_id = ? AND from_user_id = ? AND type = 'note_like' AND note_id = ?"
                );
                $nd->bind_param('iii', $ownerId, $me, $noteId);
                $nd->execute();
                $nd->close();
            } catch (Throwable $e) {
                error_log('[api/friend-notes.php] note_like delete notif failed: ' . $e->getMessage());
            }
        }
    } else {
        $ins = $conn->prepare('INSERT IGNORE INTO friend_note_likes (note_id, user_id) VALUES (?, ?)');
        $ins->bind_param('ii', $noteId, $me);
        $ins->execute();
        $ins->close();
        $liked = true;

        // Notify the note owner (never self, skip duplicate unread; never fail the like on notification errors)
        if ($hasNotifCol && $ownerId !== $me && hasNotificationNoteType($conn, 'note_like')) {
            try {
                $nChk = $conn->prepare(
                    "SELECT id FROM notifications
                     WHERE user_id = ? AND from_user_id = ? AND type = 'note_like' AND note_id = ? AND is_read = 0
                     LIMIT 1"
                );
                $nChk->bind_param('iii', $ownerId, $me, $noteId);
                $nChk->execute();
                $nChk->store_result();
                $hasDup = $nChk->num_rows > 0;
                $nChk->close();

                if (!$hasDup) {
                    $ni = $conn->prepare(
                        "INSERT INTO notifications (user_id, from_user_id, type, note_id)
                         VALUES (?, ?, 'note_like', ?)"
                    );
                    $ni->bind_param('iii', $ownerId, $me, $noteId);
                    $ni->execute();
                    $ni->close();
                }
            } catch (Throwable $e) {
                error_log('[api/friend-notes.php] note_like insert notif failed: ' . $e->getMessage());
            }
        }
    }

    $stats = getNoteLikeStats($conn, $noteId, $me);
    sendJson([
        'ok' => true,
        'liked' => $liked,
        'like_count' => $stats['like_count'],
    ]);
}

// ------------------------------------------------------------------
// LIKES: list users who liked a note (owner-only, newest first) — GET
// ------------------------------------------------------------------
if ($action === 'likes') {
    if (!tableExists($conn, 'friend_note_likes')) {
        sendJson([
            'ok' => false,
            'error' => 'Reaction tables are missing. Import database/friend_note_reactions.sql in phpMyAdmin.',
        ], 500);
    }

    $noteId = (int) ($_GET['note_id'] ?? 0);
    if ($noteId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid note ID.'], 400);
    }

    $nStmt = $conn->prepare('SELECT id, user_id, is_deleted FROM friend_notes WHERE id = ? LIMIT 1');
    $nStmt->bind_param('i', $noteId);
    $nStmt->execute();
    $noteRow = $nStmt->get_result()->fetch_assoc();
    $nStmt->close();

    if (!$noteRow || (int) $noteRow['is_deleted'] === 1 || (int) $noteRow['user_id'] !== $me) {
        sendJson(['ok' => false, 'error' => 'Not allowed to view likes for this note.'], 403);
    }

    $avatarCol = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $stmt = $conn->prepare(
        "SELECT l.user_id, l.created_at,
                TIMESTAMPDIFF(SECOND, l.created_at, NOW()) AS age_seconds,
                u.full_name, u.username{$avatarCol}
         FROM friend_note_likes l
         INNER JOIN users u ON u.id = l.user_id
         WHERE l.note_id = ?
         ORDER BY l.created_at DESC, l.id DESC
         LIMIT 100"
    );
    $stmt->bind_param('i', $noteId);
    $stmt->execute();
    $res = $stmt->get_result();

    $likes = [];
    while ($row = $res->fetch_assoc()) {
        $likes[] = [
            'user_id' => (int) $row['user_id'],
            'full_name' => (string) ($row['full_name'] !== '' ? $row['full_name'] : $row['username']),
            'username' => (string) $row['username'],
            'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
            'time_ago' => formatAgeSeconds((int) ($row['age_seconds'] ?? 0)),
        ];
    }
    $stmt->close();

    sendJson([
        'ok' => true,
        'note_id' => $noteId,
        'like_count' => count($likes),
        'likes' => $likes,
    ]);
}

sendJson(['ok' => false, 'error' => 'Unknown action.'], 400);
