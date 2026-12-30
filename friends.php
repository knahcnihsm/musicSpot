<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';

// Ensure CSRF token exists for post uploads, likes, comments, and deletes
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = (string) $_SESSION['csrf_token'];

// Check if logged-in user is already inside an active Group Listening room
$activeRoomCode = '';
$meId = (int) ($_SESSION['user_id'] ?? 0);
$hasRooms = ($r = $conn->query("SHOW TABLES LIKE 'rooms'")) && $r->num_rows > 0;
$hasMembers = ($r = $conn->query("SHOW TABLES LIKE 'room_members'")) && $r->num_rows > 0;
if ($meId > 0 && $hasRooms && $hasMembers) {
    $rs = $conn->prepare(
        'SELECT r.code
         FROM room_members rm
         INNER JOIN rooms r ON r.id = rm.room_id
         WHERE rm.user_id = ? AND r.is_active = 1
         ORDER BY rm.last_seen DESC
         LIMIT 1'
    );
    $rs->bind_param('i', $meId);
    $rs->execute();
    $rRow = $rs->get_result()->fetch_assoc();
    $rs->close();
    if ($rRow && !empty($rRow['code'])) {
        $activeRoomCode = (string) $rRow['code'];
    }
}

$pageTitle = 'Friends';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1>Friends</h1>
      <p>Connect with other MusicSpot listeners and manage your friend requests.</p>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <button id="open-friends-modal-btn" type="button" class="btn-s position-relative">
        <i class="bi bi-person-lines-fill"></i>Friends
        <span id="friends-pending-badge" class="bell-badge position-static ms-1 d-none">0</span>
      </button>
      <a
        id="friends-gl-btn"
        href="<?php echo $activeRoomCode !== '' ? ('group-listening.php?code=' . rawurlencode($activeRoomCode)) : 'group-listening.php'; ?>"
        class="<?php echo $activeRoomCode !== '' ? 'btn-p' : 'btn-s'; ?>"
      >
        <i class="bi bi-people-fill"></i><span id="friends-gl-label"><?php echo $activeRoomCode !== '' ? 'Return to room' : 'Group Listening'; ?></span>
      </a>
    </div>
  </div>

  <!-- Error / status message box -->
  <div id="friends-alert" class="alert py-2 px-3 small d-none mb-3" role="alert"></div>

  <!-- Instagram-style Friend Song Notes row -->
  <section class="sec" aria-label="Friend song notes">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <span class="mono muted" style="letter-spacing: 0.5px">SONG NOTES &bull; 24H</span>
      <span id="my-note-streak-badge" class="mono c-gold small d-none"></span>
    </div>
    <div id="friend-notes-row" class="ig-notes-tray">
      <p class="muted small mb-0">Loading notes&hellip;</p>
    </div>
  </section>

  <!-- Post & Audio Feed (below notes tray) -->
  <section id="posts-section" class="sec" aria-label="Post and Audio feed" data-csrf="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div>
        <h2 class="mb-0" style="font-size: 20px">Post &amp; Audio</h2>
        <div class="s-sub">Share short videos or audio clips with your friends.</div>
      </div>
      <button id="open-new-post-btn" type="button" class="btn-p">
        <i class="bi bi-plus-lg"></i>New Post
      </button>
    </div>

    <div id="posts-alert" class="alert py-2 px-3 small d-none mb-3" role="alert"></div>
    <div id="posts-feed" class="posts-feed">
      <p class="muted small mb-0">Loading posts&hellip;</p>
    </div>
    <div class="text-center mt-3">
      <button id="posts-load-more" type="button" class="btn-s d-none">Load more</button>
    </div>
  </section>
</main>

