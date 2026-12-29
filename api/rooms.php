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
$action = strtolower(trim((string) ($_REQUEST['action'] ?? '')));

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

function cleanRoomCode(string $raw): string
{
    return strtoupper(trim($raw));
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

// Check optional schema columns/tables once per request
function hasSyncColumns(mysqli $conn): bool
{
    static $exists = null;
    if ($exists === null) {
        $r = $conn->query("SHOW COLUMNS FROM rooms LIKE 'state_version'");
        $exists = ($r && $r->num_rows > 0);
    }
    return $exists;
}

function hasUpdatedByColumn(mysqli $conn): bool
{
    static $exists = null;
    if ($exists === null) {
        $r = $conn->query("SHOW COLUMNS FROM rooms LIKE 'updated_by'");
        $exists = ($r && $r->num_rows > 0);
    }
    return $exists;
}

function hasQueueTable(mysqli $conn): bool
{
    static $exists = null;
    if ($exists === null) {
        $r = $conn->query("SHOW TABLES LIKE 'room_queue'");
        $exists = ($r && $r->num_rows > 0);
    }
    return $exists;
}

// Generate a unique 6-character room code (skips confusing characters like 0/O/1/I)
function generateRoomCode(mysqli $conn): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $maxIdx = strlen($chars) - 1;

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $chars[random_int(0, $maxIdx)];
        }

        $chk = $conn->prepare('SELECT id FROM rooms WHERE code = ? LIMIT 1');
        $chk->bind_param('s', $code);
        $chk->execute();
        $chk->store_result();
        $exists = $chk->num_rows > 0;
        $chk->close();

        if (!$exists) {
            return $code;
        }
    }

    return '';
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

// If host left or has not been seen for 45 seconds, mark room inactive
// (45s allows short page loads/refreshes without closing the room while still catching closed tabs)
function checkAndUpdateRoomActive(mysqli $conn, int $roomId, int $hostId, int $currentActive): bool
{
    if ($currentActive !== 1) {
        return false;
    }

    $chk = $conn->prepare(
        'SELECT 1
         FROM room_members
         WHERE room_id = ? AND user_id = ? AND last_seen >= NOW() - INTERVAL 45 SECOND
         LIMIT 1'
    );
    $chk->bind_param('ii', $roomId, $hostId);
    $chk->execute();
    $chk->store_result();
    $hostAlive = $chk->num_rows > 0;
    $chk->close();

    if (!$hostAlive) {
        $upd = $conn->prepare('UPDATE rooms SET is_active = 0 WHERE id = ?');
        $upd->bind_param('i', $roomId);
        $upd->execute();
        $upd->close();
        return false;
    }

    return true;
}

// Fetch members seen in the last 10 seconds (never returns email or password)
function getRecentMembers(mysqli $conn, int $roomId, int $hostId, int $me): array
{
    $avatarCol = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $stmt = $conn->prepare(
        "SELECT u.id AS user_id, u.full_name, u.username{$avatarCol}
         FROM room_members rm
         INNER JOIN users u ON u.id = rm.user_id
         WHERE rm.room_id = ? AND rm.last_seen >= NOW() - INTERVAL 10 SECOND
         ORDER BY (u.id = ?) DESC, rm.joined_at ASC"
    );
    $stmt->bind_param('ii', $roomId, $hostId);
    $stmt->execute();
    $res = $stmt->get_result();

    $members = [];
    while ($row = $res->fetch_assoc()) {
        $uid = (int) $row['user_id'];
        $members[] = [
            'user_id' => $uid,
            'full_name' => (string) $row['full_name'],
            'username' => (string) $row['username'],
            'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
            'is_host' => ($uid === $hostId),
            'is_me' => ($uid === $me),
        ];
    }
    $stmt->close();

    return $members;
}

// Fetch shared room queue in order, including cover and who added each song
function getRoomQueue(mysqli $conn, int $roomId): array
{
    if (!hasQueueTable($conn)) {
        return [];
    }

    $avatarCol = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $stmt = $conn->prepare(
        "SELECT rq.id AS queue_id, rq.song_id, rq.added_by,
                s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
                u.full_name, u.username{$avatarCol}
         FROM room_queue rq
         INNER JOIN songs s ON s.id = rq.song_id
         INNER JOIN users u ON u.id = rq.added_by
         WHERE rq.room_id = ?
         ORDER BY rq.created_at ASC, rq.id ASC"
    );
    $stmt->bind_param('i', $roomId);
    $stmt->execute();
    $res = $stmt->get_result();

    $queue = [];
    while ($row = $res->fetch_assoc()) {
        $dur = (int) ($row['duration'] ?? 0);
        $queue[] = [
            'id' => (int) $row['queue_id'],
            'song_id' => (int) $row['song_id'],
            'title' => (string) $row['title'],
            'artist' => (string) $row['artist'],
            'album' => (string) ($row['album'] ?? ''),
            'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
            'audio_url' => encodeMediaUrl((string) $row['audio_path']),
            'duration' => $dur,
            'duration_f' => formatDuration($dur),
            'added_by' => [
                'user_id' => (int) $row['added_by'],
                'full_name' => (string) $row['full_name'],
                'username' => (string) $row['username'],
                'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
            ],
        ];
    }
    $stmt->close();

    return $queue;
}

