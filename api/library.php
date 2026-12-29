<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

// Require login
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

// Encode each folder/file name safely for spaces, Tamil text, and special characters
function encodeMediaUrl(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    return implode('/', array_map('rawurlencode', $parts));
}

// Format seconds as m:ss (example: 222 -> 3:42)
function formatDuration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0:00';
    }
    return floor($seconds / 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
}

// Fetch all songs ordered by title using the same fields player.js already uses
$songs = [];
$stmt = $conn->prepare(
    'SELECT id, title, artist, album, cover_path, audio_path, duration
     FROM songs
     ORDER BY title ASC, id ASC'
);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $dur = (int) ($row['duration'] ?? 0);
    $songs[] = [
        'id'         => (int) $row['id'],
        'title'      => (string) $row['title'],
        'artist'     => (string) $row['artist'],
        'album'      => (string) ($row['album'] ?? ''),
        'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
        'audio_url'  => encodeMediaUrl((string) $row['audio_path']),
        'duration'   => $dur,
        'duration_f' => formatDuration($dur),
    ];
}
$stmt->close();

echo json_encode(
    ['ok' => true, 'songs' => $songs],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