<!-- Friends Popup Modal (Friends / Requests / Find People) -->
<div id="friends-modal" class="ms-modal-backdrop d-none" role="dialog" aria-modal="true" aria-labelledby="friends-modal-title">
  <div class="ms-modal" style="width: 720px; max-width: calc(100vw - 24px); max-height: 85vh">
    <div class="ms-modal-head">
      <h2 id="friends-modal-title" class="mb-0" style="font-size: 20px">Friends</h2>
      <button id="friends-modal-close" type="button" class="btn btn-sm border-0 bg-transparent muted p-1" aria-label="Close friends modal">
        <i class="bi bi-x-lg" style="font-size: 18px"></i>
      </button>
    </div>
    <div class="ms-modal-body" style="overflow-y: auto">
      <div class="tabs-ms mb-3" role="tablist" aria-label="Friends sections">
        <a href="#friends" class="js-fr-tab on" data-tab="friends" role="tab" aria-selected="true" aria-controls="tab-friends">
          Friends (<span id="count-friends">0</span>)
        </a>
        <a href="#requests" class="js-fr-tab" data-tab="requests" role="tab" aria-selected="false" aria-controls="tab-requests">
          Requests (<span id="count-requests">0</span>)
        </a>
        <a href="#find" class="js-fr-tab" data-tab="find" role="tab" aria-selected="false" aria-controls="tab-find">
          Find People
        </a>
      </div>

      <!-- Tab 1: Friends -->
      <section id="tab-friends" role="tabpanel">
        <div id="friends-list">
          <p class="muted small mb-0">Loading friends&hellip;</p>
        </div>
      </section>

      <!-- Tab 2: Requests (Received and Sent) -->
      <section id="tab-requests" class="d-none" role="tabpanel">
        <div class="row g-4">
          <div class="col-12 col-md-6">
            <h3 class="sec-t mb-2" style="font-size: 16px">
              Received (<span id="count-received">0</span>)
            </h3>
            <div id="received-list">
              <p class="muted small mb-0">Loading received requests&hellip;</p>
            </div>
          </div>
          <div class="col-12 col-md-6">
            <h3 class="sec-t mb-2" style="font-size: 16px">
              Sent (<span id="count-sent">0</span>)
            </h3>
            <div id="sent-list">
              <p class="muted small mb-0">Loading sent requests&hellip;</p>
            </div>
          </div>
        </div>
      </section>

      <!-- Tab 3: Find People -->
      <section id="tab-find" class="d-none" role="tabpanel">
        <div class="field mb-3">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input
            id="people-search-input"
            type="search"
            placeholder="Search by username or full name..."
            aria-label="Search people by username or full name"
          />
        </div>
        <div id="search-people-list">
          <p class="muted small mb-0">Type a username or name to find people on MusicSpot.</p>
        </div>
      </section>
    </div>
  </div>
</div>

<!-- New Post Modal (Video or Audio) -->
<div id="new-post-modal" class="ms-modal-backdrop d-none" role="dialog" aria-modal="true" aria-labelledby="np-modal-title">
  <div class="ms-modal" style="width: 560px; max-width: calc(100vw - 24px); max-height: 90vh">
    <div class="ms-modal-head">
      <h2 id="np-modal-title" class="mb-0" style="font-size: 20px">New Post</h2>
      <button id="np-modal-close" type="button" class="btn btn-sm border-0 bg-transparent muted p-1" aria-label="Close modal">
        <i class="bi bi-x-lg" style="font-size: 18px"></i>
      </button>
    </div>
    <div class="ms-modal-body" style="overflow-y: auto">
      <div id="np-error" class="alert alert-danger py-2 px-3 small d-none" role="alert"></div>

      <!-- File Picker -->
      <div class="mb-3">
        <label class="flabel" for="np-file-input">Video or Audio File</label>
        <input
          id="np-file-input"
          type="file"
          class="inp"
          accept="video/mp4,video/webm,audio/mpeg,audio/mp4,.mp4,.webm,.mp3,.m4a"
        />
        <div class="s-sub mt-1">Video: MP4/WebM (max 50 MB, max 60s) &bull; Audio: MP3/M4A (max 10 MB)</div>
      </div>

      <!-- Live Preview -->
      <div id="np-preview-wrap" class="mb-3 d-none">
        <video id="np-video-preview" class="w-100 rounded-3 d-none" style="max-height: 260px; background: #000" controls playsinline></video>
        <audio id="np-audio-preview" class="w-100 d-none" controls></audio>
        <div id="np-file-meta" class="mono muted small mt-1"></div>
      </div>

      <!-- Optional Caption -->
      <div class="mb-3">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <label class="flabel mb-0" for="np-caption">Caption (optional)</label>
          <span id="np-caption-count" class="mono muted" style="font-size: 11px">0/200</span>
        </div>
        <textarea id="np-caption" class="inp" rows="2" maxlength="200" placeholder="Say something about this clip..."></textarea>
      </div>

      <!-- Optional Song Tag -->
      <div class="mb-3">
        <label class="flabel" for="np-song-search">Tag a song (optional)</label>
        <div id="np-song-picked" class="post-song-chip d-none mb-2">
          <span id="np-song-picked-label" class="text-truncate"></span>
          <button id="np-song-clear" type="button" class="btn btn-sm border-0 bg-transparent muted p-0 ms-2" aria-label="Remove tagged song">
            <i class="bi bi-x-lg"></i>
          </button>
        </div>
        <div class="field mb-2">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input id="np-song-search" type="search" placeholder="Search songs to tag..." aria-label="Search songs to tag" />
        </div>
        <div id="np-song-results" class="ms-scroll-list d-none" style="max-height: 150px"></div>
      </div>

      <!-- Upload Progress -->
      <div id="np-progress-wrap" class="d-none mb-2">
        <div class="d-flex justify-content-between small mono muted mb-1">
          <span>Uploading&hellip;</span>
          <span id="np-progress-pct">0%</span>
        </div>
        <div class="track h8"><i id="np-progress-bar" style="width: 0%"></i></div>
      </div>
    </div>
    <div class="ms-modal-foot justify-content-end gap-2">
      <button id="np-cancel-btn" type="button" class="btn-s">Cancel</button>
      <button id="np-submit-btn" type="button" class="btn-p" disabled>Share Post</button>
    </div>
  </div>
