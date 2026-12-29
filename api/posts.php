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
require_once __DIR__ . '/../includes/avatar.php';

$me = (int) $_SESSION['user_id'];
$action = strtolower(trim((string) ($_REQUEST['action'] ?? 'feed')));

function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function requirePostAndCsrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJson(['ok' => false, 'error' => 'POST request required.'], 405);
    }
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    if ($sessionToken === '' || $postedToken === '' || !hash_equals($sessionToken, $postedToken)) {
        sendJson(['ok' => false, 'error' => 'Invalid security token. Please refresh the page.'], 403);
    }
}

function encodeMediaUrl(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    return implode('/', array_map('rawurlencode', $parts));
}

function formatTimeAgo(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '';
    }
    $diff = max(0, time() - $ts);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('M j', $ts);
}

// Safely delete a post media file strictly inside uploads/posts/
function deletePostFile(?string $filePath): void
{
    if ($filePath === null) {
        return;
    }
    $clean = ltrim(str_replace('\\', '/', trim($filePath)), '/');
    if ($clean === '' || strpos($clean, '..') !== false) {
        return;
    }
    if (strpos($clean, 'uploads/posts/') !== 0) {
        return;
    }
    $fullPath = dirname(__DIR__) . '/' . $clean;
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

// Viewer can see/like/comment on their own posts or accepted friends' posts
function canAccessPostOwner(mysqli $conn, int $viewerId, int $ownerId): bool
{
    if ($viewerId === $ownerId) {
        return true;
    }
    $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
    if (!$hasFriendships) {
        return false;
    }
    $chk = $conn->prepare(
        "SELECT id FROM friendships
         WHERE status = 'accepted'
           AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
         LIMIT 1"
    );
    $chk->bind_param('iiii', $viewerId, $ownerId, $ownerId, $viewerId);
    $chk->execute();
    $chk->store_result();
    $ok = $chk->num_rows > 0;
    $chk->close();
    return $ok;
}

// Check required tables exist
$hasPosts = ($r = $conn->query("SHOW TABLES LIKE 'posts'")) && $r->num_rows > 0;
$hasLikes = ($r = $conn->query("SHOW TABLES LIKE 'post_likes'")) && $r->num_rows > 0;
$hasComments = ($r = $conn->query("SHOW TABLES LIKE 'post_comments'")) && $r->num_rows > 0;
if (!$hasPosts || !$hasLikes || !$hasComments) {
    sendJson([
        'ok' => false,
        'error' => 'Post tables are missing. Import database/posts.sql in phpMyAdmin.',
    ], 500);
}

// Helper to fetch comments for one post
function fetchCommentsForPost(mysqli $conn, int $postId, int $me): array
{
    $avatarCol = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $stmt = $conn->prepare(
        "SELECT c.id, c.post_id, c.user_id, c.comment, c.created_at,
                u.full_name, u.username{$avatarCol}
         FROM post_comments c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.post_id = ?
         ORDER BY c.created_at ASC, c.id ASC"
    );
    $stmt->bind_param('i', $postId);
    $stmt->execute();
    $res = $stmt->get_result();

    $comments = [];
    while ($row = $res->fetch_assoc()) {
        $comments[] = [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'full_name' => (string) ($row['full_name'] !== '' ? $row['full_name'] : $row['username']),
            'username' => (string) $row['username'],
            'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
            'comment' => (string) $row['comment'],
            'time_ago' => formatTimeAgo((string) $row['created_at']),
            'is_mine' => ((int) $row['user_id'] === $me),
        ];
    }
    $stmt->close();

    return $comments;
}

// Helper to format a joined post DB row into JSON
function formatPostRow(mysqli $conn, array $row, int $me): array
{
    $postId = (int) $row['id'];
    $song = null;
    if (!empty($row['song_id']) && !empty($row['song_title'])) {
        $song = [
            'id' => (int) $row['song_id'],
            'title' => (string) $row['song_title'],
            'artist' => (string) ($row['song_artist'] ?? ''),
            'cover_url' => !empty($row['song_cover']) ? encodeMediaUrl((string) $row['song_cover']) : '',
        ];
    }

    $comments = fetchCommentsForPost($conn, $postId, $me);

    return [
        'id' => $postId,
        'user_id' => (int) $row['user_id'],
        'full_name' => (string) ($row['full_name'] !== '' ? $row['full_name'] : $row['username']),
        'username' => (string) $row['username'],
        'avatar_url' => getSafeAvatarUrl($row['avatar_path'] ?? null),
        'type' => (string) $row['type'],
        'file_url' => encodeMediaUrl((string) $row['file_path']),
        'caption' => (string) ($row['caption'] ?? ''),
        'song' => $song,
        'time_ago' => formatTimeAgo((string) $row['created_at']),
        'is_mine' => ((int) $row['user_id'] === $me),
        'like_count' => (int) ($row['like_count'] ?? 0),
        'liked_by_me' => ((int) ($row['liked_by_me'] ?? 0) > 0),
        'comment_count' => count($comments),
        'comments' => $comments,
    ];
}

// ------------------------------------------------------------------
// FEED: my posts + accepted friends' posts, newest first, 10 per page
// ------------------------------------------------------------------
if ($action === 'feed') {
    $offset = max(0, (int) ($_GET['offset'] ?? 0));
    $limit = 10;
    $fetchLimit = $limit + 1;

    $avatarCol = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;

    if ($hasFriendships) {
        $sql = "SELECT p.id, p.user_id, p.type, p.file_path, p.caption, p.song_id, p.created_at,
                       u.full_name, u.username{$avatarCol},
                       s.title AS song_title, s.artist AS song_artist, s.cover_path AS song_cover,
                       (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS like_count,
                       (SELECT COUNT(*) FROM post_likes pl2 WHERE pl2.post_id = p.id AND pl2.user_id = ?) AS liked_by_me
                FROM posts p
                INNER JOIN users u ON u.id = p.user_id
                LEFT JOIN songs s ON s.id = p.song_id
                WHERE p.user_id = ?
                   OR EXISTS (
                     SELECT 1 FROM friendships f
                     WHERE f.status = 'accepted'
                       AND ((f.sender_id = ? AND f.receiver_id = p.user_id)
                         OR (f.sender_id = p.user_id AND f.receiver_id = ?))
                   )
                ORDER BY p.created_at DESC, p.id DESC
                LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('iiiiii', $me, $me, $me, $me, $fetchLimit, $offset);
    } else {
        $sql = "SELECT p.id, p.user_id, p.type, p.file_path, p.caption, p.song_id, p.created_at,
                       u.full_name, u.username{$avatarCol},
                       s.title AS song_title, s.artist AS song_artist, s.cover_path AS song_cover,
                       (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS like_count,
                       (SELECT COUNT(*) FROM post_likes pl2 WHERE pl2.post_id = p.id AND pl2.user_id = ?) AS liked_by_me
                FROM posts p
                INNER JOIN users u ON u.id = p.user_id
                LEFT JOIN songs s ON s.id = p.song_id
                WHERE p.user_id = ?
                ORDER BY p.created_at DESC, p.id DESC
                LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('iiii', $me, $me, $fetchLimit, $offset);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();

    $hasMore = count($rows) > $limit;
    if ($hasMore) {
        array_pop($rows);
    }

    $posts = [];
    foreach ($rows as $row) {
        $posts[] = formatPostRow($conn, $row, $me);
    }

    sendJson([
        'ok' => true,
        'posts' => $posts,
        'has_more' => $hasMore,
        'next_offset' => $offset + count($posts),
    ]);
}

// ------------------------------------------------------------------
// CREATE: upload video (MP4/WebM <=50MB) or audio (MP3/M4A <=10MB)
// ------------------------------------------------------------------
if ($action === 'create') {
    requirePostAndCsrf();

    if (!isset($_FILES['media']) || $_FILES['media']['error'] === UPLOAD_ERR_NO_FILE) {
        sendJson(['ok' => false, 'error' => 'Please choose a video or audio file.'], 400);
    }
    if ($_FILES['media']['error'] !== UPLOAD_ERR_OK) {
        $errCode = (int) $_FILES['media']['error'];
        if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
            sendJson(['ok' => false, 'error' => 'File exceeds the server upload limit (check php.ini upload_max_filesize and post_max_size).'], 400);
        }
        sendJson(['ok' => false, 'error' => 'Upload failed. Please try again.'], 400);
    }

    $tmpPath = (string) $_FILES['media']['tmp_name'];
    $origName = (string) ($_FILES['media']['name'] ?? '');
    $origExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $fileSize = (int) $_FILES['media']['size'];

    // Detect real MIME type on server using finfo
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $realMime = $finfo ? strtolower((string) finfo_file($finfo, $tmpPath)) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $videoMimes = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
    ];
    $audioMimes = [
        'audio/mpeg' => 'mp3',
        'audio/mp3' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/m4a' => 'm4a',
        'audio/aac' => 'm4a',
    ];

    $postType = '';
    $saveExt = '';

    // Handle .m4a files that finfo sometimes labels as video/mp4
    if ($realMime === 'video/mp4' && $origExt === 'm4a') {
        $postType = 'audio';
        $saveExt = 'm4a';
    } elseif (isset($videoMimes[$realMime])) {
        $postType = 'video';
        $saveExt = $videoMimes[$realMime];
    } elseif (isset($audioMimes[$realMime])) {
        $postType = 'audio';
        $saveExt = $audioMimes[$realMime];
    } else {
        sendJson(['ok' => false, 'error' => 'Allowed files: MP4/WebM video (max 50 MB) or MP3/M4A audio (max 10 MB).'], 400);
    }

    $maxBytes = ($postType === 'video') ? (50 * 1024 * 1024) : (10 * 1024 * 1024);
    if ($fileSize <= 0 || $fileSize > $maxBytes) {
        $limitLabel = ($postType === 'video') ? '50 MB' : '10 MB';
        sendJson(['ok' => false, 'error' => 'File must be ' . $limitLabel . ' or smaller.'], 400);
    }

    $caption = trim((string) ($_POST['caption'] ?? ''));
    if (mb_strlen($caption) > 200) {
        sendJson(['ok' => false, 'error' => 'Caption must be 200 characters or fewer.'], 400);
    }
    $captionParam = $caption !== '' ? $caption : null;

    $songId = (int) ($_POST['song_id'] ?? 0);
    $songIdParam = null;
    if ($songId > 0) {
        $sc = $conn->prepare('SELECT id FROM songs WHERE id = ? LIMIT 1');
        $sc->bind_param('i', $songId);
        $sc->execute();
        $sc->store_result();
        if ($sc->num_rows > 0) {
            $songIdParam = $songId;
        }
        $sc->close();
    }

    $uploadDir = dirname(__DIR__) . '/uploads/posts';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        sendJson(['ok' => false, 'error' => 'Could not prepare upload folder.'], 500);
    }

    $newName = bin2hex(random_bytes(16)) . '.' . $saveExt;
    $destPath = $uploadDir . '/' . $newName;
    $relativePath = 'uploads/posts/' . $newName;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        sendJson(['ok' => false, 'error' => 'Could not save uploaded file.'], 500);
    }

    $ins = $conn->prepare('INSERT INTO posts (user_id, type, file_path, caption, song_id) VALUES (?, ?, ?, ?, ?)');
    $ins->bind_param('isssi', $me, $postType, $relativePath, $captionParam, $songIdParam);
    if (!$ins->execute()) {
        $ins->close();
        @unlink($destPath);
        sendJson(['ok' => false, 'error' => 'Could not save post.'], 500);
    }
    $newPostId = (int) $ins->insert_id;
    $ins->close();

    // Return the newly created post formatted for the feed
    $avatarCol = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $get = $conn->prepare(
        "SELECT p.id, p.user_id, p.type, p.file_path, p.caption, p.song_id, p.created_at,
                u.full_name, u.username{$avatarCol},
                s.title AS song_title, s.artist AS song_artist, s.cover_path AS song_cover,
                0 AS like_count, 0 AS liked_by_me
         FROM posts p
         INNER JOIN users u ON u.id = p.user_id
         LEFT JOIN songs s ON s.id = p.song_id
         WHERE p.id = ?
         LIMIT 1"
    );
    $get->bind_param('i', $newPostId);
    $get->execute();
    $postRow = $get->get_result()->fetch_assoc();
    $get->close();

    sendJson([
        'ok' => true,
        'post' => $postRow ? formatPostRow($conn, $postRow, $me) : null,
        'message' => 'Post shared!',
    ]);
}

