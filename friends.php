<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Friends';

require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1>Friends</h1>
      <p>Connect with other MusicSpot listeners and manage your friend requests.</p>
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

  <!-- Three tabs: Friends, Requests, Find People -->
  <div class="tabs-ms" role="tablist" aria-label="Friends sections">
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
  <section id="tab-friends" class="sec" role="tabpanel">
    <div id="friends-list" class="card-ms p-3">
      <p class="muted small mb-0">Loading friends&hellip;</p>
    </div>
  </section>

  <!-- Tab 2: Requests (Received and Sent) -->
  <section id="tab-requests" class="sec d-none" role="tabpanel">
    <div class="row g-4">
      <div class="col-12 col-lg-6">
        <h2 class="sec-t" style="font-size: 18px">
          Received (<span id="count-received">0</span>)
        </h2>
        <div id="received-list" class="card-ms p-3">
          <p class="muted small mb-0">Loading received requests&hellip;</p>
        </div>
      </div>
      <div class="col-12 col-lg-6">
        <h2 class="sec-t" style="font-size: 18px">
          Sent (<span id="count-sent">0</span>)
        </h2>
        <div id="sent-list" class="card-ms p-3">
          <p class="muted small mb-0">Loading sent requests&hellip;</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Tab 3: Find People -->
  <section id="tab-find" class="sec d-none" role="tabpanel">
    <div class="field mb-3" style="max-width: 460px">
      <i class="bi bi-search" aria-hidden="true"></i>
      <input
        id="people-search-input"
        type="search"
        placeholder="Search by username or full name..."
        aria-label="Search people by username or full name"
      />
    </div>
    <div id="search-people-list" class="card-ms p-3">
      <p class="muted small mb-0">Type a username or name to find people on MusicSpot.</p>
    </div>
  </section>
</main>

<!-- My Active Note Centered Popup -->
<div id="my-note-modal" class="ms-modal-backdrop d-none" role="dialog" aria-modal="true" aria-label="Your song note">
  <div class="ms-modal" style="width: 440px; max-width: calc(100vw - 24px)">
    <div class="ms-modal-head">
      <h2 class="mb-0" style="font-size: 18px">Your Note</h2>
      <button id="mns-close-btn" type="button" class="btn btn-sm border-0 bg-transparent muted p-1" aria-label="Close">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>
    <div class="ms-modal-body">
      <div class="card-ms p-3 mb-3">
        <div class="d-flex align-items-center gap-3">
          <span id="mns-cover" class="cv cv48" style="background-size: cover; background-position: center"></span>
          <div style="min-width: 0; flex: 1">
            <div id="mns-song" class="s-title text-truncate" style="font-size: 15px"></div>
            <div id="mns-artist" class="s-sub text-truncate"></div>
          </div>
          <button id="mns-play-btn" type="button" class="btn-p btn-sm2 flex-shrink-0">
            <i id="mns-play-icon" class="bi bi-play-fill"></i><span id="mns-play-label">Play</span>
          </button>
        </div>
        <div class="track mt-3"><i id="mns-progress" style="width: 0%"></i></div>
        <div id="mns-clip-label" class="mono muted mt-1" style="font-size: 11px">0:00 - 0:30</div>
        <p id="mns-text" class="small mt-2 mb-0 d-none" style="white-space: pre-wrap; word-break: break-word"></p>
      </div>
      <div class="d-grid gap-2">
        <button id="mns-new-btn" type="button" class="btn-p btn-block">Leave a new note</button>
        <button id="mns-delete-btn" type="button" class="btn-s btn-block btn-danger2">Delete note</button>
      </div>
    </div>
  </div>
</div>

<!-- Friend Note Centered Popup -->
<div id="friend-note-view-modal" class="ms-modal-backdrop d-none" role="dialog" aria-modal="true" aria-label="Friend song note">
  <div class="ms-modal" style="width: 440px; max-width: calc(100vw - 24px)">
    <div class="ms-modal-head">
      <div class="d-flex align-items-center gap-2 min-w-0">
        <span id="fns-avatar" class="av l40"></span>
        <div style="min-width: 0">
          <div id="fns-name" class="s-title text-truncate" style="font-size: 15px"></div>
          <div id="fns-time" class="mono muted" style="font-size: 11px"></div>
        </div>
      </div>
      <button id="fns-close-btn" type="button" class="btn btn-sm border-0 bg-transparent muted p-1 flex-shrink-0" aria-label="Close">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>
    <div class="ms-modal-body">
      <div class="card-ms p-3 mb-3">
        <div class="d-flex align-items-center gap-3">
          <span id="fns-cover" class="cv cv56" style="background-size: cover; background-position: center"></span>
          <div style="min-width: 0; flex: 1">
            <div id="fns-song-title" class="s-title text-truncate" style="font-size: 15px"></div>
            <div id="fns-song-artist" class="s-sub text-truncate"></div>
          </div>
          <button id="fns-play-btn" type="button" class="btn-p btn-sm2 flex-shrink-0">
            <i id="fns-play-icon" class="bi bi-play-fill"></i><span id="fns-play-label">Play</span>
          </button>
        </div>
        <div class="track mt-3"><i id="fns-progress" style="width: 0%"></i></div>
        <div id="fns-clip-label" class="mono muted mt-1" style="font-size: 11px">0:00 - 0:30</div>
        <p id="fns-note-text" class="small mt-2 mb-0 d-none" style="white-space: pre-wrap; word-break: break-word"></p>
      </div>
      <div class="d-grid gap-2">
        <a id="fns-profile-link" href="friends.php" class="btn-s btn-block">View Profile</a>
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
<?php require_once __DIR__ . '/includes/footer.php'; ?>
