<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'My Music';

require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap mm-page">
  <div class="page-head mm-head">
    <h1>My Music</h1>
    <button id="open-create-playlist" type="button" class="btn-p">
      <i class="bi bi-plus-lg"></i>Create Playlist
    </button>
  </div>

  <!-- Three Glass Capsule Tabs (no repeated headings below) -->
  <div class="mm-tabs" role="tablist" aria-label="My Music tabs">
    <button type="button" class="mm-tab js-mm-tab on" data-tab="playlists" role="tab" aria-selected="true">
      My Playlists <span class="mono mm-tab-count" id="playlists-tab-count">0</span>
    </button>
    <button type="button" class="mm-tab js-mm-tab" data-tab="liked" role="tab" aria-selected="false">
      Liked Songs <span class="mono mm-tab-count" id="liked-tab-count">0</span>
    </button>
    <button type="button" class="mm-tab js-mm-tab" data-tab="artists" role="tab" aria-selected="false">
      Followed Artists <span class="mono mm-tab-count" id="artists-tab-count">0</span>
    </button>
  </div>

  <!-- 1. My Playlists Tab -->
  <section id="tab-playlists" class="mm-section">
    <div id="playlists-error" class="alert alert-warning py-2 px-3 small d-none" role="alert"></div>

    <!-- Playlist Grid View (2 columns on mobile, no card boxes) -->
    <div id="playlists-grid-view">
      <div id="playlists-grid" class="row g-3 g-md-4">
        <div class="col-12">
          <p class="muted small mb-0">Loading playlists&hellip;</p>
        </div>
      </div>
    </div>

    <!-- Playlist Detail View -->
    <div id="playlist-detail-view" class="d-none">
      <div class="mb-3">
        <button id="back-to-playlists" type="button" class="btn-s btn-sm2">
          <i class="bi bi-arrow-left"></i>Back
        </button>
      </div>

      <div class="mm-detail-head mb-4">
        <div class="d-flex align-items-center gap-3 gap-md-4 min-w-0">
          <div id="pd-cover" class="pl-collage detail single"></div>
          <div style="min-width: 0">
            <h2 id="pd-name" class="h1 mb-1 text-truncate" style="font-size: 26px; line-height: 32px">Playlist</h2>
            <div id="pd-meta" class="s-sub">0 songs &bull; 0 min</div>
          </div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
          <button id="pd-play-all" type="button" class="btn-p btn-sm2">
            <i class="bi bi-play-fill"></i>Play All
          </button>
          <button id="pd-shuffle" type="button" class="btn-s btn-sm2">
            <i class="bi bi-shuffle"></i>Shuffle
          </button>
          <button id="pd-edit" type="button" class="btn-s btn-sm2">
            <i class="bi bi-pencil"></i>Edit
          </button>
          <button id="pd-delete" type="button" class="btn-s btn-sm2 btn-danger2">
            <i class="bi bi-trash"></i>Delete
          </button>
        </div>
      </div>

      <div id="pd-songs-list" class="mm-song-list"></div>
    </div>
  </section>

  <!-- 2. Liked Songs Tab -->
  <section id="tab-liked" class="mm-section d-none">
    <div class="d-flex justify-content-end mb-3">
      <button id="play-all-liked" type="button" class="btn-p btn-sm2 d-none">
        <i class="bi bi-play-fill"></i>Play All
      </button>
    </div>
    <div id="liked-songs-error" class="alert alert-warning py-2 px-3 small d-none" role="alert"></div>
    <div id="liked-songs-list" class="mm-song-list">
      <p class="muted small mb-0">Loading liked songs&hellip;</p>
    </div>
  </section>

  <!-- 3. Followed Artists Tab -->
  <section id="tab-artists" class="mm-section d-none">
    <div id="artists-error" class="alert alert-warning py-2 px-3 small d-none" role="alert"></div>

    <!-- Artists Grid View -->
    <div id="artists-grid-view">
      <div class="d-flex justify-content-end mb-3">
        <button id="open-follow-artist" type="button" class="btn-p btn-sm2">
          <i class="bi bi-plus-lg"></i>Follow Artist
        </button>
      </div>
      <div id="followed-artists-grid" class="mm-artists-grid">
        <p class="muted small mb-0">Loading artists&hellip;</p>
      </div>
    </div>

    <!-- Artist Songs Detail View -->
    <div id="artist-detail-view" class="d-none">
      <div class="mb-3">
        <button id="back-to-artists" type="button" class="btn-s btn-sm2">
          <i class="bi bi-arrow-left"></i>Back
        </button>
      </div>

      <div class="mm-detail-head mb-4">
        <div class="d-flex align-items-center gap-3 gap-md-4 min-w-0">
          <div id="ad-cover" class="mm-artist-detail-cover"></div>
          <div style="min-width: 0">
            <h2 id="ad-name" class="h1 mb-1 text-truncate" style="font-size: 26px; line-height: 32px">Artist</h2>
            <div id="ad-meta" class="s-sub">0 songs</div>
          </div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
          <button id="ad-play-all" type="button" class="btn-p btn-sm2">
            <i class="bi bi-play-fill"></i>Play All
          </button>
          <button id="ad-shuffle" type="button" class="btn-s btn-sm2">
            <i class="bi bi-shuffle"></i>Shuffle
          </button>
          <button id="ad-unfollow" type="button" class="btn-s btn-sm2 btn-danger2">
            Unfollow
          </button>
        </div>
      </div>

      <div id="ad-songs-list" class="mm-song-list"></div>
    </div>
  </section>
