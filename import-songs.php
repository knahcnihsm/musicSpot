<?php
require_once __DIR__ . '/includes/auth.php';

// Allow ONLY on localhost
$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Forbidden: This script can only be run from localhost.');
}

require_once __DIR__ . '/config/db.php';

$getid3Path = __DIR__ . '/libs/getid3/getid3.php';
$audioDir   = __DIR__ . '/assets/audio';
$coverDir   = __DIR__ . '/assets/covers';
$batchSize  = 50;
$allowedExt = ['mp3', 'm4a', 'wav', 'ogg', 'flac', 'aac'];

// Make sure covers folder exists
if (!is_dir($coverDir)) {
    mkdir($coverDir, 0755, true);
}

// Collect all audio files recursively (including sub-folders)
$audioFiles = [];
if (is_dir($audioDir)) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($audioDir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $ext = strtolower($file->getExtension());
        if (in_array($ext, $allowedExt, true)) {
            $audioFiles[] = $file->getPathname();
        }
    }
    sort($audioFiles, SORT_STRING);
}

$totalFiles = count($audioFiles);
$offset     = max(0, (int) ($_GET['offset'] ?? 0));
$running    = isset($_GET['run']) && $_GET['run'] === '1';
$hasGetID3  = file_exists($getid3Path);

$importedCount = 0;
$skippedCount  = 0;
$errorCount    = 0;
$batchResults  = [];
$nextOffset    = $offset;
$isDone        = false;

// Process one batch of 50 songs
if ($running && $hasGetID3 && $offset < $totalFiles) {
    require_once $getid3Path;

    $getID3 = new getID3();
    $getID3->setOption(['encoding' => 'UTF-8']);

    $checkStmt  = $conn->prepare('SELECT id FROM songs WHERE audio_path = ? LIMIT 1');
    $insertStmt = $conn->prepare(
        'INSERT INTO songs (title, artist, album, cover_path, audio_path, duration) VALUES (?, ?, ?, ?, ?, ?)'
    );

    $batch = array_slice($audioFiles, $offset, $batchSize);

    foreach ($batch as $fullPath) {
        // Normalize relative path with forward slashes (e.g. assets/audio/sub/song.mp3)
        $relativePath = 'assets/audio/' . ltrim(
            str_replace('\\', '/', substr($fullPath, strlen($audioDir))),
            '/'
        );
        $fileName = pathinfo($fullPath, PATHINFO_FILENAME);

        // Skip if already imported
        $checkStmt->bind_param('s', $relativePath);
        $checkStmt->execute();
        $checkStmt->store_result();
        if ($checkStmt->num_rows > 0) {
            $skippedCount++;
            $batchResults[] = [
                'status' => 'skipped',
                'title'  => $fileName,
                'artist' => 'Already in database',
            ];
            continue;
        }

        // Read ID3 tags
        try {
            $info = $getID3->analyze($fullPath);
            $getID3->CopyTagsToComments($info);
        } catch (Throwable $e) {
            $errorCount++;
            $batchResults[] = [
                'status' => 'error',
                'title'  => $fileName,
                'artist' => 'Could not read tags: ' . $e->getMessage(),
            ];
            continue;
        }

        $title = trim((string) ($info['comments']['title'][0] ?? ''));
        if ($title === '') {
            $title = $fileName;
        }

        $artist = trim((string) ($info['comments']['artist'][0] ?? ''));
        if ($artist === '') {
            $artist = 'Unknown Artist';
        }

        $album = trim((string) ($info['comments']['album'][0] ?? ''));
        $album = $album !== '' ? $album : null;

        $duration = isset($info['playtime_seconds']) ? (int) round($info['playtime_seconds']) : 0;

        // Extract and save cover image if present
        $coverPath = null;
        $picture = $info['comments']['picture'][0] ?? ($info['id3v2']['APIC'][0] ?? null);
        if (is_array($picture) && !empty($picture['data'])) {
            $mime = strtolower((string) ($picture['image_mime'] ?? 'image/jpeg'));
            if ($mime === 'image/png') {
                $coverExt = 'png';
            } elseif ($mime === 'image/webp') {
                $coverExt = 'webp';
            } elseif ($mime === 'image/gif') {
                $coverExt = 'gif';
            } else {
                $coverExt = 'jpg';
            }
            // Use md5 hash so spaces, Tamil text, and special characters stay safe in filenames
            $coverFileName = md5($relativePath) . '.' . $coverExt;
            $coverFullPath = $coverDir . '/' . $coverFileName;
            if (!file_exists($coverFullPath)) {
                file_put_contents($coverFullPath, $picture['data']);
            }
            $coverPath = 'assets/covers/' . $coverFileName;
        }

        // Insert into database
        $insertStmt->bind_param('sssssi', $title, $artist, $album, $coverPath, $relativePath, $duration);
        if ($insertStmt->execute()) {
            $importedCount++;
            $batchResults[] = [
                'status' => 'imported',
                'title'  => $title,
                'artist' => $artist,
            ];
        } else {
            $errorCount++;
            $batchResults[] = [
                'status' => 'error',
                'title'  => $title,
                'artist' => 'DB error: ' . $insertStmt->error,
            ];
        }
    }

    $checkStmt->close();
    $insertStmt->close();

    $nextOffset = min($offset + count($batch), $totalFiles);
    $isDone = ($nextOffset >= $totalFiles);
} elseif ($running && $offset >= $totalFiles) {
    $isDone = true;
}