// Build current playback state using MySQL clock for accurate elapsed seconds
function getPlaybackState(mysqli $conn, int $roomId): ?array
{
    if (!hasSyncColumns($conn)) {
        return null;
    }

    $hasBy = hasUpdatedByColumn($conn);
    $bySelect = $hasBy ? ', r.updated_by, u.full_name AS by_full_name, u.username AS by_username' : '';
    $byJoin = $hasBy ? ' LEFT JOIN users u ON u.id = r.updated_by' : '';

    $stmt = $conn->prepare(
        "SELECT r.song_id, r.position_sec, r.is_playing, r.state_version,
                GREATEST(0, TIMESTAMPDIFF(MICROSECOND, r.updated_at, NOW(3)) / 1000000.0) AS elapsed_sec,
                s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration{$bySelect}
         FROM rooms r
         LEFT JOIN songs s ON s.id = r.song_id{$byJoin}
         WHERE r.id = ?
         LIMIT 1"
    );
    $stmt->bind_param('i', $roomId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return null;
    }

    $song = null;
    $songId = $row['song_id'] !== null ? (int) $row['song_id'] : 0;
    $duration = 0;
    if ($songId > 0 && !empty($row['audio_path'])) {
        $duration = (int) ($row['duration'] ?? 0);
        $song = [
            'id' => $songId,
            'title' => (string) $row['title'],
            'artist' => (string) $row['artist'],
            'album' => (string) ($row['album'] ?? ''),
            'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
            'audio_url' => encodeMediaUrl((string) $row['audio_path']),
            'duration' => $duration,
            'duration_f' => formatDuration($duration),
        ];
    }

    $isPlaying = ((int) ($row['is_playing'] ?? 0) === 1) && ($song !== null);
    $basePos = max(0.0, (float) ($row['position_sec'] ?? 0));
    $elapsed = max(0.0, (float) ($row['elapsed_sec'] ?? 0));
    $currentPos = $isPlaying ? ($basePos + $elapsed) : $basePos;

    if ($duration > 0 && $currentPos > $duration) {
        $currentPos = (float) $duration;
    }

    $updatedByName = '';
    $updatedById = 0;
    if ($hasBy && !empty($row['updated_by'])) {
        $updatedById = (int) $row['updated_by'];
        $fullName = trim((string) ($row['by_full_name'] ?? ''));
        $uname = trim((string) ($row['by_username'] ?? ''));
        $updatedByName = $fullName !== '' ? $fullName : ($uname !== '' ? '@' . $uname : '');
    }

    return [
        'song_id' => $song ? $song['id'] : null,
        'song' => $song,
        'position_sec' => round($currentPos, 2),
        'is_playing' => $isPlaying,
        'state_version' => (int) ($row['state_version'] ?? 0),
        'updated_by_id' => $updatedById,
        'updated_by_name' => $updatedByName,
    ];
}

// Verify caller is a member of an active room and update their last_seen
function requireActiveMemberRoom(mysqli $conn, string $code, int $me): array
{
    if (!preg_match('/^[A-Z0-9]{6}$/', $code)) {
        sendJson(['ok' => false, 'error' => 'Invalid room code.'], 400);
    }

    $stmt = $conn->prepare('SELECT id, code, host_id, is_active, state_version FROM rooms WHERE code = ? LIMIT 1');
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$room) {
        sendJson(['ok' => false, 'error' => 'Room not found.'], 404);
    }

    $roomId = (int) $room['id'];
    $hostId = (int) $room['host_id'];

    $memChk = $conn->prepare('SELECT 1 FROM room_members WHERE room_id = ? AND user_id = ? LIMIT 1');
    $memChk->bind_param('ii', $roomId, $me);
    $memChk->execute();
    $memChk->store_result();
    $isMember = $memChk->num_rows > 0;
    $memChk->close();

    if (!$isMember) {
        sendJson(['ok' => false, 'error' => 'You are not a member of this room.'], 403);
    }

    $isActive = checkAndUpdateRoomActive($conn, $roomId, $hostId, (int) $room['is_active']);
    if (!$isActive) {
        sendJson(['ok' => false, 'error' => 'This room is no longer active.'], 410);
    }

    $touch = $conn->prepare('UPDATE room_members SET last_seen = NOW() WHERE room_id = ? AND user_id = ?');
    $touch->bind_param('ii', $roomId, $me);
    $touch->execute();
    $touch->close();

    return $room;
}

// Helper to build standard room payload
function buildRoomResponse(mysqli $conn, array $room, int $me, array $extra = []): array
{
    $roomId = (int) $room['id'];
    $hostId = (int) $room['host_id'];

    return array_merge([
        'ok' => true,
        'room' => [
            'id' => $roomId,
            'code' => (string) $room['code'],
            'host_id' => $hostId,
            'is_host' => ($me === $hostId),
            'is_active' => true,
        ],
        'members' => getRecentMembers($conn, $roomId, $hostId, $me),
        'playback' => getPlaybackState($conn, $roomId),
        'queue' => getRoomQueue($conn, $roomId),
    ], $extra);
}

