<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/moods.php';

// Encode path segments safely for spaces, Tamil text, and special characters
function encodeMediaUrl(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    return implode('/', array_map('rawurlencode', $parts));
}

function formatDuration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0:00';
    }
    return floor($seconds / 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
}

$me = (int) ($_SESSION['user_id'] ?? 0);
$allowedMoods = getAllowedMoods();
$selectedMood = normalizeMood((string) ($_GET['mood'] ?? 'Happy')) ?? 'Happy';
$hasMoods = hasMoodsTable($conn);

$moodCounts = array_fill_keys($allowedMoods, 0);
$songs = [];

if ($hasMoods && $me > 0) {
    // Count songs per mood for the logged-in user
    $cntStmt = $conn->prepare(
        'SELECT mood, COUNT(*) AS cnt
         FROM song_moods
         WHERE user_id = ?
         GROUP BY mood'
    );
    $cntStmt->bind_param('i', $me);
    $cntStmt->execute();
    $cntRes = $cntStmt->get_result();
    while ($cRow = $cntRes->fetch_assoc()) {
        $m = (string) $cRow['mood'];
        if (isset($moodCounts[$m])) {
            $moodCounts[$m] = (int) $cRow['cnt'];
        }
    }
    $cntStmt->close();

    // Load songs tagged with the selected mood (private to the logged-in user)
    $stmt = $conn->prepare(
        'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
         FROM song_moods sm
         INNER JOIN songs s ON s.id = sm.song_id
         WHERE sm.user_id = ? AND sm.mood = ?
         ORDER BY s.title ASC, s.id ASC'
    );
    $stmt->bind_param('is', $me, $selectedMood);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $dur = (int) ($row['duration'] ?? 0);
        $songs[] = [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
            'artist' => (string) $row['artist'],
            'album' => (string) ($row['album'] ?? ''),
            'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
            'audio_url' => encodeMediaUrl((string) $row['audio_path']),
            'duration' => $dur,
            'duration_f' => formatDuration($dur),
        ];
    }
    $stmt->close();
}

