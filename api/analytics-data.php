<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

function encodeMediaUrl(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    $encoded = array_map('rawurlencode', $parts);
    return implode('/', $encoded);
}

function formatDuration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0:00';
    }
    $mins = floor($seconds / 60);
    $secs = $seconds % 60;
    return $mins . ':' . str_pad((string) $secs, 2, '0', STR_PAD_LEFT);
}

function timeAgo(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('M j', $ts);
}

$userId = (int) $_SESSION['user_id'];
$range = strtolower(trim((string) ($_GET['range'] ?? 'monthly')));
if (!in_array($range, ['weekly', 'monthly', 'yearly'], true)) {
    $range = 'monthly';
}

// Check which optional tables/columns exist in the real database
$hasPlayHistory = ($r = $conn->query("SHOW TABLES LIKE 'play_history'")) && $r->num_rows > 0;
$hasGenreCol    = ($r = $conn->query("SHOW COLUMNS FROM songs LIKE 'genre'")) && $r->num_rows > 0;
$hasLikesTable  = false;
$likesTableName = '';
if (($r = $conn->query("SHOW TABLES LIKE 'liked_songs'")) && $r->num_rows > 0) {
    $hasLikesTable = true;
    $likesTableName = 'liked_songs';
} elseif (($r = $conn->query("SHOW TABLES LIKE 'likes'")) && $r->num_rows > 0) {
    $hasLikesTable = true;
    $likesTableName = 'likes';
}

$nowYear = (int) date('Y');
$nowMonth = (int) date('m');

// Determine date range boundaries for current period and previous period
if ($range === 'weekly') {
    $startDate = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $endDate   = date('Y-m-d 23:59:59');
    $prevStart = date('Y-m-d 00:00:00', strtotime('-13 days'));
    $prevEnd   = date('Y-m-d 23:59:59', strtotime('-7 days'));
    $periodDays = 7;
    $chartTitle = 'Weekly Listening Statistics';
    $chartSubtitle = 'Minutes listened per day (last 7 days)';
} elseif ($range === 'yearly') {
    $startDate = $nowYear . '-01-01 00:00:00';
    $endDate   = $nowYear . '-12-31 23:59:59';
    $prevStart = ($nowYear - 1) . '-01-01 00:00:00';
    $prevEnd   = ($nowYear - 1) . '-12-31 23:59:59';
    $periodDays = (int) date('z') + 1;
    $chartTitle = 'Yearly Listening Statistics';
    $chartSubtitle = 'Minutes listened per month (' . $nowYear . ')';
} else {
    $daysInMonth = (int) date('t');
    $startDate = sprintf('%04d-%02d-01 00:00:00', $nowYear, $nowMonth);
    $endDate   = sprintf('%04d-%02d-%02d 23:59:59', $nowYear, $nowMonth, $daysInMonth);
    $prevTs    = strtotime('first day of last month');
    $prevStart = date('Y-m-01 00:00:00', $prevTs);
    $prevEnd   = date('Y-m-t 23:59:59', $prevTs);
    $periodDays = max(1, (int) date('j'));
    $chartTitle = 'Monthly Listening Statistics';
    $chartSubtitle = 'Minutes listened per day (' . date('F Y') . ')';
}

$response = [
    'ok' => true,
    'range' => $range,
    'has_play_history' => $hasPlayHistory,
    'has_genre_column' => $hasGenreCol,
    'has_likes_table' => $hasLikesTable,
    'chart_title' => $chartTitle,
    'chart_subtitle' => $chartSubtitle,
    'stats' => [
        'total_minutes' => 0,
        'total_plays' => 0,
        'unique_tracks' => 0,
        'repeat_rate' => 0,
        'growth_pct' => null,
        'avg_min_per_day' => 0,
        'most_played_song' => null,
    ],
    'chart' => [
        'labels' => [],
        'values' => [],
    ],
    'genres' => [],
    'most_listened' => [],
    'most_liked' => [],
    'most_repeated' => [],
    'recently_played' => [],
    'most_listened_artists' => [],
    'previous_years_favorites' => [],
    'top_songs_of_year' => [],
    'current_year' => $nowYear,
];

