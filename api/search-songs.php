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

$query = trim((string) ($_GET['q'] ?? ''));

if ($query === '') {
    echo json_encode(['ok' => true, 'query' => '', 'songs' => []]);
    exit;
}

$like = '%' . $query . '%';
$stmt = $conn->prepare(
    'SELECT id, title, artist, album, cover_path, audio_path, duration
     FROM songs
     WHERE title LIKE ? OR artist LIKE ? OR album LIKE ?
     ORDER BY title ASC
     LIMIT 50'
);
$stmt->bind_param('sss', $like, $like, $like);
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
    ['ok' => true, 'query' => $query, 'songs' => $songs],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
