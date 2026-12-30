<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

// Require login; all analytics data belongs to the logged-in user only
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please log in first.']);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/artist-image.php';

function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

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

function formatListeningTime(int $seconds): string
{
    if ($seconds <= 0) {
        return '0 min';
    }
    $totalMins = (int) round($seconds / 60);
    if ($totalMins < 60) {
        return $totalMins . ' min';
    }
    $hours = intdiv($totalMins, 60);
    $mins = $totalMins % 60;
    return $mins > 0 ? ($hours . 'h ' . $mins . 'm') : ($hours . 'h');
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

function mapSongRow(array $row): array
{
    $dur = (int) ($row['duration'] ?? 0);
    return [
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'artist' => (string) $row['artist'],
        'album' => (string) ($row['album'] ?? ''),
        'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
        'audio_url' => !empty($row['audio_path']) ? encodeMediaUrl((string) $row['audio_path']) : '',
        'duration' => $dur,
        'duration_f' => formatDuration($dur),
        'play_count' => isset($row['play_count']) ? (int) $row['play_count'] : 0,
        'day_peak' => isset($row['day_peak']) ? (int) $row['day_peak'] : 0,
        'last_played' => isset($row['last_played_at']) ? timeAgo((string) $row['last_played_at']) : '',
    ];
}

// Fetch top 5 songs played by the user in a given calendar year
function getYearTopSongs(mysqli $conn, int $userId, int $year): array
{
    $start = sprintf('%04d-01-01 00:00:00', $year);
    $end = sprintf('%04d-12-31 23:59:59', $year);
    $stmt = $conn->prepare(
        'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
                COUNT(ph.id) AS play_count, MAX(ph.played_at) AS last_played_at
         FROM play_history ph
         INNER JOIN songs s ON s.id = ph.song_id
         WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
         GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
         ORDER BY play_count DESC, last_played_at DESC
         LIMIT 5'
    );
    $stmt->bind_param('iss', $userId, $start, $end);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) {
        $list[] = mapSongRow($row);
    }
    $stmt->close();
    return $list;
}

// Split artists by comma, ignore "Unknown Artist", tally plays and keep a song cover URL
function getTopArtists(mysqli $conn, int $userId, string $startDate, string $endDate, int $limit = 5): array
{
    $stmt = $conn->prepare(
        'SELECT s.artist, s.cover_path, COUNT(ph.id) AS play_count
         FROM play_history ph
         INNER JOIN songs s ON s.id = ph.song_id
         WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?
         GROUP BY s.id, s.artist, s.cover_path
         ORDER BY play_count DESC'
    );
    $stmt->bind_param('iss', $userId, $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();

    $buckets = [];
    while ($row = $res->fetch_assoc()) {
        $rawArtist = (string) ($row['artist'] ?? '');
        $plays = (int) ($row['play_count'] ?? 0);
        $coverPath = (string) ($row['cover_path'] ?? '');
        $coverUrl = $coverPath !== '' ? encodeMediaUrl($coverPath) : '';

        $parts = explode(',', $rawArtist);
        $seenInSong = [];
        foreach ($parts as $part) {
            $rawName = trim($part);
            if ($rawName === '' || strcasecmp($rawName, 'Unknown Artist') === 0) {
                continue;
            }
            $name = getCanonicalArtistName($rawName);
            $key = getCanonicalArtistKey($name);
            if ($key === '' || isset($seenInSong[$key])) {
                continue;
            }
            $seenInSong[$key] = true;

            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'artist' => $name,
                    'play_count' => 0,
                    'cover_url' => '',
                ];
            }
            $buckets[$key]['play_count'] += $plays;
            if ($buckets[$key]['cover_url'] === '' && $coverUrl !== '') {
                $buckets[$key]['cover_url'] = $coverUrl;
            }
        }
    }
    $stmt->close();

    usort($buckets, static function (array $a, array $b): int {
        if ($b['play_count'] !== $a['play_count']) {
            return $b['play_count'] <=> $a['play_count'];
        }
        return strcasecmp($a['artist'], $b['artist']);
    });

    $top = array_slice(array_values($buckets), 0, $limit);
    foreach ($top as &$item) {
        $img = getArtistImage($item['artist'], $item['cover_url']);
        $item['image_url'] = $img;
        $item['cover_url'] = $img;
    }
    unset($item);

    return $top;
}

