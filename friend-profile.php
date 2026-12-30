<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/avatar.php';

// Encode each folder/file name safely for spaces, Tamil text, and special characters
function encodeMediaUrl(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    $encoded = array_map('rawurlencode', $parts);
    return implode('/', $encoded);
}

// Format seconds as m:ss (example: 222 -> 3:42)
function formatDuration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0:00';
    }
    $mins = floor($seconds / 60);
    $secs = $seconds % 60;
    return $mins . ':' . str_pad((string) $secs, 2, '0', STR_PAD_LEFT);
}

// Format timestamp as short relative time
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

// Build up to 2 uppercase initials from name or username
function getInitials(string $fullName, string $username): string
{
    $source = trim($fullName !== '' ? $fullName : $username);
    if ($source === '') {
        return '?';
    }
    $parts = preg_split('/\s+/', $source);
    if (is_array($parts) && count($parts) >= 2) {
        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return mb_strtoupper(mb_substr($source, 0, 2));
}

// Map a song row and store it in the player lookup map
function registerSong(array $row, array &$songsMap): array
{
    $dur = (int) ($row['duration'] ?? 0);
    $song = [
        'id'         => (int) $row['id'],
        'title'      => (string) $row['title'],
        'artist'     => (string) $row['artist'],
        'album'      => (string) ($row['album'] ?? ''),
        'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
        'audio_url'  => encodeMediaUrl((string) $row['audio_path']),
        'duration'   => $dur,
        'duration_f' => formatDuration($dur),
    ];
    if (!isset($songsMap[(string) $song['id']])) {
        $songsMap[(string) $song['id']] = $song;
    }
    return $song;
}

$me = (int) ($_SESSION['user_id'] ?? 0);
$friendId = (int) ($_GET['id'] ?? 0);
$canView = false;
$friend = null;

// Verify accepted friendship in either direction BEFORE loading any user data
if ($friendId > 0 && $friendId !== $me) {
    $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
    if ($hasFriendships) {
        $chk = $conn->prepare(
            "SELECT id FROM friendships
             WHERE status = 'accepted'
               AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
             LIMIT 1"
        );
        $chk->bind_param('iiii', $me, $friendId, $friendId, $me);
        $chk->execute();
        $chk->store_result();
        $isFriend = $chk->num_rows > 0;
        $chk->close();

        if ($isFriend) {
            $hasShowLikedCol = ($r = $conn->query("SHOW COLUMNS FROM users LIKE 'show_liked_songs'")) && $r->num_rows > 0;
            $hasAvatarCol = hasAvatarColumn($conn);
            $userFields = 'id, full_name, username';
            if ($hasAvatarCol) {
                $userFields .= ', avatar_path';
            }
            if ($hasShowLikedCol) {
                $userFields .= ', show_liked_songs';
            }
            // Fetch only public profile fields (never email or password)
            $uStmt = $conn->prepare("SELECT {$userFields} FROM users WHERE id = ? LIMIT 1");
            $uStmt->bind_param('i', $friendId);
            $uStmt->execute();
            $friend = $uStmt->get_result()->fetch_assoc();
            $uStmt->close();
            $canView = ($friend !== null);
        }
    }
}

$publicPlaylists = [];
$recentSongs = [];
$likedSongs = [];
$likedHiddenByPrivacy = false;
$sidebarSongsMap = [];

// Load friend's read-only data ONLY if friendship check passed
if ($canView) {
    $hasHiddenSongs = ($r = $conn->query("SHOW TABLES LIKE 'hidden_songs'")) && $r->num_rows > 0;
    $hasLhf = ($r = $conn->query("SHOW TABLES LIKE 'liked_hidden_friends'")) && $r->num_rows > 0;

    // 1. Public playlists only (NOT affected by hidden_songs or liked privacy)
    $hasPlaylists = ($r = $conn->query("SHOW TABLES LIKE 'playlists'")) && $r->num_rows > 0;
    $hasPlaylistSongs = ($r = $conn->query("SHOW TABLES LIKE 'playlist_songs'")) && $r->num_rows > 0;
    if ($hasPlaylists && $hasPlaylistSongs) {
        $pStmt = $conn->prepare(
            "SELECT id, name, created_at
             FROM playlists
             WHERE user_id = ? AND visibility = 'public'
             ORDER BY created_at DESC, id DESC"
        );
        $pStmt->bind_param('i', $friendId);
        $pStmt->execute();
        $pRes = $pStmt->get_result();

        $psStmt = $conn->prepare(
            'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
             FROM playlist_songs ps
             INNER JOIN songs s ON s.id = ps.song_id
             WHERE ps.playlist_id = ?
             ORDER BY ps.added_at ASC, ps.id ASC'
        );

        while ($pRow = $pRes->fetch_assoc()) {
            $pid = (int) $pRow['id'];
            $songs = [];
            $psStmt->bind_param('i', $pid);
            $psStmt->execute();
            $sRes = $psStmt->get_result();
            while ($sRow = $sRes->fetch_assoc()) {
                $songs[] = registerSong($sRow, $sidebarSongsMap);
            }
            $publicPlaylists[] = [
                'id'         => $pid,
                'name'       => (string) $pRow['name'],
                'created_at' => date('M j, Y', strtotime((string) $pRow['created_at'])),
                'songs'      => $songs,
            ];
        }
        $psStmt->close();
        $pStmt->close();
    }

    // 2. Recently played: latest 15 unique songs, excluding owner's hidden_songs
    $hasPlayHistory = ($r = $conn->query("SHOW TABLES LIKE 'play_history'")) && $r->num_rows > 0;
    if ($hasPlayHistory) {
        $recentSql = $hasHiddenSongs
            ? 'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
                      MAX(ph.played_at) AS last_played_at
               FROM play_history ph
               INNER JOIN songs s ON s.id = ph.song_id
               LEFT JOIN hidden_songs hs ON hs.user_id = ph.user_id AND hs.song_id = ph.song_id
               WHERE ph.user_id = ? AND hs.song_id IS NULL
               GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
               ORDER BY last_played_at DESC
               LIMIT 15'
            : 'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
                      MAX(ph.played_at) AS last_played_at
               FROM play_history ph
               INNER JOIN songs s ON s.id = ph.song_id
               WHERE ph.user_id = ?
               GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
               ORDER BY last_played_at DESC
               LIMIT 15';
        $rStmt = $conn->prepare($recentSql);
        $rStmt->bind_param('i', $friendId);
        $rStmt->execute();
        $rRes = $rStmt->get_result();
        while ($row = $rRes->fetch_assoc()) {
            $song = registerSong($row, $sidebarSongsMap);
            $song['last_played'] = timeAgo((string) $row['last_played_at']);
            $recentSongs[] = $song;
        }
        $rStmt->close();
    }

    // 3. Liked songs: enforce global switch, per-friend hide, and per-song hide in PHP
    $ownerShowsAll = !isset($friend['show_liked_songs']) || ((int) $friend['show_liked_songs'] === 1);
    $hiddenFromMe = false;
    if ($hasLhf) {
        $hfChk = $conn->prepare('SELECT 1 FROM liked_hidden_friends WHERE user_id = ? AND friend_id = ? LIMIT 1');
        $hfChk->bind_param('ii', $friendId, $me);
        $hfChk->execute();
        $hfChk->store_result();
        $hiddenFromMe = $hfChk->num_rows > 0;
        $hfChk->close();
    }

    if (!$ownerShowsAll || $hiddenFromMe) {
        $likedHiddenByPrivacy = true;
    } else {
        $hasLikes = ($r = $conn->query("SHOW TABLES LIKE 'liked_songs'")) && $r->num_rows > 0;
        if ($hasLikes) {
            $likedSql = $hasHiddenSongs
                ? 'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
                   FROM liked_songs l
                   INNER JOIN songs s ON s.id = l.song_id
                   LEFT JOIN hidden_songs hs ON hs.user_id = l.user_id AND hs.song_id = l.song_id
                   WHERE l.user_id = ? AND hs.song_id IS NULL
                   ORDER BY l.created_at DESC, l.id DESC'
                : 'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
                   FROM liked_songs l
                   INNER JOIN songs s ON s.id = l.song_id
                   WHERE l.user_id = ?
                   ORDER BY l.created_at DESC, l.id DESC';
            $lStmt = $conn->prepare($likedSql);
            $lStmt->bind_param('i', $friendId);
            $lStmt->execute();
            $lRes = $lStmt->get_result();
            while ($row = $lRes->fetch_assoc()) {
                $likedSongs[] = registerSong($row, $sidebarSongsMap);
            }
            $lStmt->close();
        }
    }
}

$pageTitle = $canView ? ('@' . $friend['username']) : 'Profile Not Available';
$activePage = 'friends.php';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="pt-3 mb-2">
    <a href="friends.php" class="muted d-inline-flex align-items-center gap-2 lbl" style="font-size: 14px">
      <i class="bi bi-arrow-left"></i>Back to Friends
    </a>
  </div>

  <?php if (!$canView): ?>
    <div class="card-ms p-5 text-center my-4">
      <i class="bi bi-lock muted d-block mb-3" style="font-size: 36px"></i>
      <h1 class="h2 mb-2">Profile not available</h1>
      <p class="muted mb-4">You can only view profiles of accepted friends.</p>
      <a href="friends.php" class="btn-p btn-sm2">Go to Friends</a>
    </div>
  <?php else: ?>
    <!-- Profile Header (initials, full name, @username only) -->
    <div class="page-head">
      <div class="d-flex align-items-center gap-3">
        <?php echo renderAvatar($friend['avatar_path'] ?? null, (string) $friend['full_name'], (string) $friend['username'], 'av l58 sage'); ?>
        <div>
          <h1><?php echo htmlspecialchars((string) $friend['full_name'], ENT_QUOTES, 'UTF-8'); ?></h1>
          <p class="mono mt-1">@<?php echo htmlspecialchars((string) $friend['username'], ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
      </div>
    </div>

    <!-- Section 1: Public Playlists (expandable) -->
    <section class="sec">
      <div class="d-flex justify-content-between align-items-center sec-t">
        <h2>Public Playlists</h2>
        <span class="mono muted"><?php echo count($publicPlaylists); ?></span>
      </div>

      <?php if (empty($publicPlaylists)): ?>
        <div class="card-ms p-4 text-center muted small">
          No public playlists yet.
        </div>
      <?php else: ?>
        <div class="d-flex flex-column gap-3">
          <?php foreach ($publicPlaylists as $pl): ?>
            <div class="card-ms p-3">
              <div
                class="d-flex justify-content-between align-items-center gap-3 js-fp-pl-toggle"
                role="button"
                tabindex="0"
                aria-expanded="false"
                aria-controls="fp-pl-<?php echo $pl['id']; ?>"
                style="cursor: pointer"
              >
                <div style="min-width: 0">
                  <div class="s-title text-truncate"><?php echo htmlspecialchars($pl['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                  <div class="s-sub">
                    <?php echo count($pl['songs']); ?> <?php echo count($pl['songs']) === 1 ? 'song' : 'songs'; ?>
                    &bull; <?php echo htmlspecialchars($pl['created_at'], ENT_QUOTES, 'UTF-8'); ?>
                  </div>
                </div>
                <i class="bi bi-chevron-down muted js-fp-pl-chevron flex-shrink-0"></i>
              </div>

              <div id="fp-pl-<?php echo $pl['id']; ?>" class="mt-3 pt-2 border-top d-none" style="border-color: var(--line) !important">
                <?php if (empty($pl['songs'])): ?>
                  <p class="muted small mb-0">This playlist has no songs yet.</p>
                <?php else: ?>
                  <?php foreach ($pl['songs'] as $idx => $song): ?>
                    <div
                      class="srow js-sidebar-play js-song-row"
                      data-song-id="<?php echo $song['id']; ?>"
                      role="button"
                      tabindex="0"
                    >
                      <div class="s-main">
                        <span class="s-idx"><?php echo $idx + 1; ?></span>
                        <?php if ($song['cover_url'] !== ''): ?>
                          <span class="cv cv44" style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"></span>
                        <?php else: ?>
                          <span class="cv cv44 a"></span>
                        <?php endif; ?>
                        <div class="s-txt">
                          <div class="s-title"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                          <div class="s-sub"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                      </div>
                      <div class="s-end">
                        <span class="d-none d-sm-inline"><?php echo htmlspecialchars($song['duration_f'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <button
                          type="button"
                          class="ms-row-play-btn js-sidebar-play-btn"
                          data-song-id="<?php echo $song['id']; ?>"
                          data-song-title="<?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                          aria-label="Play <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                        >
                          <i class="bi bi-play-fill"></i>
                        </button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- Section 2: Recently Played (latest 15 unique songs) -->
    <section class="sec">
      <div class="d-flex justify-content-between align-items-center sec-t">
        <h2>Recently Played</h2>
        <span class="mono muted"><?php echo count($recentSongs); ?></span>
      </div>

      <?php if (empty($recentSongs)): ?>
        <div class="card-ms p-4 text-center muted small">
          No recently played songs yet.
        </div>
      <?php else: ?>
        <div class="card-ms p-2">
          <?php foreach ($recentSongs as $idx => $song): ?>
            <div
              class="srow js-sidebar-play js-song-row"
              data-song-id="<?php echo $song['id']; ?>"
              role="button"
              tabindex="0"
            >
              <div class="s-main">
                <span class="s-idx"><?php echo $idx + 1; ?></span>
                <?php if ($song['cover_url'] !== ''): ?>
                  <span class="cv cv44" style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"></span>
                <?php else: ?>
                  <span class="cv cv44 b"></span>
                <?php endif; ?>
                <div class="s-txt">
                  <div class="s-title"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                  <div class="s-sub">
                    <?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php if ($song['last_played'] !== ''): ?>
                      &bull; <?php echo htmlspecialchars($song['last_played'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
              <div class="s-end">
                <span class="d-none d-sm-inline"><?php echo htmlspecialchars($song['duration_f'], ENT_QUOTES, 'UTF-8'); ?></span>
                <button
                  type="button"
                  class="ms-row-play-btn js-sidebar-play-btn"
                  data-song-id="<?php echo $song['id']; ?>"
                  data-song-title="<?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                  aria-label="Play <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                >
                  <i class="bi bi-play-fill"></i>
                </button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- Section 3: Liked Songs (newest first, respects privacy) -->
    <section class="sec">
      <div class="d-flex justify-content-between align-items-center sec-t">
        <h2>Liked Songs</h2>
        <?php if (!$likedHiddenByPrivacy): ?>
          <span class="mono muted"><?php echo count($likedSongs); ?></span>
        <?php endif; ?>
      </div>

      <?php if ($likedHiddenByPrivacy): ?>
        <div class="card-ms p-4 text-center muted small">
          <i class="bi bi-eye-slash me-1"></i>Liked songs are hidden
        </div>
      <?php elseif (empty($likedSongs)): ?>
        <div class="card-ms p-4 text-center muted small">
          No liked songs yet.
        </div>
      <?php else: ?>
        <div class="card-ms p-2">
          <?php foreach ($likedSongs as $idx => $song): ?>
            <div
              class="srow js-sidebar-play js-song-row"
              data-song-id="<?php echo $song['id']; ?>"
              role="button"
              tabindex="0"
            >
              <div class="s-main">
                <span class="s-idx"><?php echo $idx + 1; ?></span>
                <?php if ($song['cover_url'] !== ''): ?>
                  <span class="cv cv44" style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"></span>
                <?php else: ?>
                  <span class="cv cv44 c"></span>
                <?php endif; ?>
                <div class="s-txt">
                  <div class="s-title"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                  <div class="s-sub"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
              </div>
              <div class="s-end">
                <span class="d-none d-sm-inline"><?php echo htmlspecialchars($song['duration_f'], ENT_QUOTES, 'UTF-8'); ?></span>
                <button
                  type="button"
                  class="ms-row-play-btn js-sidebar-play-btn"
                  data-song-id="<?php echo $song['id']; ?>"
                  data-song-title="<?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                  aria-label="Play <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                >
                  <i class="bi bi-play-fill"></i>
                </button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- Song lookup map reused by the existing assets/js/player.js -->
    <script id="sidebar-songs-data" type="application/json"><?php
      echo json_encode($sidebarSongsMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    ?></script>

    <!-- Expand/collapse public playlists -->
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        function togglePlaylist(header) {
          var targetId = header.getAttribute('aria-controls');
          var body = targetId ? document.getElementById(targetId) : null;
          var icon = header.querySelector('.js-fp-pl-chevron');
          if (!body) return;
          var isHidden = body.classList.contains('d-none');
          body.classList.toggle('d-none', !isHidden);
          header.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
          if (icon) {
            icon.className = isHidden
              ? 'bi bi-chevron-up muted js-fp-pl-chevron flex-shrink-0'
              : 'bi bi-chevron-down muted js-fp-pl-chevron flex-shrink-0';
          }
        }

        document.querySelectorAll('.js-fp-pl-toggle').forEach(function (header) {
          header.addEventListener('click', function () { togglePlaylist(header); });
          header.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
              e.preventDefault();
              togglePlaylist(header);
            }
          });
        });
      });
    </script>
  <?php endif; ?>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