// Check required room tables exist before querying
$hasRooms = ($r = $conn->query("SHOW TABLES LIKE 'rooms'")) && $r->num_rows > 0;
$hasMembers = ($r = $conn->query("SHOW TABLES LIKE 'room_members'")) && $r->num_rows > 0;
if (!$hasRooms || !$hasMembers) {
    sendJson([
        'ok' => false,
        'error' => 'Room tables are missing. Import database/rooms.sql in phpMyAdmin.',
    ], 500);
}

// ------------------------------------------------------------------
// MY_ACTIVE: find the logged-in user's active room from DB (for background resume)
// ------------------------------------------------------------------
if ($action === 'my_active') {
    $stmt = $conn->prepare(
        'SELECT r.id, r.code, r.host_id, r.is_active
         FROM room_members rm
         INNER JOIN rooms r ON r.id = rm.room_id
         WHERE rm.user_id = ? AND r.is_active = 1
         ORDER BY rm.last_seen DESC
         LIMIT 1'
    );
    $stmt->bind_param('i', $me);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$room) {
        sendJson(['ok' => true, 'in_room' => false]);
    }

    $roomId = (int) $room['id'];
    $hostId = (int) $room['host_id'];

    // Update my last_seen first so a host reloading a page does not expire themselves
    $touch = $conn->prepare('UPDATE room_members SET last_seen = NOW() WHERE room_id = ? AND user_id = ?');
    $touch->bind_param('ii', $roomId, $me);
    $touch->execute();
    $touch->close();

    $isActive = checkAndUpdateRoomActive($conn, $roomId, $hostId, (int) $room['is_active']);
    if (!$isActive) {
        sendJson(['ok' => true, 'in_room' => false]);
    }

    sendJson(buildRoomResponse($conn, $room, $me, ['in_room' => true]));
}

// ------------------------------------------------------------------
// CREATE: start a new room with me as host (POST only)
// ------------------------------------------------------------------
if ($action === 'create') {
    requirePost();

    $closeOld = $conn->prepare('UPDATE rooms SET is_active = 0 WHERE host_id = ? AND is_active = 1');
    $closeOld->bind_param('i', $me);
    $closeOld->execute();
    $closeOld->close();

    $code = generateRoomCode($conn);
    if ($code === '') {
        sendJson(['ok' => false, 'error' => 'Could not generate a room code. Please try again.'], 500);
    }

    $ins = $conn->prepare('INSERT INTO rooms (code, host_id, is_active) VALUES (?, ?, 1)');
    $ins->bind_param('si', $code, $me);
    if (!$ins->execute()) {
        $ins->close();
        sendJson(['ok' => false, 'error' => 'Could not create room.'], 500);
    }
    $roomId = (int) $ins->insert_id;
    $ins->close();

    $mem = $conn->prepare(
        'INSERT INTO room_members (room_id, user_id, joined_at, last_seen)
         VALUES (?, ?, NOW(), NOW())
         ON DUPLICATE KEY UPDATE last_seen = NOW()'
    );
    $mem->bind_param('ii', $roomId, $me);
    $mem->execute();
    $mem->close();

    sendJson(buildRoomResponse($conn, ['id' => $roomId, 'code' => $code, 'host_id' => $me], $me));
}