// Total songs currently in database
$totalInDb = 0;
$countResult = $conn->query('SELECT COUNT(*) AS cnt FROM songs');
if ($countResult) {
    $row = $countResult->fetch_assoc();
    $totalInDb = (int) $row['cnt'];
}

$processedSoFar = $running ? $nextOffset : $offset;
$percent = $totalFiles > 0 ? round(($processedSoFar / $totalFiles) * 100) : 0;

$pageTitle = 'Import Songs';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap py-4">
  <div class="page-head">
    <div>
      <h1>Import Local Songs</h1>
      <p>Scans <code>assets/audio</code> (including sub-folders) in batches of <?php echo $batchSize; ?> using local getID3.</p>
    </div>
    <div class="d-flex gap-2">
      <a href="index.php" class="btn-s">Back to Dashboard</a>
    </div>
  </div>

  <?php if (!$hasGetID3): ?>
    <div class="alert alert-danger" role="alert">
      <strong>Missing library:</strong> <code>libs/getid3/getid3.php</code> was not found.
      Please download getID3 and place the <code>getid3</code> folder inside <code>libs/</code>.
    </div>
  <?php endif; ?>

  <div class="row statrow gx-4">
    <div class="col-6 col-lg-3 stat">
      <div class="k">Files found</div>
      <div class="v c-blue"><?php echo $totalFiles; ?></div>
      <div class="n">in assets/audio</div>
    </div>
    <div class="col-6 col-lg-3 stat">
      <div class="k">In database</div>
      <div class="v c-sage"><?php echo $totalInDb; ?></div>
      <div class="n">songs table</div>
    </div>
    <div class="col-6 col-lg-3 stat">
      <div class="k">Batch imported</div>
      <div class="v"><?php echo $importedCount; ?></div>
      <div class="n">skipped: <?php echo $skippedCount; ?></div>
    </div>
    <div class="col-6 col-lg-3 stat">
      <div class="k">Progress</div>
      <div class="v c-gold"><?php echo $percent; ?>%</div>
      <div class="n"><?php echo $processedSoFar; ?> / <?php echo $totalFiles; ?> checked</div>
    </div>
  </div>

  <div class="card-ms p-4 sec">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <span class="lbl">Import Progress</span>
      <span class="mono muted"><?php echo $processedSoFar; ?> / <?php echo $totalFiles; ?></span>
    </div>
    <div class="track h12 mb-3">
      <i style="width: <?php echo $percent; ?>%"></i>
    </div>

    <?php if (!$running): ?>
      <p class="muted mb-3">
        Click below to start importing songs. Already-imported songs are skipped automatically,
        and covers are saved to <code>assets/covers</code>.
      </p>
      <?php if ($hasGetID3 && $totalFiles > 0): ?>
        <a href="import-songs.php?run=1&amp;offset=0" class="btn-p">
          <i class="bi bi-cloud-arrow-down"></i> Start Import
        </a>
      <?php endif; ?>
    <?php elseif ($isDone): ?>
      <div class="alert alert-success mb-3" role="status">
        <strong>Import complete!</strong> Checked all <?php echo $totalFiles; ?> files.
        Total songs in database: <strong><?php echo $totalInDb; ?></strong>.
      </div>
      <a href="import-songs.php" class="btn-s">Reset / Run Again</a>
    <?php else: ?>
      <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="muted">Continuing automatically to next batch&hellip;</span>
        <a href="import-songs.php?run=1&amp;offset=<?php echo $nextOffset; ?>" class="btn-p btn-sm2">
          Next Batch Now
        </a>
        <a href="import-songs.php?offset=<?php echo $nextOffset; ?>" class="btn-s btn-sm2">
          Pause
        </a>
      </div>
      <script>
        setTimeout(function () {
          window.location.href = 'import-songs.php?run=1&offset=<?php echo $nextOffset; ?>';
        }, 800);
      </script>
    <?php endif; ?>
  </div>

  <?php if (!empty($batchResults)): ?>
    <div class="card-ms p-4 sec">
      <h2 class="sec-t">
        Batch Results (<?php echo $offset + 1; ?>&ndash;<?php echo $nextOffset; ?>)
        <?php if ($errorCount > 0): ?>
          <span class="mono c-rose ms-2"><?php echo $errorCount; ?> error(s)</span>
        <?php endif; ?>
      </h2>
      <?php foreach ($batchResults as $item): ?>
        <div class="line-row gap-3">
          <div style="min-width: 0">
            <div class="s-title" style="font-size: 14px">
              <?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <div class="s-sub">
              <?php echo htmlspecialchars($item['artist'], ENT_QUOTES, 'UTF-8'); ?>
            </div>
          </div>
          <?php if ($item['status'] === 'imported'): ?>
            <span class="tag c-sage">Imported</span>
          <?php elseif ($item['status'] === 'skipped'): ?>
            <span class="tag muted">Skipped</span>
          <?php else: ?>
            <span class="tag c-rose">Error</span>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
