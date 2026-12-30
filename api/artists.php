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
require_once __DIR__ . '/../includes/artist-image.php';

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

// Build catalog of unique canonical artists by splitting songs.artist on commas (ignoring "Unknown Artist")
function buildArtistCatalog(mysqli $conn): array
{
    $res = $conn->query('SELECT artist, cover_path FROM songs ORDER BY id ASC');
    $catalog = [];
    if (!$res) {
        return $catalog;
    }

    while ($row = $res->fetch_assoc()) {
        $raw = (string) ($row['artist'] ?? '');
        $coverPath = (string) ($row['cover_path'] ?? '');
        $coverUrl = $coverPath !== '' ? encodeMediaUrl($coverPath) : '';

        $parts = explode(',', $raw);
        $seenInSong = [];
        foreach ($parts as $part) {
            $rawName = trim($part);
            if ($rawName === '' || strcasecmp($rawName, 'Unknown Artist') === 0) {
                continue;
            }
            $name = mb_substr(getCanonicalArtistName($rawName), 0, 191);
            $key = getCanonicalArtistKey($name);
            if ($key === '' || isset($seenInSong[$key])) {
                continue;
            }
            $seenInSong[$key] = true;

            if (!isset($catalog[$key])) {
                $catalog[$key] = [
                    'artist' => $name,
                    'cover_url' => '',
                    'song_count' => 0,
                    'raw_names' => [],
                ];
            }
            $catalog[$key]['song_count']++;
            $catalog[$key]['raw_names'][mb_strtolower($rawName)] = true;
            if ($catalog[$key]['cover_url'] === '' && $coverUrl !== '') {
                $catalog[$key]['cover_url'] = $coverUrl;
            }
        }
    }

    return $catalog;
}

// Load map of canonical artist key => canonical stored name followed by the logged-in user
function getUserFollowedMap(mysqli $conn, int $userId): array
{
    $stmt = $conn->prepare('SELECT artist_name FROM followed_artists WHERE user_id = ? ORDER BY created_at DESC');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();

    $map = [];
    while ($row = $res->fetch_assoc()) {
        $canonName = getCanonicalArtistName((string) $row['artist_name']);
        $key = getCanonicalArtistKey($canonName);
        if ($key !== '' && !isset($map[$key])) {
            $map[$key] = $canonName;
        }
    }
    $stmt->close();
    return $map;
}

$me = (int) $_SESSION['user_id'];
$action = strtolower(trim((string) ($_REQUEST['action'] ?? 'list')));

$hasTable = ($r = $conn->query("SHOW TABLES LIKE 'followed_artists'")) && $r->num_rows > 0;
if (!$hasTable) {
    sendJson([
        'ok' => false,
        'missing_table' => true,
        'error' => 'The followed_artists table is missing. Import database/followed_artists.sql in phpMyAdmin.',
        'artists' => [],
    ], $action === 'list' || $action === 'search' ? 200 : 500);
}

// ------------------------------------------------------------------
// LIST: all artists currently followed by the logged-in user
// ------------------------------------------------------------------
if ($action === 'list') {
    $catalog = buildArtistCatalog($conn);
    $followedMap = getUserFollowedMap($conn, $me);

    $artists = [];
    foreach ($followedMap as $key => $storedName) {
        $info = $catalog[$key] ?? [
            'artist' => $storedName,
            'cover_url' => '',
            'song_count' => 0,
        ];
        $imageUrl = getArtistImage($storedName, $info['cover_url']);
        $artists[] = [
            'artist' => $storedName,
            'image_url' => $imageUrl,
            'cover_url' => $imageUrl,
            'song_count' => (int) $info['song_count'],
            'is_followed' => true,
        ];
    }

    sendJson([
        'ok' => true,
        'artists' => $artists,
    ]);
}

// ------------------------------------------------------------------
// SEARCH: search artists from songs.artist (comma-split, no Unknown Artist)
// ------------------------------------------------------------------
if ($action === 'search') {
    $q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
    $qNorm = normalizeArtistKey($q);
    $catalog = buildArtistCatalog($conn);
    $followedMap = getUserFollowedMap($conn, $me);

    $results = [];
    foreach ($catalog as $key => $info) {
        if ($q !== '') {
            $matched = (mb_strpos(mb_strtolower($info['artist']), $q) !== false) ||
                       ($qNorm !== '' && mb_strpos($key, $qNorm) !== false);
            if (!$matched && !empty($info['raw_names'])) {
                foreach (array_keys($info['raw_names']) as $rawLower) {
                    if (mb_strpos($rawLower, $q) !== false) {
                        $matched = true;
                        break;
                    }
                }
            }
            if (!$matched) {
                continue;
            }
        }
        $imageUrl = getArtistImage($info['artist'], $info['cover_url']);
        $results[] = [
            'artist' => $info['artist'],
            'image_url' => $imageUrl,
            'cover_url' => $imageUrl,
            'song_count' => (int) $info['song_count'],
            'is_followed' => isset($followedMap[$key]),
        ];
    }

    usort($results, static function (array $a, array $b): int {
        if ($b['song_count'] !== $a['song_count']) {
            return $b['song_count'] <=> $a['song_count'];
        }
        return strcasecmp($a['artist'], $b['artist']);
    });

    sendJson([
        'ok' => true,
        'artists' => array_slice($results, 0, 50),
    ]);
}

