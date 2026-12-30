<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/avatar.php';
require_once __DIR__ . '/includes/artist-image.php';

// Encode each path segment safely for spaces, Tamil text, and special characters
function encodeMediaUrl(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    return implode('/', array_map('rawurlencode', $parts));
}

// Format seconds as m:ss (example: 222 -> 3:42)
function formatDuration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0:00';
    }
    return floor($seconds / 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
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

// Split artist field by commas, trim, merge aliases, and ignore "Unknown Artist"
function splitArtists(string $artistField): array
{
    $result = [];
    foreach (explode(',', $artistField) as $part) {
        $raw = trim($part);
        if ($raw === '' || strcasecmp($raw, 'Unknown Artist') === 0) {
            continue;
        }
        $canon = getCanonicalArtistName($raw);
        $key = getCanonicalArtistKey($canon);
        if ($key !== '') {
            $result[$key] = $canon;
        }
    }
    return $result;
}

$me = (int) ($_SESSION['user_id'] ?? 0);
$hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
$hasPlayHistory = ($r = $conn->query("SHOW TABLES LIKE 'play_history'")) && $r->num_rows > 0;
$hasLikes       = ($r = $conn->query("SHOW TABLES LIKE 'liked_songs'")) && $r->num_rows > 0;
$hasHiddenSongs = ($r = $conn->query("SHOW TABLES LIKE 'hidden_songs'")) && $r->num_rows > 0;
$hasLhf         = ($r = $conn->query("SHOW TABLES LIKE 'liked_hidden_friends'")) && $r->num_rows > 0;
$hasShowLiked   = ($r = $conn->query("SHOW COLUMNS FROM users LIKE 'show_liked_songs'")) && $r->num_rows > 0;
$hasAvatarCol   = hasAvatarColumn($conn);

// 1. Load accepted friends for the dropdown (no email or password)
$friendsList = [];
if ($hasFriendships && $me > 0) {
    $fStmt = $conn->prepare(
        "SELECT u.id, u.full_name, u.username
         FROM friendships f
         INNER JOIN users u ON u.id = IF(f.sender_id = ?, f.receiver_id, f.sender_id)
         WHERE f.status = 'accepted' AND (f.sender_id = ? OR f.receiver_id = ?)
         ORDER BY u.full_name ASC, u.username ASC"
    );
    $fStmt->bind_param('iii', $me, $me, $me);
    $fStmt->execute();
    $fRes = $fStmt->get_result();
    while ($row = $fRes->fetch_assoc()) {
        $friendsList[] = [
            'id' => (int) $row['id'],
            'full_name' => (string) $row['full_name'],
            'username' => (string) $row['username'],
        ];
    }
    $fStmt->close();
}

// 2. Check selected friend in PHP (never trust the URL alone)
$selectedFriendId = isset($_GET['friend']) ? (int) $_GET['friend'] : 0;
$invalidFriend = false;
$friendUser = null;

if ($selectedFriendId > 0) {
    $isFriend = false;
    if ($hasFriendships && $selectedFriendId !== $me) {
        $chk = $conn->prepare(
            "SELECT id FROM friendships
             WHERE status = 'accepted'
               AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
             LIMIT 1"
        );
        $chk->bind_param('iiii', $me, $selectedFriendId, $selectedFriendId, $me);
        $chk->execute();
        $chk->store_result();
        $isFriend = $chk->num_rows > 0;
        $chk->close();
    }

    if ($isFriend) {
        $frCols = 'id, full_name, username';
        if ($hasAvatarCol) {
            $frCols .= ', avatar_path';
        }
        if ($hasShowLiked) {
            $frCols .= ', show_liked_songs';
        }
        $uStmt = $conn->prepare("SELECT {$frCols} FROM users WHERE id = ? LIMIT 1");
        $uStmt->bind_param('i', $selectedFriendId);
        $uStmt->execute();
        $friendUser = $uStmt->get_result()->fetch_assoc();
        $uStmt->close();
    }

    if (!$friendUser) {
        $invalidFriend = true;
    }
}

// Load my basic profile (never email or password)
$myUser = ['id' => $me, 'full_name' => '', 'username' => '', 'avatar_path' => null];
$meCols = $hasAvatarCol ? 'id, full_name, username, avatar_path' : 'id, full_name, username';
$meStmt = $conn->prepare("SELECT {$meCols} FROM users WHERE id = ? LIMIT 1");
$meStmt->bind_param('i', $me);
$meStmt->execute();
$meRow = $meStmt->get_result()->fetch_assoc();
$meStmt->close();
if ($meRow) {
    $myUser = $meRow;
}

// Helper to gather a user's music stats (respecting privacy when $respectPrivacy = true)
function loadUserMusicData(
    mysqli $conn,
    int $targetUserId,
    bool $includeLikes,
    bool $excludeHidden,
    bool $hasPlayHistory,
    bool $hasLikes,
    bool $hasHiddenSongs,
    array $monthKeys
): array {
    $songsById = [];       // song_id => song array
    $artistKeys = [];      // lower artist => display name (from all songs in set)
    $artistPlays = [];     // lower artist => play count
    $artistNames = [];     // lower artist => display name (from plays)
    $artistCovers = [];    // lower artist => fallback song cover URL
    $totalPlays = 0;
    $monthlyPlays = array_fill_keys($monthKeys, 0);

    // 1. Play history
    if ($hasPlayHistory) {
        $sql = ($excludeHidden && $hasHiddenSongs)
            ? 'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration, ph.played_at
               FROM play_history ph
               INNER JOIN songs s ON s.id = ph.song_id
               LEFT JOIN hidden_songs hs ON hs.user_id = ph.user_id AND hs.song_id = ph.song_id
               WHERE ph.user_id = ? AND hs.song_id IS NULL'
            : 'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration, ph.played_at
               FROM play_history ph
               INNER JOIN songs s ON s.id = ph.song_id
               WHERE ph.user_id = ?';

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $targetUserId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $sid = (int) $row['id'];
            $totalPlays++;

            $mk = date('Y-m', strtotime((string) $row['played_at']));
            if (array_key_exists($mk, $monthlyPlays)) {
                $monthlyPlays[$mk]++;
            }

            if (!isset($songsById[$sid])) {
                $dur = (int) $row['duration'];
                $songsById[$sid] = [
                    'id' => $sid,
                    'title' => (string) $row['title'],
                    'artist' => (string) $row['artist'],
                    'album' => (string) ($row['album'] ?? ''),
                    'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
                    'audio_url' => encodeMediaUrl((string) $row['audio_path']),
                    'duration' => $dur,
                    'duration_f' => formatDuration($dur),
                ];
            }

            foreach (splitArtists((string) $row['artist']) as $key => $display) {
                $artistKeys[$key] = $display;
                $artistNames[$key] = $display;
                $artistPlays[$key] = ($artistPlays[$key] ?? 0) + 1;
                if (empty($artistCovers[$key]) && !empty($row['cover_path'])) {
                    $artistCovers[$key] = encodeMediaUrl((string) $row['cover_path']);
                }
            }
        }
        $stmt->close();
    }

    // 2. Liked songs (skipped for friend if they hid liked songs)
    if ($includeLikes && $hasLikes) {
        $sql = ($excludeHidden && $hasHiddenSongs)
            ? 'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
               FROM liked_songs l
               INNER JOIN songs s ON s.id = l.song_id
               LEFT JOIN hidden_songs hs ON hs.user_id = l.user_id AND hs.song_id = l.song_id
               WHERE l.user_id = ? AND hs.song_id IS NULL'
            : 'SELECT s.id, s.title, s.artist, s.album, s.cover_path, s.audio_path, s.duration
               FROM liked_songs l
               INNER JOIN songs s ON s.id = l.song_id
               WHERE l.user_id = ?';

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $targetUserId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $sid = (int) $row['id'];
            if (!isset($songsById[$sid])) {
                $dur = (int) $row['duration'];
                $songsById[$sid] = [
                    'id' => $sid,
                    'title' => (string) $row['title'],
                    'artist' => (string) $row['artist'],
                    'album' => (string) ($row['album'] ?? ''),
                    'cover_url' => !empty($row['cover_path']) ? encodeMediaUrl((string) $row['cover_path']) : '',
                    'audio_url' => encodeMediaUrl((string) $row['audio_path']),
                    'duration' => $dur,
                    'duration_f' => formatDuration($dur),
                ];
            }

            foreach (splitArtists((string) $row['artist']) as $key => $display) {
                $artistKeys[$key] = $display;
            }
        }
        $stmt->close();
    }

    // Find top artist from play counts
    $topArtist = 'None yet';
    if (!empty($artistPlays)) {
        arsort($artistPlays);
        $topKey = array_key_first($artistPlays);
        $topArtist = $artistNames[$topKey] ?? 'None yet';
    }

    return [
        'songs' => $songsById,
        'artists' => $artistKeys,
        'artist_plays' => $artistPlays,
        'artist_names' => $artistNames,
        'artist_covers' => $artistCovers,
        'top_artist' => $topArtist,
        'total_plays' => $totalPlays,
        'monthly_plays' => $monthlyPlays,
    ];
}

