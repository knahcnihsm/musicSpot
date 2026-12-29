<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

// Require login and read the user ID only from the session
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
$avatarSelect = hasAvatarColumn($conn) ? ', u.avatar_path' : '';

// Make sure the friendships table exists before running queries
$tableCheck = $conn->query("SHOW TABLES LIKE 'friendships'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'The friendships table is missing. Import database/friendships.sql in phpMyAdmin.',
    ]);
    exit;
}

// Helper to send a JSON response and stop
function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Helper to enforce POST for state-changing actions
function requirePost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJson(['ok' => false, 'error' => 'This action requires a POST request.'], 405);
    }
}

// ------------------------------------------------------------------
// LIST: friends, received pending requests, sent pending requests
// ------------------------------------------------------------------
if ($action === 'list') {
    // Check if per-friend privacy table exists
    $hasLhf = ($r = $conn->query("SHOW TABLES LIKE 'liked_hidden_friends'")) && $r->num_rows > 0;
    $hiddenFriendIds = [];
    if ($hasLhf) {
        $hfStmt = $conn->prepare('SELECT friend_id FROM liked_hidden_friends WHERE user_id = ?');
        $hfStmt->bind_param('i', $me);
        $hfStmt->execute();
        $hfRes = $hfStmt->get_result();
        while ($hfRow = $hfRes->fetch_assoc()) {
            $hiddenFriendIds[(int) $hfRow['friend_id']] = true;
        }
        $hfStmt->close();
    }

    // Accepted friends (user can be either sender or receiver)
    $friends = [];
    $stmt = $conn->prepare(
        "SELECT f.id AS friendship_id, u.id AS user_id, u.full_name, u.username{$avatarSelect}
         FROM friendships f
         INNER JOIN users u ON u.id = IF(f.sender_id = ?, f.receiver_id, f.sender_id)
         WHERE f.status = 'accepted' AND (f.sender_id = ? OR f.receiver_id = ?)
         ORDER BY u.full_name ASC, u.username ASC"
    );
    $stmt->bind_param('iii', $me, $me, $me);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $fid = (int) $row['user_id'];
        $friends[] = [
            'friendship_id' => (int) $row['friendship_id'],
            'user_id' => $fid,
            'full_name' => $row['full_name'],
            'username' => $row['username'],
            'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
            'show_liked_songs' => !isset($hiddenFriendIds[$fid]),
        ];
    }
    $stmt->close();

    // Pending requests I received
    $received = [];
    $stmt = $conn->prepare(
        "SELECT f.id AS friendship_id, u.id AS user_id, u.full_name, u.username{$avatarSelect}
         FROM friendships f
         INNER JOIN users u ON u.id = f.sender_id
         WHERE f.status = 'pending' AND f.receiver_id = ?
         ORDER BY f.created_at DESC, f.id DESC"
    );
    $stmt->bind_param('i', $me);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $received[] = [
            'friendship_id' => (int) $row['friendship_id'],
            'user_id' => (int) $row['user_id'],
            'full_name' => $row['full_name'],
            'username' => $row['username'],
            'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
        ];
    }
    $stmt->close();

    // Pending requests I sent
    $sent = [];
    $stmt = $conn->prepare(
        "SELECT f.id AS friendship_id, u.id AS user_id, u.full_name, u.username{$avatarSelect}
         FROM friendships f
         INNER JOIN users u ON u.id = f.receiver_id
         WHERE f.status = 'pending' AND f.sender_id = ?
         ORDER BY f.created_at DESC, f.id DESC"
    );
    $stmt->bind_param('i', $me);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $sent[] = [
            'friendship_id' => (int) $row['friendship_id'],
            'user_id' => (int) $row['user_id'],
            'full_name' => $row['full_name'],
            'username' => $row['username'],
            'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
        ];
    }
    $stmt->close();

    sendJson([
        'ok' => true,
        'friends' => $friends,
        'received' => $received,
        'sent' => $sent,
    ]);
}