// ------------------------------------------------------------------
// SONGS: fetch all songs matching one artist (including all alias spellings)
// ------------------------------------------------------------------
if ($action === 'songs') {
    $rawArtist = trim((string) ($_GET['artist'] ?? ''));
    if ($rawArtist === '') {
        sendJson(['ok' => false, 'error' => 'Artist name is required.'], 400);
    }

    $canonName = getCanonicalArtistName($rawArtist);
    $targetKey = getCanonicalArtistKey($canonName);

    $res = $conn->query(
        'SELECT id, title, artist, album, cover_path, audio_path, duration
         FROM songs
         ORDER BY title ASC'
    );

    $songs = [];
    $coverUrl = '';

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $parts = explode(',', (string) ($row['artist'] ?? ''));
            $matched = false;
            foreach ($parts as $p) {
                $trimmed = trim($p);
                if ($trimmed === '' || strcasecmp($trimmed, 'Unknown Artist') === 0) {
                    continue;
                }
                if (getCanonicalArtistKey($trimmed) === $targetKey) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                continue;
            }

            $cUrl = !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '';
            if ($coverUrl === '' && $cUrl !== '') {
                $coverUrl = $cUrl;
            }
            $dur = (int) ($row['duration'] ?? 0);
            $songs[] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'artist' => (string) $row['artist'],
                'album' => (string) ($row['album'] ?? ''),
                'cover_url' => $cUrl,
                'audio_url' => encodeMediaUrl((string) $row['audio_path']),
                'duration' => $dur,
                'duration_f' => formatDuration($dur),
            ];
        }
    }

    $imageUrl = getArtistImage($canonName, $coverUrl);

    sendJson([
        'ok' => true,
        'artist' => $canonName,
        'image_url' => $imageUrl,
        'cover_url' => $imageUrl,
        'songs' => $songs,
    ]);
}

// ------------------------------------------------------------------
// FOLLOW: follow an artist under its canonical name (POST only)
// ------------------------------------------------------------------
if ($action === 'follow') {
    requirePost();
    $rawName = trim((string) ($_POST['artist'] ?? ''));
    if ($rawName === '' || strcasecmp($rawName, 'Unknown Artist') === 0) {
        sendJson(['ok' => false, 'error' => 'Invalid artist name.'], 400);
    }

    $name = mb_substr(getCanonicalArtistName($rawName), 0, 191);
    $ins = $conn->prepare('INSERT IGNORE INTO followed_artists (user_id, artist_name) VALUES (?, ?)');
    $ins->bind_param('is', $me, $name);
    $ins->execute();
    $ins->close();

    sendJson([
        'ok' => true,
        'artist' => $name,
        'is_followed' => true,
        'message' => 'Followed ' . $name,
    ]);
}

// ------------------------------------------------------------------
// UNFOLLOW: remove canonical name or any matching alias spelling (POST only)
// ------------------------------------------------------------------
if ($action === 'unfollow') {
    requirePost();
    $rawName = trim((string) ($_POST['artist'] ?? ''));
    if ($rawName === '') {
        sendJson(['ok' => false, 'error' => 'Invalid artist name.'], 400);
    }

    $canonName = getCanonicalArtistName($rawName);
    $targetKey = getCanonicalArtistKey($canonName);

    $sel = $conn->prepare('SELECT artist_name FROM followed_artists WHERE user_id = ?');
    $sel->bind_param('i', $me);
    $sel->execute();
    $res = $sel->get_result();
    $toDelete = [];
    while ($row = $res->fetch_assoc()) {
        $stored = (string) $row['artist_name'];
        if (getCanonicalArtistKey($stored) === $targetKey) {
            $toDelete[] = $stored;
        }
    }
    $sel->close();

    if (!empty($toDelete)) {
        $del = $conn->prepare('DELETE FROM followed_artists WHERE user_id = ? AND artist_name = ?');
        foreach ($toDelete as $delName) {
            $del->bind_param('is', $me, $delName);
            $del->execute();
        }
        $del->close();
    }

    sendJson([
        'ok' => true,
        'artist' => $canonName,
        'is_followed' => false,
        'message' => 'Unfollowed ' . $canonName,
    ]);
}

sendJson(['ok' => false, 'error' => 'Unknown action.'], 400);
