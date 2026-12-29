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

$artist = trim((string) ($_GET['artist'] ?? ''));

if ($artist === '') {
    echo json_encode(['ok' => true, 'artist' => '', 'songs' => []]);
    exit;
}

$stmt = $conn->prepare(
    'SELECT id, title, artist, album, cover_path, audio_path, duration
     FROM songs
     WHERE artist = ?
     ORDER BY title ASC'
);
$stmt->bind_param('s', $artist);
$stmt->execute();
$result = $stmt->get_result();

$songs = [];
while ($row = $result->fetch_assoc()) {
    $songs[] = [
        'id'         => (int) $row['id'],
        'title'      => $row['title'],
        'artist'     => $row['artist'],
        'album'      => $row['album'] ?? '',
        'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl($row['cover_path']) : '',
        'audio_url'  => encodeMediaUrl($row['audio_path']),
        'duration'   => (int) $row['duration'],
        'duration_f' => formatDuration((int) $row['duration']),
    ];
}
$stmt->close();

echo json_encode(
    ['ok' => true, 'artist' => $artist, 'songs' => $songs],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