// ------------------------------------------------------------------
// DELETE: delete own post and its uploaded file (POST + CSRF)
// ------------------------------------------------------------------
if ($action === 'delete') {
    requirePostAndCsrf();
    $postId = (int) ($_POST['post_id'] ?? 0);
    if ($postId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid post ID.'], 400);
    }

    $sel = $conn->prepare('SELECT file_path FROM posts WHERE id = ? AND user_id = ? LIMIT 1');
    $sel->bind_param('ii', $postId, $me);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();
    $sel->close();

    if (!$row) {
        sendJson(['ok' => false, 'error' => 'Post not found or not allowed.'], 404);
    }

    $del = $conn->prepare('DELETE FROM posts WHERE id = ? AND user_id = ?');
    $del->bind_param('ii', $postId, $me);
    $del->execute();
    $del->close();

    deletePostFile((string) $row['file_path']);
    sendJson(['ok' => true, 'message' => 'Post deleted.']);
}

// ------------------------------------------------------------------
// LIKE: toggle like on own or accepted friend's post (POST + CSRF)
// ------------------------------------------------------------------
if ($action === 'like') {
    requirePostAndCsrf();
    $postId = (int) ($_POST['post_id'] ?? 0);
    if ($postId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid post ID.'], 400);
    }

    $sel = $conn->prepare('SELECT user_id FROM posts WHERE id = ? LIMIT 1');
    $sel->bind_param('i', $postId);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();
    $sel->close();

    if (!$row) {
        sendJson(['ok' => false, 'error' => 'Post not found.'], 404);
    }
    if (!canAccessPostOwner($conn, $me, (int) $row['user_id'])) {
        sendJson(['ok' => false, 'error' => 'Not allowed to interact with this post.'], 403);
    }

    $chk = $conn->prepare('SELECT 1 FROM post_likes WHERE post_id = ? AND user_id = ? LIMIT 1');
    $chk->bind_param('ii', $postId, $me);
    $chk->execute();
    $chk->store_result();
    $alreadyLiked = $chk->num_rows > 0;
    $chk->close();

    if ($alreadyLiked) {
        $del = $conn->prepare('DELETE FROM post_likes WHERE post_id = ? AND user_id = ?');
        $del->bind_param('ii', $postId, $me);
        $del->execute();
        $del->close();
        $liked = false;
    } else {
        $ins = $conn->prepare('INSERT IGNORE INTO post_likes (post_id, user_id) VALUES (?, ?)');
        $ins->bind_param('ii', $postId, $me);
        $ins->execute();
        $ins->close();
        $liked = true;
    }

    $cnt = $conn->prepare('SELECT COUNT(*) AS cnt FROM post_likes WHERE post_id = ?');
    $cnt->bind_param('i', $postId);
    $cnt->execute();
    $likeCount = (int) ($cnt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $cnt->close();

    sendJson(['ok' => true, 'liked' => $liked, 'like_count' => $likeCount]);
}

// ------------------------------------------------------------------
// COMMENT: add comment on own or accepted friend's post (POST + CSRF)
// ------------------------------------------------------------------
if ($action === 'comment') {
    requirePostAndCsrf();
    $postId = (int) ($_POST['post_id'] ?? 0);
    $comment = trim((string) ($_POST['comment'] ?? ''));

    if ($postId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid post ID.'], 400);
    }
    if ($comment === '') {
        sendJson(['ok' => false, 'error' => 'Please write a comment.'], 400);
    }
    if (mb_strlen($comment) > 200) {
        sendJson(['ok' => false, 'error' => 'Comment must be 200 characters or fewer.'], 400);
    }

    $sel = $conn->prepare('SELECT user_id FROM posts WHERE id = ? LIMIT 1');
    $sel->bind_param('i', $postId);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();
    $sel->close();

    if (!$row) {
        sendJson(['ok' => false, 'error' => 'Post not found.'], 404);
    }
    if (!canAccessPostOwner($conn, $me, (int) $row['user_id'])) {
        sendJson(['ok' => false, 'error' => 'Not allowed to comment on this post.'], 403);
    }

    $ins = $conn->prepare('INSERT INTO post_comments (post_id, user_id, comment) VALUES (?, ?, ?)');
    $ins->bind_param('iis', $postId, $me, $comment);
    $ins->execute();
    $newCommentId = (int) $ins->insert_id;
    $ins->close();

    $avatarCol = hasAvatarColumn($conn) ? ', u.avatar_path' : '';
    $get = $conn->prepare(
        "SELECT c.id, c.user_id, c.comment, c.created_at, u.full_name, u.username{$avatarCol}
         FROM post_comments c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.id = ?
         LIMIT 1"
    );
    $get->bind_param('i', $newCommentId);
    $get->execute();
    $cRow = $get->get_result()->fetch_assoc();
    $get->close();

    $cnt = $conn->prepare('SELECT COUNT(*) AS cnt FROM post_comments WHERE post_id = ?');
    $cnt->bind_param('i', $postId);
    $cnt->execute();
    $commentCount = (int) ($cnt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $cnt->close();

    sendJson([
        'ok' => true,
        'comment_count' => $commentCount,
        'comment' => [
            'id' => (int) $cRow['id'],
            'user_id' => (int) $cRow['user_id'],
            'full_name' => (string) ($cRow['full_name'] !== '' ? $cRow['full_name'] : $cRow['username']),
            'username' => (string) $cRow['username'],
            'avatar_url' => getSafeAvatarUrl($cRow['avatar_path'] ?? null),
            'comment' => (string) $cRow['comment'],
            'time_ago' => 'Just now',
            'is_mine' => true,
        ],
    ]);
}

// ------------------------------------------------------------------
// DELETE_COMMENT: delete own comment only (POST + CSRF)
// ------------------------------------------------------------------
if ($action === 'delete_comment') {
    requirePostAndCsrf();
    $commentId = (int) ($_POST['comment_id'] ?? 0);
    if ($commentId <= 0) {
        sendJson(['ok' => false, 'error' => 'Invalid comment ID.'], 400);
    }

    $sel = $conn->prepare('SELECT post_id FROM post_comments WHERE id = ? AND user_id = ? LIMIT 1');
    $sel->bind_param('ii', $commentId, $me);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();
    $sel->close();

    if (!$row) {
        sendJson(['ok' => false, 'error' => 'Comment not found or not allowed.'], 404);
    }
    $postId = (int) $row['post_id'];

    $del = $conn->prepare('DELETE FROM post_comments WHERE id = ? AND user_id = ?');
    $del->bind_param('ii', $commentId, $me);
    $del->execute();
    $del->close();

    $cnt = $conn->prepare('SELECT COUNT(*) AS cnt FROM post_comments WHERE post_id = ?');
    $cnt->bind_param('i', $postId);
    $cnt->execute();
    $commentCount = (int) ($cnt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $cnt->close();

    sendJson(['ok' => true, 'post_id' => $postId, 'comment_count' => $commentCount]);
}

sendJson(['ok' => false, 'error' => 'Unknown action.'], 400);