$userId = (int) $_SESSION['user_id'];
$action = strtolower(trim((string) ($_GET['action'] ?? '')));
$hasPlayHistory = ($r = $conn->query("SHOW TABLES LIKE 'play_history'")) && $r->num_rows > 0;
$nowYear = (int) date('Y');

// Single-year endpoint for the year dropdowns
if ($action === 'year') {
    $year = (int) ($_GET['year'] ?? $nowYear);
    if ($year < 2000 || $year > $nowYear + 1) {
        sendJson(['ok' => false, 'error' => 'Invalid year.'], 400);
    }
    $songs = $hasPlayHistory ? getYearTopSongs($conn, $userId, $year) : [];
    sendJson([
        'ok' => true,
        'year' => $year,
        'songs' => $songs,
    ]);
}

// Normalize filter range (accepts week/month/year and legacy weekly/monthly/yearly)
$rawRange = strtolower(trim((string) ($_GET['range'] ?? 'month')));
$rangeMap = [
    'week' => 'week',
    'weekly' => 'week',
    'month' => 'month',
    'monthly' => 'month',
    'year' => 'year',
    'yearly' => 'year',
];
$range = $rangeMap[$rawRange] ?? 'month';

if ($range === 'week') {
    $startDate = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $endDate = date('Y-m-d 23:59:59');
} elseif ($range === 'year') {
    $startDate = $nowYear . '-01-01 00:00:00';
    $endDate = $nowYear . '-12-31 23:59:59';
} else {
    $daysInMonth = (int) date('t');
    $nowMonth = (int) date('m');
    $startDate = sprintf('%04d-%02d-01 00:00:00', $nowYear, $nowMonth);
    $endDate = sprintf('%04d-%02d-%02d 23:59:59', $nowYear, $nowMonth, $daysInMonth);
}

$includeStatic = !isset($_GET['filter_only']) || $_GET['filter_only'] !== '1';

$response = [
    'ok' => true,
    'range' => $range,
    'has_play_history' => $hasPlayHistory,
    'stats' => [
        'total_plays' => 0,
        'listening_time_f' => '0 min',
        'unique_songs' => 0,
        'top_artist' => null,
    ],
    'most_listened' => [],
    'recently_played' => [],
    'most_repeated' => [],
    'most_listened_artists' => [],
];

if ($includeStatic) {
    $response['chart'] = ['labels' => [], 'values' => []];
    $response['years'] = [$nowYear, $nowYear - 1];
    $response['current_year'] = $nowYear;
    $response['previous_year'] = $nowYear - 1;
    $response['year_current'] = [];
    $response['year_previous'] = [];
}

if (!$hasPlayHistory) {
    sendJson($response);
}

// 1. Stats for selected range (Total Plays, approx. Listening Time, Unique Songs)
$statStmt = $conn->prepare(
    'SELECT COUNT(ph.id) AS total_plays,
            COUNT(DISTINCT ph.song_id) AS unique_songs,
            COALESCE(SUM(s.duration), 0) AS total_seconds
     FROM play_history ph
     INNER JOIN songs s ON s.id = ph.song_id
     WHERE ph.user_id = ? AND ph.played_at BETWEEN ? AND ?'
);
$statStmt->bind_param('iss', $userId, $startDate, $endDate);
$statStmt->execute();
$statRow = $statStmt->get_result()->fetch_assoc();
$statStmt->close();

$response['stats']['total_plays'] = (int) ($statRow['total_plays'] ?? 0);
$response['stats']['unique_songs'] = (int) ($statRow['unique_songs'] ?? 0);
$response['stats']['listening_time_f'] = formatListeningTime((int) ($statRow['total_seconds'] ?? 0));