</div>

<!-- My Active Note Centered Popup (box-less rotating CD matching friend popup) -->
<div id="my-note-modal" class="ms-modal-backdrop fns-backdrop d-none" role="dialog" aria-modal="true" aria-labelledby="mns-song">
  <button id="mns-close-btn" type="button" class="fns-close-btn" aria-label="Close">
    <i class="bi bi-x-lg"></i>
  </button>

  <div class="ms-modal fns-modal--bare">
    <!-- Hidden legacy text nodes kept in DOM so friends.js continues to work -->
    <span id="mns-artist" class="d-none"></span>
    <span id="mns-clip-label" class="d-none">0:00 - 0:30</span>

    <div class="fns-stage-wrap">
      <div class="fns-top-row">
        <div id="mns-note-bubble" class="fns-bubble">
          <p id="mns-text" class="fns-note-text d-none"></p>
        </div>
      </div>

      <div id="mns-disc-stage" class="fns-disc-stage">
        <div class="fns-disc-glow" aria-hidden="true"></div>
        <div id="mns-disc" class="fns-disc" role="button" tabindex="0" aria-label="Play or pause song clip">
          <span class="fns-disc-grooves" aria-hidden="true"></span>
          <span class="fns-disc-shine" aria-hidden="true"></span>
          <span id="mns-cover" class="fns-disc-cover a" aria-hidden="true"></span>
          <span class="fns-disc-hole" aria-hidden="true"></span>
        </div>

        <a id="mns-profile-link" href="profile.php" class="fns-avatar-link" aria-label="View your profile">
          <span class="fns-thought-dot" aria-hidden="true"></span>
          <span id="mns-avatar" class="av fns-avatar"></span>
        </a>

        <button id="mns-play-btn" type="button" class="fns-play-btn" aria-label="Play or pause song clip">
          <i id="mns-play-icon" class="bi bi-play-fill"></i>
          <span id="mns-play-label" class="visually-hidden">Play</span>
        </button>
      </div>

      <div id="mns-song" class="fns-song-title text-truncate"></div>

      <div id="mns-wave" class="fns-wave" aria-hidden="true">
        <svg class="fns-wave-svg fns-wave-base" viewBox="0 0 300 28" preserveAspectRatio="none">
          <path class="fns-wave-path" d="M0 14 Q15 2 30 14 T60 14 T90 14 T120 14 T150 14 T180 14 T210 14 T240 14 T270 14 T300 14"/>
        </svg>
        <div id="mns-progress" class="fns-wave-fill">
          <svg class="fns-wave-svg fns-wave-accent" viewBox="0 0 300 28" preserveAspectRatio="none">
            <path class="fns-wave-path" d="M0 14 Q15 2 30 14 T60 14 T90 14 T120 14 T150 14 T180 14 T210 14 T240 14 T270 14 T300 14"/>
          </svg>
        </div>
      </div>

      <div class="fns-actions">
        <button id="mns-like-btn" type="button" class="fns-action-btn" aria-label="View likes" aria-expanded="false" aria-controls="mns-sheet-panel">
          <i class="bi bi-heart"></i>
          <span id="mns-like-count" class="fns-count-badge">0</span>
        </button>
      </div>

      <div class="fns-owner-actions">
        <button id="mns-new-btn" type="button" class="fns-pill-btn">Leave a new note</button>
        <button id="mns-delete-btn" type="button" class="fns-pill-btn fns-pill-danger">Delete note</button>
      </div>
    </div>
  </div>

  <!-- Glass Bottom Sheet for Owner Liked-by List -->
  <div id="mns-sheet-panel" class="fns-sheet-panel" aria-hidden="true" aria-label="Liked by">
    <div class="fns-sheet-head">
      <button id="mns-sheet-close" type="button" class="fns-sheet-close" aria-label="Close likes">
        <span class="fns-drag-handle" aria-hidden="true"></span>
      </button>
      <span id="mns-sheet-title" class="fns-sheet-heading">Liked by</span>
    </div>
    <div id="mns-sheet-list" class="fns-sheet-list" aria-live="polite"></div>
    <div id="mns-sheet-error" class="fns-sheet-error d-none" role="alert"></div>
  </div>