// ------------------------------------------------------------------
// JOIN: room must be active, and I must be an accepted friend of host
// ------------------------------------------------------------------
if ($action === 'join') {
    requirePost();
    $code = cleanRoomCode((string) ($_POST['code'] ?? ''));

    if (!preg_match('/^[A-Z0-9]{6}$/', $code)) {
        sendJson(['ok' => false, 'error' => 'Enter a valid 6-character room code.'], 400);
    }

    $stmt = $conn->prepare('SELECT id, code, host_id, is_active FROM rooms WHERE code = ? LIMIT 1');
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$room) {
        sendJson(['ok' => false, 'error' => 'Room not found.'], 404);
    }

    $roomId = (int) $room['id'];
    $hostId = (int) $room['host_id'];
    $isActive = checkAndUpdateRoomActive($conn, $roomId, $hostId, (int) $room['is_active']);

    if (!$isActive) {
        sendJson(['ok' => false, 'error' => 'This room is no longer active.'], 410);
    }

    if ($me !== $hostId) {
        $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
        $allowed = false;

        if ($hasFriendships && areAcceptedFriends($conn, $me, $hostId)) {
            $allowed = true;
        }

        // Also allow joining if invited by an accepted friend for this room
        if (!$allowed && $hasFriendships && hasNotificationsTable($conn)) {
            $invChk = $conn->prepare(
                "SELECT n.from_user_id
                 FROM notifications n
                 WHERE n.user_id = ? AND n.room_id = ? AND n.type = 'room_invite'"
            );
            $invChk->bind_param('ii', $me, $roomId);
            $invChk->execute();
            $invRes = $invChk->get_result();
            while ($invRow = $invRes->fetch_assoc()) {
                if (areAcceptedFriends($conn, $me, (int) $invRow['from_user_id'])) {
                    $allowed = true;
                    break;
                }
            }
            $invChk->close();
        }

        if (!$allowed) {
            sendJson(['ok' => false, 'error' => 'You must be friends with the host or invited by a friend to join this room.'], 403);
        }
    }

    // Check if the user is already in a DIFFERENT active room
    $switchRoom = ((int) ($_POST['switch_room'] ?? 0) === 1);
    $otherStmt = $conn->prepare(
        'SELECT r.id, r.code, r.host_id
         FROM room_members rm
         INNER JOIN rooms r ON r.id = rm.room_id
         WHERE rm.user_id = ? AND r.is_active = 1 AND r.id <> ?
         LIMIT 1'
    );
    $otherStmt->bind_param('ii', $me, $roomId);
    $otherStmt->execute();
    $otherRoom = $otherStmt->get_result()->fetch_assoc();
    $otherStmt->close();

    if ($otherRoom) {
        if (!$switchRoom) {
            sendJson([
                'ok' => false,
                'confirm_switch' => true,
                'current_room_code' => (string) $otherRoom['code'],
                'error' => 'You are already in room ' . (string) $otherRoom['code'] . '. Leave it and join ' . (string) $room['code'] . '?',
            ], 409);
        }

        // Leave (or close if host) the old room before joining the new one
        $oldRoomId = (int) $otherRoom['id'];
        if ((int) $otherRoom['host_id'] === $me) {
            $cOld = $conn->prepare('UPDATE rooms SET is_active = 0 WHERE id = ?');
            $cOld->bind_param('i', $oldRoomId);
            $cOld->execute();
            $cOld->close();

            $dAll = $conn->prepare('DELETE FROM room_members WHERE room_id = ?');
            $dAll->bind_param('i', $oldRoomId);
            $dAll->execute();
            $dAll->close();
        } else {
            $dMe = $conn->prepare('DELETE FROM room_members WHERE room_id = ? AND user_id = ?');
            $dMe->bind_param('ii', $oldRoomId, $me);
            $dMe->execute();
            $dMe->close();
        }
    }

    $mem = $conn->prepare(
        'INSERT INTO room_members (room_id, user_id, joined_at, last_seen)
         VALUES (?, ?, NOW(), NOW())
         ON DUPLICATE KEY UPDATE last_seen = NOW()'
    );
    $mem->bind_param('ii', $roomId, $me);
    $mem->execute();
    $mem->close();

    sendJson(buildRoomResponse($conn, $room, $me));
}

// ------------------------------------------------------------------
// FRIENDS_TO_INVITE: accepted friends with in-room / invited flags
// ------------------------------------------------------------------
if ($action === 'friends_to_invite') {
    $room = requireActiveMemberRoom($conn, cleanRoomCode((string) ($_REQUEST['code'] ?? '')), $me);
    $roomId = (int) $room['id'];

    $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
    if (!$hasFriendships) {
        sendJson(['ok' => true, 'friends' => []]);
    }

    // Track users already inside this room
    $inRoomIds = [];
    $mStmt = $conn->prepare('SELECT user_id FROM room_members WHERE room_id = ? AND last_seen >= NOW() - INTERVAL 10 SECOND');
    $mStmt->bind_param('i', $roomId);
    $mStmt->execute();
    $mRes = $mStmt->get_result();
    while ($mRow = $mRes->fetch_assoc()) {
        $inRoomIds[(int) $mRow['user_id']] = true;
    }
    $mStmt->close();

    // Track unread invites for this room
    $invitedIds = [];
    if (hasNotificationsTable($conn)) {
        $iStmt = $conn->prepare("SELECT user_id FROM notifications WHERE room_id = ? AND type = 'room_invite' AND is_read = 0");
        $iStmt->bind_param('i', $roomId);
        $iStmt->execute();
        $iRes = $iStmt->get_result();
        while ($iRow = $iRes->fetch_assoc()) {
            $invitedIds[(int) $iRow['user_id']] = true;
        }
        $iStmt->close();
    }

    $avatarCol = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $fStmt = $conn->prepare(
        "SELECT u.id AS user_id, u.full_name, u.username{$avatarCol}
         FROM friendships f
         INNER JOIN users u ON u.id = IF(f.sender_id = ?, f.receiver_id, f.sender_id)
         WHERE f.status = 'accepted' AND (f.sender_id = ? OR f.receiver_id = ?)
         ORDER BY u.full_name ASC, u.username ASC"
    );
    $fStmt->bind_param('iii', $me, $me, $me);
    $fStmt->execute();
    $fRes = $fStmt->get_result();

    $friends = [];
    while ($row = $fRes->fetch_assoc()) {
        $fid = (int) $row['user_id'];
        $friends[] = [
            'user_id' => $fid,
            'full_name' => (string) $row['full_name'],
            'username' => (string) $row['username'],
            'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
            'already_in_room' => isset($inRoomIds[$fid]),
            'already_invited' => isset($invitedIds[$fid]),
        ];
    }
    $fStmt->close();

    sendJson(['ok' => true, 'friends' => $friends]);
}