// ------------------------------------------------------------------
// SEARCH: find users by username or full_name (max 20, no email/password)
// ------------------------------------------------------------------
if ($action === 'search') {
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q === '') {
        sendJson(['ok' => true, 'users' => []]);
    }

    $like = '%' . $q . '%';
    $stmt = $conn->prepare(
        "SELECT u.id AS user_id, u.full_name, u.username{$avatarSelect},
                f.id AS friendship_id, f.sender_id, f.receiver_id, f.status
         FROM users u
         LEFT JOIN friendships f
           ON (f.sender_id = ? AND f.receiver_id = u.id)
           OR (f.sender_id = u.id AND f.receiver_id = ?)
         WHERE u.id <> ?
           AND (u.username LIKE ? OR u.full_name LIKE ?)
         ORDER BY u.full_name ASC, u.username ASC
         LIMIT 20"
    );
    $stmt->bind_param('iiiss', $me, $me, $me, $like, $like);
    $stmt->execute();
    $res = $stmt->get_result();

    $users = [];
    while ($row = $res->fetch_assoc()) {
        $rel = 'none';
        if ($row['friendship_id'] !== null) {
            if ($row['status'] === 'accepted') {
                $rel = 'friends';
            } elseif ((int) $row['sender_id'] === $me) {
                $rel = 'request sent';
            } else {
                $rel = 'request received';
            }
        }

        $users[] = [
            'user_id' => (int) $row['user_id'],
            'full_name' => $row['full_name'],
            'username' => $row['username'],
            'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
            'friendship_id' => $row['friendship_id'] !== null ? (int) $row['friendship_id'] : null,
            'status' => $rel,
        ];
    }
    $stmt->close();

    sendJson(['ok' => true, 'users' => $users]);
}

// ------------------------------------------------------------------
// SEND: create a pending friend request (POST only)
// ------------------------------------------------------------------
if ($action === 'send') {
    requirePost();
    $targetId = (int) ($_POST['user_id'] ?? 0);

    if ($targetId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid user.'], 400);
    }
    if ($targetId === $me) {
        sendJson(['ok' => false, 'error' => 'You cannot send a friend request to yourself.'], 400);
    }

    // Make sure the target user exists
    $userCheck = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
    $userCheck->bind_param('i', $targetId);
    $userCheck->execute();
    $userCheck->store_result();
    if ($userCheck->num_rows === 0) {
        $userCheck->close();
        sendJson(['ok' => false, 'error' => 'User not found.'], 404);
    }
    $userCheck->close();

    // Check BOTH directions so there is never a duplicate row
    $dupCheck = $conn->prepare(
        'SELECT id, sender_id, status FROM friendships
         WHERE (sender_id = ? AND receiver_id = ?)
            OR (sender_id = ? AND receiver_id = ?)
         LIMIT 1'
    );
    $dupCheck->bind_param('iiii', $me, $targetId, $targetId, $me);
    $dupCheck->execute();
    $existing = $dupCheck->get_result()->fetch_assoc();
    $dupCheck->close();

    if ($existing) {
        if ($existing['status'] === 'accepted') {
            sendJson(['ok' => false, 'error' => 'You are already friends.'], 409);
        }
        if ((int) $existing['sender_id'] === $me) {
            sendJson(['ok' => false, 'error' => 'Friend request already sent.'], 409);
        }
        sendJson(['ok' => false, 'error' => 'This user already sent you a request. Check Requests tab.'], 409);
    }

    $ins = $conn->prepare("INSERT INTO friendships (sender_id, receiver_id, status) VALUES (?, ?, 'pending')");
    $ins->bind_param('ii', $me, $targetId);
    $ok = $ins->execute();
    $newId = (int) $ins->insert_id;
    $ins->close();

    if (!$ok) {
        sendJson(['ok' => false, 'error' => 'Could not send friend request.'], 500);
    }

    // Create friend_request notification for the receiver
    if (hasNotificationsTable($conn)) {
        $nIns = $conn->prepare("INSERT INTO notifications (user_id, from_user_id, type) VALUES (?, ?, 'friend_request')");
        $nIns->bind_param('ii', $targetId, $me);
        $nIns->execute();
        $nIns->close();
    }

    sendJson([
        'ok' => true,
        'friendship_id' => $newId,
        'message' => 'Friend request sent.',
    ]);
}

// ------------------------------------------------------------------
// ACCEPT: only the receiver of a pending request (POST only)
// ------------------------------------------------------------------
if ($action === 'accept') {
    requirePost();
    $friendshipId = (int) ($_POST['friendship_id'] ?? 0);
    if ($friendshipId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid request.'], 400);
    }

    // Look up the sender so we can update notifications after accepting
    $find = $conn->prepare(
        "SELECT sender_id FROM friendships WHERE id = ? AND receiver_id = ? AND status = 'pending' LIMIT 1"
    );
    $find->bind_param('ii', $friendshipId, $me);
    $find->execute();
    $fRow = $find->get_result()->fetch_assoc();
    $find->close();

    if (!$fRow) {
        sendJson(['ok' => false, 'error' => 'Pending request not found or not allowed.'], 404);
    }
    $senderId = (int) $fRow['sender_id'];

    $stmt = $conn->prepare(
        "UPDATE friendships
         SET status = 'accepted'
         WHERE id = ? AND receiver_id = ? AND status = 'pending'"
    );
    $stmt->bind_param('ii', $friendshipId, $me);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 0) {
        sendJson(['ok' => false, 'error' => 'Pending request not found or not allowed.'], 404);
    }

    if (hasNotificationsTable($conn)) {
        // Remove the friend_request notification
        $nDel = $conn->prepare("DELETE FROM notifications WHERE user_id = ? AND from_user_id = ? AND type = 'friend_request'");
        $nDel->bind_param('ii', $me, $senderId);
        $nDel->execute();
        $nDel->close();

        // Notify the sender that their request was accepted
        $nIns = $conn->prepare("INSERT INTO notifications (user_id, from_user_id, type) VALUES (?, ?, 'friend_accept')");
        $nIns->bind_param('ii', $senderId, $me);
        $nIns->execute();
        $nIns->close();
    }

    sendJson(['ok' => true, 'message' => 'Friend request accepted.']);
}