// Build last 6 calendar months (oldest -> newest)
$monthKeys = [];
$monthLabels = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime(date('Y-m-01') . " -{$i} months");
    $monthKeys[] = date('Y-m', $ts);
    $monthLabels[] = date('M', $ts);
}

$comparisonReady = false;
$notEnoughData = false;
$score = 0;
$myData = null;
$friendData = null;
$commonSongs = [];
$commonArtists = [];
$topArtistsComparison = [];
$sidebarSongsMap = [];
$friendLikesHidden = false;

if ($friendUser) {
    $comparisonReady = true;

    // Check whether the friend allows me to see their liked_songs
    $ownerShowsAll = !isset($friendUser['show_liked_songs']) || ((int) $friendUser['show_liked_songs'] === 1);
    $hiddenFromMe = false;
    if ($hasLhf) {
        $hfChk = $conn->prepare('SELECT 1 FROM liked_hidden_friends WHERE user_id = ? AND friend_id = ? LIMIT 1');
        $hfChk->bind_param('ii', $selectedFriendId, $me);
        $hfChk->execute();
        $hfChk->store_result();
        $hiddenFromMe = $hfChk->num_rows > 0;
        $hfChk->close();
    }
    $friendLikesHidden = (!$ownerShowsAll || $hiddenFromMe);

    // Load my data (full) and friend's data (privacy enforced)
    $myData = loadUserMusicData($conn, $me, true, false, $hasPlayHistory, $hasLikes, $hasHiddenSongs, $monthKeys);
    $friendData = loadUserMusicData($conn, $selectedFriendId, !$friendLikesHidden, true, $hasPlayHistory, $hasLikes, $hasHiddenSongs, $monthKeys);

    // Score calculation: song match * 0.6 + artist match * 0.4
    $mySongIds = array_keys($myData['songs']);
    $friendSongIds = array_keys($friendData['songs']);

    if (empty($mySongIds) || empty($friendSongIds)) {
        $notEnoughData = true;
    } else {
        $commonSongIds = array_values(array_intersect($mySongIds, $friendSongIds));
        $unionSongIds = array_unique(array_merge($mySongIds, $friendSongIds));
        $songMatch = count($unionSongIds) > 0 ? count($commonSongIds) / count($unionSongIds) : 0;

        $myArtistKeys = array_keys($myData['artists']);
        $friendArtistKeys = array_keys($friendData['artists']);
        $commonArtistKeys = array_values(array_intersect($myArtistKeys, $friendArtistKeys));
        $unionArtistKeys = array_unique(array_merge($myArtistKeys, $friendArtistKeys));
        $artistMatch = count($unionArtistKeys) > 0 ? count($commonArtistKeys) / count($unionArtistKeys) : 0;

        $score = (int) round(($songMatch * 0.6 + $artistMatch * 0.4) * 100);

        // Build common songs (max 20)
        foreach (array_slice($commonSongIds, 0, 20) as $sid) {
            $song = $myData['songs'][$sid];
            $commonSongs[] = $song;
            $sidebarSongsMap[(string) $song['id']] = $song;
        }

        // Build common artists list
        foreach ($commonArtistKeys as $aKey) {
            $commonArtists[] = $myData['artists'][$aKey] ?? $friendData['artists'][$aKey];
        }
        natcasesort($commonArtists);
        $commonArtists = array_values($commonArtists);
    }

    // Build Top 3 Artists Comparison by combined play count
    $combinedPlays = [];
    $allNames = array_merge($friendData['artist_names'], $myData['artist_names']);
    foreach (array_keys($allNames) as $k) {
        $combinedPlays[$k] = ($myData['artist_plays'][$k] ?? 0) + ($friendData['artist_plays'][$k] ?? 0);
    }
    arsort($combinedPlays);
    foreach (array_slice(array_keys($combinedPlays), 0, 3) as $k) {
        $myP = $myData['artist_plays'][$k] ?? 0;
        $frP = $friendData['artist_plays'][$k] ?? 0;
        $myPct = $myData['total_plays'] > 0 ? (int) round(($myP / $myData['total_plays']) * 100) : 0;
        $frPct = $friendData['total_plays'] > 0 ? (int) round(($frP / $friendData['total_plays']) * 100) : 0;
        $fallbackCover = $myData['artist_covers'][$k] ?? ($friendData['artist_covers'][$k] ?? '');
        $topArtistsComparison[] = [
            'name' => $allNames[$k],
            'image_url' => getArtistImage($allNames[$k], $fallbackCover),
            'my_pct' => $myPct,
            'fr_pct' => $frPct,
        ];
    }
}