// 2. Most Listened Artists (top 5, split by comma, ignore "Unknown Artist")
$topArtists = getTopArtists($conn, $userId, $startDate, $endDate, 5);
$response['most_listened_artists'] = $topArtists;
if (!empty($topArtists)) {
    $response['stats']['top_artist'] = $topArtists[0];
}

// 3. Most Listened Songs (top 5 by total plays in selected range)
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

// 4. Recently Played (top 5 unique songs in selected range)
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

// 5. Most Repeated (top 5 songs with highest plays in a single day inside selected range)
$mrStmt = $conn->prepare(
    'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
            MAX(d.day_plays) AS day_peak,
            MAX(d.last_played_at) AS last_played_at
     FROM (
       SELECT song_id, DATE(played_at) AS play_day, COUNT(id) AS day_plays, MAX(played_at) AS last_played_at
       FROM play_history
       WHERE user_id = ? AND played_at BETWEEN ? AND ?
       GROUP BY song_id, DATE(played_at)
     ) d
     INNER JOIN songs s ON s.id = d.song_id
     GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
     ORDER BY day_peak DESC, last_played_at DESC
     LIMIT 5'
);
$mrStmt->bind_param('iss', $userId, $startDate, $endDate);
$mrStmt->execute();
$mrRes = $mrStmt->get_result();
while ($row = $mrRes->fetch_assoc()) {
    $response['most_repeated'][] = mapSongRow($row);
}
$mrStmt->close();

// Static sections (NOT affected by Week/Month/Year filter)
if ($includeStatic) {
    // 6. Monthly Listening Statistics: plays per month for the last 12 months (0 for empty months)
    $monthBuckets = [];
    for ($i = 11; $i >= 0; $i--) {
        $ts = strtotime("first day of -{$i} months");
        $key = date('Y-m', $ts);
        $monthBuckets[$key] = [
            'label' => date('M Y', $ts),
            'plays' => 0,
        ];
    }
    $firstKey = array_key_first($monthBuckets);
    $chartStart = $firstKey . '-01 00:00:00';
    $chartEnd = date('Y-m-t 23:59:59');

    $cStmt = $conn->prepare(
        "SELECT DATE_FORMAT(played_at, '%Y-%m') AS ym, COUNT(id) AS plays
         FROM play_history
         WHERE user_id = ? AND played_at BETWEEN ? AND ?
         GROUP BY ym"
    );
    $cStmt->bind_param('iss', $userId, $chartStart, $chartEnd);
    $cStmt->execute();
    $cRes = $cStmt->get_result();
    while ($row = $cRes->fetch_assoc()) {
        $ym = (string) $row['ym'];
        if (isset($monthBuckets[$ym])) {
            $monthBuckets[$ym]['plays'] = (int) $row['plays'];
        }
    }
    $cStmt->close();

    $labels = [];
    $values = [];
    foreach ($monthBuckets as $b) {
        $labels[] = $b['label'];
        $values[] = $b['plays'];
    }
    $response['chart'] = ['labels' => $labels, 'values' => $values];

    // 7. Available years for dropdowns + default this year & last year lists
    $years = [$nowYear => $nowYear, ($nowYear - 1) => ($nowYear - 1)];
    $yrStmt = $conn->prepare('SELECT DISTINCT YEAR(played_at) AS yr FROM play_history WHERE user_id = ? ORDER BY yr DESC');
    $yrStmt->bind_param('i', $userId);
    $yrStmt->execute();
    $yrRes = $yrStmt->get_result();
    while ($row = $yrRes->fetch_assoc()) {
        $yr = (int) $row['yr'];
        if ($yr >= 2000 && $yr <= $nowYear + 1) {
            $years[$yr] = $yr;
        }
    }
    $yrStmt->close();
    krsort($years);

    $response['years'] = array_values($years);
    $response['year_current'] = getYearTopSongs($conn, $userId, $nowYear);
    $response['year_previous'] = getYearTopSongs($conn, $userId, $nowYear - 1);
}

sendJson($response);
