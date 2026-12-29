<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/moods.php';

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
$preselectedMood = normalizeMood((string) ($_GET['mood'] ?? 'Happy')) ?? 'Happy';
$hasMoods = hasMoodsTable($conn);

$search = trim((string) ($_GET['q'] ?? ''));
$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$totalSongs = 0;
$songs = [];
$songMoodMap = [];

// Build prepared WHERE clause for optional search
$whereSql = '';
$whereTypes = '';
$whereParams = [];
if ($search !== '') {
    $like = '%' . $search . '%';
    $whereSql = 'WHERE title LIKE ? OR artist LIKE ? OR album LIKE ?';
    $whereTypes = 'sss';
    $whereParams = [$like, $like, $like];
}

// Count total matching songs
$cntSql = "SELECT COUNT(*) AS cnt FROM songs {$whereSql}";
$cntStmt = $conn->prepare($cntSql);
if ($whereTypes !== '') {
    $cntStmt->bind_param($whereTypes, ...$whereParams);
}
$cntStmt->execute();
$totalSongs = (int) ($cntStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
$cntStmt->close();

$totalPages = max(1, (int) ceil($totalSongs / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Load 50 songs for current page
$listSql = "SELECT id, title, artist, album, cover_path, duration
            FROM songs {$whereSql}
            ORDER BY title ASC, id ASC
            LIMIT ? OFFSET ?";
$listStmt = $conn->prepare($listSql);
if ($whereTypes !== '') {
    $bindTypes = $whereTypes . 'ii';
    $bindParams = array_merge($whereParams, [$perPage, $offset]);
    $listStmt->bind_param($bindTypes, ...$bindParams);
} else {
    $listStmt->bind_param('ii', $perPage, $offset);
}
$listStmt->execute();
$res = $listStmt->get_result();
$songIds = [];
while ($row = $res->fetch_assoc()) {
    $sid = (int) $row['id'];
    $songIds[] = $sid;
    $songs[] = [
        'id' => $sid,
        'title' => (string) $row['title'],
        'artist' => (string) $row['artist'],
        'album' => (string) ($row['album'] ?? ''),
        'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
        'duration_f' => formatDuration((int) ($row['duration'] ?? 0)),
    ];
}
$listStmt->close();

// Fetch existing mood tags for the visible 50 songs (private to logged-in user)
if ($hasMoods && $me > 0 && !empty($songIds)) {
    $placeholders = implode(',', array_fill(0, count($songIds), '?'));
    $mTypes = 'i' . str_repeat('i', count($songIds));
    $mParams = array_merge([$me], $songIds);
    $mStmt = $conn->prepare(
        "SELECT song_id, mood FROM song_moods WHERE user_id = ? AND song_id IN ({$placeholders}) ORDER BY mood ASC"
    );
    $mStmt->bind_param($mTypes, ...$mParams);
    $mStmt->execute();
    $mRes = $mStmt->get_result();
    while ($mRow = $mRes->fetch_assoc()) {
        $sid = (int) $mRow['song_id'];
        $songMoodMap[$sid][] = (string) $mRow['mood'];
    }
    $mStmt->close();
}

function buildTagPageUrl(int $targetPage, string $q, string $mood): string
{
    $params = ['page' => $targetPage, 'mood' => $mood];
    if ($q !== '') {
        $params['q'] = $q;
    }
    return 'mood-tag.php?' . http_build_query($params);
}

$pageTitle = 'Tag Song Moods';
$activePage = 'mood.php';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1>Tag Song Moods</h1>
      <p>Select songs and assign one or more private mood tags.</p>
    </div>
    <a href="mood.php?mood=<?php echo rawurlencode($preselectedMood); ?>" class="btn-s">
      <i class="bi bi-arrow-left"></i>Back to <?php echo htmlspecialchars($preselectedMood, ENT_QUOTES, 'UTF-8'); ?>
    </a>
  </div>

  <?php if (!$hasMoods): ?>
    <div class="card-ms p-4 text-center mb-4">
      <h2 class="mb-2" style="font-size: 18px">Mood &amp; Emotion is not ready yet</h2>
      <p class="s-sub mb-0">Import <code>database/song_moods.sql</code> in phpMyAdmin before tagging songs.</p>
    </div>
  <?php else: ?>
    <div id="mood-tag-alert" class="alert py-2 px-3 small d-none mb-3" role="status"></div>

    <!-- Search + Bulk Action Bar -->
    <div class="card-ms p-3 mb-3">
      <div class="row g-3 align-items-end">
        <div class="col-12 col-lg-6">
          <form method="get" action="mood-tag.php" class="d-flex gap-2">
            <input type="hidden" name="mood" value="<?php echo htmlspecialchars($preselectedMood, ENT_QUOTES, 'UTF-8'); ?>" />
            <div class="field flex-grow-1">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input
                type="search"
                name="q"
                value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>"
                placeholder="Search title, artist, or album..."
                aria-label="Search songs"
              />
            </div>
            <button type="submit" class="btn-s flex-shrink-0">Search</button>
            <?php if ($search !== ''): ?>
              <a href="mood-tag.php?mood=<?php echo rawurlencode($preselectedMood); ?>" class="btn-s flex-shrink-0">Clear</a>
            <?php endif; ?>
          </form>
        </div>

        <div class="col-12 col-lg-6">
          <div class="d-flex flex-wrap justify-content-lg-end align-items-center gap-2">
            <select id="bulk-mood-select" class="inp" style="width: auto; min-width: 150px" aria-label="Choose mood">
              <?php foreach ($allowedMoods as $mName): ?>
                <option value="<?php echo htmlspecialchars($mName, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $mName === $preselectedMood ? ' selected' : ''; ?>>
                  <?php echo htmlspecialchars($mName, ENT_QUOTES, 'UTF-8'); ?>
                </option>
              <?php endforeach; ?>
            </select>
            <button id="bulk-add-btn" type="button" class="btn-p flex-shrink-0">
              <i class="bi bi-plus-lg"></i>Add to selected (<span id="selected-count">0</span>)
            </button>
          </div>
        </div>
      </div>
    </div>

    <?php if (empty($songs)): ?>
      <div class="card-ms p-4 text-center muted">
        No songs found<?php echo $search !== '' ? ' matching "' . htmlspecialchars($search, ENT_QUOTES, 'UTF-8') . '"' : ''; ?>.
      </div>
    <?php else: ?>
      <div class="card-ms p-2 p-sm-3 mb-3">
        <div class="d-flex justify-content-between align-items-center px-2 pb-2 mb-2 border-bottom" style="border-color: var(--line) !important">
          <label class="d-inline-flex align-items-center gap-2 mb-0" style="cursor: pointer">
            <input id="select-all-songs" type="checkbox" class="form-check-input m-0" />
            <span class="s-sub">Select all on this page</span>
          </label>
          <span class="mono muted" style="font-size: 11px">
            <?php echo $totalSongs; ?> songs &bull; Page <?php echo $page; ?> of <?php echo $totalPages; ?>
          </span>
        </div>

        <?php foreach ($songs as $song):
            $sid = $song['id'];
            $tags = $songMoodMap[$sid] ?? [];
        ?>
          <div class="srow gap-2 py-2" data-song-id="<?php echo $sid; ?>">
            <div class="s-main" style="gap: 12px">
              <input
                type="checkbox"
                class="form-check-input m-0 flex-shrink-0 js-song-check"
                value="<?php echo $sid; ?>"
                aria-label="Select <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
              />
              <?php if ($song['cover_url'] !== ''): ?>
                <span class="cv cv40 flex-shrink-0" style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"></span>
              <?php else: ?>
                <span class="cv cv40 a flex-shrink-0"></span>
              <?php endif; ?>
              <div class="s-txt" style="flex: 1">
                <a href="song-details.php?id=<?php echo $sid; ?>" class="s-title d-block text-truncate" style="font-size: 14px">
                  <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>
                </a>
                <div class="s-sub text-truncate"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="d-flex flex-wrap gap-1 mt-1 js-row-moods" data-song-id="<?php echo $sid; ?>">
                  <?php foreach ($tags as $tag): ?>
                    <span class="mood-tag-pill" data-mood="<?php echo htmlspecialchars($tag, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($tag, ENT_QUOTES, 'UTF-8'); ?></span>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>
            <div class="s-end d-none d-sm-flex"><?php echo htmlspecialchars($song['duration_f'], ENT_QUOTES, 'UTF-8'); ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Pagination -->
      <?php if ($totalPages > 1): ?>
        <nav class="d-flex justify-content-between align-items-center mb-4" aria-label="Songs pagination">
          <?php if ($page > 1): ?>
            <a href="<?php echo htmlspecialchars(buildTagPageUrl($page - 1, $search, $preselectedMood), ENT_QUOTES, 'UTF-8'); ?>" class="btn-s btn-sm2">
              <i class="bi bi-chevron-left"></i>Previous
            </a>
          <?php else: ?>
            <span></span>
          <?php endif; ?>

          <span class="mono muted">Page <?php echo $page; ?> / <?php echo $totalPages; ?></span>

          <?php if ($page < $totalPages): ?>
            <a href="<?php echo htmlspecialchars(buildTagPageUrl($page + 1, $search, $preselectedMood), ENT_QUOTES, 'UTF-8'); ?>" class="btn-s btn-sm2">
              Next<i class="bi bi-chevron-right"></i>
            </a>
          <?php else: ?>
            <span></span>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>

    <script>
      document.addEventListener('DOMContentLoaded', function () {
        var selectAll = document.getElementById('select-all-songs');
        var checkboxes = Array.prototype.slice.call(document.querySelectorAll('.js-song-check'));
        var selectedCount = document.getElementById('selected-count');
        var moodSelect = document.getElementById('bulk-mood-select');
        var addBtn = document.getElementById('bulk-add-btn');
        var alertBox = document.getElementById('mood-tag-alert');

        function showAlert(msg, isError) {
          if (!alertBox) return;
          alertBox.textContent = msg;
          alertBox.className = isError
            ? 'alert alert-danger py-2 px-3 small mb-3'
            : 'alert alert-success py-2 px-3 small mb-3';
        }

        function updateCount() {
          var checked = checkboxes.filter(function (cb) { return cb.checked; }).length;
          if (selectedCount) selectedCount.textContent = String(checked);
          if (selectAll && checkboxes.length > 0) {
            selectAll.checked = checked === checkboxes.length;
            selectAll.indeterminate = checked > 0 && checked < checkboxes.length;
          }
        }

        checkboxes.forEach(function (cb) {
          cb.addEventListener('change', updateCount);
        });

        if (selectAll) {
          selectAll.addEventListener('change', function () {
            checkboxes.forEach(function (cb) { cb.checked = selectAll.checked; });
            updateCount();
          });
        }

        if (addBtn) {
          addBtn.addEventListener('click', function () {
            var ids = checkboxes.filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; });
            var mood = moodSelect ? moodSelect.value : '';

            if (!ids.length) {
              showAlert('Please select at least one song first.', true);
              return;
            }
            if (!mood) {
              showAlert('Please choose a mood.', true);
              return;
            }

            addBtn.disabled = true;
            var body = new URLSearchParams();
            body.append('action', 'bulk_add');
            body.append('mood', mood);
            ids.forEach(function (id) { body.append('song_ids[]', id); });

            fetch('api/moods.php', {
              method: 'POST',
              headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
              body: body.toString()
            })
              .then(function (res) { return res.json(); })
              .then(function (data) {
                addBtn.disabled = false;
                if (!data || !data.ok) {
                  showAlert((data && data.error) ? data.error : 'Could not tag songs.', true);
                  return;
                }

                // Append the new mood pill on each selected song row without reload
                (data.song_ids || []).forEach(function (sid) {
                  var container = document.querySelector('.js-row-moods[data-song-id="' + sid + '"]');
                  if (!container) return;
                  var exists = container.querySelector('[data-mood="' + data.mood + '"]');
                  if (!exists) {
                    var pill = document.createElement('span');
                    pill.className = 'mood-tag-pill';
                    pill.setAttribute('data-mood', data.mood);
                    pill.textContent = data.mood;
                    container.appendChild(pill);
                  }
                });

                checkboxes.forEach(function (cb) { cb.checked = false; });
                updateCount();
                showAlert(data.message || 'Mood tags saved.', false);
              })
              .catch(function () {
                addBtn.disabled = false;
                showAlert('Network error. Please try again.', true);
              });
          });
        }
      });
    </script>
  <?php endif; ?>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