// Build SVG polyline points for the 6-month Listening History chart
function buildPolylinePoints(array $values, int $maxVal): string
{
    $xs = [40, 136, 232, 328, 424, 520];
    $topY = 18;
    $bottomY = 122;
    $height = $bottomY - $topY;
    $points = [];
    foreach ($values as $i => $val) {
        $y = $maxVal > 0 ? round($bottomY - (($val / $maxVal) * $height), 1) : $bottomY;
        $points[] = $xs[$i] . ',' . $y;
    }
    return implode(' ', $points);
}

$pageTitle = 'Music Compatibility';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1>Music Compatibility</h1>
      <p>Compare listening tastes, shared artists, and song overlap with a friend.</p>
    </div>

    <?php if (!empty($friendsList)): ?>
      <form method="get" action="compatibility.php" class="d-flex flex-wrap gap-2 align-items-center">
        <select name="friend" class="inp" style="width: 220px" aria-label="Compare with">
          <option value="">Choose a friend...</option>
          <?php foreach ($friendsList as $fr): ?>
            <?php $frLabel = $fr['full_name'] !== '' ? $fr['full_name'] : ('@' . $fr['username']); ?>
            <option value="<?php echo $fr['id']; ?>"<?php echo $selectedFriendId === $fr['id'] ? ' selected' : ''; ?>>
              <?php echo htmlspecialchars($frLabel, ENT_QUOTES, 'UTF-8'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-s">Generate Comparison Report</button>
        <a href="#" id="share-score-btn" class="btn-p">Share Score</a>
      </form>
    <?php endif; ?>
  </div>

  <?php if (empty($friendsList)): ?>
    <div class="card-ms p-5 text-center sec">
      <i class="bi bi-people muted d-block mb-3" style="font-size: 36px"></i>
      <h2 class="h2 mb-2">No friends yet</h2>
      <p class="muted mb-4">Add friends first to compare your music taste and compatibility score.</p>
      <a href="friends.php" class="btn-p btn-sm2">Find Friends</a>
    </div>
  <?php elseif ($invalidFriend): ?>
    <div class="card-ms p-5 text-center sec">
      <i class="bi bi-lock muted d-block mb-3" style="font-size: 36px"></i>
      <h2 class="h2 mb-2">Comparison not available</h2>
      <p class="muted mb-4">You can only compare music taste with accepted friends.</p>
      <a href="friends.php" class="btn-p btn-sm2">Go to Friends</a>
    </div>
  <?php elseif (!$comparisonReady): ?>
    <div class="card-ms p-5 text-center sec">
      <i class="bi bi-arrow-left-right c-sage d-block mb-3" style="font-size: 36px"></i>
      <h2 class="h2 mb-2">Choose a friend to compare</h2>
      <p class="muted mb-0">Select an accepted friend from the dropdown above and click <strong>Generate Comparison Report</strong>.</p>
    </div>
  <?php else: ?>
    <?php
    $myDisplay = $myUser['full_name'] !== '' ? $myUser['full_name'] : ('@' . $myUser['username']);
    $frDisplay = $friendUser['full_name'] !== '' ? $friendUser['full_name'] : ('@' . $friendUser['username']);
    $myVals = array_values($myData['monthly_plays']);
    $frVals = array_values($friendData['monthly_plays']);
    $chartMax = max(1, max($myVals), max($frVals));
    $myPoints = buildPolylinePoints($myVals, $chartMax);
    $frPoints = buildPolylinePoints($frVals, $chartMax);
    $xs = [40, 136, 232, 328, 424, 520];
    ?>

    <!-- Top Score Row -->
    <div class="row sec pb-4 border-bottom align-items-center g-3" style="border-color: var(--line) !important">
      <div class="col-12 col-lg-4 d-flex align-items-center gap-3">
        <?php echo renderAvatar($myUser['avatar_path'] ?? null, (string) $myUser['full_name'], (string) $myUser['username'], 'av l58 sage'); ?>
        <div style="min-width: 0">
          <div class="h2 text-truncate" style="font-size: 20px"><?php echo htmlspecialchars($myDisplay, ENT_QUOTES, 'UTF-8'); ?></div>
          <div class="s-sub c-sage">Top: <?php echo htmlspecialchars($myData['top_artist'], ENT_QUOTES, 'UTF-8'); ?> &bull; <?php echo $myData['total_plays']; ?> plays</div>
        </div>
      </div>

      <div class="col-12 col-lg-4 text-center px-lg-4">
        <div class="mono muted" style="letter-spacing: 0.5px">TASTE OVERLAP SCORE</div>
        <?php if ($notEnoughData): ?>
          <div class="h2 my-2 c-gold">Not enough data</div>
          <div class="s-sub">Both listeners need at least one liked or played song.</div>
        <?php else: ?>
          <div class="h1"><?php echo $score; ?>%</div>
          <div class="track h8 my-2"><i style="width: <?php echo $score; ?>%"></i></div>
          <div class="s-sub">60% shared songs &bull; 40% shared artists</div>
        <?php endif; ?>
        <?php if ($friendLikesHidden): ?>
          <div class="mono muted mt-2" style="font-size: 11px">Friend&rsquo;s liked songs are hidden</div>
        <?php endif; ?>
      </div>

      <div class="col-12 col-lg-4 d-flex align-items-center justify-content-lg-end gap-3 text-lg-end">
        <div style="min-width: 0">
          <div class="h2 text-truncate" style="font-size: 20px"><?php echo htmlspecialchars($frDisplay, ENT_QUOTES, 'UTF-8'); ?></div>
          <div class="s-sub c-lav">Top: <?php echo htmlspecialchars($friendData['top_artist'], ENT_QUOTES, 'UTF-8'); ?> &bull; <?php echo $friendData['total_plays']; ?> plays</div>
        </div>
        <?php echo renderAvatar($friendUser['avatar_path'] ?? null, (string) $friendUser['full_name'], (string) $friendUser['username'], 'av l58 lav'); ?>
      </div>
    </div>

    <!-- Top Artists Comparison & 6-Month History Chart -->
    <div class="row gx-5 gy-4 sec">
      <div class="col-12 col-lg-6">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2>Top Artists Comparison</h2>
          <span class="mono muted">
            <span class="c-sage">&#9632;</span> You
            <span class="c-blue ms-2">&#9632;</span> <?php echo htmlspecialchars($frDisplay, ENT_QUOTES, 'UTF-8'); ?>
          </span>
        </div>

        <?php if (empty($topArtistsComparison)): ?>
          <p class="muted small mb-0">No play history available yet to compare top artists.</p>
        <?php else: ?>
          <?php foreach ($topArtistsComparison as $ta): ?>
            <div class="genre">
              <div class="row1 align-items-center">
                <span class="d-inline-flex align-items-center gap-2 min-w-0">
                  <span class="ms-artist-thumb-32">
                    <?php if ($ta['image_url'] !== ''): ?>
                      <img
                        src="<?php echo htmlspecialchars($ta['image_url'], ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?php echo htmlspecialchars($ta['name'], ENT_QUOTES, 'UTF-8'); ?>"
                        class="ms-artist-img"
                        loading="lazy"
                      />
                    <?php else: ?>
                      <?php echo htmlspecialchars(getArtistInitials($ta['name']), ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                  </span>
                  <span class="text-truncate"><?php echo htmlspecialchars($ta['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                </span>
                <b class="muted">You <?php echo $ta['my_pct']; ?>% / <?php echo htmlspecialchars($frDisplay, ENT_QUOTES, 'UTF-8'); ?> <?php echo $ta['fr_pct']; ?>%</b>
              </div>
              <div class="track h8 mb-1"><i style="width: <?php echo $ta['my_pct']; ?>%"></i></div>
              <div class="track h8"><i class="blue" style="width: <?php echo $ta['fr_pct']; ?>%"></i></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="col-12 col-lg-6">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2>Listening History Comparison</h2>
          <span class="mono muted">Last 6 Months</span>
        </div>
        <svg viewBox="0 0 560 152" class="w-100" role="img" aria-label="Listening history comparison, last 6 months" style="height: 152px">
          <line x1="20" y1="122" x2="540" y2="122" stroke="#2E333B" stroke-width="1" />
          <polyline
            fill="none"
            stroke="#A9C0B0"
            stroke-width="3"
            stroke-linejoin="round"
            stroke-linecap="round"
            points="<?php echo $myPoints; ?>"
          />
          <polyline
            fill="none"
            stroke="#9AA3AF"
            stroke-width="3"
            stroke-dasharray="6 5"
            stroke-linecap="round"
            stroke-linejoin="round"
            points="<?php echo $frPoints; ?>"
          />
          <?php foreach ($monthLabels as $i => $mLabel): ?>
            <text x="<?php echo $xs[$i]; ?>" y="144" fill="#9AA3AF" font-size="11" text-anchor="middle" font-family="Source Code Pro, monospace">
              <?php echo htmlspecialchars($mLabel, ENT_QUOTES, 'UTF-8'); ?>
            </text>
          <?php endforeach; ?>
        </svg>
        <div class="border-top pt-3 mono muted" style="border-color: var(--line) !important">
          <span class="c-blue">&mdash;</span> <?php echo htmlspecialchars($myDisplay, ENT_QUOTES, 'UTF-8'); ?>
          <span class="c-lav ms-3">- - -</span> <?php echo htmlspecialchars($frDisplay, ENT_QUOTES, 'UTF-8'); ?>
        </div>
      </div>
    </div>

    <!-- Common Songs (max 20) & Common Artists -->
    <div class="row gx-5 gy-4 sec pt-4 border-top" style="border-color: var(--line) !important">
      <div class="col-12 col-lg-6">
        <h2 class="sec-t">Common Songs (<?php echo count($commonSongs); ?>)</h2>
        <?php if (empty($commonSongs)): ?>
          <p class="muted small mb-0">No common songs yet.</p>
        <?php else: ?>
          <?php foreach ($commonSongs as $idx => $song): ?>
            <div class="srow js-sidebar-play js-song-row" data-song-id="<?php echo $song['id']; ?>" role="button" tabindex="0">
              <div class="s-main">
                <span class="s-idx"><?php echo $idx + 1; ?></span>
                <?php if ($song['cover_url'] !== ''): ?>
                  <span class="cv cv44" style="background-image: url('<?php echo htmlspecialchars($song['cover_url'], ENT_QUOTES, 'UTF-8'); ?>'); background-size: cover; background-position: center;"></span>
                <?php else: ?>
                  <span class="cv cv44 a"></span>
                <?php endif; ?>
                <div class="s-txt">
                  <div class="s-title"><?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                  <div class="s-sub"><?php echo htmlspecialchars($song['artist'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
              </div>
              <div class="s-end">
                <span class="d-none d-sm-inline"><?php echo htmlspecialchars($song['duration_f'], ENT_QUOTES, 'UTF-8'); ?></span>
                <button
                  type="button"
                  class="ms-row-play-btn js-sidebar-play-btn"
                  data-song-id="<?php echo $song['id']; ?>"
                  data-song-title="<?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                  aria-label="Play <?php echo htmlspecialchars($song['title'], ENT_QUOTES, 'UTF-8'); ?>"
                >
                  <i class="bi bi-play-fill"></i>
                </button>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="col-12 col-lg-6">
        <h2 class="sec-t">Common Artists (<?php echo count($commonArtists); ?>)</h2>
        <?php if (empty($commonArtists)): ?>
          <p class="muted small mb-0">No common artists yet.</p>
        <?php else: ?>
          <div class="d-flex flex-wrap gap-2">
            <?php foreach ($commonArtists as $artistName): ?>
              <span class="tag c-lav"><?php echo htmlspecialchars($artistName, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <script id="sidebar-songs-data" type="application/json"><?php
      echo json_encode($sidebarSongsMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    ?></script>
  <?php endif; ?>
</main>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    var shareBtn = document.getElementById('share-score-btn');
    if (shareBtn) {
      shareBtn.addEventListener('click', function (e) {
        e.preventDefault();
        if (window.musicSpotPlayer && typeof window.musicSpotPlayer.showNotice === 'function') {
          window.musicSpotPlayer.showNotice('Coming Soon');
        } else {
          alert('Coming Soon');
        }
      });
    }
  });
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
