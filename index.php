<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';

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

// Format a MySQL timestamp as a short readable relative time
function timeAgo(string $datetime): string
{
    $timestamp = strtotime($datetime);
    if ($timestamp === false) {
        return '';
    }
    $diff = time() - $timestamp;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . 'm ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . 'h ago';
    }
    if ($diff < 604800) {
        return floor($diff / 86400) . 'd ago';
    }
    return date('M j', $timestamp);
}

$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$userId = (int) ($_SESSION['user_id'] ?? 0);

// Count total songs
$totalSongs = 0;
$countRes = $conn->query('SELECT COUNT(*) AS cnt FROM songs');
if ($countRes) {
    $totalSongs = (int) $countRes->fetch_assoc()['cnt'];
}

$totalPages = max(1, (int) ceil($totalSongs / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Fetch 20 songs for the current page
$songs = [];
$stmt = $conn->prepare(
    'SELECT id, title, artist, album, cover_path, audio_path, duration
     FROM songs
     ORDER BY title ASC
     LIMIT ? OFFSET ?'
);
$stmt->bind_param('ii', $perPage, $offset);
$stmt->execute();
$result = $stmt->get_result();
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

// Lookup map for songs playable from the right sidebar and overflow menus
$sidebarSongsMap = [];
$recentSongs = [];
$topSongs = [];

// Check whether the play_history table exists yet
$tableCheck = $conn->query("SHOW TABLES LIKE 'play_history'");
$hasPlayHistory = $tableCheck && $tableCheck->num_rows > 0;

if ($hasPlayHistory) {
    // Fetch Recently Played Songs (up to 15 unique songs, newest first)
    $recentStmt = $conn->prepare(
        'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
                MAX(ph.played_at) AS last_played_at
         FROM play_history ph
         INNER JOIN songs s ON s.id = ph.song_id
         WHERE ph.user_id = ?
         GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
         ORDER BY last_played_at DESC
         LIMIT 15'
    );
    $recentStmt->bind_param('i', $userId);
    $recentStmt->execute();
    $recentRes = $recentStmt->get_result();
    while ($row = $recentRes->fetch_assoc()) {
        $item = [
            'id'          => (int) $row['id'],
            'title'       => $row['title'],
            'artist'      => $row['artist'],
            'album'       => $row['album'] ?? '',
            'cover_url'   => !empty($row['cover_path']) ? encodeMediaUrl($row['cover_path']) : '',
            'audio_url'   => encodeMediaUrl($row['audio_path']),
            'duration'    => (int) $row['duration'],
            'duration_f'  => formatDuration((int) $row['duration']),
            'last_played' => timeAgo((string) $row['last_played_at']),
        ];
        $recentSongs[] = $item;
        $sidebarSongsMap[(string) $item['id']] = [
            'id'         => $item['id'],
            'title'      => $item['title'],
            'artist'     => $item['artist'],
            'album'      => $item['album'],
            'cover_url'  => $item['cover_url'],
            'audio_url'  => $item['audio_url'],
            'duration'   => $item['duration'],
            'duration_f' => $item['duration_f'],
        ];
    }
    $recentStmt->close();

    // Fetch Most Listened Songs (up to 15, ranked by real play count)
    $topStmt = $conn->prepare(
        'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration,
                COUNT(ph.id) AS play_count,
                MAX(ph.played_at) AS last_played_at
         FROM play_history ph
         INNER JOIN songs s ON s.id = ph.song_id
         WHERE ph.user_id = ?
         GROUP BY s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
         ORDER BY play_count DESC, last_played_at DESC
         LIMIT 15'
    );
    $topStmt->bind_param('i', $userId);
    $topStmt->execute();
    $topRes = $topStmt->get_result();
    while ($row = $topRes->fetch_assoc()) {
        $item = [
            'id'         => (int) $row['id'],
            'title'      => $row['title'],
            'artist'     => $row['artist'],
            'album'      => $row['album'] ?? '',
            'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl($row['cover_path']) : '',
            'audio_url'  => encodeMediaUrl($row['audio_path']),
            'duration'   => (int) $row['duration'],
            'duration_f' => formatDuration((int) $row['duration']),
            'play_count' => (int) $row['play_count'],
        ];
        $topSongs[] = $item;
        if (!isset($sidebarSongsMap[(string) $item['id']])) {
            $sidebarSongsMap[(string) $item['id']] = [
                'id'         => $item['id'],
                'title'      => $item['title'],
                'artist'     => $item['artist'],
                'album'      => $item['album'],
                'cover_url'  => $item['cover_url'],
                'audio_url'  => $item['audio_url'],
                'duration'   => $item['duration'],
                'duration_f' => $item['duration_f'],
            ];
        }
    }
    $topStmt->close();
}

// Fetch Recommended Playlist (5 random songs from the songs table on each refresh)
$recommendedSongs = [];
$recRes = $conn->query(
    'SELECT id, title, artist, album, cover_path, audio_path, duration
     FROM songs
     ORDER BY RAND()
     LIMIT 5'
);
if ($recRes) {
    while ($row = $recRes->fetch_assoc()) {
        $item = [
            'id'         => (int) $row['id'],
            'title'      => $row['title'],
            'artist'     => $row['artist'],
            'album'      => $row['album'] ?? '',
            'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl($row['cover_path']) : '',
            'audio_url'  => encodeMediaUrl($row['audio_path']),
            'duration'   => (int) $row['duration'],
            'duration_f' => formatDuration((int) $row['duration']),
        ];
        $recommendedSongs[] = $item;
        if (!isset($sidebarSongsMap[(string) $item['id']])) {
            $sidebarSongsMap[(string) $item['id']] = $item;
        }
    }
}

// Fetch Recommended Artists (up to 15 unique random artists on each refresh)
$recommendedArtists = [];
$artistRes = $conn->query(
    "SELECT artist,
            COUNT(*) AS song_count,
            MAX(NULLIF(cover_path, '')) AS cover_path
     FROM songs
     WHERE artist IS NOT NULL AND TRIM(artist) <> ''
     GROUP BY artist
     ORDER BY RAND()
     LIMIT 15"
);
if ($artistRes) {
    while ($row = $artistRes->fetch_assoc()) {
        $recommendedArtists[] = [
            'artist'     => $row['artist'],
            'song_count' => (int) $row['song_count'],
            'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl($row['cover_path']) : '',
        ];
    }
}
$artistInline = array_slice($recommendedArtists, 0, 5);

$recentInline = array_slice($recentSongs, 0, 5);
$topInline = array_slice($topSongs, 0, 5);

$displayName = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'User');
$displayUser = $_SESSION['username'] ?? '';

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1>Welcome back, <?php echo htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8'); ?></h1>
      <p>
        <span class="mono">@<?php echo htmlspecialchars($displayUser, ENT_QUOTES, 'UTF-8'); ?></span>
        &bull; <?php echo $totalSongs; ?> songs in your library
      </p>
    </div>
    <div class="eq" aria-hidden="true">
      <span style="height: 16px"></span><span style="height: 28px"></span>
      <span style="height: 20px"></span><span style="height: 32px"></span>
      <span style="height: 24px"></span><span style="height: 16px"></span>
    </div>
  </div>

  <div class="row g-4 g-xl-5 sec">
    <!-- Left column: Search bar + Existing paginated All Songs list -->
    <div class="col-12 col-lg-8">
      <div class="field mb-3">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          id="song-search-input"
          type="search"
          placeholder="Search by song name, artist, or album..."
          aria-label="Search songs by title, artist, or album"
          style="padding-right: 42px"
        />
        <button
          id="song-search-clear"
          type="button"
          class="btn btn-sm position-absolute top-50 end-0 translate-middle-y me-2 p-1 border-0 bg-transparent muted d-none"
          aria-label="Clear search"
        >
          <i class="bi bi-x-lg"></i>
        </button>
      </div>

      <div class="d-flex justify-content-between align-items-center sec-t">
        <h2 id="song-list-heading">All Songs</h2>
        <span id="song-list-meta" class="mono muted" data-default-text="Page <?php echo $page; ?> of <?php echo $totalPages; ?>">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
      </div>

      <div id="search-results" class="d-none"></div>

      <?php if (empty($songs)): ?>
        <div id="song-list" class="card-ms p-4 text-center muted">
          <p class="mb-2">No songs found in the database yet.</p>
          <a href="import-songs.php" class="btn-p btn-sm2">Import Local Songs</a>
        </div>
      <?php else: ?>
        <div id="song-list">
          <?php foreach ($songs as $index => $song): ?>
            <?php $rowNumber = $offset + $index + 1; ?>
            <div class="srow js-song-row" data-song-id="<?php echo $song['id']; ?>">
              <div class="s-main">
                <span class="s-idx"><?php echo $rowNumber; ?></span>
                <?php if ($song['cover_url'] !== ''): ?>
                  <span
                    class="cv cv44"
                    style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"
                  ></span>
                <?php else: ?>
                  <span class="cv cv44 a"></span>
                <?php endif; ?>
                <div class="s-txt">
                  <div class="s-title"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                  <div class="s-sub"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
              </div>
              <div class="s-end">
                <span class="d-none d-sm-inline"><?php echo $song['duration_f']; ?></span>
                <button
                  type="button"
                  class="btn-p btn-sm2 js-play-song"
                  data-song-index="<?php echo $index; ?>"
                  aria-label="Play <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                >
                  <i class="bi bi-play-fill"></i><span class="d-none d-sm-inline">Play</span>
                </button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
          <nav id="song-pagination" class="d-flex flex-wrap justify-content-center align-items-center gap-2 mt-4" aria-label="Song pagination">
            <?php if ($page > 1): ?>
              <a href="index.php?page=<?php echo $page - 1; ?>" class="btn-s btn-sm2">Previous</a>
            <?php endif; ?>

            <?php
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $page + 2);
            ?>
            <?php if ($startPage > 1): ?>
              <a href="index.php?page=1" class="btn-s btn-sm2">1</a>
              <?php if ($startPage > 2): ?>
                <span class="muted">&hellip;</span>
              <?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
              <a
                href="index.php?page=<?php echo $i; ?>"
                class="<?php echo $i === $page ? 'btn-p btn-sm2 btn-sage' : 'btn-s btn-sm2'; ?>"
              ><?php echo $i; ?></a>
            <?php endfor; ?>

            <?php if ($endPage < $totalPages): ?>
              <?php if ($endPage < $totalPages - 1): ?>
                <span class="muted">&hellip;</span>
              <?php endif; ?>
              <a href="index.php?page=<?php echo $totalPages; ?>" class="btn-s btn-sm2"><?php echo $totalPages; ?></a>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
              <a href="index.php?page=<?php echo $page + 1; ?>" class="btn-s btn-sm2">Next</a>
            <?php endif; ?>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- Right column: Recently Played Songs & Most Listened Songs -->
    <aside class="col-12 col-lg-4 d-flex flex-column gap-4">
      <?php if (!$hasPlayHistory): ?>
        <div class="alert alert-warning py-2 px-3 small mb-0" role="alert">
          The <code>play_history</code> table is missing. Import
          <code>database/play_history.sql</code> in phpMyAdmin to enable Recently Played and Most Listened tracking.
        </div>
      <?php endif; ?>
      <!-- 1. Recently Played Songs -->
      <section class="card-ms p-3 p-md-4" aria-labelledby="recent-songs-heading">
        <div class="d-flex justify-content-between align-items-center mb-3 position-relative">
          <h2 id="recent-songs-heading" class="mb-0" style="font-size: 18px">Recently Played Songs</h2>
          <button
            type="button"
            class="btn-s btn-sm2 js-overflow-toggle"
            aria-expanded="false"
            aria-controls="recent-overflow"
            aria-label="Show all recently played songs"
          >
            <i class="bi bi-three-dots-vertical"></i>
          </button>
          <div id="recent-overflow" class="overflow-panel d-none" role="menu" aria-label="Recently played songs menu">
            <div class="d-flex justify-content-between align-items-center px-2 pb-2 mb-2 border-bottom" style="border-color: var(--line) !important">
              <span class="lbl muted">Recently Played</span>
              <span class="mono muted"><?php echo count($recentSongs); ?> tracks</span>
            </div>
            <?php if (empty($recentSongs)): ?>
              <p class="muted small px-2 py-3 mb-0 text-center">Play a song to see your recently played tracks here.</p>
            <?php else: ?>
              <?php foreach ($recentSongs as $song): ?>
                <div
                  class="srow js-sidebar-play js-song-row mb-1"
                  data-song-id="<?php echo $song['id']; ?>"
                  role="menuitem"
                  tabindex="0"
                >
                  <div class="s-main gap-2">
                    <?php if ($song['cover_url'] !== ''): ?>
                      <span
                        class="cv cv40"
                        style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"
                      ></span>
                    <?php else: ?>
                      <span class="cv cv40 b"></span>
                    <?php endif; ?>
                    <div class="s-txt">
                      <div class="s-title" style="font-size: 14px; line-height: 18px"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                      <div class="s-sub"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?><?php echo $song['last_played'] !== '' ? ' &bull; ' . htmlspecialchars($song['last_played'], ENT_QUOTES, 'UTF-8') : ''; ?></div>
                    </div>
                  </div>
                  <div class="s-end">
                    <span><?php echo $song['duration_f']; ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <?php if (empty($recentInline)): ?>
          <p class="muted small mb-0">Play a song to see your recently played tracks here.</p>
        <?php else: ?>
          <?php foreach ($recentInline as $song): ?>
            <div
              class="srow js-sidebar-play js-song-row"
              data-song-id="<?php echo $song['id']; ?>"
              role="button"
              tabindex="0"
              aria-label="Play <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
            >
              <div class="s-main gap-2">
                <?php if ($song['cover_url'] !== ''): ?>
                  <span
                    class="cv cv40"
                    style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"
                  ></span>
                <?php else: ?>
                  <span class="cv cv40 b"></span>
                <?php endif; ?>
                <div class="s-txt">
                  <div class="s-title" style="font-size: 14px; line-height: 18px"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                  <div class="s-sub"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?><?php echo $song['last_played'] !== '' ? ' &bull; ' . htmlspecialchars($song['last_played'], ENT_QUOTES, 'UTF-8') : ''; ?></div>
                </div>
              </div>
              <div class="s-end">
                <span><?php echo $song['duration_f']; ?></span>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>

      <!-- 2. Most Listened Songs -->
      <section class="card-ms p-3 p-md-4" aria-labelledby="top-songs-heading">
        <div class="d-flex justify-content-between align-items-center mb-3 position-relative">
          <h2 id="top-songs-heading" class="mb-0" style="font-size: 18px">Most Listened Songs</h2>
          <button
            type="button"
            class="btn-s btn-sm2 js-overflow-toggle"
            aria-expanded="false"
            aria-controls="top-overflow"
            aria-label="Show all most listened songs"
          >
            <i class="bi bi-three-dots-vertical"></i>
          </button>
          <div id="top-overflow" class="overflow-panel d-none" role="menu" aria-label="Most listened songs menu">
            <div class="d-flex justify-content-between align-items-center px-2 pb-2 mb-2 border-bottom" style="border-color: var(--line) !important">
              <span class="lbl muted">Most Listened</span>
              <span class="mono muted"><?php echo count($topSongs); ?> tracks</span>
            </div>
            <?php if (empty($topSongs)): ?>
              <p class="muted small px-2 py-3 mb-0 text-center">No listening history yet. Start playing songs!</p>
            <?php else: ?>
              <?php foreach ($topSongs as $idx => $song): ?>
                <div
                  class="srow js-sidebar-play js-song-row mb-1"
                  data-song-id="<?php echo $song['id']; ?>"
                  role="menuitem"
                  tabindex="0"
                >
                  <div class="s-main gap-2">
                    <span class="s-idx"><?php echo $idx + 1; ?></span>
                    <?php if ($song['cover_url'] !== ''): ?>
                      <span
                        class="cv cv40"
                        style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"
                      ></span>
                    <?php else: ?>
                      <span class="cv cv40 c"></span>
                    <?php endif; ?>
                    <div class="s-txt">
                      <div class="s-title" style="font-size: 14px; line-height: 18px"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                      <div class="s-sub"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                  </div>
                  <div class="s-end">
                    <span class="c-sage"><?php echo $song['play_count']; ?> <?php echo $song['play_count'] === 1 ? 'play' : 'plays'; ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <?php if (empty($topInline)): ?>
          <p class="muted small mb-0">No listening history yet. Start playing songs!</p>
        <?php else: ?>
          <?php foreach ($topInline as $idx => $song): ?>
            <div
              class="srow js-sidebar-play js-song-row"
              data-song-id="<?php echo $song['id']; ?>"
              role="button"
              tabindex="0"
              aria-label="Play <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
            >
              <div class="s-main gap-2">
                <span class="s-idx"><?php echo $idx + 1; ?></span>
                <?php if ($song['cover_url'] !== ''): ?>
                  <span
                    class="cv cv40"
                    style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"
                  ></span>
                <?php else: ?>
                  <span class="cv cv40 c"></span>
                <?php endif; ?>
                <div class="s-txt">
                  <div class="s-title" style="font-size: 14px; line-height: 18px"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                  <div class="s-sub"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
              </div>
              <div class="s-end">
                <span class="c-sage"><?php echo $song['play_count']; ?> <?php echo $song['play_count'] === 1 ? 'play' : 'plays'; ?></span>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>

      <!-- 3. Recommended Playlist (random songs on each refresh) -->
      <section class="card-ms p-3 p-md-4" aria-labelledby="recommended-songs-heading">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 id="recommended-songs-heading" class="mb-0" style="font-size: 18px">Recommended Playlist</h2>
          <span class="mono muted">Random</span>
        </div>

        <?php if (empty($recommendedSongs)): ?>
          <p class="muted small mb-0">No songs available yet.</p>
        <?php else: ?>
          <?php foreach ($recommendedSongs as $song): ?>
            <div
              class="srow js-sidebar-play js-song-row"
              data-song-id="<?php echo $song['id']; ?>"
            >
              <div class="s-main gap-2">
                <?php if ($song['cover_url'] !== ''): ?>
                  <span
                    class="cv cv40"
                    style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"
                  ></span>
                <?php else: ?>
                  <span class="cv cv40 d"></span>
                <?php endif; ?>
                <div class="s-txt">
                  <div class="s-title" style="font-size: 14px; line-height: 18px"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                  <div class="s-sub"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
              </div>
              <div class="s-end">
                <button
                  type="button"
                  class="btn-p btn-sm2 js-sidebar-play-btn"
                  data-song-id="<?php echo $song['id']; ?>"
                  aria-label="Play <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                >
                  <i class="bi bi-play-fill"></i>
                </button>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>

      <!-- 4. Recommended Artists (random unique artists on each refresh) -->
      <section class="card-ms p-3 p-md-4" aria-labelledby="recommended-artists-heading">
        <div class="d-flex justify-content-between align-items-center mb-3 position-relative">
          <h2 id="recommended-artists-heading" class="mb-0" style="font-size: 18px">Recommended Artists</h2>
          <button
            type="button"
            class="btn-s btn-sm2 js-overflow-toggle"
            aria-expanded="false"
            aria-controls="artists-overflow"
            aria-label="Show more recommended artists"
          >
            <i class="bi bi-three-dots-vertical"></i>
          </button>
          <div id="artists-overflow" class="overflow-panel d-none" role="menu" aria-label="Recommended artists menu">
            <div class="d-flex justify-content-between align-items-center px-2 pb-2 mb-2 border-bottom" style="border-color: var(--line) !important">
              <span class="lbl muted">Recommended Artists</span>
              <span class="mono muted"><?php echo count($recommendedArtists); ?> artists</span>
            </div>
            <?php if (empty($recommendedArtists)): ?>
              <p class="muted small px-2 py-3 mb-0 text-center">No artists available yet.</p>
            <?php else: ?>
              <?php foreach ($recommendedArtists as $artistItem): ?>
                <div
                  class="srow js-artist-item js-sidebar-play mb-1"
                  data-artist="<?php echo htmlspecialchars($artistItem['artist'], ENT_QUOTES, 'UTF-8'); ?>"
                  role="menuitem"
                  tabindex="0"
                >
                  <div class="s-main gap-2">
                    <?php if ($artistItem['cover_url'] !== ''): ?>
                      <span
                        class="cv cv40 round"
                        style="background-image: url('<?php echo htmlspecialchars($artistItem['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"
                      ></span>
                    <?php else: ?>
                      <span class="cv cv40 round c"></span>
                    <?php endif; ?>
                    <div class="s-txt">
                      <div class="s-title" style="font-size: 14px; line-height: 18px"><?php echo htmlspecialchars($artistItem['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                      <div class="s-sub"><?php echo $artistItem['song_count']; ?> <?php echo $artistItem['song_count'] === 1 ? 'song' : 'songs'; ?></div>
                    </div>
                  </div>
                  <div class="s-end">
                    <i class="bi bi-chevron-right muted"></i>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <?php if (empty($artistInline)): ?>
          <p class="muted small mb-0">No artists available yet.</p>
        <?php else: ?>
          <?php foreach ($artistInline as $artistItem): ?>
            <div
              class="srow js-artist-item js-sidebar-play"
              data-artist="<?php echo htmlspecialchars($artistItem['artist'], ENT_QUOTES, 'UTF-8'); ?>"
              role="button"
              tabindex="0"
              aria-label="View songs by <?php echo htmlspecialchars($artistItem['artist'], ENT_QUOTES, 'UTF-8'); ?>"
            >
              <div class="s-main gap-2">
                <?php if ($artistItem['cover_url'] !== ''): ?>
                  <span
                    class="cv cv40 round"
                    style="background-image: url('<?php echo htmlspecialchars($artistItem['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"
                  ></span>
                <?php else: ?>
                  <span class="cv cv40 round c"></span>
                <?php endif; ?>
                <div class="s-txt">
                  <div class="s-title" style="font-size: 14px; line-height: 18px"><?php echo htmlspecialchars($artistItem['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                  <div class="s-sub"><?php echo $artistItem['song_count']; ?> <?php echo $artistItem['song_count'] === 1 ? 'song' : 'songs'; ?></div>
                </div>
              </div>
              <div class="s-end">
                <i class="bi bi-chevron-right muted"></i>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>
    </aside>
  </div>

  <script id="page-songs-data" type="application/json"><?php
    echo json_encode($songs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
  ?></script>
  <script id="sidebar-songs-data" type="application/json"><?php
    echo json_encode($sidebarSongsMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
  ?></script>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
