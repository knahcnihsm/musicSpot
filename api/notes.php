<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

$userId = (int) $_SESSION['user_id'];
$notesBaseDir = __DIR__ . '/../uploads/notes';

$allowedImages = [
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'webp' => ['image/webp'],
];
$allowedVideos = [
    'mp4'  => ['video/mp4', 'application/octet-stream'],
    'webm' => ['video/webm', 'application/octet-stream'],
    'mov'  => ['video/quicktime', 'video/mp4', 'application/octet-stream'],
];
$maxImageBytes = 10 * 1024 * 1024; // 10 MB
$maxVideoBytes = 50 * 1024 * 1024; // 50 MB

// Check required tables exist
$hasNotes = ($r = $conn->query("SHOW TABLES LIKE 'song_notes'")) && $r->num_rows > 0;
$hasFiles = ($r = $conn->query("SHOW TABLES LIKE 'song_note_files'")) && $r->num_rows > 0;
if (!$hasNotes || !$hasFiles) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Notes tables are missing. Please import database/song_notes.sql in phpMyAdmin.',
    ]);
    exit;
}

// Build relative and filesystem folder paths for a given user + song
function getNoteUploadPaths(string $notesBaseDir, int $userId, int $songId): array
{
    $sub = 'user_' . $userId . '/song_' . $songId;
    return [
        'dir' => $notesBaseDir . '/' . $sub,
        'web' => 'uploads/notes/' . $sub . '/',
    ];
}

// Safely delete a file ONLY if its real path sits strictly inside uploads/notes/
// Supports both new user_X/song_Y/<file> paths and legacy flat uploads/notes/<file> paths
function safeDeleteFile(string $relativePath, string $notesBaseDir): void
{
    $clean = str_replace('\\', '/', $relativePath);
    if ($clean === '' || strpos($clean, '..') !== false) {
        return;
    }
    $prefix = 'uploads/notes/';
    if (strpos($clean, $prefix) !== 0) {
        return;
    }

    $baseReal = realpath($notesBaseDir);
    if ($baseReal === false) {
        return;
    }
    $baseReal = rtrim(str_replace('\\', '/', $baseReal), '/') . '/';

    $subRel = substr($clean, strlen($prefix));
    $candidate = $notesBaseDir . '/' . $subRel;
    $realTarget = realpath($candidate);
    if ($realTarget === false) {
        return;
    }
    $realTargetNorm = str_replace('\\', '/', $realTarget);

    // Ensure the target is strictly inside uploads/notes/
    if (strpos($realTargetNorm, $baseReal) !== 0) {
        return;
    }

    if (is_file($realTarget)) {
        @unlink($realTarget);
    }
}

// Validate and move uploaded files from $_FILES['files'] into uploads/notes/user_{id}/song_{id}/
function processUploadedFiles(
    string $notesBaseDir,
    int $userId,
    int $songId,
    array $allowedImages,
    array $allowedVideos,
    int $maxImageBytes,
    int $maxVideoBytes
): array {
    $saved = [];
    if (!isset($_FILES['files']) || !is_array($_FILES['files']['name'])) {
        return ['ok' => true, 'files' => $saved];
    }

    $paths = getNoteUploadPaths($notesBaseDir, $userId, $songId);
    $targetDir = $paths['dir'];
    $webPrefix = $paths['web'];

    if (!is_dir($targetDir)) {
        if (!mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            return ['ok' => false, 'error' => 'Could not create upload directory.'];
        }
    }

    $count = count($_FILES['files']['name']);
    $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;

    for ($i = 0; $i < $count; $i++) {
        $err = $_FILES['files']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($err !== UPLOAD_ERR_OK) {
            if ($finfo) finfo_close($finfo);
            foreach ($saved as $sf) safeDeleteFile($sf['file_path'], $notesBaseDir);
            return ['ok' => false, 'error' => 'File upload failed (error code ' . $err . ').'];
        }

        $origName = (string) ($_FILES['files']['name'][$i] ?? '');
        $tmpName = (string) ($_FILES['files']['tmp_name'][$i] ?? '');
        $size = (int) ($_FILES['files']['size'][$i] ?? 0);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        $isImage = array_key_exists($ext, $allowedImages);
        $isVideo = array_key_exists($ext, $allowedVideos);

        if (!$isImage && !$isVideo) {
            if ($finfo) finfo_close($finfo);
            foreach ($saved as $sf) safeDeleteFile($sf['file_path'], $notesBaseDir);
            return ['ok' => false, 'error' => 'Unsupported file type: ' . $origName];
        }

        if ($isImage && $size > $maxImageBytes) {
            if ($finfo) finfo_close($finfo);
            foreach ($saved as $sf) safeDeleteFile($sf['file_path'], $notesBaseDir);
            return ['ok' => false, 'error' => 'Image too large (max 10 MB): ' . $origName];
        }
        if ($isVideo && $size > $maxVideoBytes) {
            if ($finfo) finfo_close($finfo);
            foreach ($saved as $sf) safeDeleteFile($sf['file_path'], $notesBaseDir);
            return ['ok' => false, 'error' => 'Video too large (max 50 MB): ' . $origName];
        }

        // Validate real MIME type via finfo
        $detectedMime = $finfo ? strtolower((string) finfo_file($finfo, $tmpName)) : '';
        if ($detectedMime !== '') {
            $allowedMimes = $isImage ? $allowedImages[$ext] : $allowedVideos[$ext];
            if (!in_array($detectedMime, $allowedMimes, true)) {
                if ($finfo) finfo_close($finfo);
                foreach ($saved as $sf) safeDeleteFile($sf['file_path'], $notesBaseDir);
                return ['ok' => false, 'error' => 'Invalid file content (MIME mismatch): ' . $origName];
            }
        }

        $fileType = $isImage ? 'image' : 'video';
        $safeFileName = bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath = $targetDir . '/' . $safeFileName;

        if (!move_uploaded_file($tmpName, $destPath)) {
            if ($finfo) finfo_close($finfo);
            foreach ($saved as $sf) safeDeleteFile($sf['file_path'], $notesBaseDir);
            return ['ok' => false, 'error' => 'Could not save uploaded file: ' . $origName];
        }

        $saved[] = [
            'file_path' => $webPrefix . $safeFileName,
            'file_name' => mb_substr(basename($origName), 0, 250),
            'file_type' => $fileType,
            'mime_type' => $detectedMime !== '' ? $detectedMime : ($isImage ? 'image/jpeg' : 'video/mp4'),
            'file_size' => $size,
        ];
    }

    if ($finfo) finfo_close($finfo);
    return ['ok' => true, 'files' => $saved];
}

