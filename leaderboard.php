<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/streak.php';
require_once __DIR__ . '/includes/avatar.php';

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

// Format a day count cleanly (e.g. "1 day", "4 days")
function formatDayCount(int $count): string
{
    return $count === 1 ? '1 day' : $count . ' days';
}

// Format the ranking score label for the selected tab
function formatScoreLabel(int $score, string $period): string
{
    if ($period === 'all') {
        return $score . '-day best';
    }
    return formatDayCount($score);
}

$me = (int) ($_SESSION['user_id'] ?? 0);

// Validate period query parameter
$period = strtolower(trim((string) ($_GET['period'] ?? 'week')));
if (!in_array($period, ['week', 'month', 'all'], true)) {
    $period = 'week';
}

$periodLabels = [
    'week' => 'This Week',
    'month' => 'This Month',
    'all' => 'All Time',
];
$periodSubtitles = [
    'week' => 'Distinct note days since Monday',
    'month' => 'Distinct note days this calendar month',
    'all' => 'Longest run of consecutive note days',
];

// Check required tables safely so missing SQL tables show a friendly message
$hasFriendships = ($r = $conn->query("SHOW TABLES LIKE 'friendships'")) && $r->num_rows > 0;
$hasFriendNotes = ($r = $conn->query("SHOW TABLES LIKE 'friend_notes'")) && $r->num_rows > 0;

$friends = [];
$rankings = [];
$streakFriends = [];
$myStreak = 0;
$myRank = 0;
$maxStreak = 0;
$topThree = [];

if ($hasFriendships && $hasFriendNotes && $me > 0) {
    $hasAvatarCol = hasAvatarColumn($conn);
    $avatarCol = $hasAvatarCol ? ', avatar_path' : '';
    $uAvatarCol = $hasAvatarCol ? ', u.avatar_path' : '';

    // Load my basic profile (never email or password)
    $meStmt = $conn->prepare("SELECT id, full_name, username{$avatarCol} FROM users WHERE id = ? LIMIT 1");
    $meStmt->bind_param('i', $me);
    $meStmt->execute();
    $meRow = $meStmt->get_result()->fetch_assoc();
    $meStmt->close();

    // Load my accepted friends in either direction (never email or password)
    $fStmt = $conn->prepare(
        "SELECT u.id, u.full_name, u.username{$uAvatarCol}
         FROM friendships f
         INNER JOIN users u ON u.id = IF(f.sender_id = ?, f.receiver_id, f.sender_id)
         WHERE f.status = 'accepted' AND (f.sender_id = ? OR f.receiver_id = ?)
         ORDER BY u.full_name ASC, u.username ASC"
    );
    $fStmt->bind_param('iii', $me, $me, $me);
    $fStmt->execute();
    $fRes = $fStmt->get_result();
    while ($row = $fRes->fetch_assoc()) {
        $friends[] = [
            'id' => (int) $row['id'],
            'full_name' => (string) $row['full_name'],
            'username' => (string) $row['username'],
            'avatar_path' => $row['avatar_path'] ?? null,
        ];
    }
    $fStmt->close();

    // Build list containing only me and my accepted friends
    $participants = [];
    if ($meRow) {
        $participants[] = [
            'id' => (int) $meRow['id'],
            'full_name' => (string) $meRow['full_name'],
            'username' => (string) $meRow['username'],
            'avatar_path' => $meRow['avatar_path'] ?? null,
            'is_me' => true,
        ];
    }
    foreach ($friends as $friend) {
        $participants[] = [
            'id' => $friend['id'],
            'full_name' => $friend['full_name'],
            'username' => $friend['username'],
            'avatar_path' => $friend['avatar_path'],
            'is_me' => false,
        ];
    }

    // Calculate score and current streak for each user using shared MySQL date functions
    foreach ($participants as $user) {
        $uid = $user['id'];
        $displayName = trim($user['full_name'] !== '' ? $user['full_name'] : $user['username']);
        $currentStreak = getNoteStreak($conn, $uid);

        if ($period === 'week') {
            $score = getNoteDaysThisWeek($conn, $uid);
        } elseif ($period === 'month') {
            $score = getNoteDaysThisMonth($conn, $uid);
        } else {
            $score = getLongestNoteStreak($conn, $uid);
        }

        if ($currentStreak > $maxStreak) {
            $maxStreak = $currentStreak;
        }

        $entry = [
            'id' => $uid,
            'full_name' => $user['full_name'],
            'username' => $user['username'],
            'display_name' => $displayName,
            'avatar_path' => $user['avatar_path'] ?? null,
            'initials' => getInitials($user['full_name'], $user['username']),
            'is_me' => $user['is_me'],
            'score' => $score,
            'streak' => $currentStreak,
        ];

        $rankings[] = $entry;
        if ($user['is_me']) {
            $myStreak = $currentStreak;
        } else {
            $streakFriends[] = $entry;
        }
    }

    // Sort rankings: score DESC, current streak DESC, display name ASC
    usort($rankings, function (array $a, array $b): int {
        if ($a['score'] !== $b['score']) {
            return $b['score'] <=> $a['score'];
        }
        if ($a['streak'] !== $b['streak']) {
            return $b['streak'] <=> $a['streak'];
        }
        return strcasecmp($a['display_name'], $b['display_name']);
    });

    // Find my rank (1-indexed) and keep only Top 3 cards
    foreach ($rankings as $index => $entry) {
        if ($entry['is_me']) {
            $myRank = $index + 1;
            break;
        }
    }
    $topThree = array_slice($rankings, 0, 3);

    // Sort friends' streaks highest first, then name
    usort($streakFriends, function (array $a, array $b): int {
        if ($a['streak'] !== $b['streak']) {
            return $b['streak'] <=> $a['streak'];
        }
        return strcasecmp($a['display_name'], $b['display_name']);
    });
}