// ------------------------------------------------------------------
// INVITE: only current member of active room can invite accepted friends (POST only)
// ------------------------------------------------------------------
if ($action === 'invite') {
    requirePost();
    if (!hasNotificationsTable($conn)) {
        sendJson(['ok' => false, 'error' => 'Notifications table missing. Import database/notifications.sql in phpMyAdmin.'], 500);
    }

    $room = requireActiveMemberRoom($conn, cleanRoomCode((string) ($_POST['code'] ?? '')), $me);
    $roomId = (int) $room['id'];
    $friendId = (int) ($_POST['friend_id'] ?? 0);

    if ($friendId <= 0 || $friendId === $me) {
        sendJson(['ok' => false, 'error' => 'Invalid friend selected.'], 400);
    }

    $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
    if (!$hasFriendships || !areAcceptedFriends($conn, $me, $friendId)) {
        sendJson(['ok' => false, 'error' => 'You can only invite your accepted friends.'], 403);
    }

    // Prevent duplicate unread invite for the same room
    $dup = $conn->prepare(
        "SELECT id FROM notifications WHERE user_id = ? AND type = 'room_invite' AND room_id = ? AND is_read = 0 LIMIT 1"
    );
    $dup->bind_param('ii', $friendId, $roomId);
    $dup->execute();
    $dup->store_result();
    if ($dup->num_rows > 0) {
        $dup->close();
        sendJson(['ok' => true, 'already_invited' => true, 'message' => 'Invite already sent.']);
    }
    $dup->close();

    $ins = $conn->prepare(
        "INSERT INTO notifications (user_id, from_user_id, type, room_id) VALUES (?, ?, 'room_invite', ?)"
    );
    $ins->bind_param('iii', $friendId, $me, $roomId);
    $ins->execute();
    $ins->close();

    sendJson(['ok' => true, 'already_invited' => false, 'message' => 'Invite sent!']);
}

// ------------------------------------------------------------------
// CONTROL: save playback state (members of an active room, POST only)
// ------------------------------------------------------------------
if ($action === 'control') {
    requirePost();

    if (!hasSyncColumns($conn)) {
        sendJson([
            'ok' => false,
            'error' => 'Playback sync columns are missing. Import database/room_sync.sql in phpMyAdmin.',
        ], 500);
    }

    $room = requireActiveMemberRoom($conn, cleanRoomCode((string) ($_POST['code'] ?? '')), $me);
    $roomId = (int) $room['id'];

    $songId = (int) ($_POST['song_id'] ?? 0);
    $positionSec = max(0.0, (float) ($_POST['position_sec'] ?? 0));
    $isPlaying = ((int) ($_POST['is_playing'] ?? 0) === 1) ? 1 : 0;

    $songIdParam = null;
    if ($songId > 0) {
        $sc = $conn->prepare('SELECT id, duration FROM songs WHERE id = ? LIMIT 1');
        $sc->bind_param('i', $songId);
        $sc->execute();
        $songRow = $sc->get_result()->fetch_assoc();
        $sc->close();
        if (!$songRow) {
            sendJson(['ok' => false, 'error' => 'Song not found.'], 404);
        }
        $songIdParam = $songId;
        $dur = (int) ($songRow['duration'] ?? 0);
        if ($dur > 0 && $positionSec > $dur) {
            $positionSec = (float) $dur;
        }
    } else {
        $isPlaying = 0;
        $positionSec = 0.0;
    }

    if (hasUpdatedByColumn($conn)) {
        $upd = $conn->prepare(
            'UPDATE rooms
             SET song_id = ?, position_sec = ?, is_playing = ?,
                 state_version = state_version + 1, updated_at = NOW(3), updated_by = ?
             WHERE id = ? AND is_active = 1'
        );
        $upd->bind_param('idiii', $songIdParam, $positionSec, $isPlaying, $me, $roomId);
    } else {
        $upd = $conn->prepare(
            'UPDATE rooms
             SET song_id = ?, position_sec = ?, is_playing = ?,
                 state_version = state_version + 1, updated_at = NOW(3)
             WHERE id = ? AND is_active = 1'
        );
        $upd->bind_param('idii', $songIdParam, $positionSec, $isPlaying, $roomId);
    }
    $upd->execute();
    $upd->close();

    sendJson(buildRoomResponse($conn, $room, $me));
}