// Fetch notes + attachments for the logged-in user & song
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $songId = (int) ($_GET['song_id'] ?? 0);
    if ($songId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid song_id']);
        exit;
    }

    $stmt = $conn->prepare(
        'SELECT id, note_text, created_at, updated_at
         FROM song_notes
         WHERE user_id = ? AND song_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->bind_param('ii', $userId, $songId);
    $stmt->execute();
    $res = $stmt->get_result();

    $notes = [];
    $fileStmt = $conn->prepare(
        'SELECT id, file_path, file_name, file_type, mime_type, file_size
         FROM song_note_files
         WHERE note_id = ?
         ORDER BY id ASC'
    );

    while ($row = $res->fetch_assoc()) {
        $nid = (int) $row['id'];
        $files = [];
        $fileStmt->bind_param('i', $nid);
        $fileStmt->execute();
        $fRes = $fileStmt->get_result();
        while ($fRow = $fRes->fetch_assoc()) {
            $files[] = [
                'id' => (int) $fRow['id'],
                'file_path' => $fRow['file_path'],
                'file_name' => $fRow['file_name'],
                'file_type' => $fRow['file_type'],
                'mime_type' => $fRow['mime_type'],
                'file_size' => (int) $fRow['file_size'],
            ];
        }

        $notes[] = [
            'id' => $nid,
            'note_text' => (string) ($row['note_text'] ?? ''),
            'created_at_f' => date('M j, Y', strtotime((string) $row['created_at'])),
            'files' => $files,
        ];
    }

    $fileStmt->close();
    $stmt->close();

    echo json_encode(['ok' => true, 'notes' => $notes], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = strtolower(trim((string) ($_POST['action'] ?? 'create')));

    if ($action === 'create') {
        $songId = (int) ($_POST['song_id'] ?? 0);
        $noteText = trim((string) ($_POST['note_text'] ?? ''));

        if ($songId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid song ID.']);
            exit;
        }

        $songCheck = $conn->prepare('SELECT id FROM songs WHERE id = ? LIMIT 1');
        $songCheck->bind_param('i', $songId);
        $songCheck->execute();
        $songCheck->store_result();
        if ($songCheck->num_rows === 0) {
            $songCheck->close();
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Song not found.']);
            exit;
        }
        $songCheck->close();

        $uploadResult = processUploadedFiles(
            $notesBaseDir, $userId, $songId, $allowedImages, $allowedVideos, $maxImageBytes, $maxVideoBytes
        );
        if (!$uploadResult['ok']) {
            http_response_code(400);
            echo json_encode($uploadResult);
            exit;
        }
        $savedFiles = $uploadResult['files'];

        if ($noteText === '' && empty($savedFiles)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Please write a note or attach at least one file.']);
            exit;
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('INSERT INTO song_notes (user_id, song_id, note_text) VALUES (?, ?, ?)');
            $stmt->bind_param('iis', $userId, $songId, $noteText);
            $stmt->execute();
            $noteId = (int) $stmt->insert_id;
            $stmt->close();

            if (!empty($savedFiles)) {
                $fStmt = $conn->prepare(
                    'INSERT INTO song_note_files (note_id, file_path, file_name, file_type, mime_type, file_size)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                foreach ($savedFiles as $f) {
                    $fStmt->bind_param(
                        'issssi',
                        $noteId, $f['file_path'], $f['file_name'], $f['file_type'], $f['mime_type'], $f['file_size']
                    );
                    $fStmt->execute();
                }
                $fStmt->close();
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            foreach ($savedFiles as $f) safeDeleteFile($f['file_path'], $notesBaseDir);
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Could not save note.']);
            exit;
        }

        echo json_encode(['ok' => true, 'note_id' => $noteId, 'message' => 'Note saved!']);
        exit;
    }

    if ($action === 'update') {
        $noteId = (int) ($_POST['note_id'] ?? 0);
        $noteText = trim((string) ($_POST['note_text'] ?? ''));
        $removeIds = array_values(array_unique(array_filter(
            array_map('intval', (array) ($_POST['remove_file_ids'] ?? [])),
            function ($id) { return $id > 0; }
        )));

        if ($noteId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid note ID.']);
            exit;
        }

        // Verify ownership and get song_id so new uploads go to user_{id}/song_{id}/
        $own = $conn->prepare('SELECT song_id FROM song_notes WHERE id = ? AND user_id = ? LIMIT 1');
        $own->bind_param('ii', $noteId, $userId);
        $own->execute();
        $ownRow = $own->get_result()->fetch_assoc();
        $own->close();
        if (!$ownRow) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'You do not have permission to edit this note.']);
            exit;
        }
        $songId = (int) $ownRow['song_id'];

        $uploadResult = processUploadedFiles(
            $notesBaseDir, $userId, $songId, $allowedImages, $allowedVideos, $maxImageBytes, $maxVideoBytes
        );
        if (!$uploadResult['ok']) {
            http_response_code(400);
            echo json_encode($uploadResult);
            exit;
        }
        $savedFiles = $uploadResult['files'];

        $pathsToDelete = [];
        $conn->begin_transaction();
        try {
            $upd = $conn->prepare('UPDATE song_notes SET note_text = ? WHERE id = ? AND user_id = ?');
            $upd->bind_param('sii', $noteText, $noteId, $userId);
            $upd->execute();
            $upd->close();

            if (!empty($removeIds)) {
                $selF = $conn->prepare('SELECT file_path FROM song_note_files WHERE id = ? AND note_id = ? LIMIT 1');
                $delF = $conn->prepare('DELETE FROM song_note_files WHERE id = ? AND note_id = ?');
                foreach ($removeIds as $fid) {
                    $selF->bind_param('ii', $fid, $noteId);
                    $selF->execute();
                    $fRow = $selF->get_result()->fetch_assoc();
                    if ($fRow) {
                        $pathsToDelete[] = (string) $fRow['file_path'];
                        $delF->bind_param('ii', $fid, $noteId);
                        $delF->execute();
                    }
                }
                $selF->close();
                $delF->close();
            }

            if (!empty($savedFiles)) {
                $fStmt = $conn->prepare(
                    'INSERT INTO song_note_files (note_id, file_path, file_name, file_type, mime_type, file_size)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                foreach ($savedFiles as $f) {
                    $fStmt->bind_param(
                        'issssi',
                        $noteId, $f['file_path'], $f['file_name'], $f['file_type'], $f['mime_type'], $f['file_size']
                    );
                    $fStmt->execute();
                }
                $fStmt->close();
            }

            $cntStmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM song_note_files WHERE note_id = ?');
            $cntStmt->bind_param('i', $noteId);
            $cntStmt->execute();
            $remainingFiles = (int) ($cntStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $cntStmt->close();

            if ($noteText === '' && $remainingFiles === 0) {
                $conn->rollback();
                foreach ($savedFiles as $f) safeDeleteFile($f['file_path'], $notesBaseDir);
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Note cannot be empty. Write text or keep a file.']);
                exit;
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            foreach ($savedFiles as $f) safeDeleteFile($f['file_path'], $notesBaseDir);
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Could not update note.']);
            exit;
        }

        foreach ($pathsToDelete as $p) safeDeleteFile($p, $notesBaseDir);

        echo json_encode(['ok' => true, 'message' => 'Note updated!']);
        exit;
    }

    if ($action === 'delete') {
        $noteId = (int) ($_POST['note_id'] ?? 0);
        if ($noteId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid note ID.']);
            exit;
        }

        $own = $conn->prepare('SELECT id FROM song_notes WHERE id = ? AND user_id = ? LIMIT 1');
        $own->bind_param('ii', $noteId, $userId);
        $own->execute();
        $own->store_result();
        if ($own->num_rows === 0) {
            $own->close();
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Note not found or access denied.']);
            exit;
        }
        $own->close();

        $paths = [];
        $fStmt = $conn->prepare('SELECT file_path FROM song_note_files WHERE note_id = ?');
        $fStmt->bind_param('i', $noteId);
        $fStmt->execute();
        $fRes = $fStmt->get_result();
        while ($row = $fRes->fetch_assoc()) {
            $paths[] = (string) $row['file_path'];
        }
        $fStmt->close();

        $del = $conn->prepare('DELETE FROM song_notes WHERE id = ? AND user_id = ?');
        $del->bind_param('ii', $noteId, $userId);
        $del->execute();
        $del->close();

        foreach ($paths as $p) safeDeleteFile($p, $notesBaseDir);

        echo json_encode(['ok' => true, 'message' => 'Note deleted.']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