// ------------------------------------------------------------------
// REJECT: only the receiver of a pending request; deletes row (POST only)
// ------------------------------------------------------------------
if ($action === 'reject') {
    requirePost();
    $friendshipId = (int) ($_POST['friendship_id'] ?? 0);
    if ($friendshipId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid request.'], 400);
    }

    // Find sender before deleting so we can remove the notification
    $find = $conn->prepare(
        "SELECT sender_id FROM friendships WHERE id = ? AND receiver_id = ? AND status = 'pending' LIMIT 1"
    );
    $find->bind_param('ii', $friendshipId, $me);
    $find->execute();
    $fRow = $find->get_result()->fetch_assoc();
    $find->close();

    $stmt = $conn->prepare(
        "DELETE FROM friendships
         WHERE id = ? AND receiver_id = ? AND status = 'pending'"
    );
    $stmt->bind_param('ii', $friendshipId, $me);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 0) {
        sendJson(['ok' => false, 'error' => 'Pending request not found or not allowed.'], 404);
    }

    if ($fRow && hasNotificationsTable($conn)) {
        $senderId = (int) $fRow['sender_id'];
        $nDel = $conn->prepare("DELETE FROM notifications WHERE user_id = ? AND from_user_id = ? AND type = 'friend_request'");
        $nDel->bind_param('ii', $me, $senderId);
        $nDel->execute();
        $nDel->close();
    }

    sendJson(['ok' => true, 'message' => 'Friend request rejected.']);
}

// ------------------------------------------------------------------
// CANCEL: only the sender of a pending request; deletes row (POST only)
// ------------------------------------------------------------------
if ($action === 'cancel') {
    requirePost();
    $friendshipId = (int) ($_POST['friendship_id'] ?? 0);
    if ($friendshipId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid request.'], 400);
    }

    // Find receiver before deleting so we can remove the notification
    $find = $conn->prepare(
        "SELECT receiver_id FROM friendships WHERE id = ? AND sender_id = ? AND status = 'pending' LIMIT 1"
    );
    $find->bind_param('ii', $friendshipId, $me);
    $find->execute();
    $fRow = $find->get_result()->fetch_assoc();
    $find->close();

    $stmt = $conn->prepare(
        "DELETE FROM friendships
         WHERE id = ? AND sender_id = ? AND status = 'pending'"
    );
    $stmt->bind_param('ii', $friendshipId, $me);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 0) {
        sendJson(['ok' => false, 'error' => 'Pending request not found or not allowed.'], 404);
    }

    if ($fRow && hasNotificationsTable($conn)) {
        $receiverId = (int) $fRow['receiver_id'];
        $nDel = $conn->prepare("DELETE FROM notifications WHERE user_id = ? AND from_user_id = ? AND type = 'friend_request'");
        $nDel->bind_param('ii', $receiverId, $me);
        $nDel->execute();
        $nDel->close();
    }

    sendJson(['ok' => true, 'message' => 'Friend request cancelled.']);
}

// ------------------------------------------------------------------
// UNFRIEND: either of the two accepted friends; deletes row (POST only)
// ------------------------------------------------------------------
if ($action === 'unfriend') {
    requirePost();
    $friendshipId = (int) ($_POST['friendship_id'] ?? 0);
    if ($friendshipId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid friendship.'], 400);
    }

    $stmt = $conn->prepare(
        "DELETE FROM friendships
         WHERE id = ? AND status = 'accepted' AND (sender_id = ? OR receiver_id = ?)"
    );
    $stmt->bind_param('iii', $friendshipId, $me, $me);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 0) {
        sendJson(['ok' => false, 'error' => 'Friendship not found or not allowed.'], 404);
    }

    sendJson(['ok' => true, 'message' => 'Removed from friends.']);
}

sendJson(['ok' => false, 'error' => 'Unknown action.'], 400);