// ------------------------------------------------------------------
// QUEUE_ADD: append one or up to 50 songs to the shared room queue (POST only)
// ------------------------------------------------------------------
if ($action === 'queue_add') {
    requirePost();
    if (!hasQueueTable($conn)) {
        sendJson(['ok' => false, 'error' => 'Queue table missing. Import database/room_queue.sql in phpMyAdmin.'], 500);
    }

    $room = requireActiveMemberRoom($conn, cleanRoomCode((string) ($_POST['code'] ?? '')), $me);
    $roomId = (int) $room['id'];

    // Accept either single song_id OR bulk song_ids[] (limit 50)
    $rawIds = [];
    if (isset($_POST['song_ids'])) {
        $rawIds = is_array($_POST['song_ids']) ? $_POST['song_ids'] : explode(',', (string) $_POST['song_ids']);
    } elseif (isset($_POST['song_id'])) {
        $rawIds = [$_POST['song_id']];
    }

    $songIds = [];
    foreach ($rawIds as $val) {
        $id = (int) $val;
        if ($id > 0) {
            $songIds[] = $id;
        }
    }
    $songIds = array_slice($songIds, 0, 50);

    if (empty($songIds)) {
        sendJson(['ok' => false, 'error' => 'Invalid song ID.'], 400);
    }

    // Verify which requested songs exist in the songs table
    $uniqueIds = array_values(array_unique($songIds));
    $placeholders = implode(',', array_fill(0, count($uniqueIds), '?'));
    $types = str_repeat('i', count($uniqueIds));
    $sc = $conn->prepare("SELECT id, title FROM songs WHERE id IN ({$placeholders})");
    $sc->bind_param($types, ...$uniqueIds);
    $sc->execute();
    $sRes = $sc->get_result();
    $validMap = [];
    while ($sRow = $sRes->fetch_assoc()) {
        $validMap[(int) $sRow['id']] = (string) $sRow['title'];
    }
    $sc->close();

    if (empty($validMap)) {
        sendJson(['ok' => false, 'error' => 'Song not found.'], 404);
    }

    $position = strtolower(trim((string) ($_POST['position'] ?? 'end')));
    $addedCount = 0;

    if ($position === 'first' && count($songIds) === 1 && isset($validMap[$songIds[0]])) {
        // Put song at the front of the room queue inside a transaction (no schema change needed)
        $sid = $songIds[0];
        $conn->begin_transaction();
        try {
            $minStmt = $conn->prepare('SELECT DATE_SUB(MIN(created_at), INTERVAL 1 SECOND) AS first_ts FROM room_queue WHERE room_id = ? FOR UPDATE');
            $minStmt->bind_param('i', $roomId);
            $minStmt->execute();
            $minRow = $minStmt->get_result()->fetch_assoc();
            $minStmt->close();

            $firstTs = !empty($minRow['first_ts']) ? (string) $minRow['first_ts'] : null;
            if ($firstTs !== null) {
                $ins = $conn->prepare('INSERT INTO room_queue (room_id, song_id, added_by, created_at) VALUES (?, ?, ?, ?)');
                $ins->bind_param('iiis', $roomId, $sid, $me, $firstTs);
            } else {
                $ins = $conn->prepare('INSERT INTO room_queue (room_id, song_id, added_by) VALUES (?, ?, ?)');
                $ins->bind_param('iii', $roomId, $sid, $me);
            }
            $ins->execute();
            $ins->close();
            $conn->commit();
            $addedCount = 1;
        } catch (Throwable $e) {
            $conn->rollback();
            sendJson(['ok' => false, 'error' => 'Could not queue song next.'], 500);
        }
    } else {
        $ins = $conn->prepare('INSERT INTO room_queue (room_id, song_id, added_by) VALUES (?, ?, ?)');
        foreach ($songIds as $sid) {
            if (!isset($validMap[$sid])) {
                continue;
            }
            $ins->bind_param('iii', $roomId, $sid, $me);
            $ins->execute();
            $addedCount++;
        }
        $ins->close();
    }

    $msg = ($position === 'first' && $addedCount === 1)
        ? 'Playing next in room queue'
        : ($addedCount === 1 ? 'Added to queue' : ('Added ' . $addedCount . ' songs to queue'));

    sendJson(buildRoomResponse($conn, $room, $me, [
        'added_count' => $addedCount,
        'message' => $msg,
    ]));
}

// ------------------------------------------------------------------
// QUEUE_REMOVE: remove one item from the room queue (POST only)
// ------------------------------------------------------------------
if ($action === 'queue_remove') {
    requirePost();
    if (!hasQueueTable($conn)) {
        sendJson(['ok' => false, 'error' => 'Queue table missing. Import database/room_queue.sql in phpMyAdmin.'], 500);
    }

    $room = requireActiveMemberRoom($conn, cleanRoomCode((string) ($_POST['code'] ?? '')), $me);
    $roomId = (int) $room['id'];
    $queueId = (int) ($_POST['queue_id'] ?? 0);

    if ($queueId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid queue item.'], 400);
    }

    $del = $conn->prepare('DELETE FROM room_queue WHERE id = ? AND room_id = ?');
    $del->bind_param('ii', $queueId, $roomId);
    $del->execute();
    $del->close();

    sendJson(buildRoomResponse($conn, $room, $me, ['message' => 'Removed from queue.']));
}

