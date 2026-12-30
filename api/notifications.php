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
require_once __DIR__ . '/../includes/notifications.php';

$me = (int) $_SESSION['user_id'];
$action = strtolower(trim((string) ($_REQUEST['action'] ?? 'list')));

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

function formatTimeAgo(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '';
    }
    $diff = max(0, time() - $ts);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('M j', $ts);
}

function getUnreadCount(mysqli $conn, int $userId): int
{
    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM notifications WHERE user_id = ? AND is_read = 0 AND type <> 'note_comment'");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $cnt = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();
    return $cnt;
}

// Check once per request whether share columns exist on notifications
function hasShareColumns(mysqli $conn): bool
{
    static $exists = null;
    if ($exists === null) {
        $r = $conn->query("SHOW COLUMNS FROM notifications LIKE 'song_id'");
        $exists = ($r && $r->num_rows > 0);
    }
    return $exists;
}

// Check if two users are accepted friends in either direction
function areAcceptedFriends(mysqli $conn, int $userA, int $userB): bool
{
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

// Check once per request whether note_id column exists on notifications
function hasNoteIdColumn(mysqli $conn): bool
{
    static $exists = null;
    if ($exists === null) {
        $r = $conn->query("SHOW COLUMNS FROM notifications LIKE 'note_id'");
        $exists = ($r && $r->num_rows > 0);
    }
    return $exists;
}

if (!hasNotificationsTable($conn)) {
    sendJson([
        'ok' => true,
        'missing_table' => true,
        'unread_count' => 0,
        'notifications' => [],
    ]);
}

// ------------------------------------------------------------------
// LIST: unread count + latest 20 notifications
// ------------------------------------------------------------------
if ($action === 'list') {
    $avatarCol = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $hasRooms = ($r = $conn->query("SHOW TABLES LIKE 'rooms'")) && $r->num_rows > 0;
    $hasShare = hasShareColumns($conn);
    $hasNoteId = hasNoteIdColumn($conn);
    $roomSelect = $hasRooms ? ', r.code AS room_code, r.is_active AS room_active' : ', NULL AS room_code, 0 AS room_active';
    $roomJoin = $hasRooms ? ' LEFT JOIN rooms r ON r.id = n.room_id' : '';
    $shareSelect = $hasShare ? ', n.song_id, n.message AS note_message, s.title AS song_title' : ', NULL AS song_id, NULL AS note_message, NULL AS song_title';
    $shareJoin = $hasShare ? ' LEFT JOIN songs s ON s.id = n.song_id' : '';
    $noteIdSelect = $hasNoteId ? ', n.note_id' : ', NULL AS note_id';

    $stmt = $conn->prepare(
        "SELECT n.id, n.from_user_id, n.type, n.room_id, n.is_read, n.created_at,
                u.full_name, u.username{$avatarCol}{$roomSelect}{$shareSelect}{$noteIdSelect}
         FROM notifications n
         INNER JOIN users u ON u.id = n.from_user_id{$roomJoin}{$shareJoin}
         WHERE n.user_id = ? AND n.type <> 'note_comment'
         ORDER BY n.created_at DESC, n.id DESC
         LIMIT 20"
    );
    $stmt->bind_param('i', $me);
    $stmt->execute();
    $res = $stmt->get_result();

    $items = [];
    while ($row = $res->fetch_assoc()) {
        $type = (string) $row['type'];
        $fromId = (int) $row['from_user_id'];
        $roomCode = (string) ($row['room_code'] ?? '');
        $roomActive = ((int) ($row['room_active'] ?? 0) === 1) && ($roomCode !== '');
        $songId = $row['song_id'] !== null ? (int) $row['song_id'] : null;
        $songTitle = (string) ($row['song_title'] ?? '');
        $noteMsg = (string) ($row['note_message'] ?? '');

        if ($type === 'friend_request') {
            $message = 'sent you a friend request';
        } elseif ($type === 'friend_accept') {
            $message = 'accepted your friend request';
        } elseif ($type === 'song_share') {
            $message = 'shared ' . ($songTitle !== '' ? $songTitle : 'a song') . ' with you';
        } elseif ($type === 'note_like') {
            $message = 'liked your note';
        } elseif ($type === 'room_invite') {
            $message = $roomActive
                ? 'invited you to listen together'
                : 'invited you to a room (ended)';
        } else {
            continue;
        }

        $items[] = [
            'id' => (int) $row['id'],
            'type' => $type,
            'from_user_id' => $fromId,
            'from_name' => (string) ($row['full_name'] !== '' ? $row['full_name'] : $row['username']),
            'from_username' => (string) $row['username'],
            'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
            'room_id' => $row['room_id'] !== null ? (int) $row['room_id'] : null,
            'room_code' => $roomCode,
            'room_active' => $roomActive,
            'song_id' => $songId,
            'note_id' => $row['note_id'] !== null ? (int) $row['note_id'] : null,
            'song_title' => $songTitle,
            'note_message' => $noteMsg,
            'message' => $message,
            'is_read' => ((int) $row['is_read'] === 1),
            'time_ago' => formatTimeAgo((string) $row['created_at']),
        ];
    }
    $stmt->close();

    sendJson([
        'ok' => true,
        'unread_count' => getUnreadCount($conn, $me),
        'notifications' => $items,
    ]);
}

// ------------------------------------------------------------------
// SHARE: share a song with up to 20 accepted friends (POST only)
// ------------------------------------------------------------------
if ($action === 'share') {
    requirePost();
    if (!hasShareColumns($conn)) {
        sendJson([
            'ok' => false,
            'error' => 'Share columns missing. Import database/share.sql in phpMyAdmin.',
        ], 500);
    }

    $songId = (int) ($_POST['song_id'] ?? 0);
    $noteMsg = trim((string) ($_POST['message'] ?? ''));

    if ($songId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid song ID.'], 400);
    }
    if (mb_strlen($noteMsg) > 100) {
        sendJson(['ok' => false, 'error' => 'Message must be 100 characters or fewer.'], 400);
    }

    // Parse up to 20 unique friend IDs
    $rawIds = $_POST['friend_ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = explode(',', (string) $rawIds);
    }
    $friendIds = [];
    foreach ($rawIds as $val) {
        $id = (int) $val;
        if ($id > 0 && $id !== $me) {
            $friendIds[$id] = $id;
        }
    }
    $friendIds = array_values($friendIds);

    if (empty($friendIds)) {
        sendJson(['ok' => false, 'error' => 'Please select at least one friend.'], 400);
    }
    if (count($friendIds) > 20) {
        sendJson(['ok' => false, 'error' => 'You can share with up to 20 friends at once.'], 400);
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

    // Verify EVERY receiver is an accepted friend
    $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
    if (!$hasFriendships) {
        sendJson(['ok' => false, 'error' => 'You can only share with accepted friends.'], 403);
    }
    foreach ($friendIds as $fid) {
        if (!areAcceptedFriends($conn, $me, $fid)) {
            sendJson(['ok' => false, 'error' => 'One or more selected users are not your accepted friends.'], 403);
        }
    }

    $msgParam = $noteMsg !== '' ? $noteMsg : null;
    $ins = $conn->prepare(
        "INSERT INTO notifications (user_id, from_user_id, type, song_id, message)
         VALUES (?, ?, 'song_share', ?, ?)"
    );
    foreach ($friendIds as $fid) {
        $ins->bind_param('iiis', $fid, $me, $songId, $msgParam);
        $ins->execute();
    }
    $ins->close();

    sendJson([
        'ok' => true,
        'shared_count' => count($friendIds),
        'message' => 'Shared',
    ]);
}

// ------------------------------------------------------------------
// MARK_READ: mark one notification as read (POST only)
// ------------------------------------------------------------------
if ($action === 'mark_read') {
    requirePost();
    $notifId = (int) ($_POST['id'] ?? 0);
    if ($notifId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid notification ID.'], 400);
    }

    $upd = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
    $upd->bind_param('ii', $notifId, $me);
    $upd->execute();
    $upd->close();

    sendJson([
        'ok' => true,
        'unread_count' => getUnreadCount($conn, $me),
    ]);
}

// ------------------------------------------------------------------
// MARK_ALL_READ: mark all my notifications as read (POST only)
// ------------------------------------------------------------------
if ($action === 'mark_all_read') {
    requirePost();
    $upd = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
    $upd->bind_param('i', $me);
    $upd->execute();
    $upd->close();

    sendJson([
        'ok' => true,
        'unread_count' => 0,
    ]);
}

sendJson(['ok' => false, 'error' => 'Unknown action.'], 400);