// Progress bar percentage for your streak (scales against top streak, minimum 7-day bar)
$streakGoal = max(7, $maxStreak);
$myStreakPercent = $myStreak > 0 ? min(100, (int) round(($myStreak / $streakGoal) * 100)) : 0;

$pageTitle = 'Leaderboard';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <style>
    .lb-streak-col {
      border-top: 1px solid var(--line);
      padding-top: 24px;
    }
    @media (min-width: 992px) {
      .lb-streak-col {
        border-top: 0;
        padding-top: 0;
        border-left: 1px solid var(--line);
      }
    }
  </style>
  <div class="page-head">
    <div>
      <h1>Leaderboard</h1>
      <p>
        Daily song note rankings and streaks among you and your friends.
      </p>
    </div>
    <div class="seg sm" role="tablist" aria-label="Leaderboard period">
      <a href="leaderboard.php?period=week" class="<?php echo $period === 'week' ? 'on' : ''; ?>">This Week</a>
      <a href="leaderboard.php?period=month" class="<?php echo $period === 'month' ? 'on' : ''; ?>">This Month</a>
      <a href="leaderboard.php?period=all" class="<?php echo $period === 'all' ? 'on' : ''; ?>">All Time</a>
    </div>
  </div>

  <?php if (!$hasFriendships || !$hasFriendNotes): ?>
    <div class="card-ms p-4 text-center">
      <h2 class="mb-2" style="font-size: 18px">Leaderboard is not ready yet</h2>
      <p class="s-sub mb-3">
        Import <code>database/friendships.sql</code> and <code>database/friend_notes.sql</code> in phpMyAdmin to enable friend rankings and note streaks.
      </p>
      <a href="friends.php" class="btn-s btn-sm2">Go to Friends</a>
    </div>
  <?php elseif (empty($friends)): ?>
    <div class="card-ms p-4 text-center">
      <i class="bi bi-people" style="font-size: 32px; color: var(--gold)"></i>
      <h2 class="mt-3 mb-2" style="font-size: 20px">No friends yet</h2>
      <p class="s-sub mb-3">
        Add friends to compare your daily song note rankings and streaks.
      </p>
      <a href="friends.php" class="btn-p">Find Friends</a>
    </div>
  <?php else: ?>
    <div class="row gx-lg-5 gy-4">
      <div class="col-12 col-lg-6 pe-lg-4">
        <div class="pb-3 mb-4 border-bottom" style="border-color: var(--line) !important">
          <h2 class="mb-1" style="font-size: 20px">Friends Rankings</h2>
          <div class="s-sub"><?php echo htmlspecialchars($periodLabels[$period] . ' • ' . $periodSubtitles[$period], ENT_QUOTES, 'UTF-8'); ?></div>
        </div>

        <div class="d-flex justify-content-around text-center flex-wrap gap-3 pb-4 border-bottom" style="border-color: var(--line) !important">
          <?php
          $rankAvatarClasses = ['', 'gold', '', 'lav'];
          foreach ($topThree as $index => $entry):
              $rankNum = $index + 1;
              $avClass = $rankAvatarClasses[$rankNum] ?? '';
              $nameEsc = htmlspecialchars($entry['display_name'], ENT_QUOTES, 'UTF-8');
              $initialsEsc = htmlspecialchars($entry['initials'], ENT_QUOTES, 'UTF-8');
              $scoreText = formatScoreLabel($entry['score'], $period);
          ?>
            <div style="min-width: 110px; max-width: 160px">
              <?php if ($rankNum === 1): ?>
                <span
                  class="tag c-gold"
                  style="
                    background: var(--gold);
                    border-color: transparent;
                    color: #2a2112;
                  "
                >RANK #1</span>
              <?php elseif ($rankNum === 3): ?>
                <div class="mono c-gold mb-1">RANK #3</div>
              <?php else: ?>
                <div class="mono muted mb-1">RANK #<?php echo $rankNum; ?></div>
              <?php endif; ?>

              <div class="mt-1">
                <?php echo renderAvatar($entry['avatar_path'] ?? null, $entry['full_name'], $entry['username'], trim('av l52 ' . $avClass)); ?>
              </div>

              <div
                class="s-title mt-2"
                style="font: 600 15px/20px var(--head); overflow: hidden; text-overflow: ellipsis; white-space: nowrap"
                title="<?php echo $nameEsc; ?>"
              >
                <?php if ($entry['is_me']): ?>
                  <?php echo $nameEsc; ?> <span class="muted" style="font-weight: 400">(You)</span>
                <?php else: ?>
                  <a href="friend-profile.php?id=<?php echo (int) $entry['id']; ?>" class="text-decoration-none" style="color: inherit">
                    <?php echo $nameEsc; ?>
                  </a>
                <?php endif; ?>
              </div>

              <div class="mono <?php echo $rankNum === 1 ? 'c-gold' : 'muted'; ?>">
                <?php echo htmlspecialchars($scoreText, ENT_QUOTES, 'UTF-8'); ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="d-flex justify-content-between align-items-center mt-3">
          <span class="mono c-sage" style="font-size: 14px">Your rank: #<?php echo (int) $myRank; ?></span>
          <a href="friends.php" class="s-sub text-decoration-none">Post a note <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
      </div>

      <div class="col-12 col-lg-6 lb-streak-col ps-lg-4">
        <h2 class="mb-4" style="font-size: 20px">Note Streaks</h2>

        <div class="d-flex justify-content-between align-items-center">
          <span class="mono c-gold" style="letter-spacing: 0.5px">YOUR STREAK</span>
          <i class="bi bi-fire c-gold" style="font-size: 20px"></i>
        </div>
        <div class="h1 my-2" style="font-size: 24px; line-height: 32px">
          <?php echo htmlspecialchars(formatDayCount($myStreak), ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <div class="track h8 mb-2">
          <i class="gold" style="width: <?php echo (int) $myStreakPercent; ?>%"></i>
        </div>
        <div class="s-sub pb-3 border-bottom" style="border-color: var(--line) !important">
          Post 1 song note a day
        </div>

        <div class="s-title pt-3 mb-1" style="font-size: 16px; overflow: visible">
          Friends' Streaks
        </div>

        <?php foreach ($streakFriends as $friend):
            $fNameEsc = htmlspecialchars($friend['display_name'], ENT_QUOTES, 'UTF-8');
            $fStreak = (int) $friend['streak'];
            $fActive = $fStreak > 0;
        ?>
          <div
            class="d-flex justify-content-between align-items-center py-3 border-bottom"
            style="border-color: var(--line) !important"
          >
            <a
              href="friend-profile.php?id=<?php echo (int) $friend['id']; ?>"
              class="text-decoration-none"
              style="color: var(--tx)"
            >
              <?php echo $fNameEsc; ?>
            </a>
            <span class="mono <?php echo $fActive ? 'c-gold' : 'muted'; ?>">
              <?php if ($fActive): ?><i class="bi bi-fire me-1"></i><?php endif; ?>
              <?php echo htmlspecialchars(formatDayCount($fStreak), ENT_QUOTES, 'UTF-8'); ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
