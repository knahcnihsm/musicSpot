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
require_once __DIR__ . '/../includes/avatar.php';
require_once __DIR__ . '/../includes/moods.php';

function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Encode each path segment safely for spaces, Tamil text, and special characters
function encodeMediaUrl(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    $encoded = array_map('rawurlencode', $parts);
    return implode('/', $encoded);
}

// Format seconds as m:ss (example: 222 -> 3:42)
function formatDuration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0:00';
    }
    $mins = floor($seconds / 60);
    $secs = $seconds % 60;
    return $mins . ':' . str_pad((string) $secs, 2, '0', STR_PAD_LEFT);
}

// Format friend rows into safe JSON payloads (never exposes email or password)
function formatFriendRow(array $row): array
{
    $fullName = (string) ($row['full_name'] ?? '');
    $username = (string) ($row['username'] ?? '');
    return [
        'id'         => (int) $row['id'],
        'full_name'  => $fullName,
        'username'   => $username,
        'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
        'initials'   => getAvatarInitials($fullName, $username),
    ];
}

$me = (int) $_SESSION['user_id'];
$songId = (int) ($_GET['id'] ?? 0);

if ($songId <= 0) {
    sendJson(['ok' => false, 'error' => 'Invalid song ID.'], 400);
}

$stmt = $conn->prepare(
    'SELECT id, title, artist, album, cover_path, audio_path, duration
     FROM songs
     WHERE id = ?
     LIMIT 1'
);
$stmt->bind_param('i', $songId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    sendJson(['ok' => false, 'error' => 'Song not found.'], 404);
}

$dur = (int) ($row['duration'] ?? 0);
$song = [
    'id'         => (int) $row['id'],
    'title'      => (string) $row['title'],
    'artist'     => (string) $row['artist'],
    'album'      => trim((string) ($row['album'] ?? '')),
    'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
    'audio_url'  => encodeMediaUrl((string) $row['audio_path']),
    'duration'   => $dur,
    'duration_f' => formatDuration($dur),
];

$hasHiddenSongs = ($r = $conn->query("SHOW TABLES LIKE 'hidden_songs'")) && $r->num_rows > 0;
$hasLikes = ($r = $conn->query("SHOW TABLES LIKE 'liked_songs'")) && $r->num_rows > 0;
$hasMoods = hasMoodsTable($conn);

// Check if current user liked this song
$isLiked = false;
if ($hasLikes && $me > 0) {
    $lk = $conn->prepare('SELECT 1 FROM liked_songs WHERE user_id = ? AND song_id = ? LIMIT 1');
    $lk->bind_param('ii', $me, $songId);
    $lk->execute();
    $lk->store_result();
    $isLiked = $lk->num_rows > 0;
    $lk->close();
}

// Check if current user has hidden this song from friends
$isHidden = false;
if ($hasHiddenSongs && $me > 0) {
    $hsChk = $conn->prepare('SELECT 1 FROM hidden_songs WHERE user_id = ? AND song_id = ? LIMIT 1');
    $hsChk->bind_param('ii', $me, $songId);
    $hsChk->execute();
    $hsChk->store_result();
    $isHidden = $hsChk->num_rows > 0;
    $hsChk->close();
}

// Load logged-in user's private mood tags for this song
$songMoods = [];
if ($hasMoods && $me > 0) {
    $mdStmt = $conn->prepare('SELECT mood FROM song_moods WHERE user_id = ? AND song_id = ? ORDER BY mood ASC');
    $mdStmt->bind_param('ii', $me, $songId);
    $mdStmt->execute();
    $mdRes = $mdStmt->get_result();
    while ($mRow = $mdRes->fetch_assoc()) {
        $songMoods[] = (string) $mRow['mood'];
    }
    $mdStmt->close();
}

// Load accepted friends who liked or repeated this song (same privacy rules as song-details.php)
$likedByFriends = [];
$mostRepeatedBy = [];

$hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
$hasShowLikedCol = ($r = $conn->query("SHOW COLUMNS FROM users LIKE 'show_liked_songs'")) && $r->num_rows > 0;
$hasLhf = ($r = $conn->query("SHOW TABLES LIKE 'liked_hidden_friends'")) && $r->num_rows > 0;
$uAvatarSql = hasAvatarColumn($conn) ? ', u.avatar_path' : '';

if ($hasFriendships && $me > 0) {
    if ($hasLikes) {
        $extraJoins = '';
        $extraWhere = '';
        $types = 'ii';
        $params = [$me, $me];

        if ($hasLhf) {
            $extraJoins .= ' LEFT JOIN liked_hidden_friends lhf ON lhf.user_id = u.id AND lhf.friend_id = ?';
            $extraWhere .= ' AND lhf.friend_id IS NULL';
            $types .= 'i';
            $params[] = $me;
        }
        if ($hasHiddenSongs) {
            $extraJoins .= ' LEFT JOIN hidden_songs hs ON hs.user_id = u.id AND hs.song_id = l.song_id';
            $extraWhere .= ' AND hs.song_id IS NULL';
        }
        if ($hasShowLikedCol) {
            $extraWhere .= ' AND u.show_liked_songs = 1';
        }

        $types .= 'i';
        $params[] = $songId;

        $lfSql = "SELECT u.id, u.full_name, u.username{$uAvatarSql}
                  FROM liked_songs l
                  INNER JOIN users u ON u.id = l.user_id
                  INNER JOIN friendships f
                    ON f.status = 'accepted'
                   AND ((f.sender_id = ? AND f.receiver_id = u.id)
                     OR (f.sender_id = u.id AND f.receiver_id = ?))
                  {$extraJoins}
                  WHERE l.song_id = ?{$extraWhere}
                  ORDER BY l.created_at DESC, l.id DESC
                  LIMIT 5";

        $lfStmt = $conn->prepare($lfSql);
        $lfStmt->bind_param($types, ...$params);
        $lfStmt->execute();
        $lfRes = $lfStmt->get_result();
        while ($fRow = $lfRes->fetch_assoc()) {
            $likedByFriends[] = formatFriendRow($fRow);
        }
        $lfStmt->close();
    }

    $hasHistory = ($r = $conn->query("SHOW TABLES LIKE 'play_history'")) && $r->num_rows > 0;
    if ($hasHistory) {
        $hsJoin = $hasHiddenSongs
            ? ' LEFT JOIN hidden_songs hs ON hs.user_id = u.id AND hs.song_id = ph.song_id'
            : '';
        $hsWhere = $hasHiddenSongs ? ' AND hs.song_id IS NULL' : '';

        $rfSql = "SELECT u.id, u.full_name, u.username{$uAvatarSql}, COUNT(ph.id) AS play_count
                  FROM play_history ph
                  INNER JOIN users u ON u.id = ph.user_id
                  INNER JOIN friendships f
                    ON f.status = 'accepted'
                   AND ((f.sender_id = ? AND f.receiver_id = u.id)
                     OR (f.sender_id = u.id AND f.receiver_id = ?))
                  {$hsJoin}
                  WHERE ph.song_id = ?{$hsWhere}
                  GROUP BY u.id, u.full_name, u.username
                  HAVING play_count >= 2
                  ORDER BY play_count DESC, MAX(ph.played_at) DESC
                  LIMIT 5";

        $rfStmt = $conn->prepare($rfSql);
        $rfStmt->bind_param('iii', $me, $me, $songId);
        $rfStmt->execute();
        $rfRes = $rfStmt->get_result();
        while ($fRow = $rfRes->fetch_assoc()) {
            $mostRepeatedBy[] = formatFriendRow($fRow);
        }
        $rfStmt->close();
    }
}

sendJson([
    'ok'               => true,
    'song'             => $song,
    'is_liked'         => $isLiked,
    'is_hidden'        => $isHidden,
    'has_moods'        => $hasMoods,
    'moods'            => $songMoods,
    'liked_by_friends' => $likedByFriends,
    'most_repeated_by' => $mostRepeatedBy,
]);
