<?php
// Shared helper functions for friend note streaks and day counts.
// All date checks use MySQL dates (CURDATE and DATE(created_at)) and count deleted notes too.

// Fetch distinct days_ago values for a user's notes (up to today), ordered newest first.
function getDistinctNoteDaysAgo(mysqli $conn, int $userId): array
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

    return $days;
}

// Current daily streak: consecutive calendar days with at least one note.
// Keeps streak up to yesterday if there is no note today; otherwise 0.
function getNoteStreak(mysqli $conn, int $userId): int
{
    $days = getDistinctNoteDaysAgo($conn, $userId);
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

// Longest run of consecutive calendar days with at least one note (all time).
function getLongestNoteStreak(mysqli $conn, int $userId): int
{
    $days = getDistinctNoteDaysAgo($conn, $userId);
    if (empty($days)) {
        return 0;
    }

    $longest = 0;
    $run = 0;
    $prev = null;

    foreach ($days as $dayAgo) {
        if ($prev !== null && $dayAgo === $prev + 1) {
            $run++;
        } else {
            $run = 1;
        }
        if ($run > $longest) {
            $longest = $run;
        }
        $prev = $dayAgo;
    }

    return $longest;
}

// Distinct note days since Monday of the current week (MySQL WEEKDAY: 0 = Monday).
function getNoteDaysThisWeek(mysqli $conn, int $userId): int
{
    $stmt = $conn->prepare(
        'SELECT COUNT(DISTINCT DATE(created_at)) AS note_days
         FROM friend_notes
         WHERE user_id = ?
           AND DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)
           AND DATE(created_at) <= CURDATE()'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int) ($row['note_days'] ?? 0);
}

// Distinct note days in the current calendar month.
function getNoteDaysThisMonth(mysqli $conn, int $userId): int
{
    $stmt = $conn->prepare(
        'SELECT COUNT(DISTINCT DATE(created_at)) AS note_days
         FROM friend_notes
         WHERE user_id = ?
           AND YEAR(created_at) = YEAR(CURDATE())
           AND MONTH(created_at) = MONTH(CURDATE())
           AND DATE(created_at) <= CURDATE()'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int) ($row['note_days'] ?? 0);
}