</main>

<!-- Create / Edit Playlist Modal (existing features preserved) -->
<div id="playlist-modal" class="ms-modal-backdrop d-none" role="dialog" aria-modal="true" aria-labelledby="pl-modal-title">
  <div class="ms-modal">
    <div class="ms-modal-head">
      <h2 id="pl-modal-title" class="mb-0" style="font-size: 20px">Create New Playlist</h2>
      <button id="pl-modal-close" type="button" class="btn btn-sm border-0 bg-transparent muted p-1" aria-label="Close modal">
        <i class="bi bi-x-lg" style="font-size: 18px"></i>
      </button>
    </div>

    <div class="ms-modal-body">
      <div id="pl-modal-error" class="alert alert-danger py-2 px-3 small d-none" role="alert"></div>

      <div class="row g-3 mb-3">
        <div class="col-12 col-sm-8">
          <label class="flabel" for="pl-name-input">Playlist Name</label>
          <input id="pl-name-input" type="text" class="inp" maxlength="150" placeholder="Enter playlist name..." required />
        </div>
        <div class="col-12 col-sm-4">
          <label class="flabel" for="pl-visibility-input">Visibility</label>
          <select id="pl-visibility-input" class="inp">
            <option value="private">Private</option>
            <option value="public">Public</option>
          </select>
        </div>
      </div>

      <div class="pl-split">
        <div class="pl-split-col pl-split-left">
          <div class="pl-split-head">
            <span class="flabel mb-0">Selected Songs (<span id="pl-selected-count">0</span>)</span>
          </div>
          <div id="pl-selected-list" class="ms-scroll-list pl-split-list">
            <p class="muted small text-center py-2 mb-0">No songs added yet. Pick songs from the right.</p>
          </div>
        </div>

        <div class="pl-split-col pl-split-right">
          <div class="pl-split-head">
            <span id="pl-suggestions-label" class="flabel mb-0">Suggested Songs</span>
          </div>
          <div class="field mb-2 flex-shrink-0">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input id="pl-song-search" type="search" placeholder="Search songs or artists..." aria-label="Search songs or artists" />
          </div>
          <div id="pl-search-results" class="ms-scroll-list pl-split-list">
            <p class="muted small text-center py-2 mb-0">Loading suggested songs&hellip;</p>
          </div>
        </div>
      </div>
    </div>

    <div class="ms-modal-foot">
      <button id="pl-modal-cancel" type="button" class="btn-s">Cancel</button>
      <button id="pl-modal-save" type="button" class="btn-p">Save Playlist</button>
    </div>
  </div>
</div>

<!-- Follow Artist Search Modal -->
<div id="follow-artist-modal" class="ms-modal-backdrop d-none" role="dialog" aria-modal="true" aria-labelledby="fa-modal-title">
  <div class="ms-modal" style="width: 520px; max-width: calc(100vw - 24px)">
    <div class="ms-modal-head">
      <h2 id="fa-modal-title" class="mb-0" style="font-size: 20px">Follow Artist</h2>
      <button id="fa-modal-close" type="button" class="btn btn-sm border-0 bg-transparent muted p-1" aria-label="Close modal">
        <i class="bi bi-x-lg" style="font-size: 18px"></i>
      </button>
    </div>

    <div class="ms-modal-body">
      <div id="fa-modal-error" class="alert alert-danger py-2 px-3 small d-none" role="alert"></div>
      <div class="field mb-3">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input id="fa-search-input" type="search" placeholder="Search artists..." aria-label="Search artists to follow" />
      </div>
      <div id="fa-results" class="ms-scroll-list" style="max-height: 360px">
        <p class="muted small text-center py-3 mb-0">Loading artists&hellip;</p>
      </div>
    </div>

    <div class="ms-modal-foot">
      <button id="fa-modal-done" type="button" class="btn-s">Done</button>
    </div>
  </div>
</div>

<script src="assets/js/my-music.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/my-music.js'); ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