if (!$hasPlayHistory) {
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// 1. Summary stats for selected period
$statStmt = $conn->prepare(
    'SELECT COUNT(ph.id) AS total_plays,
            COUNT(DISTINCT ph.song_id) AS unique_tracks,
            COALESCE(SUM(s.duration), 0) AS total_seconds
     FROM play_history ph
     INNER JOIN songs s ON s.id = ph.song_id
     WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?'
);
$statStmt->bind_param('iss', $userId, $startDate, $endDate);
$statStmt->execute();
$statRow = $statStmt->get_result()->fetch_assoc();
$statStmt->close();

$totalPlays = (int) ($statRow['total_plays'] ?? 0);
$uniqueTracks = (int) ($statRow['unique_tracks'] ?? 0);
$totalSeconds = (int) ($statRow['total_seconds'] ?? 0);
$totalMinutes = round($totalSeconds / 60, 1);
$repeatRate = $totalPlays > 0 ? (int) round((($totalPlays - $uniqueTracks) / $totalPlays) * 100) : 0;

// Previous period seconds for growth comparison
$prevStmt = $conn->prepare(
    'SELECT COALESCE(SUM(s.duration), 0) AS prev_seconds
     FROM play_history ph
     INNER JOIN songs s ON s.id = ph.song_id
     WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?'
);
$prevStmt->bind_param('iss', $userId, $prevStart, $prevEnd);
$prevStmt->execute();
$prevSeconds = (int) ($prevStmt->get_result()->fetch_assoc()['prev_seconds'] ?? 0);
$prevStmt->close();

$growthPct = null;
if ($prevSeconds > 0) {
    $growthPct = (int) round((($totalSeconds - $prevSeconds) / $prevSeconds) * 100);
}

$response['stats']['total_minutes'] = $totalMinutes;
$response['stats']['total_plays'] = $totalPlays;
$response['stats']['unique_tracks'] = $uniqueTracks;
$response['stats']['repeat_rate'] = $repeatRate;
$response['stats']['growth_pct'] = $growthPct;
$response['stats']['avg_min_per_day'] = round($totalMinutes / $periodDays, 1);

// 2. Chart data (daily for weekly/monthly, monthly for yearly)
$labels = [];
$values = [];

if ($range === 'yearly') {
    $monthBuckets = array_fill(1, 12, 0.0);
    $chartStmt = $conn->prepare(
        'SELECT MONTH(ph.played_at) AS bucket, COALESCE(SUM(s.duration), 0) AS secs
         FROM play_history ph
         INNER JOIN songs s ON s.id = ph.song_id
         WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
         GROUP BY bucket'
    );
    $chartStmt->bind_param('iss', $userId, $startDate, $endDate);
    $chartStmt->execute();
    $res = $chartStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $monthBuckets[(int) $row['bucket']] = round(((int) $row['secs']) / 60, 1);
    }
    $chartStmt->close();

    $monthNames = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    foreach ($monthBuckets as $m => $mins) {
        $labels[] = $monthNames[$m];
        $values[] = $mins;
    }
} elseif ($range === 'weekly') {
    $dayBuckets = [];
    for ($i = 6; $i >= 0; $i--) {
        $key = date('Y-m-d', strtotime("-{$i} days"));
        $dayBuckets[$key] = ['label' => date('D', strtotime($key)), 'mins' => 0.0];
    }
    $chartStmt = $conn->prepare(
        'SELECT DATE(ph.played_at) AS bucket, COALESCE(SUM(s.duration), 0) AS secs
         FROM play_history ph
         INNER JOIN songs s ON s.id = ph.song_id
         WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
         GROUP BY bucket'
    );
    $chartStmt->bind_param('iss', $userId, $startDate, $endDate);
    $chartStmt->execute();
    $res = $chartStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $k = (string) $row['bucket'];
        if (isset($dayBuckets[$k])) {
            $dayBuckets[$k]['mins'] = round(((int) $row['secs']) / 60, 1);
        }
    }
    $chartStmt->close();

    foreach ($dayBuckets as $b) {
        $labels[] = $b['label'];
        $values[] = $b['mins'];
    }
} else {
    $daysInMonth = (int) date('t');
    $dayBuckets = array_fill(1, $daysInMonth, 0.0);
    $chartStmt = $conn->prepare(
        'SELECT DAY(ph.played_at) AS bucket, COALESCE(SUM(s.duration), 0) AS secs
         FROM play_history ph
         INNER JOIN songs s ON s.id = ph.song_id
         WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
         GROUP BY bucket'
    );
    $chartStmt->bind_param('iss', $userId, $startDate, $endDate);
    $chartStmt->execute();
    $res = $chartStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $dayBuckets[(int) $row['bucket']] = round(((int) $row['secs']) / 60, 1);
    }
    $chartStmt->close();

    foreach ($dayBuckets as $d => $mins) {
        $labels[] = (string) $d;
        $values[] = $mins;
    }
}

