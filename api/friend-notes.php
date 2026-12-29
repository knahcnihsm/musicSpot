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
$action = strtolower(trim((string) ($_REQUEST['action'] ?? 'list')));

function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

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

// One reusable streak function using MySQL dates (CURDATE and DATE(created_at))
// Counts deleted notes too; multiple notes on one day count as 1.
// Keeps streak up to yesterday if there is no note today.
function getNoteStreak(mysqli $conn, int $userId): int
{
    $stmt = $conn->prepare(
        'SELECT DISTINCT DATEDIFF(CURDATE(), DATE(created_at)) AS days_ago
         FROM friend_notes
         WHERE user_id = ? AND DATE(created_at) <= CURDATE()
         ORDER BY days_ago ASC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();

    $days = [];
    while ($row = $res->fetch_assoc()) {
        $days[] = (int) $row['days_ago'];
    }
    $stmt->close();

    if (empty($days)) {
        return 0;
    }

    // Must have a note today (0) or yesterday (1) to keep the streak alive
    if ($days[0] !== 0 && $days[0] !== 1) {
        return 0;
    }

    $expected = $days[0];
    $streak = 0;
    foreach ($days as $dayAgo) {
        if ($dayAgo === $expected) {
            $streak++;
            $expected++;
        } else {
            break;
        }
    }

    return $streak;
}

// Fetch the user's latest note row (only returns it if under 24h old and not deleted)
function getActiveLatestNote(mysqli $conn, int $userId): ?array
{
    $stmt = $conn->prepare(
        'SELECT n.id, n.user_id, n.note_text, n.start_time, n.is_deleted, n.created_at,
                (n.created_at >= NOW() - INTERVAL 24 HOUR) AS is_recent,
                TIMESTAMPDIFF(SECOND, n.created_at, NOW()) AS age_seconds,
                u.full_name, u.username,
                s.id AS song_id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
         FROM friend_notes n
         INNER JOIN users u ON u.id = n.user_id
         INNER JOIN songs s ON s.id = n.song_id
         WHERE n.user_id = ?
         ORDER BY n.created_at DESC, n.id DESC
         LIMIT 1'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || (int) $row['is_deleted'] === 1 || (int) $row['is_recent'] !== 1) {
        return null;
    }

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
        'id' => (int) $row['id'],
        'user_id' => (int) $row['user_id'],
        'full_name' => (string) $row['full_name'],
        'username' => (string) $row['username'],
        'note_text' => (string) ($row['note_text'] ?? ''),
        'start_time' => max(0, (int) ($row['start_time'] ?? 0)),
        'time_ago' => $timeAgo,
        'streak' => getNoteStreak($conn, $userId),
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
$tableCheck = $conn->query("SHOW TABLES LIKE 'friend_notes'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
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
    $myNote = getActiveLatestNote($conn, $me);

    // Get my basic info for the "Your note" circle even when I have no active note
    $meStmt = $conn->prepare('SELECT full_name, username FROM users WHERE id = ? LIMIT 1');
    $meStmt->bind_param('i', $me);
    $meStmt->execute();
    $meRow = $meStmt->get_result()->fetch_assoc();
    $meStmt->close();

    // Get accepted friends and compute streaks + latest active note per friend
    $streaks = [(string) $me => $myStreak];
    $friendNotes = [];

    $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
    if ($hasFriendships) {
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
            $note = getActiveLatestNote($conn, $fid);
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
    $hasHistory = ($r = $conn->query("SHOW TABLES LIKE 'play_history'")) && $r->num_rows > 0;
    if ($hasHistory) {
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

    // Verify the song exists and read its duration to validate start_time
    $sc = $conn->prepare('SELECT id, duration FROM songs WHERE id = ? LIMIT 1');
    $sc->bind_param('i', $songId);
    $sc->execute();
    $songRow = $sc->get_result()->fetch_assoc();
    $sc->close();
    if (!$songRow) {
        sendJson(['ok' => false, 'error' => 'Song not found.'], 404);
    }

    // Clamp start_time between 0 and max(0, duration - 30)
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

sendJson(['ok' => false, 'error' => 'Unknown action.'], 400);