</div>

<!-- Friend Note Centered Popup (box-less Instagram-Notes style with rotating CD) -->
<div id="friend-note-view-modal" class="ms-modal-backdrop fns-backdrop d-none" role="dialog" aria-modal="true" aria-labelledby="fns-song-title">
  <button id="fns-close-btn" type="button" class="fns-close-btn" aria-label="Close">
    <i class="bi bi-x-lg"></i>
  </button>

  <div class="ms-modal fns-modal--bare">
    <!-- Hidden legacy text nodes kept in DOM so friends.js continues to work -->
    <span id="fns-name" class="d-none"></span>
    <span id="fns-time" class="d-none"></span>
    <span id="fns-song-artist" class="d-none"></span>
    <span id="fns-clip-label" class="d-none">0:00 - 0:30</span>

    <div class="fns-stage-wrap">
      <div class="fns-top-row">
        <div id="fns-note-bubble" class="fns-bubble">
          <p id="fns-note-text" class="fns-note-text d-none"></p>
        </div>
      </div>

      <div id="fns-disc-stage" class="fns-disc-stage">
        <div class="fns-disc-glow" aria-hidden="true"></div>
        <div id="fns-disc" class="fns-disc" role="button" tabindex="0" aria-label="Play or pause song clip">
          <span class="fns-disc-grooves" aria-hidden="true"></span>
          <span class="fns-disc-shine" aria-hidden="true"></span>
          <span id="fns-cover" class="fns-disc-cover a" aria-hidden="true"></span>
          <span class="fns-disc-hole" aria-hidden="true"></span>
        </div>

        <a id="fns-profile-link" href="friends.php" class="fns-avatar-link" aria-label="View friend profile">
          <span class="fns-thought-dot" aria-hidden="true"></span>
          <span id="fns-avatar" class="av fns-avatar"></span>
        </a>

        <button id="fns-play-btn" type="button" class="fns-play-btn" aria-label="Play or pause song clip">
          <i id="fns-play-icon" class="bi bi-play-fill"></i>
          <span id="fns-play-label" class="visually-hidden">Play</span>
        </button>
      </div>

      <div id="fns-song-title" class="fns-song-title text-truncate"></div>

      <div id="fns-wave" class="fns-wave" aria-hidden="true">
        <svg class="fns-wave-svg fns-wave-base" viewBox="0 0 300 28" preserveAspectRatio="none">
          <path class="fns-wave-path" d="M0 14 Q15 2 30 14 T60 14 T90 14 T120 14 T150 14 T180 14 T210 14 T240 14 T270 14 T300 14"/>
        </svg>
        <div id="fns-progress" class="fns-wave-fill">
          <svg class="fns-wave-svg fns-wave-accent" viewBox="0 0 300 28" preserveAspectRatio="none">
            <path class="fns-wave-path" d="M0 14 Q15 2 30 14 T60 14 T90 14 T120 14 T150 14 T180 14 T210 14 T240 14 T270 14 T300 14"/>
          </svg>
        </div>
      </div>

      <div class="fns-actions">
        <button id="fns-like-btn" type="button" class="fns-action-btn" aria-label="Like note" aria-pressed="false">
          <i id="fns-like-icon" class="bi bi-heart"></i>
          <span id="fns-like-count" class="d-none">0</span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- "New Song Note" Wide Two-Column Modal with Instagram-Style Waveform Clipper -->
