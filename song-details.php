<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';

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

// Build up to 2 uppercase initials from full name or username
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

// Reusable renderer for both desktop and mobile friend avatar lists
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
        $initials = htmlspecialchars(getInitials((string) $friend['full_name'], (string) $friend['username']), ENT_QUOTES, 'UTF-8');
        $colorClass = $styles[$idx % count($styles)];
        $classes = trim('av l28 ' . $colorClass);

        $html .= '<a href="friend-profile.php?id=' . $id . '" class="' . $classes . '" title="' . $safeName . '" aria-label="' . $safeName . '">' . $initials . '</a> ';
    }
    return trim($html);
}

$me = (int) ($_SESSION['user_id'] ?? 0);
$songId = (int) ($_GET['id'] ?? 0);
$song = null;
$likedByFriends = [];
$mostRepeatedByFriends = [];
$isSongHiddenByMe = false;
$hasHiddenSongs = ($r = $conn->query("SHOW TABLES LIKE 'hidden_songs'")) && $r->num_rows > 0;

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

        $hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
        $hasShowLikedCol = ($r = $conn->query("SHOW COLUMNS FROM users LIKE 'show_liked_songs'")) && $r->num_rows > 0;
        $hasLhf = ($r = $conn->query("SHOW TABLES LIKE 'liked_hidden_friends'")) && $r->num_rows > 0;

        if ($hasFriendships && $me > 0) {
            // Liked by your friends (enforces show_liked_songs, liked_hidden_friends, and hidden_songs)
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

                $lfSql = "SELECT u.id, u.full_name, u.username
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

            // Most repeated by (accepted friends with 2+ plays, excluding owner's hidden_songs)
            $hasHistory = ($r = $conn->query("SHOW TABLES LIKE 'play_history'")) && $r->num_rows > 0;
            if ($hasHistory) {
                $hsJoin = $hasHiddenSongs
                    ? ' LEFT JOIN hidden_songs hs ON hs.user_id = u.id AND hs.song_id = ph.song_id'
                    : '';
                $hsWhere = $hasHiddenSongs ? ' AND hs.song_id IS NULL' : '';

                $rfSql = "SELECT u.id, u.full_name, u.username, COUNT(ph.id) AS play_count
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

$pageTitle = $song ? $song['title'] : 'Song Details';
$activePage = 'index.php';

require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <?php if (!$song): ?>
    <div class="py-4">
      <a
        href="index.php"
        onclick="if (history.length > 1) { history.back(); return false; }"
        class="muted d-inline-flex align-items-center gap-2 lbl mb-4"
        style="font-size: 14px"
        ><i class="bi bi-arrow-left"></i>Back</a
      >
      <div class="card-ms p-4 text-center">
        <h1 class="h2 mb-2">Song not found</h1>
        <p class="muted mb-3">Please choose a song from your library to view its details.</p>
        <a href="index.php" class="btn-p btn-sm2">Back to Dashboard</a>
      </div>
    </div>
  <?php else: ?>
    <?php
    $coverStyle = $song['cover_url'] !== ''
        ? "background-image: url('" . htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8') . "'); background-size: cover; background-position: center;"
        : '';
    $kickerText = $song['album'] !== '' ? strtoupper($song['album']) : 'SONG DETAILS';
    $metaParts = [];
    if ($song['album'] !== '') {
        $metaParts[] = 'Album: <i>' . htmlspecialchars($song['album'], ENT_QUOTES, 'UTF-8') . '</i>';
    }
    $metaParts[] = 'Artist: ' . htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8');
    $metaParts[] = htmlspecialchars($song['duration_f'], ENT_QUOTES, 'UTF-8');
    $metaHtml = implode(' • ', $metaParts);
    ?>
      <div class="d-none d-lg-block">
        <div
          class="py-3 border-bottom mb-3"
          style="border-color: var(--line) !important"
        >
          <a
            href="index.php"
            onclick="if (history.length > 1) { history.back(); return false; }"
            class="muted d-inline-flex align-items-center gap-2 lbl"
            style="font-size: 14px"
            ><i class="bi bi-arrow-left"></i>Back</a
          >
        </div>
        <div class="row gx-0">
          <div
            id="sd-main-col"
            class="col-8 pe-4 border-end sd-main-col"
            style="border-color: var(--line) !important"
          >
            <div class="d-flex justify-content-end mb-2">
              <button id="sd-show-panel-btn" type="button" class="btn-s btn-sm2 d-none">
                <i class="bi bi-layout-sidebar-inset"></i>Show Panel
              </button>
            </div>
            <div
              class="d-flex gap-4 pb-4 border-bottom"
              style="border-color: var(--line) !important"
            >
              <span
                class="cv <?php echo $song['cover_url'] !== '' ? '' : 'a'; ?> flex-none"
                style="
                  width: 212px;
                  height: 212px;
                  border-radius: 12px;
                  flex: none;
                  <?php echo $coverStyle; ?>
                "
              ></span>
              <div class="flex-grow-1" style="min-width: 0">
                <div class="mono c-lav text-truncate" style="letter-spacing: 0.5px">
                  <?php echo htmlspecialchars($kickerText, ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <h1 style="font-size: 32px; margin: 4px 0"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
                <div class="h2 muted" style="font-size: 20px">
                  <?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <div class="muted my-2">
                  <?php echo $metaHtml; ?>
                </div>
                <div class="d-flex gap-2 flex-wrap mb-3">
                  <a href="#" class="btn-p js-sd-play"><i class="bi bi-play-fill js-sd-play-icon"></i><span class="js-sd-play-label">Play</span></a
                  ><a href="#" class="btn-s js-sd-like"><i class="bi bi-heart js-sd-like-icon"></i><span class="js-sd-like-label">Like</span></a
                  ><a href="#" class="btn-s js-sd-add-playlist"
                    ><i class="bi bi-music-note-list"></i>Add to Playlist</a
                  ><a href="#" class="btn-s js-sd-share"
                    ><i class="bi bi-share"></i>Share</a
                  ><a href="#" class="btn-s js-sd-hide-song" data-hidden="<?php echo $isSongHiddenByMe ? '1' : '0'; ?>"
                    ><i class="bi <?php echo $isSongHiddenByMe ? 'bi-eye' : 'bi-eye-slash'; ?> js-sd-hide-icon"></i><span class="js-sd-hide-label"><?php echo $isSongHiddenByMe ? 'Show to friends' : 'Hide from friends'; ?></span></a
                  >
                </div>
                <div class="d-flex justify-content-between mono muted">
                  <span class="js-sd-current">0:00</span><span class="js-sd-duration"><?php echo htmlspecialchars($song['duration_f'], ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <div class="track h8 mb-3"><i class="js-sd-progress" style="width: 0%"></i></div>
                <div class="d-flex gap-5">
                  <div>
                    <div class="s-sub mb-1">Liked by your friends</div>
                    <?php echo renderFriendIcons($likedByFriends); ?>
                  </div>
                  <div>
                    <div class="s-sub mb-1">Most repeated by</div>
                    <?php echo renderFriendIcons($mostRepeatedByFriends); ?>
                  </div>
                </div>
              </div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-4">
              <h2>Lyrics</h2>
              <span class="mono muted">Coming Soon</span>
            </div>
            <p class="muted my-3" style="max-width: 480px">
              Lyrics Coming Soon
            </p>
          </div>
          <div id="sd-related-panel" class="col-4 ps-4 sd-panel-col">
            <div
              class="d-flex justify-content-between align-items-start pb-3 border-bottom"
              style="border-color: var(--line) !important"
            >
              <div>
                <h2>Related Content</h2>
                <div class="s-sub">
                  Notes, photos &amp; videos for this song
                </div>
              </div>
              <button id="sd-hide-panel-btn" type="button" class="btn-s btn-sm2"
                ><i class="bi bi-layout-sidebar-inset-reverse"></i>Hide Panel</button
              >
            </div>
            <div
              class="py-3 border-bottom mb-3"
              style="border-color: var(--line) !important"
            >
              <button
                type="button"
                class="btn-p btn-block js-open-add-note"
                ><i class="bi bi-file-earmark-plus"></i>Add Note</button
              >
            </div>
            <div class="js-sd-notes-list">
              <p class="muted small mb-0">Loading notes&hellip;</p>
            </div>
          </div>
        </div>
      </div>
      <div class="d-lg-none">
        <div class="d-flex justify-content-between align-items-center py-3">
          <a
            href="index.php"
            onclick="if (history.length > 1) { history.back(); return false; }"
            class="btn-s btn-sm2"
            style="font-size: 14px; padding: 6px 12px"
            ><i class="bi bi-arrow-left"></i>Back</a
          ><span class="mono muted" style="letter-spacing: 0.5px"
            >SONG DETAILS</span
          >
        </div>
        <div class="text-center">
          <span
            class="cv <?php echo $song['cover_url'] !== '' ? '' : 'a'; ?> d-inline-block"
            style="width: 224px; height: 224px; border-radius: 12px; <?php echo $coverStyle; ?>"
          ></span>
          <div class="mono c-lav mt-3 text-truncate px-2" style="letter-spacing: 0.5px">
            <?php echo htmlspecialchars($kickerText, ENT_QUOTES, 'UTF-8'); ?>
          </div>
          <h1 class="my-1" style="font-size: 28px"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
          <div class="muted px-3">
            <?php echo $metaHtml; ?>
          </div>
        </div>
        <div class="track h8 mt-3"><i class="js-sd-progress" style="width: 0%"></i></div>
        <div class="d-flex justify-content-between mono muted mb-3">
          <span class="js-sd-current">0:00</span><span class="js-sd-duration"><?php echo htmlspecialchars($song['duration_f'], ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <div
          class="d-flex gap-2 pb-3 border-bottom mb-3"
          style="border-color: var(--line) !important"
        >
          <a href="#" class="btn-p flex-fill px-2 js-sd-play" style="font-size: 14px"
            ><i class="bi bi-play-fill js-sd-play-icon"></i><span class="js-sd-play-label">Play</span></a
          ><a href="#" class="btn-s flex-fill px-2 js-sd-like"
            ><i class="bi bi-heart js-sd-like-icon"></i><span class="js-sd-like-label">Like</span></a
          ><a href="#" class="btn-s flex-fill px-2 js-sd-add-playlist"
            ><i class="bi bi-music-note-list"></i>Playlist</a
          ><a href="#" class="btn-s flex-fill px-2 js-sd-share"
            ><i class="bi bi-share"></i>Share</a
          >
        </div>
        <div class="mb-3">
          <a href="#" class="btn-s btn-block js-sd-hide-song" data-hidden="<?php echo $isSongHiddenByMe ? '1' : '0'; ?>">
            <i class="bi <?php echo $isSongHiddenByMe ? 'bi-eye' : 'bi-eye-slash'; ?> js-sd-hide-icon"></i><span class="js-sd-hide-label"><?php echo $isSongHiddenByMe ? 'Show to friends' : 'Hide from friends'; ?></span>
          </a>
        </div>
        <div
          class="d-flex gap-5 pb-3 border-bottom mb-3"
          style="border-color: var(--line) !important"
        >
          <div>
            <div class="s-sub mb-1">Liked by your friends</div>
            <?php echo renderFriendIcons($likedByFriends); ?>
          </div>
          <div>
            <div class="s-sub mb-1">Most repeated by</div>
            <?php echo renderFriendIcons($mostRepeatedByFriends); ?>
          </div>
        </div>
        <div class="d-flex gap-2 mb-3">
          <a href="#" class="btn-s flex-fill js-sd-lyrics">Lyrics</a
          ><a
            href="#"
            class="btn-p btn-sage flex-fill js-open-add-note"
            style="background: var(--sage)"
            ><i class="bi bi-file-earmark-plus"></i>Add Note</a
          >
        </div>
        <div class="js-sd-notes-list">
          <p class="muted small mb-0">Loading notes&hellip;</p>
        </div>
      </div>

      <!-- Right-Side Add / Edit Note Drawer -->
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

      <!-- Add to Playlist Modal -->
      <div id="add-to-playlist-modal" class="ms-modal-backdrop d-none" role="dialog" aria-modal="true" aria-labelledby="atp-modal-title">
        <div class="ms-modal" style="width: 520px; max-width: calc(100vw - 32px)">
          <div class="ms-modal-head">
            <h2 id="atp-modal-title" class="mb-0" style="font-size: 20px">Add to Playlist</h2>
            <button id="atp-modal-close" type="button" class="btn btn-sm border-0 bg-transparent muted p-1" aria-label="Close modal">
              <i class="bi bi-x-lg" style="font-size: 18px"></i>
            </button>
          </div>
          <div class="ms-modal-body">
            <div id="atp-error" class="alert alert-danger py-2 px-3 small d-none" role="alert"></div>
            <div id="atp-list" class="ms-scroll-list" style="max-height: 320px">
              <p class="muted small text-center py-3 mb-0">Loading playlists&hellip;</p>
            </div>
          </div>
          <div class="ms-modal-foot">
            <button id="atp-cancel" type="button" class="btn-s">Cancel</button>
            <button id="atp-save" type="button" class="btn-p">Save</button>
          </div>
        </div>
      </div>

      <script id="song-details-data" type="application/json"><?php
        echo json_encode($song, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
      ?></script>
      <script src="assets/js/song-notes.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/song-notes.js'); ?>" defer></script>
      <script>
        document.addEventListener('DOMContentLoaded', function () {
          var dataEl = document.getElementById('song-details-data');
          var song = dataEl ? JSON.parse(dataEl.textContent) : null;
          if (!song) return;

          function showMsg(msg) {
            if (window.musicSpotPlayer && typeof window.musicSpotPlayer.showNotice === 'function') {
              window.musicSpotPlayer.showNotice(msg);
            } else {
              alert(msg);
            }
          }

          function formatTime(seconds) {
            if (!isFinite(seconds) || seconds < 0) return '0:00';
            var mins = Math.floor(seconds / 60);
            var secs = Math.floor(seconds % 60);
            return mins + ':' + (secs < 10 ? '0' : '') + secs;
          }

          // --- 1. Sync Play/Pause button & progress bar with footer player ---
          function syncPlaybackUI(state) {
            if (!state) return;
            var isThisSong = Number(state.songId) === Number(song.id);
            var isPlaying = isThisSong && !state.paused;

            document.querySelectorAll('.js-sd-play-icon').forEach(function (icon) {
              icon.className = (isPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill') + ' js-sd-play-icon';
            });
            document.querySelectorAll('.js-sd-play-label').forEach(function (label) {
              label.textContent = isPlaying ? 'Pause' : 'Play';
            });

            var pct = 0;
            var curText = '0:00';
            if (isThisSong && state.duration > 0) {
              pct = Math.max(0, Math.min(100, (state.currentTime / state.duration) * 100));
              curText = formatTime(state.currentTime);
            }
            document.querySelectorAll('.js-sd-progress').forEach(function (bar) {
              bar.style.width = pct + '%';
            });
            document.querySelectorAll('.js-sd-current').forEach(function (el) {
              el.textContent = curText;
            });
          }

          document.querySelectorAll('.js-sd-play').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
              e.preventDefault();
              if (window.musicSpotPlayer && typeof window.musicSpotPlayer.toggleSong === 'function') {
                window.musicSpotPlayer.toggleSong(song);
              }
            });
          });

          window.addEventListener('musicspot:playback-changed', function (e) {
            syncPlaybackUI(e.detail);
          });
          setTimeout(function () {
            if (window.musicSpotPlayer && typeof window.musicSpotPlayer.getAudioState === 'function') {
              syncPlaybackUI(window.musicSpotPlayer.getAudioState());
            }
          }, 100);

          // --- 2. Sync Like / Unlike button with footer & My Music ---
          function syncLikeUI(liked, animate) {
            document.querySelectorAll('.js-sd-like-icon').forEach(function (icon) {
              icon.className = (liked ? 'bi bi-heart-fill heart-liked' : 'bi bi-heart') + ' js-sd-like-icon';
              if (animate) {
                icon.classList.remove('heart-animate');
                void icon.offsetWidth;
                icon.classList.add('heart-animate');
              }
            });
            document.querySelectorAll('.js-sd-like-label').forEach(function (label) {
              label.textContent = liked ? 'Liked' : 'Like';
            });
          }

          document.querySelectorAll('.js-sd-like').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
              e.preventDefault();
              if (window.musicSpotPlayer && typeof window.musicSpotPlayer.toggleLikeById === 'function') {
                window.musicSpotPlayer.toggleLikeById(song.id);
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
          setTimeout(function () {
            if (window.musicSpotPlayer && typeof window.musicSpotPlayer.isLiked === 'function') {
              syncLikeUI(window.musicSpotPlayer.isLiked(song.id), false);
            }
          }, 150);

          // --- 3. Add to Playlist Modal (+ / - toggles) ---
          var atpModal = document.getElementById('add-to-playlist-modal');
          var atpClose = document.getElementById('atp-modal-close');
          var atpCancel = document.getElementById('atp-cancel');
          var atpSave = document.getElementById('atp-save');
          var atpError = document.getElementById('atp-error');
          var atpList = document.getElementById('atp-list');
          var selectedPlaylistIds = new Set();

          function setAtpError(msg) {
            if (!atpError) return;
            if (!msg) {
              atpError.textContent = '';
              atpError.classList.add('d-none');
            } else {
              atpError.textContent = msg;
              atpError.classList.remove('d-none');
            }
          }

          function closeAtpModal() {
            if (atpModal) atpModal.classList.add('d-none');
            document.body.classList.remove('ms-modal-open');
            setAtpError('');
          }

          function renderAtpList(playlists) {
            if (!atpList) return;
            atpList.innerHTML = '';

            if (!playlists || playlists.length === 0) {
              if (atpSave) atpSave.disabled = true;
              var empty = document.createElement('div');
              empty.className = 'text-center py-4 px-2 muted';
              empty.innerHTML =
                '<p class="mb-3">You haven&rsquo;t created any playlists yet.</p>' +
                '<a href="my-music.php" class="btn-p btn-sm2"><i class="bi bi-plus-lg"></i>Create Playlist</a>';
              atpList.appendChild(empty);
              return;
            }

            if (atpSave) atpSave.disabled = false;
            playlists.forEach(function (pl) {
              var row = document.createElement('div');
              row.className = 'srow py-2 mb-1';

              var main = document.createElement('div');
              main.className = 's-main gap-3';

              var cover = document.createElement('span');
              cover.className = (pl.covers && pl.covers.length > 0) ? 'cv cv44' : 'cv cv44 b';
              if (pl.covers && pl.covers.length > 0) {
                cover.style.backgroundImage = 'url("' + pl.covers[0].replace(/"/g, '\\"') + '")';
                cover.style.backgroundSize = 'cover';
                cover.style.backgroundPosition = 'center';
              }

              var txt = document.createElement('div');
              txt.className = 's-txt';

              var title = document.createElement('div');
              title.className = 's-title';
              title.style.fontSize = '15px';
              title.textContent = pl.name;

              var sub = document.createElement('div');
              sub.className = 's-sub';
              sub.textContent = pl.song_count + (pl.song_count === 1 ? ' song' : ' songs');

              txt.appendChild(title);
              txt.appendChild(sub);
              main.appendChild(cover);
              main.appendChild(txt);

              var toggleBtn = document.createElement('button');
              toggleBtn.type = 'button';

              function updateToggle() {
                var active = selectedPlaylistIds.has(Number(pl.id));
                toggleBtn.className = active ? 'btn-s btn-sm2 c-sage' : 'btn-p btn-sm2';
                toggleBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
                toggleBtn.setAttribute('aria-label', (active ? 'Remove from ' : 'Add to ') + pl.name);
                toggleBtn.innerHTML = active
                  ? '<i class="bi bi-dash-lg"></i>'
                  : '<i class="bi bi-plus-lg"></i>';
              }

              toggleBtn.addEventListener('click', function () {
                var pid = Number(pl.id);
                if (selectedPlaylistIds.has(pid)) {
                  selectedPlaylistIds.delete(pid);
                } else {
                  selectedPlaylistIds.add(pid);
                }
                updateToggle();
              });
              updateToggle();

              row.appendChild(main);
              row.appendChild(toggleBtn);
              atpList.appendChild(row);
            });
          }

          function openAtpModal() {
            setAtpError('');
            selectedPlaylistIds = new Set();
            if (atpList) atpList.innerHTML = '<p class="muted small text-center py-3 mb-0">Loading playlists&hellip;</p>';
            if (atpModal) atpModal.classList.remove('d-none');
            document.body.classList.add('ms-modal-open');

            fetch('api/playlists.php?for_song=' + encodeURIComponent(song.id))
              .then(function (res) { return res.json(); })
              .then(function (data) {
                if (!data || !data.ok) {
                  setAtpError((data && data.error) ? data.error : 'Could not load playlists.');
                  return;
                }
                var playlists = data.playlists || [];
                playlists.forEach(function (pl) {
                  if (pl.has_song) {
                    selectedPlaylistIds.add(Number(pl.id));
                  }
                });
                renderAtpList(playlists);
              })
              .catch(function () {
                setAtpError('Could not load playlists right now.');
              });
          }

          document.querySelectorAll('.js-sd-add-playlist').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
              e.preventDefault();
              openAtpModal();
            });
          });

          if (atpClose) atpClose.addEventListener('click', closeAtpModal);
          if (atpCancel) atpCancel.addEventListener('click', closeAtpModal);
          if (atpModal) {
            atpModal.addEventListener('click', function (e) {
              if (e.target === atpModal) closeAtpModal();
            });
          }
          document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && atpModal && !atpModal.classList.contains('d-none')) {
              closeAtpModal();
            }
          });

          if (atpSave) {
            atpSave.addEventListener('click', function () {
              atpSave.disabled = true;
              setAtpError('');
              fetch('api/playlists.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  action: 'set_song_playlists',
                  song_id: Number(song.id),
                  playlist_ids: Array.from(selectedPlaylistIds)
                })
              })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                  atpSave.disabled = false;
                  if (!data || !data.ok) {
                    setAtpError((data && data.error) ? data.error : 'Could not save playlist changes.');
                    return;
                  }
                  closeAtpModal();
                  showMsg(data.message || 'Playlists updated!');
                })
                .catch(function () {
                  atpSave.disabled = false;
                  setAtpError('Could not save playlist changes right now.');
                });
            });
          }

          // --- Share & Lyrics Coming Soon ---
          document.querySelectorAll('.js-sd-share').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
              e.preventDefault();
              showMsg('Share Feature Coming Soon');
            });
          });

          // --- Hide from friends / Show to friends toggle ---
          function syncHideSongUI(hidden) {
            document.querySelectorAll('.js-sd-hide-song').forEach(function (btn) {
              btn.setAttribute('data-hidden', hidden ? '1' : '0');
            });
            document.querySelectorAll('.js-sd-hide-icon').forEach(function (icon) {
              icon.className = 'bi ' + (hidden ? 'bi-eye' : 'bi-eye-slash') + ' js-sd-hide-icon';
            });
            document.querySelectorAll('.js-sd-hide-label').forEach(function (label) {
              label.textContent = hidden ? 'Show to friends' : 'Hide from friends';
            });
          }

          document.querySelectorAll('.js-sd-hide-song').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
              e.preventDefault();
              var body = new URLSearchParams({ action: 'toggle_song', song_id: String(song.id) });
              fetch('api/privacy.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
              })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                  if (!data || !data.ok) {
                    showMsg((data && data.error) ? data.error : 'Could not update song privacy.');
                    return;
                  }
                  syncHideSongUI(Boolean(data.is_hidden));
                  showMsg(data.message || 'Song privacy updated.');
                })
                .catch(function () {
                  showMsg('Network error. Please try again.');
                });
            });
          });

          document.querySelectorAll('.js-sd-lyrics').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
              e.preventDefault();
              showMsg('Lyrics Coming Soon');
            });
          });
        });
      </script>
  <?php endif; ?>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
