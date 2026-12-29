<?php
session_start();

// Leave any active Group Listening room on logout
if (isset($_SESSION['user_id'])) {
    $logoutUserId = (int) $_SESSION['user_id'];
    require_once __DIR__ . '/config/db.php';

    $hasRooms = ($r = $conn->query("SHOW TABLES LIKE 'rooms'")) && $r->num_rows > 0;
    $hasMembers = ($r = $conn->query("SHOW TABLES LIKE 'room_members'")) && $r->num_rows > 0;

    if ($hasRooms && $hasMembers) {
        // Close any active room hosted by this user
        $hostStmt = $conn->prepare('SELECT id FROM rooms WHERE host_id = ? AND is_active = 1');
        $hostStmt->bind_param('i', $logoutUserId);
        $hostStmt->execute();
        $hostRes = $hostStmt->get_result();
        $hostedRoomIds = [];
        while ($row = $hostRes->fetch_assoc()) {
            $hostedRoomIds[] = (int) $row['id'];
        }
        $hostStmt->close();

        foreach ($hostedRoomIds as $rid) {
            $upd = $conn->prepare('UPDATE rooms SET is_active = 0 WHERE id = ?');
            $upd->bind_param('i', $rid);
            $upd->execute();
            $upd->close();

            $delAll = $conn->prepare('DELETE FROM room_members WHERE room_id = ?');
            $delAll->bind_param('i', $rid);
            $delAll->execute();
            $delAll->close();
        }

        // Remove this user from any other rooms they joined
        $delMe = $conn->prepare('DELETE FROM room_members WHERE user_id = ?');
        $delMe->bind_param('i', $logoutUserId);
        $delMe->execute();
        $delMe->close();
    }
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

header('Location: login.php');
exit;