$pageTitle = $selectedMood . ' Mood';
$activePage = 'mood.php';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1><i class="bi <?php echo getMoodIcon($selectedMood); ?> me-2 c-sage"></i><?php echo htmlspecialchars($selectedMood, ENT_QUOTES, 'UTF-8'); ?></h1>
      <p>Your private <?php echo htmlspecialchars(strtolower($selectedMood), ENT_QUOTES, 'UTF-8'); ?> songs playlist.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <?php if (!empty($songs)): ?>
        <button id="mood-play-all" type="button" class="btn-p">
          <i class="bi bi-play-fill"></i>Play All
        </button>
        <button id="mood-shuffle" type="button" class="btn-s">
          <i class="bi bi-shuffle"></i>Shuffle
        </button>
      <?php endif; ?>
      <a href="mood-tag.php?mood=<?php echo rawurlencode($selectedMood); ?>" class="btn-s">
        <i class="bi bi-tags"></i>Tag Songs
      </a>
    </div>
  </div>

  <!-- Mood Chips -->
  <div class="chips mb-4" role="tablist" aria-label="Choose a mood">
    <?php foreach ($allowedMoods as $mName): ?>
      <a
        href="mood.php?mood=<?php echo rawurlencode($mName); ?>"
        class="<?php echo $mName === $selectedMood ? 'on' : ''; ?>"
        role="tab"
        aria-selected="<?php echo $mName === $selectedMood ? 'true' : 'false'; ?>"
      >
        <i class="bi <?php echo getMoodIcon($mName); ?> me-1"></i><?php echo htmlspecialchars($mName, ENT_QUOTES, 'UTF-8'); ?>
        <span class="mono ms-1" style="opacity: 0.75"><?php echo (int) $moodCounts[$mName]; ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (!$hasMoods): ?>
    <div class="card-ms p-4 text-center">
      <h2 class="mb-2" style="font-size: 18px">Mood &amp; Emotion is not ready yet</h2>
      <p class="s-sub mb-0">Import <code>database/song_moods.sql</code> in phpMyAdmin to enable mood playlists.</p>
    </div>
  <?php elseif (empty($songs)): ?>
    <div class="card-ms p-5 text-center">
      <i class="bi <?php echo getMoodIcon($selectedMood); ?> muted d-block mb-3" style="font-size: 36px"></i>
      <h2 class="h2 mb-2">No <?php echo htmlspecialchars($selectedMood, ENT_QUOTES, 'UTF-8'); ?> songs yet</h2>
      <p class="muted mb-4">Tag some songs as <?php echo htmlspecialchars($selectedMood, ENT_QUOTES, 'UTF-8'); ?> to build this mood mix.</p>
      <a href="mood-tag.php?mood=<?php echo rawurlencode($selectedMood); ?>" class="btn-p">
        <i class="bi bi-tags"></i>Tag Songs
      </a>
    </div>
  <?php else: ?>
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h2 class="mb-0" style="font-size: 18px">Songs (<?php echo count($songs); ?>)</h2>
      <span class="s-sub">Click any song to play</span>
    </div>

    <div class="card-ms p-2 p-sm-3">
      <?php foreach ($songs as $idx => $song): ?>
        <div
          class="srow js-mood-song-row js-song-row"
          data-song-id="<?php echo $song['id']; ?>"
          data-index="<?php echo $idx; ?>"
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
              class="ms-row-play-btn js-mood-play-btn js-row-play-btn"
              data-song-id="<?php echo $song['id']; ?>"
              data-index="<?php echo $idx; ?>"
              data-song-title="<?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
              aria-label="Play <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
            >
              <i class="bi bi-play-fill"></i>
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <script id="page-songs-data" type="application/json"><?php echo json_encode($songs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        var dataEl = document.getElementById('page-songs-data');
        var moodSongs = [];
        if (dataEl) {
          try { moodSongs = JSON.parse(dataEl.textContent) || []; } catch (e) { moodSongs = []; }
        }

        function playQueue(list, startIndex) {
          if (!window.musicSpotPlayer || !list.length) return;
          window.musicSpotPlayer.setSongs(list);
          window.musicSpotPlayer.playSong(list[startIndex || 0]);
        }

        // Round icon-only Play/Pause button on each mood song row (does not navigate)
        document.querySelectorAll('.js-mood-play-btn').forEach(function (btn) {
          btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var idx = Number(btn.getAttribute('data-index') || 0);
            var song = moodSongs[idx];
            if (!song || !window.musicSpotPlayer) return;
            var cur = window.musicSpotPlayer.getCurrentSong ? window.musicSpotPlayer.getCurrentSong() : null;
            if (cur && Number(cur.id) === Number(song.id) && typeof window.musicSpotPlayer.togglePlay === 'function') {
              window.musicSpotPlayer.togglePlay();
            } else {
              playQueue(moodSongs, idx);
            }
          });
        });

        // Click song row body to play & open song-details.php (queues instead inside a group room)
        document.querySelectorAll('.js-mood-song-row').forEach(function (row) {
          row.style.cursor = 'pointer';
          function openRow() {
            var idx = Number(row.getAttribute('data-index') || 0);
            var song = moodSongs[idx];
            if (!song) return;
            if (window.musicSpotPlayer && typeof window.musicSpotPlayer.openSongFromRow === 'function') {
              window.musicSpotPlayer.openSongFromRow(song, moodSongs, 'custom');
            } else {
              playQueue(moodSongs, idx);
            }
          }
          row.addEventListener('click', function (e) {
            if (e.target.closest('button, a, i[role="button"], .ms-more-btn, #ms-song-menu')) return;
            openRow();
          });
          row.addEventListener('keydown', function (e) {
            if (e.target.closest('button, a')) return;
            if (e.key === 'Enter' || e.key === ' ') {
              e.preventDefault();
              openRow();
            }
          });
        });

        // Play All button
        var playAllBtn = document.getElementById('mood-play-all');
        if (playAllBtn) {
          playAllBtn.addEventListener('click', function () {
            if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
              var ids = moodSongs.slice(0, 50).map(function (s) { return s.id; });
              window.musicSpotRoom.queueAdd(ids);
              return;
            }
            playQueue(moodSongs, 0);
          });
        }

        // Shuffle button (Fisher-Yates copy)
        var shuffleBtn = document.getElementById('mood-shuffle');
        if (shuffleBtn) {
          shuffleBtn.addEventListener('click', function () {
            var shuffled = moodSongs.slice();
            for (var i = shuffled.length - 1; i > 0; i--) {
              var j = Math.floor(Math.random() * (i + 1));
              var tmp = shuffled[i];
              shuffled[i] = shuffled[j];
              shuffled[j] = tmp;
            }
            if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
              var ids = shuffled.slice(0, 50).map(function (s) { return s.id; });
              window.musicSpotRoom.queueAdd(ids);
              return;
            }
            playQueue(shuffled, 0);
          });
        }
      });
    </script>
  <?php endif; ?>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