$response['chart']['labels'] = $labels;
$response['chart']['values'] = $values;

// 3. Genres (only if genre column exists in songs table)
if ($hasGenreCol && $totalPlays > 0) {
    $gStmt = $conn->prepare(
        "SELECT COALESCE(NULLIF(TRIM(s.genre), ''), 'Unspecified') AS genre_name,
                COUNT(ph.id) AS plays
         FROM play_history ph
         INNER JOIN songs s ON s.id = ph.song_id
         WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
         GROUP BY genre_name
         ORDER BY plays DESC
         LIMIT 5"
    );
    $gStmt->bind_param('iss', $userId, $startDate, $endDate);
    $gStmt->execute();
    $gRes = $gStmt->get_result();
    while ($row = $gRes->fetch_assoc()) {
        $plays = (int) $row['plays'];
        $response['genres'][] = [
            'name' => $row['genre_name'],
            'plays' => $plays,
            'pct' => (int) round(($plays / $totalPlays) * 100),
        ];
    }
    $gStmt->close();
}

// Helper to map song row to JSON
function mapSongRow(array $row): array
{
    $dur = (int) ($row['duration'] ?? 0);
    return [
        'id' => (int) $row['id'],
        'title' => $row['title'],
        'artist' => $row['artist'],
        'album' => $row['album'] ?? '',
        'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl($row['cover_path']) : '',
        'audio_url' => !empty($row['audio_path']) ? encodeMediaUrl($row['audio_path']) : '',
        'duration' => $dur,
        'duration_f' => formatDuration($dur),
        'play_count' => isset($row['play_count']) ? (int) $row['play_count'] : 0,
        'last_played' => isset($row['last_played_at']) ? timeAgo((string) $row['last_played_at']) : '',
    ];
}

// 4. Most Listened Songs (selected period)
$mlStmt = $conn->prepare(
    'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
            COUNT(ph.id) AS play_count, MAX(ph.played_at) AS last_played_at
     FROM play_history ph
     INNER JOIN songs s ON s.id = ph.song_id
     WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
     GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
     ORDER BY play_count DESC, last_played_at DESC
     LIMIT 5'
);
$mlStmt->bind_param('iss', $userId, $startDate, $endDate);
$mlStmt->execute();
$mlRes = $mlStmt->get_result();
while ($row = $mlRes->fetch_assoc()) {
    $response['most_listened'][] = mapSongRow($row);
}
$mlStmt->close();

if (!empty($response['most_listened'])) {
    $response['stats']['most_played_song'] = $response['most_listened'][0];
}

// 5. Most Liked Songs (only if liked_songs or likes table exists)
if ($hasLikesTable) {
    $likeStmt = $conn->prepare(
        "SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
                COUNT(l.song_id) AS play_count
         FROM {$likesTableName} l
         INNER JOIN songs s ON s.id = l.song_id
         WHERE l.user_id = ?
         GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
         ORDER BY play_count DESC
         LIMIT 5"
    );
    if ($likeStmt) {
        $likeStmt->bind_param('i', $userId);
        $likeStmt->execute();
        $likeRes = $likeStmt->get_result();
        while ($row = $likeRes->fetch_assoc()) {
            $response['most_liked'][] = mapSongRow($row);
        }
        $likeStmt->close();
    }
}

