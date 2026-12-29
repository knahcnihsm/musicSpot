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

$userId = (int) ($_SESSION['user_id'] ?? 0);
$hasNotesTable = ($r = $conn->query("SHOW TABLES LIKE 'song_notes'")) && $r->num_rows > 0;
$hasFilesTable = ($r = $conn->query("SHOW TABLES LIKE 'song_note_files'")) && $r->num_rows > 0;
$tablesReady = $hasNotesTable && $hasFilesTable;

// Group memories by song_id (ONE card per song, sorted by latest memory date DESC)
$songMemories = [];
$songMemoriesMap = [];

if ($tablesReady) {
    $stmt = $conn->prepare(
        'SELECT n.id AS note_id, n.song_id, n.note_text, n.created_at, n.updated_at,
                s.title, s.artist, s.cover_path
         FROM song_notes n
         INNER JOIN songs s ON s.id = n.song_id
         WHERE n.user_id = ?
         ORDER BY GREATEST(n.created_at, COALESCE(n.updated_at, n.created_at)) DESC, n.id DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();

    $fileStmt = $conn->prepare(
        'SELECT id, file_path, file_name, file_type, mime_type, file_size
         FROM song_note_files
         WHERE note_id = ?
         ORDER BY id ASC'
    );

    while ($row = $res->fetch_assoc()) {
        $sid = (int) $row['song_id'];
        $nid = (int) $row['note_id'];
        $noteText = trim((string) ($row['note_text'] ?? ''));

        // Fetch attached files for this note
        $files = [];
        $photoCount = 0;
        $videoCount = 0;
        $fileStmt->bind_param('i', $nid);
        $fileStmt->execute();
        $fRes = $fileStmt->get_result();
        while ($fRow = $fRes->fetch_assoc()) {
            $ftype = ($fRow['file_type'] === 'video') ? 'video' : 'image';
            if ($ftype === 'video') {
                $videoCount++;
            } else {
                $photoCount++;
            }
            $files[] = [
                'id'        => (int) $fRow['id'],
                'file_path' => encodeMediaUrl((string) $fRow['file_path']),
                'file_name' => (string) $fRow['file_name'],
                'file_type' => $ftype,
                'mime_type' => (string) $fRow['mime_type'],
            ];
        }

        if (!isset($songMemoriesMap[$sid])) {
            $songMemoriesMap[$sid] = [
                'song_id'       => $sid,
                'title'         => (string) $row['title'],
                'artist'        => (string) $row['artist'],
                'cover_url'     => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
                'latest_at_f'   => date('M j, Y', strtotime((string) ($row['updated_at'] ?: $row['created_at']))),
                'memory_count'  => 0,
                'text_count'    => 0,
                'photo_count'   => 0,
                'video_count'   => 0,
                'notes'         => [],
            ];
        }

        $songMemoriesMap[$sid]['memory_count']++;
        if ($noteText !== '') {
            $songMemoriesMap[$sid]['text_count']++;
        }
        $songMemoriesMap[$sid]['photo_count'] += $photoCount;
        $songMemoriesMap[$sid]['video_count'] += $videoCount;
        $songMemoriesMap[$sid]['notes'][] = [
            'id'           => $nid,
            'note_text'    => $noteText,
            'created_at_f' => date('M j, Y', strtotime((string) $row['created_at'])),
            'files'        => $files,
        ];
    }

    $fileStmt->close();
    $stmt->close();

    // Preserve newest-first order of first appearance
    $songMemories = array_values($songMemoriesMap);
}

$pageTitle = 'Music Memories';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1>Music Memories</h1>
      <p>
        Personal notes, uploaded photos, and uploaded videos linked to your favourite songs.
      </p>
    </div>
    <div class="d-flex gap-2">
      <button id="mem-show-panel-btn" type="button" class="btn-s">
        <i class="bi bi-layout-sidebar-inset"></i>Show Panel
      </button>
    </div>
  </div>

  <?php if (!$tablesReady): ?>
    <div class="alert alert-warning py-2 px-3 small mb-4" role="alert">
      The <code>song_notes</code> and <code>song_note_files</code> tables are missing. Import
      <code>database/song_notes.sql</code> in phpMyAdmin to enable Music Memories.
    </div>
  <?php endif; ?>

  <?php if (empty($songMemories)): ?>
    <div class="card-ms p-5 text-center sec">
      <i class="bi bi-journal-music c-gold d-block mb-3" style="font-size: 40px"></i>
      <h2 class="h2 mb-2">Your music memories will appear here.</h2>
      <p class="muted mb-4">Open any song and click <strong>Add Note</strong> to save personal notes, photos, or videos.</p>
      <a href="index.php" class="btn-p">
        <i class="bi bi-music-note-list"></i>Browse Songs
      </a>
    </div>
  <?php else: ?>
    <div class="d-flex justify-content-between align-items-center sec-t">
      <h2>Songs with Memories</h2>
      <span class="mono muted"><?php echo count($songMemories); ?> <?php echo count($songMemories) === 1 ? 'song' : 'songs'; ?></span>
    </div>

    <div class="row g-3 g-md-4 sec">
      <?php foreach ($songMemories as $item): ?>
        <div class="col-12 col-sm-6 col-lg-4 col-xl-3">
          <div
            class="pl-card js-memory-card"
            data-song-id="<?php echo $item['song_id']; ?>"
            role="button"
            tabindex="0"
            aria-label="View memories for <?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>"
          >
            <div class="pl-collage single mb-3">
              <?php if ($item['cover_url'] !== ''): ?>
                <span style="background-image: url('<?php echo htmlspecialchars($item['cover_url'], ENT_QUOTES, 'UTF-8'); ?>')"></span>
              <?php else: ?>
                <span class="d-flex align-items-center justify-content-center" style="background: linear-gradient(135deg, #2a313a, #1a1e24)">
                  <i class="bi bi-music-note-beamed muted" style="font-size: 32px"></i>
                </span>
              <?php endif; ?>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-1 gap-2">
              <span class="mono c-gold">
                <?php echo $item['memory_count']; ?> <?php echo $item['memory_count'] === 1 ? 'memory' : 'memories'; ?>
              </span>
              <span class="mono muted" style="font-size: 11px"><?php echo htmlspecialchars($item['latest_at_f'], ENT_QUOTES, 'UTF-8'); ?></span>
            </div>

            <div class="s-title mb-1 text-truncate"><?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="s-sub mb-2 text-truncate"><?php echo htmlspecialchars($item['artist'], ENT_QUOTES, 'UTF-8'); ?></div>

            <div class="d-flex flex-wrap gap-2">
              <?php if ($item['text_count'] > 0): ?>
                <span class="tag muted"><i class="bi bi-journal-text me-1"></i><?php echo $item['text_count']; ?></span>
              <?php endif; ?>
              <?php if ($item['photo_count'] > 0): ?>
                <span class="tag c-sage"><i class="bi bi-image me-1"></i><?php echo $item['photo_count']; ?></span>
              <?php endif; ?>
              <?php if ($item['video_count'] > 0): ?>
                <span class="tag c-blue"><i class="bi bi-camera-video me-1"></i><?php echo $item['video_count']; ?></span>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<!-- Centered Two-Panel Expanding Modal: Song Preview (Left) + Memories (Right) -->
<div id="memories-modal" class="ms-modal-backdrop d-none" role="dialog" aria-modal="true" aria-labelledby="mem-modal-title">
  <div id="mem-split-modal" class="mem-split-modal">
    <!-- LEFT PANEL: Foreground Song Preview -->
    <div class="mem-split-left">
      <div class="ms-modal-head">
        <span class="mono muted" style="font-size: 11px; letter-spacing: 0.5px">MEMORY PREVIEW</span>
        <button id="mem-modal-close" type="button" class="btn btn-sm border-0 bg-transparent muted p-1 flex-shrink-0" aria-label="Close popup">
          <i class="bi bi-x-lg" style="font-size: 18px"></i>
        </button>
      </div>
      <div class="ms-modal-body text-center">
        <div id="mem-modal-cover" class="pl-collage single mb-3 mx-auto" style="max-width: 240px"></div>
        <div id="mem-modal-count" class="mono c-gold mb-1">0 memories</div>
        <h2 id="mem-modal-title" class="h2 mb-1 text-truncate">Song Title</h2>
        <div id="mem-modal-artist" class="s-sub mb-3 text-truncate">Artist</div>
        <div id="mem-modal-indicators" class="d-flex flex-wrap justify-content-center gap-2 mb-2"></div>
      </div>
      <div class="ms-modal-foot justify-content-between align-items-center">
        <button id="mem-modal-done" type="button" class="btn-s">Close</button>
        <button id="mem-modal-view-details" type="button" class="btn-p">
          View Details <i class="bi bi-arrow-right"></i>
        </button>
      </div>
    </div>

    <!-- RIGHT PANEL: Expands smoothly from behind the left popup -->
    <div id="mem-split-right" class="mem-split-right" aria-hidden="true">
      <div class="mem-split-right-inner">
        <div class="ms-modal-head">
          <div style="min-width: 0">
            <span class="mono c-sage" style="font-size: 11px; letter-spacing: 0.5px">SAVED MEMORIES</span>
            <div id="mem-split-right-sub" class="s-sub text-truncate">All notes &amp; media</div>
          </div>
          <button id="mem-split-collapse" type="button" class="btn btn-sm border-0 bg-transparent muted p-1 flex-shrink-0" aria-label="Hide memories panel" title="Hide memories">
            <i class="bi bi-x-lg" style="font-size: 16px"></i>
          </button>
        </div>
        <div id="mem-split-right-body" class="ms-modal-body"></div>
        <div class="ms-modal-foot justify-content-start align-items-center">
          <a id="mem-split-song-link" href="index.php" class="btn-s btn-sm2">
            <i class="bi bi-box-arrow-up-right"></i>Open Song Details
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Right-Side Sliding Drawer: Selected Song Memories OR All Saved Memories -->
<div id="memories-drawer-backdrop" class="ms-drawer-backdrop" aria-hidden="true"></div>
<aside id="memories-drawer" class="ms-drawer" role="dialog" aria-modal="true" aria-labelledby="mem-drawer-title">
  <div class="ms-modal-head">
    <div style="min-width: 0">
      <h2 id="mem-drawer-title" class="mb-0 text-truncate" style="font-size: 20px">Saved Memories</h2>
      <div id="mem-drawer-subtitle" class="s-sub text-truncate">Organized by song</div>
    </div>
    <button id="mem-drawer-close" type="button" class="btn btn-sm border-0 bg-transparent muted p-1 flex-shrink-0" aria-label="Close drawer">
      <i class="bi bi-x-lg" style="font-size: 18px"></i>
    </button>
  </div>
  <div id="mem-drawer-body" class="ms-modal-body"></div>
  <div id="mem-drawer-foot" class="ms-modal-foot d-none justify-content-between align-items-center">
    <button id="mem-drawer-all-btn" type="button" class="btn-s btn-sm2">
      <i class="bi bi-arrow-left"></i>All Memories
    </button>
    <a id="mem-drawer-song-link" href="index.php" class="btn-p btn-sm2">
      <i class="bi bi-box-arrow-up-right"></i>Song Details
    </a>
  </div>
</aside>

<script id="memories-data" type="application/json"><?php
  echo json_encode($songMemories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
?></script>
<script src="assets/js/memories.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/memories.js'); ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
