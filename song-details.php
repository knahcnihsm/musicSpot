<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/avatar.php';
require_once __DIR__ . '/includes/moods.php';

// Encode each path segment safely for spaces, Tamil text, and special characters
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

// Reusable renderer for friend avatar lists
function renderFriendIcons(array $friends): string
{
    if (empty($friends)) {
        return '<span class="s-sub muted">No friends yet</span>';
    }

    $styles = ['', 'sage', 'lav', 'gold', ''];
    $html = '';
    foreach ($friends as $idx => $friend) {
        $id = (int) $friend['id'];
        $name = (string) ($friend['full_name'] !== '' ? $friend['full_name'] : $friend['username']);
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $avatarUrl = getSafeAvatarUrl($friend['avatar_path'] ?? null);
        $colorClass = $styles[$idx % count($styles)];
        $classes = trim('av l28 ' . $colorClass);

        if ($avatarUrl !== '') {
            $inner = '<img src="' . htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') . '" alt="' . $safeName . '" class="av-img" />';
        } else {
            $inner = htmlspecialchars(getAvatarInitials((string) $friend['full_name'], (string) $friend['username']), ENT_QUOTES, 'UTF-8');
        }

        $html .= '<a href="friend-profile.php?id=' . $id . '" class="' . $classes . '" title="' . $safeName . '" aria-label="' . $safeName . '">' . $inner . '</a> ';
    }
    return trim($html);
}

// Reusable renderer for private mood chips
function renderMoodChips(array $allowedMoods, array $activeMoods, bool $hasMoodsTable): string
{
    if (!$hasMoodsTable) {
        return '<span class="s-sub muted">Import <code>database/song_moods.sql</code> to tag moods.</span>';
    }
    $html = '<div class="chips">';
    foreach ($allowedMoods as $mood) {
        $isActive = in_array($mood, $activeMoods, true);
        $safeMood = htmlspecialchars($mood, ENT_QUOTES, 'UTF-8');
        $icon = getMoodIcon($mood);
        $cls = $isActive ? 'mood-chip-btn js-sd-mood-chip on' : 'mood-chip-btn js-sd-mood-chip';
        $pressed = $isActive ? 'true' : 'false';
        $html .= '<button type="button" class="' . $cls . '" data-mood="' . $safeMood . '" aria-pressed="' . $pressed . '">'
            . '<i class="bi ' . $icon . '"></i>' . $safeMood
            . '</button>';
    }
    $html .= '</div>';
    return $html;
}

$me = (int) ($_SESSION['user_id'] ?? 0);
$songId = (int) ($_GET['id'] ?? 0);
$song = null;
$likedByFriends = [];
$mostRepeatedByFriends = [];
$isSongHiddenByMe = false;
$hasHiddenSongs = ($r = $conn->query("SHOW TABLES LIKE 'hidden_songs'")) && $r->num_rows > 0;
$hasMoods = hasMoodsTable($conn);
$allowedMoods = getAllowedMoods();
$songMoods = [];

