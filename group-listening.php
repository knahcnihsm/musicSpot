<?php
require_once __DIR__ . '/includes/auth.php';

// Pre-fill room code when opened from an invite link (group-listening.php?code=XXXXXX)
$prefillCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['code'] ?? '')));
$prefillCode = substr($prefillCode, 0, 6);

$pageTitle = 'Listen Together';
$activePage = 'friends.php';
require_once __DIR__ . '/includes/header.php';
?>
<style>
  .gl {
    max-width: 960px;
    padding-block: 24px 120px;
  }
  .gl .box {
    background: var(--s1);
    border: 1px solid var(--line, #2a2f3a);
    border-radius: 12px;
    padding: 20px;
    height: 100%;
  }
  .gl-code-display {
    font: 700 28px/34px var(--mono);
    letter-spacing: 6px;
    color: var(--sage);
  }
  .gl-member-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--line, #2a2f3a);
  }
  .gl-member-row:last-child {
    border-bottom: 0;
    padding-bottom: 0;
  }
  .gl-search-results {
    max-height: 280px;
    overflow-y: auto;
  }
  .gl-song-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px;
    border-radius: 10px;
  }
  .gl-song-row:hover {
    background: var(--s2);
  }
  .gl-queue-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--line, #2a2f3a);
  }
  .gl-queue-row:last-child {
    border-bottom: 0;
    padding-bottom: 0;
  }
</style>
<main class="wrap gl">
  <a href="friends.php" class="muted text-decoration-none d-inline-flex align-items-center gap-2">
    <i class="bi bi-arrow-left"></i>Friends
  </a>
  <div class="page-head pt-2">
    <div>
      <h1>Listen Together</h1>
      <p>Create a private room or join a friend&rsquo;s room with a 6-character code.</p>
    </div>
  </div>

  <!-- Status / error alert -->
  <div id="gl-alert" class="alert py-2 px-3 small d-none mb-3" role="alert"></div>

  <!-- Lobby: Create Room & Join with code -->
  <section id="gl-lobby" class="row g-3">
    <div class="col-12 col-md-6">
      <div class="box d-flex flex-column justify-content-between gap-3">
        <div>
          <h2 class="h5 mb-2">Start a Room</h2>
          <p class="muted small mb-0">
            Create a room and share the invite link or 6-character code with your accepted friends.
          </p>
        </div>
        <div>
          <button id="gl-create-btn" type="button" class="btn-p">
            <i class="bi bi-plus-lg"></i>Create Room
          </button>
        </div>
      </div>
    </div>

    <div class="col-12 col-md-6">
      <div class="box d-flex flex-column justify-content-between gap-3">
        <div>
          <h2 class="h5 mb-2">Join with code</h2>
          <p class="muted small mb-0">
            Enter a friend&rsquo;s 6-character room code to join their room.
          </p>
        </div>
        <form id="gl-join-form" class="d-flex flex-wrap gap-2" novalidate>
          <input
            id="gl-code-input"
            type="text"
            class="inp mono text-uppercase flex-grow-1"
            style="min-width: 150px; letter-spacing: 3px"
            maxlength="6"
            placeholder="ABC123"
            value="<?php echo htmlspecialchars($prefillCode, ENT_QUOTES, 'UTF-8'); ?>"
            aria-label="Room code"
            autocomplete="off"
          />
          <button id="gl-join-btn" type="submit" class="btn-s flex-shrink-0">Join Room</button>
        </form>
      </div>
    </div>
  </section>

  <!-- Active Room View -->
  <section id="gl-room" class="d-none">
    <!-- Room Header -->
    <div class="box mb-3">
      <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div>
          <div class="d-flex align-items-center gap-2 mb-1">
            <span class="mono muted small">ROOM CODE</span>
            <span id="gl-role-badge" class="tag c-gold">Host</span>
          </div>
          <div id="gl-room-code" class="gl-code-display">------</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <button id="gl-invite-btn" type="button" class="btn-p btn-sm2">
            <i class="bi bi-person-plus-fill"></i>Invite friends
          </button>
          <button id="gl-copy-link" type="button" class="btn-s btn-sm2">
            <i class="bi bi-link-45deg"></i>Copy invite link
          </button>
          <button id="gl-leave-btn" type="button" class="btn-s btn-sm2 btn-danger2">
            Leave
          </button>
        </div>
      </div>
    </div>

    <!-- Now Playing + Song Search -->
    <div class="row g-3 mb-3">
      <div class="col-12 col-md-5">
        <div class="box d-flex flex-column justify-content-between gap-3">
          <div>
            <div class="d-flex justify-content-between align-items-center mb-3">
              <span class="mono muted small">NOW PLAYING</span>
              <span id="gl-play-status" class="tag">Idle</span>
            </div>

            <div class="d-flex align-items-center gap-3 mb-2">
              <span id="gl-np-cover" class="cv cv56 a flex-shrink-0" style="background-size: cover; background-position: center"></span>
              <div style="min-width: 0; flex: 1">
                <div id="gl-np-title" class="s-title text-truncate">No song selected</div>
                <div id="gl-np-artist" class="s-sub text-truncate">Search for a song to start listening</div>
              </div>
            </div>

            <div id="gl-last-action" class="s-sub mt-2">Waiting for someone to pick a song.</div>
          </div>

          <div>
            <button id="gl-join-audio-btn" type="button" class="btn-p btn-block d-none mb-2">
              <i class="bi bi-volume-up-fill"></i>Join audio
            </button>
            <div class="s-sub">
              Use the bottom player bar to play, pause, seek, next or previous. Every member stays in sync.
            </div>
          </div>
        </div>
      </div>

      <div class="col-12 col-md-7">
        <div class="box">
          <h2 class="h5 mb-2">Play a Song</h2>
          <div class="field mb-2">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input
              id="gl-song-search"
              type="search"
              placeholder="Search title, artist, or album..."
              aria-label="Search songs to play for everyone"
            />
          </div>
          <div id="gl-search-results" class="gl-search-results">
            <p class="muted small mb-0">Type a song name to play it for everyone in the room.</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Up Next Shared Queue -->
    <div class="box mb-3">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Up Next (<span id="gl-queue-count">0</span>)</h2>
        <span class="s-sub">Shared room queue</span>
      </div>
      <div id="gl-queue-list">
        <p class="muted small mb-0">Queue is empty. Add songs from the search box above.</p>
      </div>
    </div>

    <!-- Members -->
    <div class="box">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Members (<span id="gl-members-count">0</span>)</h2>
        <span class="mono muted small"><i class="bi bi-circle-fill c-sage me-1" style="font-size: 8px"></i>Live</span>
      </div>
      <div id="gl-members-list">
        <p class="muted small mb-0">Waiting for members&hellip;</p>
      </div>
    </div>
  </section>
</main>
<script src="assets/js/group-listening.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/group-listening.js'); ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