<div id="friend-note-modal" class="ms-modal-backdrop d-none" role="dialog" aria-modal="true" aria-labelledby="fn-modal-title">
  <div class="ms-modal fn-modal-lg">
    <div class="ms-modal-head">
      <h2 id="fn-modal-title" class="mb-0" style="font-size: 20px">New Song Note</h2>
      <button id="fn-modal-close" type="button" class="btn btn-sm border-0 bg-transparent muted p-1" aria-label="Close modal">
        <i class="bi bi-x-lg" style="font-size: 18px"></i>
      </button>
    </div>
    <div class="ms-modal-body">
      <div id="fn-modal-error" class="alert alert-danger py-2 px-3 small d-none" role="alert"></div>

      <div class="fn-grid">
        <!-- LEFT COLUMN: Avatar + live bubble + text input (0/60) -->
        <div class="fn-left-col">
          <div class="d-flex flex-column align-items-center mb-3 pt-2">
            <div class="ig-note-bubble preview-bubble">
              <div class="ig-song-line justify-content-center">
                <i class="bi bi-music-note-beamed c-sage"></i>
                <span id="fn-preview-song" class="text-truncate">Pick a song...</span>
              </div>
              <div id="fn-preview-artist" class="ig-note-artist"></div>
              <div id="fn-preview-text" class="ig-note-text text-center d-none"></div>
            </div>
            <div class="ig-av-wrap">
              <span id="fn-preview-avatar" class="ig-av is-mine has-note"></span>
            </div>
          </div>

          <div class="w-100">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <label class="flabel mb-0" for="fn-note-text">Note text (optional)</label>
              <span id="fn-char-count" class="mono muted" style="font-size: 11px">0/60</span>
            </div>
            <input
              id="fn-note-text"
              type="text"
              class="inp"
              maxlength="60"
              placeholder="Share a thought..."
            />
          </div>
        </div>

        <!-- RIGHT COLUMN: Switches between Song List view and 30s Waveform Clipper view -->
        <div class="fn-right-col">
          <!-- View A: Search + Chosen song at top + Scrollable suggestions -->
          <div id="fn-view-list">
            <div id="fn-chosen-bar" class="fn-chosen-bar d-none" role="button" tabindex="0" title="Adjust 30-second clip">
              <span id="fn-chosen-cover" class="cv cv40" style="background-size: cover; background-position: center"></span>
              <div style="min-width: 0; flex: 1">
                <div id="fn-chosen-title" class="s-title text-truncate" style="font-size: 14px"></div>
                <div id="fn-chosen-meta" class="s-sub text-truncate"></div>
              </div>
              <span class="mono c-sage flex-shrink-0" style="font-size: 11px">Trim</span>
            </div>

            <div class="field mb-2">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input id="fn-song-search" type="search" placeholder="Search songs or artists..." aria-label="Search songs" />
            </div>
            <div id="fn-suggestions-label" class="mono muted mb-2" style="font-size: 11px; letter-spacing: 0.5px">RECENTLY PLAYED</div>
            <div id="fn-song-results" class="ms-scroll-list fn-list-scroll">
              <p class="muted small text-center py-3 mb-0">Loading recently played songs&hellip;</p>
            </div>
          </div>

          <!-- View B: Instagram-style 30-second Waveform Selector -->
          <div id="fn-view-clipper" class="d-none">
            <div class="d-flex align-items-center gap-2 mb-3">
              <button id="fn-clip-back" type="button" class="btn-s btn-sm2 flex-shrink-0" aria-label="Back to song list">
                <i class="bi bi-arrow-left"></i>
              </button>
              <span id="fn-clip-cover" class="cv cv44 flex-shrink-0" style="background-size: cover; background-position: center"></span>
              <div style="min-width: 0; flex: 1">
                <div id="fn-clip-song-title" class="s-title text-truncate" style="font-size: 15px"></div>
                <div id="fn-clip-song-artist" class="s-sub text-truncate"></div>
              </div>
              <button id="fn-clip-play-btn" type="button" class="btn-p btn-sm2 flex-shrink-0">
                <i id="fn-clip-play-icon" class="bi bi-play-fill"></i><span id="fn-clip-play-label">Play</span>
              </button>
            </div>

            <div class="position-relative pt-2 mb-2">
              <div id="fn-wave-viewport" class="fn-wave-viewport">
                <div id="fn-wave-track" class="fn-wave-track"></div>
                <div id="fn-wave-window" class="fn-wave-window">
                  <span id="fn-badge-30" class="fn-badge-30">30</span>
                </div>
              </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-2">
              <span id="fn-clip-range-label" class="mono c-sage" style="font-size: 12px">0:00 - 0:30</span>
              <span id="fn-clip-hint" class="s-sub">Drag waveform to choose 30s</span>
            </div>

            <div class="fn-whole-bar mb-3">
              <div id="fn-whole-window" class="fn-whole-window"></div>
              <div id="fn-whole-playhead" class="fn-whole-playhead"></div>
            </div>

            <div class="d-flex justify-content-end">
              <button id="fn-clip-finished" type="button" class="btn-p">Finished</button>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="ms-modal-foot justify-content-end align-items-center">
      <button id="fn-cancel-btn" type="button" class="btn-s">Cancel</button>
      <button id="fn-save-btn" type="button" class="btn-p" disabled>Share</button>
    </div>
  </div>
</div>

<script src="assets/js/friends.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/friends.js'); ?>" defer></script>
<script src="assets/js/posts.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/posts.js'); ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
