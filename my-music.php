<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'My Music';

require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1>My Music</h1>
      <p>
        Manage your liked songs, playlists, and followed artists.
      </p>
    </div>
    <button id="open-create-playlist" type="button" class="btn-p">
      <i class="bi bi-plus-lg"></i>Create Playlist
    </button>
  </div>

  <div class="tabs-ms" role="tablist" aria-label="My Music tabs">
    <a href="#" class="js-mm-tab on" data-tab="playlists" role="tab" aria-selected="true">
      My Playlists (<span id="playlists-tab-count">0</span>)
    </a>
    <a href="#" class="js-mm-tab" data-tab="liked" role="tab" aria-selected="false">
      Liked Songs (<span id="liked-tab-count">0</span>)
    </a>
    <a href="#" class="js-mm-tab" data-tab="artists" role="tab" aria-selected="false">
      Followed Artists
    </a>
  </div>

  <!-- My Playlists Tab -->
  <section id="tab-playlists" class="sec">
    <div id="playlists-error" class="alert alert-warning py-2 px-3 small d-none" role="alert"></div>

    <!-- Playlist Grid View -->
    <div id="playlists-grid-view">
      <div class="d-flex justify-content-between align-items-center sec-t">
        <h2>My Playlists (<span id="playlists-heading-count">0</span>)</h2>
      </div>
      <div id="playlists-grid" class="row g-3">
        <div class="col-12">
          <p class="muted small mb-0">Loading playlists&hellip;</p>
        </div>
      </div>
    </div>

    <!-- Playlist Detail View -->
    <div id="playlist-detail-view" class="d-none">
      <div class="mb-3">
        <button id="back-to-playlists" type="button" class="btn-s btn-sm2">
          <i class="bi bi-arrow-left"></i>Back to My Playlists
        </button>
      </div>

      <div class="card-ms p-3 p-md-4 mb-4">
        <div class="d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-3">
          <div class="d-flex align-items-center gap-3 min-w-0">
            <div id="pd-cover" class="pl-collage detail single"></div>
            <div style="min-width: 0">
              <div id="pd-visibility" class="kicker c-sage mb-1">PRIVATE</div>
              <h2 id="pd-name" class="h1 mb-1 text-truncate" style="font-size: 24px; line-height: 30px">Playlist</h2>
              <div id="pd-meta" class="s-sub">0 songs &bull; 0 min</div>
            </div>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <button id="pd-play-all" type="button" class="btn-p btn-sm2">
              <i class="bi bi-play-fill"></i>Play All
            </button>
            <button id="pd-edit" type="button" class="btn-s btn-sm2">
              <i class="bi bi-pencil"></i>Edit Details
            </button>
            <button id="pd-delete" type="button" class="btn-s btn-sm2 btn-danger2">
              <i class="bi bi-trash"></i>Delete Playlist
            </button>
          </div>
        </div>
      </div>

      <div id="pd-songs-list"></div>
    </div>
  </section>

  <!-- Liked Songs Tab (Dynamic from liked_songs table) -->
  <section id="tab-liked" class="sec d-none">
    <div class="d-flex justify-content-between align-items-center sec-t">
      <h2>Liked Songs (<span id="liked-heading-count">0</span>)</h2>
      <button id="play-all-liked" type="button" class="btn-p btn-sm2 d-none">
        <i class="bi bi-play-fill"></i>Play All
      </button>
    </div>

    <div id="liked-songs-error" class="alert alert-warning py-2 px-3 small d-none" role="alert"></div>
    <div id="liked-songs-list">
      <p class="muted small mb-0">Loading liked songs&hellip;</p>
    </div>
  </section>

  <!-- Followed Artists Tab (placeholder preserved) -->
  <section id="tab-artists" class="sec d-none">
    <div class="card-ms p-4 text-center muted">
      <p class="mb-0">Followed artists are coming soon.</p>
    </div>
  </section>
</main>

<!-- Create / Edit Playlist Modal -->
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

      <!-- Two-Column Song Selection Split View -->
      <div class="pl-split">
        <!-- LEFT COLUMN: Selected Songs -->
        <div class="pl-split-col pl-split-left">
          <div class="pl-split-head">
            <span class="flabel mb-0">Selected Songs (<span id="pl-selected-count">0</span>)</span>
          </div>
          <div id="pl-selected-list" class="ms-scroll-list pl-split-list">
            <p class="muted small text-center py-2 mb-0">No songs added yet. Pick songs from the right.</p>
          </div>
        </div>

        <!-- RIGHT COLUMN: Suggested Songs + Fixed Search Bar -->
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

<script src="assets/js/my-music.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/my-music.js'); ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