// ------------------------------------------------------------------
// QUEUE_PLAY: play a specific queued song now and remove it (POST only)
// ------------------------------------------------------------------
if ($action === 'queue_play') {
    requirePost();
    if (!hasQueueTable($conn) || !hasSyncColumns($conn)) {
        sendJson(['ok' => false, 'error' => 'Queue or sync schema missing. Import database/room_sync.sql and database/room_queue.sql.'], 500);
    }

    $room = requireActiveMemberRoom($conn, cleanRoomCode((string) ($_POST['code'] ?? '')), $me);
    $roomId = (int) $room['id'];
    $queueId = (int) ($_POST['queue_id'] ?? 0);

    if ($queueId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid queue item.'], 400);
    }

    $conn->begin_transaction();
    try {
        // Lock the room row while switching playback and popping the queue item
        $lock = $conn->prepare('SELECT id FROM rooms WHERE id = ? AND is_active = 1 FOR UPDATE');
        $lock->bind_param('i', $roomId);
        $lock->execute();
        $locked = $lock->get_result()->fetch_assoc();
        $lock->close();

        if (!$locked) {
            $conn->rollback();
            sendJson(['ok' => false, 'error' => 'This room is no longer active.'], 410);
        }

        $qStmt = $conn->prepare('SELECT id, song_id FROM room_queue WHERE id = ? AND room_id = ? LIMIT 1 FOR UPDATE');
        $qStmt->bind_param('ii', $queueId, $roomId);
        $qStmt->execute();
        $qRow = $qStmt->get_result()->fetch_assoc();
        $qStmt->close();

        if (!$qRow) {
            $conn->rollback();
            sendJson(['ok' => false, 'error' => 'That song is no longer in the queue.'], 404);
        }

        $songId = (int) $qRow['song_id'];

        $del = $conn->prepare('DELETE FROM room_queue WHERE id = ? AND room_id = ?');
        $del->bind_param('ii', $queueId, $roomId);
        $del->execute();
        $del->close();

        if (hasUpdatedByColumn($conn)) {
            $upd = $conn->prepare(
                'UPDATE rooms
                 SET song_id = ?, position_sec = 0, is_playing = 1,
                     state_version = state_version + 1, updated_at = NOW(3), updated_by = ?
                 WHERE id = ?'
            );
            $upd->bind_param('iii', $songId, $me, $roomId);
        } else {
            $upd = $conn->prepare(
                'UPDATE rooms
                 SET song_id = ?, position_sec = 0, is_playing = 1,
                     state_version = state_version + 1, updated_at = NOW(3)
                 WHERE id = ?'
            );
            $upd->bind_param('ii', $songId, $roomId);
        }
        $upd->execute();
        $upd->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        sendJson(['ok' => false, 'error' => 'Could not play queued song.'], 500);
    }

    sendJson(buildRoomResponse($conn, $room, $me));
}