// 6. Most Repeated Songs (played 2+ times in selected period)
$mrStmt = $conn->prepare(
    'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
            COUNT(ph.id) AS play_count, MAX(ph.played_at) AS last_played_at
     FROM play_history ph
     INNER JOIN songs s ON s.id = ph.song_id
     WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
     GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
     HAVING play_count >= 2
     ORDER BY play_count DESC, last_played_at DESC
     LIMIT 5'
);
$mrStmt->bind_param('iss', $userId, $startDate, $endDate);
$mrStmt->execute();
$mrRes = $mrStmt->get_result();
while ($row = $mrRes->fetch_assoc()) {
    $response['most_repeated'][] = mapSongRow($row);
}
$mrStmt->close();

// 7. Recently Played Songs (latest 5 unique tracks in selected period)
$rpStmt = $conn->prepare(
    'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
            COUNT(ph.id) AS play_count, MAX(ph.played_at) AS last_played_at
     FROM play_history ph
     INNER JOIN songs s ON s.id = ph.song_id
     WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
     GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
     ORDER BY last_played_at DESC
     LIMIT 5'
);
$rpStmt->bind_param('iss', $userId, $startDate, $endDate);
$rpStmt->execute();
$rpRes = $rpStmt->get_result();
while ($row = $rpRes->fetch_assoc()) {
    $response['recently_played'][] = mapSongRow($row);
}
$rpStmt->close();

// 8. Most Listened Artists (selected period)
$arStmt = $conn->prepare(
    'SELECT s.artist,
            COUNT(ph.id) AS play_count,
            COALESCE(SUM(s.duration), 0) AS total_seconds
     FROM play_history ph
     INNER JOIN songs s ON s.id = ph.song_id
     WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
     GROUP BY s.artist
     ORDER BY play_count DESC, total_seconds DESC
     LIMIT 5'
);
$arStmt->bind_param('iss', $userId, $startDate, $endDate);
$arStmt->execute();
$arRes = $arStmt->get_result();
while ($row = $arRes->fetch_assoc()) {
    $response['most_listened_artists'][] = [
        'artist' => $row['artist'],
        'play_count' => (int) $row['play_count'],
        'minutes' => round(((int) $row['total_seconds']) / 60, 1),
    ];
}
$arStmt->close();

// 9. Previous Years' Favourite Songs (#1 song for each year < current year)
$pyStmt = $conn->prepare(
    'SELECT YEAR(ph.played_at) AS yr, s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
            COUNT(ph.id) AS play_count
     FROM play_history ph
     INNER JOIN songs s ON s.id = ph.song_id
     WHERE ph.user_id = ? AND YEAR(ph.played_at) < ?
     GROUP BY yr, s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
     ORDER BY yr DESC, play_count DESC'
);
$pyStmt->bind_param('ii', $userId, $nowYear);
$pyStmt->execute();
$pyRes = $pyStmt->get_result();
$seenYears = [];
while ($row = $pyRes->fetch_assoc()) {
    $yr = (int) $row['yr'];
    if (isset($seenYears[$yr])) {
        continue;
    }
    $seenYears[$yr] = true;
    $mapped = mapSongRow($row);
    $mapped['year'] = $yr;
    $response['previous_years_favorites'][] = $mapped;
}
$pyStmt->close();

// 10. Most Played Songs of the Year (current year)
$yrStart = $nowYear . '-01-01 00:00:00';
$yrEnd   = $nowYear . '-12-31 23:59:59';
$tyStmt = $conn->prepare(
    'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
            COUNT(ph.id) AS play_count, MAX(ph.played_at) AS last_played_at
     FROM play_history ph
     INNER JOIN songs s ON s.id = ph.song_id
     WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
     GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
     ORDER BY play_count DESC, last_played_at DESC
     LIMIT 5'
);
$tyStmt->bind_param('iss', $userId, $yrStart, $yrEnd);
$tyStmt->execute();
$tyRes = $tyStmt->get_result();
while ($row = $tyRes->fetch_assoc()) {
    $response['top_songs_of_year'][] = mapSongRow($row);
}
$tyStmt->close();

echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