if ($songId > 0) {
    $stmt = $conn->prepare(
        'SELECT id, title, artist, album, cover_path, audio_path, duration
         FROM songs
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->bind_param('i', $songId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $dur = (int) ($row['duration'] ?? 0);
        $song = [
            'id'         => (int) $row['id'],
            'title'      => $row['title'],
            'artist'     => $row['artist'],
            'album'      => trim((string) ($row['album'] ?? '')),
            'cover_url'  => !empty($row['cover_path']) ? encodeMediaUrl($row['cover_path']) : '',
            'audio_url'  => encodeMediaUrl($row['audio_path']),
            'duration'   => $dur,
            'duration_f' => formatDuration($dur),
        ];

        // Check if the logged-in user has hidden this song from friends
        if ($hasHiddenSongs && $me > 0) {
            $hsChk = $conn->prepare('SELECT 1 FROM hidden_songs WHERE user_id = ? AND song_id = ? LIMIT 1');
            $hsChk->bind_param('ii', $me, $songId);
            $hsChk->execute();
            $hsChk->store_result();
            $isSongHiddenByMe = $hsChk->num_rows > 0;
            $hsChk->close();
        }

        // Load logged-in user's private mood tags for this song
        if ($hasMoods && $me > 0) {
            $mdStmt = $conn->prepare('SELECT mood FROM song_moods WHERE user_id = ? AND song_id = ? ORDER BY mood ASC');
            $mdStmt->bind_param('ii', $me, $songId);
            $mdStmt->execute();
            $mdRes = $mdStmt->get_result();
            while ($mRow = $mdRes->fetch_assoc()) {
                $songMoods[] = (string) $mRow['mood'];
            }
            $mdStmt->close();
        }

        $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
        $hasShowLikedCol = ($r = $conn->query("SHOW COLUMNS FROM users LIKE 'show_liked_songs'")) && $r->num_rows > 0;
        $hasLhf = ($r = $conn->query("SHOW TABLES LIKE 'liked_hidden_friends'")) && $r->num_rows > 0;
        $uAvatarSql = hasAvatarColumn($conn) ? ', u.avatar_path' : '';

        if ($hasFriendships && $me > 0) {
            // Liked by your friends (enforces privacy settings)
            $hasLikes = ($r = $conn->query("SHOW TABLES LIKE 'liked_songs'")) && $r->num_rows > 0;
            if ($hasLikes) {
                $extraJoins = '';
                $extraWhere = '';
                $types = 'ii';
                $params = [$me, $me];

                if ($hasLhf) {
                    $extraJoins .= ' LEFT JOIN liked_hidden_friends lhf ON lhf.user_id = u.id AND lhf.friend_id = ?';
                    $extraWhere .= ' AND lhf.friend_id IS NULL';
                    $types .= 'i';
                    $params[] = $me;
                }
                if ($hasHiddenSongs) {
                    $extraJoins .= ' LEFT JOIN hidden_songs hs ON hs.user_id = u.id AND hs.song_id = l.song_id';
                    $extraWhere .= ' AND hs.song_id IS NULL';
                }
                if ($hasShowLikedCol) {
                    $extraWhere .= ' AND u.show_liked_songs = 1';
                }

                $types .= 'i';
                $params[] = $songId;

                $lfSql = "SELECT u.id, u.full_name, u.username{$uAvatarSql}
                          FROM liked_songs l
                          INNER JOIN users u ON u.id = l.user_id
                          INNER JOIN friendships f
                            ON f.status = 'accepted'
                           AND ((f.sender_id = ? AND f.receiver_id = u.id)
                             OR (f.sender_id = u.id AND f.receiver_id = ?))
                          {$extraJoins}
                          WHERE l.song_id = ?{$extraWhere}
                          ORDER BY l.created_at DESC, l.id DESC
                          LIMIT 5";

                $lfStmt = $conn->prepare($lfSql);
                $lfStmt->bind_param($types, ...$params);
                $lfStmt->execute();
                $lfRes = $lfStmt->get_result();
                while ($fRow = $lfRes->fetch_assoc()) {
                    $likedByFriends[] = $fRow;
                }
                $lfStmt->close();
            }

            // Most repeated by (accepted friends with 2+ plays, excluding hidden_songs)
            $hasHistory = ($r = $conn->query("SHOW TABLES LIKE 'play_history'")) && $r->num_rows > 0;
            if ($hasHistory) {
                $hsJoin = $hasHiddenSongs
                    ? ' LEFT JOIN hidden_songs hs ON hs.user_id = u.id AND hs.song_id = ph.song_id'
                    : '';
                $hsWhere = $hasHiddenSongs ? ' AND hs.song_id IS NULL' : '';

                $rfSql = "SELECT u.id, u.full_name, u.username{$uAvatarSql}, COUNT(ph.id) AS play_count
                          FROM play_history ph
                          INNER JOIN users u ON u.id = ph.user_id
                          INNER JOIN friendships f
                            ON f.status = 'accepted'
                           AND ((f.sender_id = ? AND f.receiver_id = u.id)
                             OR (f.sender_id = u.id AND f.receiver_id = ?))
                          {$hsJoin}
                          WHERE ph.song_id = ?{$hsWhere}
                          GROUP BY u.id, u.full_name, u.username
                          HAVING play_count >= 2
                          ORDER BY play_count DESC, MAX(ph.played_at) DESC
                          LIMIT 5";

                $rfStmt = $conn->prepare($rfSql);
                $rfStmt->bind_param('iii', $me, $me, $songId);
                $rfStmt->execute();
                $rfRes = $rfStmt->get_result();
                while ($fRow = $rfRes->fetch_assoc()) {
                    $mostRepeatedByFriends[] = $fRow;
                }
                $rfStmt->close();
            }
        }
    }
}

$pageTitle = $song ? $song['title'] : 'Now Playing';
$activePage = 'index.php';

require_once __DIR__ . '/includes/header.php';
?>
<!-- Mark this page as Now Playing immediately so the footer player never flashes -->
<script>document.body.classList.add('is-now-playing');</script>

<?php if (!$song): ?>
  <main class="wrap py-4">
    <a
      href="index.php"
      id="np-back-empty"
      class="muted d-inline-flex align-items-center gap-2 lbl mb-4"
      style="font-size: 14px"
      ><i class="bi bi-chevron-down"></i>Back</a
    >
    <div class="card-ms p-4 text-center">
      <h1 class="h2 mb-2">Song not found</h1>
      <p class="muted mb-3">Please choose a song from your library to open Now Playing.</p>
      <a href="index.php" class="btn-p btn-sm2">Back to Dashboard</a>
    </div>
  </main>
  <script>
    (function () {
      var back = document.getElementById('np-back-empty');
      if (!back) return;
      back.addEventListener('click', function (e) {
        e.preventDefault();
        var cameFromMusicSpot = false;
        if (document.referrer) {
          try {
            var refUrl = new URL(document.referrer);
            var appBase = new URL('.', window.location.href).pathname;
            cameFromMusicSpot = (
              refUrl.origin === window.location.origin &&
              refUrl.pathname.indexOf(appBase) === 0 &&
              window.history.length > 1
            );
          } catch (err) {
            cameFromMusicSpot = false;
          }
        }
        if (cameFromMusicSpot) window.history.back();
        else window.location.href = 'index.php';
      });
    })();
  </script>
<?php else: ?>
  <?php
  $coverUrlEsc = htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8');
  $coverStyle = $song['cover_url'] !== ''
      ? "background-image: url('" . $coverUrlEsc . "');"
      : '';
  $kickerText = $song['album'] !== '' ? strtoupper($song['album']) : 'NOW PLAYING';
  ?>

  <!-- Full-viewport blurred cover backdrop (two layers for smooth 0.6s crossfade) -->
  <div class="np-bg" aria-hidden="true">
    <div id="np-bg-a" class="np-bg-layer<?php echo $song['cover_url'] !== '' ? ' is-active' : ''; ?>" style="<?php echo $coverStyle; ?>"></div>
    <div id="np-bg-b" class="np-bg-layer"></div>
    <div class="np-bg-scrim"></div>
  </div>

  <!-- NOW PLAYING STAGE: fits cleanly on one screen at 1366x768 and 380px wide -->
  <section class="np-stage" aria-label="Now Playing">
    <!-- Top bar: chevron down (Back) on the left + album kicker -->
    <div class="np-topbar wrap">
      <button
        id="np-back-btn"
        type="button"
        class="np-icon-btn np-back-btn"
        title="Back"
        aria-label="Back"
      >
        <i class="bi bi-chevron-down"></i>
      </button>
      <div class="np-kicker-wrap">
        <span class="np-kicker mono text-truncate js-sd-kicker"><?php echo htmlspecialchars($kickerText, ENT_QUOTES, 'UTF-8'); ?></span>
      </div>
      <div class="np-topbar-spacer" aria-hidden="true"></div>
    </div>

    <!-- Center column: cover, title/artist/actions, seek, controls, volume -->
    <div class="np-center">
      <div id="np-cover-wrap" class="np-cover-wrap">
        <div
          id="np-cover"
          class="np-cover <?php echo $song['cover_url'] !== '' ? '' : 'a'; ?> vt-cover-active"
          style="<?php echo $coverStyle; ?>"
          role="img"
          aria-label="<?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?> cover art"
        ></div>
      </div>

      <div id="np-meta-block" class="np-meta-row">
        <div class="np-meta-text">
          <h1 id="np-title" class="np-title text-truncate"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
          <div id="np-artist" class="np-artist text-truncate"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
        <div class="np-meta-actions">
          <button
            type="button"
            class="np-icon-btn js-sd-like"
            title="Like song"
            aria-label="Like song"
            aria-pressed="false"
          >
            <i class="bi bi-heart js-sd-like-icon"></i>
          </button>
          <button
            type="button"
            class="np-icon-btn ms-more-btn js-sd-more"
            title="More options"
            aria-label="More options"
          >
            <i class="bi bi-three-dots-vertical"></i>
          </button>
        </div>
      </div>

      <!-- Seek bar + times -->
      <div class="np-seek-block">
        <div
          id="np-seek-bar"
          class="np-bar np-seek-bar"
          role="slider"
          tabindex="0"
          aria-label="Seek position"
          aria-valuemin="0"
          aria-valuemax="100"
          aria-valuenow="0"
        >
          <i class="np-bar-fill js-sd-progress" style="width: 0%"></i>
        </div>
        <div class="np-times mono">
          <span class="js-sd-current">0:00</span>
          <span class="js-sd-duration"><?php echo htmlspecialchars($song['duration_f'], ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
      </div>

      <!-- "Tap to play" pill shown only when browser blocks autoplay after row click -->
      <button id="np-tap-play-btn" type="button" class="np-tap-play-pill d-none">
        <i class="bi bi-play-fill"></i><span>Tap to play</span>
      </button>

      <!-- Main transport controls -->
      <div class="np-controls">
        <button id="np-shuffle-btn" type="button" class="np-ctl-btn np-ctl-sm" title="Shuffle" aria-label="Shuffle" aria-pressed="false">
          <i class="bi bi-shuffle"></i>
        </button>
        <button id="np-prev-btn" type="button" class="np-ctl-btn" title="Previous" aria-label="Previous">
          <i class="bi bi-skip-start-fill"></i>
        </button>
        <button id="np-play-btn" type="button" class="np-play-btn js-sd-play" title="Play" aria-label="Play or pause">
          <i class="bi bi-play-fill js-sd-play-icon"></i>
        </button>
        <button id="np-next-btn" type="button" class="np-ctl-btn" title="Next" aria-label="Next">
          <i class="bi bi-skip-end-fill"></i>
        </button>
        <button id="np-repeat-btn" type="button" class="np-ctl-btn np-ctl-sm" title="Repeat" aria-label="Repeat off">
          <i id="np-repeat-icon" class="bi bi-repeat"></i>
        </button>
      </div>

      <!-- Volume slider under controls -->
      <div class="np-volume">
        <button id="np-vol-btn" type="button" class="np-vol-btn" title="Mute or unmute" aria-label="Mute or unmute">
          <i id="np-vol-icon" class="bi bi-volume-up"></i>
        </button>
        <div
          id="np-vol-bar"
          class="np-bar np-vol-bar"
          role="slider"
          tabindex="0"
          aria-label="Volume"
          aria-valuemin="0"
          aria-valuemax="100"
          aria-valuenow="75"
        >
          <i id="np-vol-fill" class="np-bar-fill" style="width: 75%"></i>
        </div>
        <i class="bi bi-volume-up np-vol-max" aria-hidden="true"></i>
      </div>
    </div>

    <!-- Bottom bar: scroll hint on desktop left, Lyrics & Queue buttons on bottom right -->
    <div class="np-bottombar wrap">
      <a href="#np-details-section" class="np-scroll-hint d-none d-sm-inline-flex">
        <i class="bi bi-arrow-down"></i><span>Details &amp; Notes</span>
      </a>
      <div class="np-bottom-actions">
        <button id="np-lyrics-btn" type="button" class="np-pill-btn js-sd-lyrics" title="Lyrics" aria-label="Lyrics">
          <i class="bi bi-chat-quote"></i><span>Lyrics</span>
        </button>
        <button id="np-queue-btn" type="button" class="np-pill-btn" title="Queue" aria-label="Queue">
          <i class="bi bi-music-note-list"></i><span>Queue</span>
        </button>
      </div>
    </div>
  </section>

  <!-- SCROLLABLE DETAILS BELOW: Moods, Friends, Lyrics & Notes -->
  <main id="np-details-section" class="wrap np-details-section">
    <div class="row g-4">
      <div class="col-12 col-lg-7">
        <!-- Friends & Moods Card -->
        <section class="np-detail-card mb-4">
          <div class="d-flex flex-wrap gap-4 pb-4 mb-4 border-bottom" style="border-color: var(--line) !important">
            <div>
              <div class="s-sub mb-2">Liked by your friends</div>
              <div class="js-sd-liked-friends d-flex flex-wrap align-items-center gap-1">
                <?php echo renderFriendIcons($likedByFriends); ?>
              </div>
            </div>
            <div>
              <div class="s-sub mb-2">Most repeated by</div>
              <div class="js-sd-repeated-friends d-flex flex-wrap align-items-center gap-1">
                <?php echo renderFriendIcons($mostRepeatedByFriends); ?>
              </div>
            </div>
          </div>

          <div>
            <div class="s-sub mb-2">Mood &amp; Emotion (private)</div>
            <div class="js-sd-moods-wrap">
              <?php echo renderMoodChips($allowedMoods, $songMoods, $hasMoods); ?>
            </div>
          </div>
        </section>

        <!-- Lyrics Card -->
        <section id="np-lyrics-section" class="np-detail-card">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="mb-0" style="font-size: 20px">Lyrics</h2>
            <span class="mono muted" style="font-size: 11px">Coming Soon</span>
          </div>
          <p class="muted mb-0">Lyrics Coming Soon</p>
        </section>
      </div>

      <div class="col-12 col-lg-5">
        <!-- Related Content / Notes Card -->
        <section class="np-detail-card">
          <div class="d-flex justify-content-between align-items-start gap-2 pb-3 mb-3 border-bottom" style="border-color: var(--line) !important">
            <div>
              <h2 class="mb-1" style="font-size: 20px">Related Content</h2>
              <div class="s-sub">Notes, photos &amp; videos for this song</div>
            </div>
            <button type="button" class="btn-p btn-sm2 flex-shrink-0 js-open-add-note">
              <i class="bi bi-file-earmark-plus"></i>Add Note
            </button>
          </div>
          <div class="js-sd-notes-list">
            <p class="muted small mb-0">Loading notes&hellip;</p>
          </div>
        </section>
      </div>
    </div>

    <!-- Right-Side Add / Edit Note Drawer (Save & Cancel pinned cleanly) -->
    <div id="note-drawer-backdrop" class="ms-drawer-backdrop" aria-hidden="true"></div>
    <aside id="note-drawer" class="ms-drawer" role="dialog" aria-modal="true" aria-labelledby="note-drawer-title">
      <div class="ms-modal-head">
        <h2 id="note-drawer-title" class="mb-0" style="font-size: 20px">Add Note</h2>
        <button id="note-drawer-close" type="button" class="btn btn-sm border-0 bg-transparent muted p-1" aria-label="Close drawer">
          <i class="bi bi-x-lg" style="font-size: 18px"></i>
        </button>
      </div>
      <div class="ms-modal-body">
        <div id="note-drawer-error" class="alert alert-danger py-2 px-3 small d-none" role="alert"></div>
        <label class="flabel" for="note-text-input">Personal Note</label>
        <textarea
          id="note-text-input"
          class="inp mb-3"
          rows="6"
          placeholder="Write something about this song..."
        ></textarea>

        <div>
          <button id="note-add-files-btn" type="button" class="btn-s">
            <i class="bi bi-paperclip"></i>Add Files
          </button>
          <span class="s-sub ms-2">JPG, PNG, WEBP, MP4, WEBM, MOV</span>
          <input
            id="note-files-input"
            type="file"
            class="d-none"
            multiple
            accept=".jpg,.jpeg,.png,.webp,.mp4,.webm,.mov,image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime"
          />
        </div>
        <div id="note-files-preview"></div>
      </div>
      <div class="ms-modal-foot">
        <button id="note-drawer-cancel" type="button" class="btn-s">Cancel</button>
        <button id="note-drawer-save" type="button" class="btn-p">Save</button>
      </div>
    </aside>
  </main>

  <script id="song-details-data" type="application/json"><?php
    echo json_encode($song, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
  ?></script>
  <script src="assets/js/song-notes.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/song-notes.js'); ?>" defer></script>
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      var dataEl = document.getElementById('song-details-data');
      var song = dataEl ? JSON.parse(dataEl.textContent) : null;
      if (!song) return;

      var bgA = document.getElementById('np-bg-a');
      var bgB = document.getElementById('np-bg-b');
      var activeBg = 'a';
      var lastBgUrl = song.cover_url || '';

      var coverEl = document.getElementById('np-cover');
      var metaBlock = document.getElementById('np-meta-block');
      var titleEl = document.getElementById('np-title');
      var artistEl = document.getElementById('np-artist');
      var backBtn = document.getElementById('np-back-btn');
      var seekBar = document.getElementById('np-seek-bar');
      var shuffleBtn = document.getElementById('np-shuffle-btn');
      var prevBtn = document.getElementById('np-prev-btn');
      var playBtn = document.getElementById('np-play-btn');
      var nextBtn = document.getElementById('np-next-btn');
      var repeatBtn = document.getElementById('np-repeat-btn');
      var repeatIcon = document.getElementById('np-repeat-icon');
      var volBtn = document.getElementById('np-vol-btn');
      var volIcon = document.getElementById('np-vol-icon');
      var volBar = document.getElementById('np-vol-bar');
      var volFill = document.getElementById('np-vol-fill');
      var queueBtn = document.getElementById('np-queue-btn');
      var lyricsBtn = document.getElementById('np-lyrics-btn');
      var tapPlayBtn = document.getElementById('np-tap-play-btn');

      var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      var switchReqId = 0;
      var lastObservedPlayerId = null;

      function getPlayer() {
        return window.musicSpotPlayer || null;
      }

      function showMsg(msg) {
        var p = getPlayer();
        if (p && typeof p.showNotice === 'function') {
          p.showNotice(msg);
        }
      }

      function formatTime(seconds) {
        if (!isFinite(seconds) || seconds < 0) return '0:00';
        var mins = Math.floor(seconds / 60);
        var secs = Math.floor(seconds % 60);
        return mins + ':' + (secs < 10 ? '0' : '') + secs;
      }

      // Crossfade blurred cover background between two stacked layers (falls back to dark bg when no cover)
      function setBackgroundCover(url) {
        var nextUrl = url || '';
        if (nextUrl === lastBgUrl) return;
        lastBgUrl = nextUrl;

        var incoming = activeBg === 'a' ? bgB : bgA;
        var outgoing = activeBg === 'a' ? bgA : bgB;
        if (!incoming || !outgoing) return;

        if (!nextUrl) {
          outgoing.classList.remove('is-active');
          incoming.classList.remove('is-active');
          incoming.style.backgroundImage = 'none';
          return;
        }

        incoming.style.backgroundImage = 'url("' + nextUrl.replace(/"/g, '\\"') + '")';
        incoming.classList.add('is-active');
        outgoing.classList.remove('is-active');
        activeBg = activeBg === 'a' ? 'b' : 'a';
      }

      function setForegroundCover(url, titleText) {
        if (!coverEl) return;
        if (url) {
          coverEl.style.backgroundImage = 'url("' + url.replace(/"/g, '\\"') + '")';
          coverEl.classList.remove('a');
        } else {
          coverEl.style.backgroundImage = '';
          coverEl.classList.add('a');
        }
        coverEl.setAttribute('aria-label', (titleText || 'Song') + ' cover art');
      }

      function animateSongChange() {
        if (prefersReduced) return;
        [coverEl, metaBlock].forEach(function (el) {
          if (!el) return;
          el.classList.remove('np-anim-in');
          void el.offsetWidth;
          el.classList.add('np-anim-in');
        });
      }

      // Render friend icon row safely using musicSpotAvatar & DOM APIs
      function renderFriendsContainer(selector, friends) {
        var styles = ['', 'sage', 'lav', 'gold', ''];
        document.querySelectorAll(selector).forEach(function (wrap) {
          wrap.textContent = '';
          if (!Array.isArray(friends) || friends.length === 0) {
            var empty = document.createElement('span');
            empty.className = 's-sub muted';
            empty.textContent = 'No friends yet';
            wrap.appendChild(empty);
            return;
          }
          friends.forEach(function (fr, idx) {
            var a = document.createElement('a');
            a.href = 'friend-profile.php?id=' + encodeURIComponent(fr.id);
            var label = fr.full_name || fr.username || '';
            a.title = label;
            a.setAttribute('aria-label', label);
            var cls = ('av l28 ' + styles[idx % styles.length]).trim();
            if (window.musicSpotAvatar && typeof window.musicSpotAvatar.create === 'function') {
              var av = window.musicSpotAvatar.create(fr.avatar_url || '', fr.full_name || '', fr.username || '', cls);
              a.className = av.className;
              while (av.firstChild) a.appendChild(av.firstChild);
            } else {
              a.className = cls;
              a.textContent = fr.initials || '?';
            }
            wrap.appendChild(a);
          });
        });
      }

      // Update song kicker, title, artist, cover, background, URL, and metadata
      function applySongToView(nextSong, animate) {
        if (!nextSong || !nextSong.id) return;
        song = Object.assign({}, song, nextSong);
        if (dataEl) {
          dataEl.textContent = JSON.stringify(song);
        }

        var kicker = (song.album && song.album.trim() !== '') ? song.album.toUpperCase() : 'NOW PLAYING';
        document.querySelectorAll('.js-sd-kicker').forEach(function (el) {
          el.textContent = kicker;
        });
        if (titleEl) titleEl.textContent = song.title || '';
        if (artistEl) artistEl.textContent = song.artist || '';
        document.querySelectorAll('.js-sd-duration').forEach(function (el) {
          el.textContent = song.duration_f || formatTime(Number(song.duration) || 0);
        });
        document.title = (song.title || 'Now Playing') + ' | MusicSpot';

        setForegroundCover(song.cover_url || '', song.title || '');
        setBackgroundCover(song.cover_url || '');
        if (animate) animateSongChange();

        // Update ?id= without reloading or interrupting audio
        var newUrl = 'song-details.php?id=' + encodeURIComponent(song.id);
        if (window.location.search !== '?id=' + encodeURIComponent(song.id)) {
          window.history.replaceState({ songId: song.id }, '', newUrl);
        }
      }

      // Fetch live metadata (friends, moods, album, like, hidden) for the new song ID
      function switchToSong(newSongId, provisionalSong) {
        var sid = Number(newSongId);
        if (!sid || sid === Number(song.id)) return;

        var reqId = ++switchReqId;

        if (provisionalSong && Number(provisionalSong.id) === sid) {
          applySongToView(provisionalSong, true);
        } else {
          song = Object.assign({}, song, { id: sid });
          if (dataEl) dataEl.textContent = JSON.stringify(song);
        }

        // Sync like button immediately from cached player state
        var p = getPlayer();
        if (p && typeof p.isLiked === 'function') {
          syncLikeUI(p.isLiked(sid), false);
        }

        // Notify song-notes.js to reload notes for the new song
        window.dispatchEvent(new CustomEvent('musicspot:song-details-changed', {
          detail: { song: song }
        }));

        fetch('api/song-details.php?id=' + encodeURIComponent(sid))
          .then(function (res) { return res.json(); })
          .then(function (data) {
            if (reqId !== switchReqId || !data || !data.ok || !data.song) return;
            applySongToView(data.song, !provisionalSong);
            syncLikeUI(Boolean(data.is_liked), false);
            syncMoodChipsUI(data.moods || []);
            renderFriendsContainer('.js-sd-liked-friends', data.liked_by_friends || []);
            renderFriendsContainer('.js-sd-repeated-friends', data.most_repeated_by || []);
          })
          .catch(function () {
            // Keep provisional UI intact if offline
          });
      }

      // --- 1. Back button (exact same behavior as footer chevron down) ---
      if (backBtn) {
        backBtn.addEventListener('click', function () {
          var cameFromMusicSpot = false;
          if (document.referrer) {
            try {
              var refUrl = new URL(document.referrer);
              var appBase = new URL('.', window.location.href).pathname;
              cameFromMusicSpot = (
                refUrl.origin === window.location.origin &&
                refUrl.pathname.indexOf(appBase) === 0 &&
                window.history.length > 1
              );
            } catch (err) {
              cameFromMusicSpot = false;
            }
          }
          if (cameFromMusicSpot) {
            window.history.back();
          } else {
            window.location.href = 'index.php';
          }
        });
      }

      // --- 2. Sync playback, cover scale, progress bar, and live song switching ---
      function syncPlaybackUI(state, allowSwitch) {
        if (!state) return;
        var playerSongId = Number(state.songId || 0);

        // Remember the player's song on initial load so opening ?id=X doesn't jump away
        if (lastObservedPlayerId === null) {
          if (playerSongId > 0) {
            lastObservedPlayerId = playerSongId;
          }
        } else if (allowSwitch && playerSongId > 0 && playerSongId !== lastObservedPlayerId && state.reason !== 'restore') {
          lastObservedPlayerId = playerSongId;
          if (playerSongId !== Number(song.id)) {
            switchToSong(playerSongId, state.song || null);
          }
        } else if (playerSongId > 0) {
          lastObservedPlayerId = playerSongId;
        }

        var isThisSong = playerSongId === Number(song.id);
        var isPlaying = isThisSong && !state.paused;

        // Cover shrinks slightly when paused and grows when playing
        if (coverEl) {
          coverEl.classList.toggle('is-playing', isPlaying);
        }

        document.querySelectorAll('.js-sd-play-icon').forEach(function (icon) {
          icon.className = (isPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill') + ' js-sd-play-icon';
        });
        if (playBtn) {
          playBtn.title = isPlaying ? 'Pause' : 'Play';
          playBtn.setAttribute('aria-label', isPlaying ? 'Pause' : 'Play');
        }

        var pct = 0;
        var curText = '0:00';
        var durText = song.duration_f || '0:00';
        if (isThisSong && state.duration > 0) {
          pct = Math.max(0, Math.min(100, (state.currentTime / state.duration) * 100));
          curText = formatTime(state.currentTime);
          durText = formatTime(state.duration);
        }
        document.querySelectorAll('.js-sd-progress').forEach(function (bar) {
          bar.style.width = pct + '%';
        });
        document.querySelectorAll('.js-sd-current').forEach(function (el) {
          el.textContent = curText;
        });
        document.querySelectorAll('.js-sd-duration').forEach(function (el) {
          el.textContent = durText;
        });
        if (seekBar) {
          seekBar.setAttribute('aria-valuenow', String(Math.round(pct)));
        }
      }

      if (playBtn) {
        playBtn.addEventListener('click', function () {
          var p = getPlayer();
          if (p && typeof p.toggleSong === 'function') {
            p.toggleSong(song);
          }
        });
      }
      if (prevBtn) {
        prevBtn.addEventListener('click', function () {
          var p = getPlayer();
          if (p && typeof p.playPrev === 'function') {
            p.playPrev();
          }
        });
      }
      if (nextBtn) {
        nextBtn.addEventListener('click', function () {
          var p = getPlayer();
          if (p && typeof p.playNext === 'function') {
            p.playNext();
          }
        });
      }

      // Shuffle & Repeat controls
      function syncModesUI(modes) {
        if (!modes) return;
        if (shuffleBtn) {
          shuffleBtn.classList.toggle('is-active', Boolean(modes.shuffle));
          shuffleBtn.setAttribute('aria-pressed', modes.shuffle ? 'true' : 'false');
        }
        if (repeatBtn && repeatIcon) {
          var rep = modes.repeat || 'off';
          repeatBtn.classList.toggle('is-active', rep !== 'off');
          repeatIcon.className = rep === 'one' ? 'bi bi-repeat-1' : 'bi bi-repeat';
          repeatBtn.setAttribute('aria-label', rep === 'one' ? 'Repeat one' : (rep === 'all' ? 'Repeat all' : 'Repeat off'));
        }
      }

      if (shuffleBtn) {
        shuffleBtn.addEventListener('click', function () {
          var p = getPlayer();
          if (p && typeof p.toggleShuffle === 'function') p.toggleShuffle();
        });
      }
      if (repeatBtn) {
        repeatBtn.addEventListener('click', function () {
          var p = getPlayer();
          if (p && typeof p.cycleRepeat === 'function') p.cycleRepeat();
        });
      }

      // Seek bar click + keyboard arrows
      if (seekBar) {
        seekBar.addEventListener('click', function (e) {
          var p = getPlayer();
          if (!p) return;
          var st = p.getAudioState();
          // Start this song if a different song was loaded and paused
          if (Number(st.songId) !== Number(song.id)) {
            p.playSong(song);
            return;
          }
          var rect = seekBar.getBoundingClientRect();
          if (rect.width <= 0) return;
          var ratio = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
          p.seekToRatio(ratio);
        });
        seekBar.addEventListener('keydown', function (e) {
          var p = getPlayer();
          if (!p) return;
          var st = p.getAudioState();
          if (Number(st.songId) !== Number(song.id) || !st.duration) return;
          if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            var delta = e.key === 'ArrowRight' ? 5 : -5;
            p.seekToRatio((st.currentTime + delta) / st.duration);
          }
        });
      }

      // Volume slider & mute toggle
      function syncVolumeUI(volState) {
        if (!volState) return;
        var v = volState.muted ? 0 : Math.max(0, Math.min(1, Number(volState.volume) || 0));
        var pct = Math.round(v * 100);
        if (volFill) volFill.style.width = pct + '%';
        if (volBar) volBar.setAttribute('aria-valuenow', String(pct));
        if (volIcon) {
          if (v === 0) volIcon.className = 'bi bi-volume-mute';
          else if (v < 0.5) volIcon.className = 'bi bi-volume-down';
          else volIcon.className = 'bi bi-volume-up';
        }
      }

      if (volBar) {
        volBar.addEventListener('click', function (e) {
          var p = getPlayer();
          if (!p || typeof p.setVolumeRatio !== 'function') return;
          var rect = volBar.getBoundingClientRect();
          if (rect.width <= 0) return;
          p.setVolumeRatio((e.clientX - rect.left) / rect.width);
        });
        volBar.addEventListener('keydown', function (e) {
          var p = getPlayer();
          if (!p || typeof p.getVolumeState !== 'function') return;
          if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            var cur = p.getVolumeState();
            var base = cur.muted ? 0 : cur.volume;
            p.setVolumeRatio(base + (e.key === 'ArrowRight' ? 0.1 : -0.1));
          }
        });
      }
      if (volBtn) {
        volBtn.addEventListener('click', function () {
          var p = getPlayer();
          if (p && typeof p.toggleMute === 'function') p.toggleMute();
        });
      }

      // Queue popup (reuses player.js shared queue popup)
      if (queueBtn) {
        queueBtn.addEventListener('click', function (e) {
          var p = getPlayer();
          if (p && typeof p.toggleQueuePopup === 'function') {
            p.toggleQueuePopup(e);
          }
        });
      }

      // Lyrics button: scroll to Lyrics section + Coming Soon notice
      if (lyricsBtn) {
        lyricsBtn.addEventListener('click', function (e) {
          e.preventDefault();
          var target = document.getElementById('np-lyrics-section');
          if (target) {
            target.scrollIntoView({ behavior: prefersReduced ? 'auto' : 'smooth', block: 'center' });
          }
          showMsg('Lyrics Coming Soon');
        });
      }

      // --- 3. Like / Unlike button synced with player & My Music ---
      function syncLikeUI(liked, animate) {
        document.querySelectorAll('.js-sd-like').forEach(function (btn) {
          btn.setAttribute('aria-pressed', liked ? 'true' : 'false');
          btn.setAttribute('aria-label', liked ? 'Unlike song' : 'Like song');
          btn.title = liked ? 'Unlike song' : 'Like song';
        });
        document.querySelectorAll('.js-sd-like-icon').forEach(function (icon) {
          icon.className = (liked ? 'bi bi-heart-fill heart-liked' : 'bi bi-heart') + ' js-sd-like-icon';
          if (animate && !prefersReduced) {
            icon.classList.remove('heart-animate');
            void icon.offsetWidth;
            icon.classList.add('heart-animate');
          }
        });
      }

      document.querySelectorAll('.js-sd-like').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          var p = getPlayer();
          if (p && typeof p.toggleLikeById === 'function') {
            p.toggleLikeById(song.id);
          }
        });
      });

      window.addEventListener('musicspot:likes-loaded', function (e) {
        var ids = (e.detail && Array.isArray(e.detail.likedIds)) ? e.detail.likedIds : [];
        syncLikeUI(ids.indexOf(Number(song.id)) !== -1, false);
      });
      window.addEventListener('musicspot:likes-changed', function (e) {
        if (e.detail && Number(e.detail.songId) === Number(song.id)) {
          syncLikeUI(Boolean(e.detail.liked), true);
        }
      });

      // --- 4. Mood & Emotion chips toggle (private per user, targets live song) ---
      function syncMoodChipsUI(activeList) {
        var activeSet = new Set(Array.isArray(activeList) ? activeList : []);
        document.querySelectorAll('.js-sd-mood-chip').forEach(function (chip) {
          var m = chip.getAttribute('data-mood') || '';
          var on = activeSet.has(m);
          chip.classList.toggle('on', on);
          chip.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
      }

      document.querySelectorAll('.js-sd-mood-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
          var mood = chip.getAttribute('data-mood') || '';
          var isOn = chip.classList.contains('on');
          var action = isOn ? 'remove' : 'add';

          var sameChips = document.querySelectorAll('.js-sd-mood-chip[data-mood="' + mood + '"]');
          sameChips.forEach(function (el) { el.disabled = true; });

          var body = new URLSearchParams({
            action: action,
            song_id: String(song.id),
            mood: mood
          });
          fetch('api/moods.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
          })
            .then(function (res) { return res.json(); })
            .then(function (data) {
              sameChips.forEach(function (el) { el.disabled = false; });
              if (!data || !data.ok) {
                showMsg((data && data.error) ? data.error : 'Could not update mood.');
                return;
              }
              syncMoodChipsUI(data.moods || []);
              showMsg(data.message || 'Mood updated.');
            })
            .catch(function () {
              sameChips.forEach(function (el) { el.disabled = false; });
              showMsg('Network error. Please try again.');
            });
        });
      });

      // Show "Tap to play" pill if autoplay was blocked after clicking a song row
      if (tapPlayBtn) {
        tapPlayBtn.addEventListener('click', function () {
          var p = getPlayer();
          if (p && typeof p.toggleSong === 'function') {
            p.toggleSong(song);
          }
          tapPlayBtn.classList.add('d-none');
        });
      }
      window.addEventListener('musicspot:autoplay-blocked', function () {
        if (tapPlayBtn) tapPlayBtn.classList.remove('d-none');
      });

      // Global player events
      window.addEventListener('musicspot:playback-changed', function (e) {
        var det = e.detail;
        if (det && !det.paused && tapPlayBtn) {
          tapPlayBtn.classList.add('d-none');
        }
        var allow = Boolean(det && det.reason !== 'restore');
        syncPlaybackUI(det, allow);
      });
      window.addEventListener('musicspot:modes-changed', function (e) {
        syncModesUI(e.detail);
      });
      window.addEventListener('musicspot:volume-changed', function (e) {
        syncVolumeUI(e.detail);
      });

      // Initial sync after player.js finishes restoring state (do not override ?id= on paused restore)
      setTimeout(function () {
        var p = getPlayer();
        if (!p) return;
        if (typeof p.getAudioState === 'function') syncPlaybackUI(p.getAudioState(), false);
        if (typeof p.getModes === 'function') syncModesUI(p.getModes());
        if (typeof p.getVolumeState === 'function') syncVolumeUI(p.getVolumeState());
        if (typeof p.isLiked === 'function') syncLikeUI(p.isLiked(song.id), false);
      }, 120);
    });
  </script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
