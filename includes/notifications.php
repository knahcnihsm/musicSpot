<?php
// Shared helper to check if the notifications table exists once per request
function hasNotificationsTable(mysqli $conn): bool
{
    static $exists = null;
    if ($exists === null) {
        $res = $conn->query("SHOW TABLES LIKE 'notifications'");
        $exists = ($res && $res->num_rows > 0);
    }
    return $exists;
}
