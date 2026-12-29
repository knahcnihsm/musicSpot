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

function formatTotalDuration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0 min';
    }
    $hours = floor($seconds / 3600);
    $mins = floor(($seconds % 3600) / 60);
    if ($hours > 0) {
        return $hours . 'h ' . $mins . 'm';
    }
    return max(1, $mins) . ' min';
}

function mapSong(array $row): array
{
    $dur = (int) ($row['duration'] ?? 0);
    return [
        'id'         => (int) $row['id'],
        'title'      => $row['title'],
        'artist'     => $row['artist'],
        'album'      => $row['album'] ?? '',
        'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl($row['cover_path']) : '',
        'audio_url'  => encodeMediaUrl($row['audio_path']),
        'duration'   => $dur,
        'duration_f' => formatDuration($dur),
    ];
}

$userId = (int) $_SESSION['user_id'];

// Check that playlist tables exist
$hasPlaylists = ($r = $conn->query("SHOW TABLES LIKE 'playlists'")) && $r->num_rows > 0;
$hasPlaylistSongs = ($r = $conn->query("SHOW TABLES LIKE 'playlist_songs'")) && $r->num_rows > 0;
if (!$hasPlaylists || !$hasPlaylistSongs) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Playlist tables are missing. Please import database/playlists.sql in phpMyAdmin.',
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Suggested songs: ALL available songs in random order
    if (isset($_GET['suggested'])) {
        $songs = [];
        $res = $conn->query(
            'SELECT id, title, artist, album, cover_path, audio_path, duration
             FROM songs
             ORDER BY RAND()'
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $songs[] = mapSong($row);
            }
        }
        echo json_encode(['ok' => true, 'songs' => $songs], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Single playlist detail view
    if (isset($_GET['id'])) {
        $playlistId = (int) $_GET['id'];
        if ($playlistId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid playlist ID']);
            exit;
        }

        $pStmt = $conn->prepare(
            'SELECT id, user_id, name, visibility, created_at
             FROM playlists
             WHERE id = ? AND (user_id = ? OR visibility = "public")
             LIMIT 1'
        );
        $pStmt->bind_param('ii', $playlistId, $userId);
        $pStmt->execute();
        $playlist = $pStmt->get_result()->fetch_assoc();
        $pStmt->close();

        if (!$playlist) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Playlist not found']);
            exit;
        }

        $sStmt = $conn->prepare(
            'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
             FROM playlist_songs ps
             INNER JOIN songs s ON s.id = ps.song_id
             WHERE ps.playlist_id = ?
             ORDER BY ps.added_at ASC, ps.id ASC'
        );
        $sStmt->bind_param('i', $playlistId);
        $sStmt->execute();
        $sRes = $sStmt->get_result();

        $songs = [];
        $totalSeconds = 0;
        $covers = [];
        while ($row = $sRes->fetch_assoc()) {
            $mapped = mapSong($row);
            $songs[] = $mapped;
            $totalSeconds += $mapped['duration'];
            if ($mapped['cover_url'] !== '' && count($covers) < 4) {
                $covers[] = $mapped['cover_url'];
            }
        }
        $sStmt->close();

        echo json_encode([
            'ok' => true,
            'playlist' => [
                'id' => (int) $playlist['id'],
                'name' => $playlist['name'],
                'visibility' => $playlist['visibility'],
                'is_owner' => ((int) $playlist['user_id'] === $userId),
                'created_at' => date('M j, Y', strtotime((string) $playlist['created_at'])),
                'song_count' => count($songs),
                'total_duration' => $totalSeconds,
                'total_duration_f' => formatTotalDuration($totalSeconds),
                'covers' => $covers,
                'songs' => $songs,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // List all playlists for the logged-in user (optionally mark which contain ?for_song=ID)
    $forSongId = isset($_GET['for_song']) ? (int) $_GET['for_song'] : 0;
    $existingForSong = [];
    if ($forSongId > 0) {
        $fsStmt = $conn->prepare(
            'SELECT ps.playlist_id
             FROM playlist_songs ps
             INNER JOIN playlists p ON p.id = ps.playlist_id
             WHERE p.user_id = ? AND ps.song_id = ?'
        );
        $fsStmt->bind_param('ii', $userId, $forSongId);
        $fsStmt->execute();
        $fsRes = $fsStmt->get_result();
        while ($fsRow = $fsRes->fetch_assoc()) {
            $existingForSong[(int) $fsRow['playlist_id']] = true;
        }
        $fsStmt->close();
    }

    $stmt = $conn->prepare(
        'SELECT p.id, p.name, p.visibility, p.created_at,
                COUNT(ps.song_id) AS song_count,
                COALESCE(SUM(s.duration), 0) AS total_seconds
         FROM playlists p
         LEFT JOIN playlist_songs ps ON ps.playlist_id = p.id
         LEFT JOIN songs s ON s.id = ps.song_id
         WHERE p.user_id = ?
         GROUP BY p.id, p.name, p.visibility, p.created_at
         ORDER BY p.created_at DESC, p.id DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();

    $playlists = [];
    $coverStmt = $conn->prepare(
        'SELECT s.cover_path
         FROM playlist_songs ps
         INNER JOIN songs s ON s.id = ps.song_id
         WHERE ps.playlist_id = ? AND s.cover_path IS NOT NULL AND s.cover_path <> ""
         ORDER BY ps.added_at ASC, ps.id ASC
         LIMIT 4'
    );

    while ($row = $res->fetch_assoc()) {
        $pid = (int) $row['id'];
        $covers = [];
        $coverStmt->bind_param('i', $pid);
        $coverStmt->execute();
        $cRes = $coverStmt->get_result();
        while ($cRow = $cRes->fetch_assoc()) {
            $covers[] = encodeMediaUrl($cRow['cover_path']);
        }

        $totalSec = (int) $row['total_seconds'];
        $playlists[] = [
            'id' => $pid,
            'name' => $row['name'],
            'visibility' => $row['visibility'],
            'created_at' => date('M j, Y', strtotime((string) $row['created_at'])),
            'song_count' => (int) $row['song_count'],
            'total_duration' => $totalSec,
            'total_duration_f' => formatTotalDuration($totalSec),
            'covers' => $covers,
            'has_song' => isset($existingForSong[$pid]),
        ];
    }
    $coverStmt->close();
    $stmt->close();

    echo json_encode([
        'ok' => true,
        'count' => count($playlists),
        'playlists' => $playlists,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw ?: '', true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $action = strtolower(trim((string) ($input['action'] ?? '')));

    if ($action === 'create') {
        $name = trim((string) ($input['name'] ?? ''));
        $visibility = strtolower(trim((string) ($input['visibility'] ?? 'private')));
        if (!in_array($visibility, ['public', 'private'], true)) {
            $visibility = 'private';
        }
        $songIds = array_values(array_unique(array_filter(array_map('intval', (array) ($input['song_ids'] ?? [])), function ($id) {
            return $id > 0;
        })));

        if ($name === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Playlist name is required.']);
            exit;
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('INSERT INTO playlists (user_id, name, visibility) VALUES (?, ?, ?)');
            $stmt->bind_param('iss', $userId, $name, $visibility);
            $stmt->execute();
            $playlistId = (int) $stmt->insert_id;
            $stmt->close();

            if (!empty($songIds)) {
                $insSong = $conn->prepare('INSERT IGNORE INTO playlist_songs (playlist_id, song_id) VALUES (?, ?)');
                foreach ($songIds as $sid) {
                    $insSong->bind_param('ii', $playlistId, $sid);
                    $insSong->execute();
                }
                $insSong->close();
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Could not create playlist.']);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'playlist_id' => $playlistId,
            'message' => 'Playlist created successfully!',
        ]);
        exit;
    }

    if ($action === 'update') {
        $playlistId = (int) ($input['playlist_id'] ?? 0);
        $name = trim((string) ($input['name'] ?? ''));
        $visibility = strtolower(trim((string) ($input['visibility'] ?? 'private')));
        if (!in_array($visibility, ['public', 'private'], true)) {
            $visibility = 'private';
        }
        $songIds = array_values(array_unique(array_filter(array_map('intval', (array) ($input['song_ids'] ?? [])), function ($id) {
            return $id > 0;
        })));

        if ($playlistId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid playlist ID.']);
            exit;
        }
        if ($name === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Playlist name is required.']);
            exit;
        }

        // Verify ownership
        $own = $conn->prepare('SELECT id FROM playlists WHERE id = ? AND user_id = ? LIMIT 1');
        $own->bind_param('ii', $playlistId, $userId);
        $own->execute();
        $own->store_result();
        if ($own->num_rows === 0) {
            $own->close();
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'You do not have permission to edit this playlist.']);
            exit;
        }
        $own->close();

        $conn->begin_transaction();
        try {
            $upd = $conn->prepare('UPDATE playlists SET name = ?, visibility = ? WHERE id = ? AND user_id = ?');
            $upd->bind_param('ssii', $name, $visibility, $playlistId, $userId);
            $upd->execute();
            $upd->close();

            $delAll = $conn->prepare('DELETE FROM playlist_songs WHERE playlist_id = ?');
            $delAll->bind_param('i', $playlistId);
            $delAll->execute();
            $delAll->close();

            if (!empty($songIds)) {
                $insSong = $conn->prepare('INSERT IGNORE INTO playlist_songs (playlist_id, song_id) VALUES (?, ?)');
                foreach ($songIds as $sid) {
                    $insSong->bind_param('ii', $playlistId, $sid);
                    $insSong->execute();
                }
                $insSong->close();
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Could not update playlist.']);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'playlist_id' => $playlistId,
            'message' => 'Playlist updated successfully!',
        ]);
        exit;
    }

    if ($action === 'set_song_playlists') {
        $songId = (int) ($input['song_id'] ?? 0);
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', (array) ($input['playlist_ids'] ?? [])), function ($id) {
            return $id > 0;
        })));

        if ($songId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid song ID.']);
            exit;
        }

        // Validate song exists
        $sc = $conn->prepare('SELECT id FROM songs WHERE id = ? LIMIT 1');
        $sc->bind_param('i', $songId);
        $sc->execute();
        $sc->store_result();
        if ($sc->num_rows === 0) {
            $sc->close();
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Song not found.']);
            exit;
        }
        $sc->close();

        // Fetch ONLY playlists owned by this user
        $owned = [];
        $oStmt = $conn->prepare('SELECT id FROM playlists WHERE user_id = ?');
        $oStmt->bind_param('i', $userId);
        $oStmt->execute();
        $oRes = $oStmt->get_result();
        while ($oRow = $oRes->fetch_assoc()) {
            $owned[] = (int) $oRow['id'];
        }
        $oStmt->close();

        $selectedMap = array_flip($selectedIds);

        $conn->begin_transaction();
        try {
            $ins = $conn->prepare('INSERT IGNORE INTO playlist_songs (playlist_id, song_id) VALUES (?, ?)');
            $del = $conn->prepare('DELETE FROM playlist_songs WHERE playlist_id = ? AND song_id = ?');
            foreach ($owned as $pid) {
                if (isset($selectedMap[$pid])) {
                    $ins->bind_param('ii', $pid, $songId);
                    $ins->execute();
                } else {
                    $del->bind_param('ii', $pid, $songId);
                    $del->execute();
                }
            }
            $ins->close();
            $del->close();
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Could not update playlists.']);
            exit;
        }

        echo json_encode(['ok' => true, 'message' => 'Playlists updated!']);
        exit;
    }

    if ($action === 'remove_song') {
        $playlistId = (int) ($input['playlist_id'] ?? 0);
        $songId = (int) ($input['song_id'] ?? 0);
        if ($playlistId <= 0 || $songId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid playlist or song ID.']);
            exit;
        }

        $own = $conn->prepare('SELECT id FROM playlists WHERE id = ? AND user_id = ? LIMIT 1');
        $own->bind_param('ii', $playlistId, $userId);
        $own->execute();
        $own->store_result();
        if ($own->num_rows === 0) {
            $own->close();
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'You do not have permission to modify this playlist.']);
            exit;
        }
        $own->close();

        $del = $conn->prepare('DELETE FROM playlist_songs WHERE playlist_id = ? AND song_id = ?');
        $del->bind_param('ii', $playlistId, $songId);
        $del->execute();
        $del->close();

        echo json_encode(['ok' => true, 'message' => 'Song removed from playlist.']);
        exit;
    }

    if ($action === 'delete') {
        $playlistId = (int) ($input['playlist_id'] ?? 0);
        if ($playlistId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid playlist ID.']);
            exit;
        }

        $del = $conn->prepare('DELETE FROM playlists WHERE id = ? AND user_id = ?');
        $del->bind_param('ii', $playlistId, $userId);
        $del->execute();
        $affected = $del->affected_rows;
        $del->close();

        if ($affected === 0) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Playlist not found or access denied.']);
            exit;
        }

        echo json_encode(['ok' => true, 'message' => 'Playlist deleted.']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