// ------------------------------------------------------------------
// QUEUE_NEXT: advance to first queued song inside a transaction (POST only)
// Locks the room row and checks finished_song_id so two members cannot skip twice.
// ------------------------------------------------------------------
if ($action === 'queue_next') {
    requirePost();
    if (!hasQueueTable($conn) || !hasSyncColumns($conn)) {
        sendJson(['ok' => false, 'error' => 'Queue or sync schema missing. Import database/room_sync.sql and database/room_queue.sql.'], 500);
    }

    $room = requireActiveMemberRoom($conn, cleanRoomCode((string) ($_POST['code'] ?? '')), $me);
    $roomId = (int) $room['id'];
    $finishedSongId = (int) ($_POST['finished_song_id'] ?? 0);
    $isManual = ((int) ($_POST['manual'] ?? 0) === 1);

    $skipped = false;
    $duplicateIgnored = false;
    $hasBy = hasUpdatedByColumn($conn);

    $conn->begin_transaction();
    try {
        // Lock room row so concurrent queue_next calls run one at a time
        $lock = $conn->prepare('SELECT id, song_id, is_active FROM rooms WHERE id = ? FOR UPDATE');
        $lock->bind_param('i', $roomId);
        $lock->execute();
        $locked = $lock->get_result()->fetch_assoc();
        $lock->close();

        if (!$locked || (int) $locked['is_active'] !== 1) {
            $conn->rollback();
            sendJson(['ok' => false, 'error' => 'This room is no longer active.'], 410);
        }

        $currentSongId = (int) ($locked['song_id'] ?? 0);

        // If triggered automatically by song end (or stale client), advance ONLY if still on that song
        if (!$isManual && $finishedSongId > 0 && $currentSongId !== $finishedSongId) {
            $duplicateIgnored = true;
            $conn->commit();
        } else {
            // Grab the first queued song in order
            $qStmt = $conn->prepare(
                'SELECT id, song_id FROM room_queue WHERE room_id = ? ORDER BY created_at ASC, id ASC LIMIT 1 FOR UPDATE'
            );
            $qStmt->bind_param('i', $roomId);
            $qStmt->execute();
            $nextRow = $qStmt->get_result()->fetch_assoc();
            $qStmt->close();

            if ($nextRow) {
                $nextQueueId = (int) $nextRow['id'];
                $nextSongId = (int) $nextRow['song_id'];

                $del = $conn->prepare('DELETE FROM room_queue WHERE id = ? AND room_id = ?');
                $del->bind_param('ii', $nextQueueId, $roomId);
                $del->execute();
                $del->close();

                if ($hasBy) {
                    $upd = $conn->prepare(
                        'UPDATE rooms
                         SET song_id = ?, position_sec = 0, is_playing = 1,
                             state_version = state_version + 1, updated_at = NOW(3), updated_by = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param('iii', $nextSongId, $me, $roomId);
                } else {
                    $upd = $conn->prepare(
                        'UPDATE rooms
                         SET song_id = ?, position_sec = 0, is_playing = 1,
                             state_version = state_version + 1, updated_at = NOW(3)
                         WHERE id = ?'
                    );
                    $upd->bind_param('ii', $nextSongId, $roomId);
                }
                $upd->execute();
                $upd->close();
                $skipped = true;
            } else {
                // Empty queue: stop playback cleanly at 0:00
                if ($hasBy) {
                    $upd = $conn->prepare(
                        'UPDATE rooms
                         SET position_sec = 0, is_playing = 0,
                             state_version = state_version + 1, updated_at = NOW(3), updated_by = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param('ii', $me, $roomId);
                } else {
                    $upd = $conn->prepare(
                        'UPDATE rooms
                         SET position_sec = 0, is_playing = 0,
                             state_version = state_version + 1, updated_at = NOW(3)
                         WHERE id = ?'
                    );
                    $upd->bind_param('i', $roomId);
                }
                $upd->execute();
                $upd->close();
            }

            $conn->commit();
        }
    } catch (Throwable $e) {
        $conn->rollback();
        sendJson(['ok' => false, 'error' => 'Could not advance queue.'], 500);
    }

    sendJson(buildRoomResponse($conn, $room, $me, [
        'skipped' => $skipped,
        'duplicate_ignored' => $duplicateIgnored,
    ]));
}

// ------------------------------------------------------------------
// LEAVE: if host leaves, mark room inactive (POST only)
// ------------------------------------------------------------------
if ($action === 'leave') {
    requirePost();
    $code = cleanRoomCode((string) ($_POST['code'] ?? ''));

    if (!preg_match('/^[A-Z0-9]{6}$/', $code)) {
        sendJson(['ok' => false, 'error' => 'Invalid room code.'], 400);
    }

    $stmt = $conn->prepare('SELECT id, host_id FROM rooms WHERE code = ? LIMIT 1');
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$room) {
        sendJson(['ok' => true, 'ended' => true, 'message' => 'Left room.']);
    }

    $roomId = (int) $room['id'];
    $hostId = (int) $room['host_id'];

    if ($me === $hostId) {
        $upd = $conn->prepare('UPDATE rooms SET is_active = 0 WHERE id = ?');
        $upd->bind_param('i', $roomId);
        $upd->execute();
        $upd->close();

        $del = $conn->prepare('DELETE FROM room_members WHERE room_id = ?');
        $del->bind_param('i', $roomId);
        $del->execute();
        $del->close();

        sendJson(['ok' => true, 'ended' => true, 'message' => 'Room closed.']);
    }

    $del = $conn->prepare('DELETE FROM room_members WHERE room_id = ? AND user_id = ?');
    $del->bind_param('ii', $roomId, $me);
    $del->execute();
    $del->close();

    sendJson(['ok' => true, 'ended' => false, 'message' => 'You left the room.']);
}

// ------------------------------------------------------------------
// STATE: members only — update last_seen, return members, playback, queue
// ------------------------------------------------------------------
if ($action === 'state') {
    $code = cleanRoomCode((string) ($_REQUEST['code'] ?? ''));

    if (!preg_match('/^[A-Z0-9]{6}$/', $code)) {
        sendJson(['ok' => false, 'error' => 'Invalid room code.'], 400);
    }

    $stmt = $conn->prepare('SELECT id, code, host_id, is_active FROM rooms WHERE code = ? LIMIT 1');
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$room) {
        sendJson(['ok' => false, 'error' => 'Room not found.'], 404);
    }

    $roomId = (int) $room['id'];
    $hostId = (int) $room['host_id'];
    $currentActive = (int) $room['is_active'];

    $memChk = $conn->prepare('SELECT 1 FROM room_members WHERE room_id = ? AND user_id = ? LIMIT 1');
    $memChk->bind_param('ii', $roomId, $me);
    $memChk->execute();
    $memChk->store_result();
    $isMember = $memChk->num_rows > 0;
    $memChk->close();

    if (!$isMember) {
        if ($currentActive !== 1) {
            sendJson([
                'ok' => true,
                'room' => [
                    'id' => $roomId,
                    'code' => (string) $room['code'],
                    'host_id' => $hostId,
                    'is_host' => ($me === $hostId),
                    'is_active' => false,
                ],
                'members' => [],
                'playback' => null,
                'queue' => [],
            ]);
        }
        sendJson(['ok' => false, 'error' => 'You are not a member of this room.'], 403);
    }

    if ($currentActive === 1) {
        $touch = $conn->prepare('UPDATE room_members SET last_seen = NOW() WHERE room_id = ? AND user_id = ?');
        $touch->bind_param('ii', $roomId, $me);
        $touch->execute();
        $touch->close();
    }

    $isActive = checkAndUpdateRoomActive($conn, $roomId, $hostId, $currentActive);

    sendJson([
        'ok' => true,
        'room' => [
            'id' => $roomId,
            'code' => (string) $room['code'],
            'host_id' => $hostId,
            'is_host' => ($me === $hostId),
            'is_active' => $isActive,
        ],
        'members' => $isActive ? getRecentMembers($conn, $roomId, $hostId, $me) : [],
        'playback' => $isActive ? getPlaybackState($conn, $roomId) : null,
        'queue' => $isActive ? getRoomQueue($conn, $roomId) : [],
    ]);
}

sendJson(['ok' => false, 'error' => 'Unknown action.'], 400);
