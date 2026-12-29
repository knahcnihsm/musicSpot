<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/avatar.php';
require_once __DIR__ . '/includes/streak.php';

$me = (int) ($_SESSION['user_id'] ?? 0);

// Create a CSRF token for all state-changing forms on this page
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = (string) $_SESSION['csrf_token'];

$hasAvatarCol = hasAvatarColumn($conn);
$hasPrivacyCol = ($r = $conn->query("SHOW COLUMNS FROM users LIKE 'show_liked_songs'")) && $r->num_rows > 0;

$messages = [
    'avatar' => ['type' => '', 'text' => ''],
    'profile' => ['type' => '', 'text' => ''],
    'password' => ['type' => '', 'text' => ''],
];

// Helper to verify CSRF token safely
function verifyCsrfToken(string $sessionToken): bool
{
    $posted = (string) ($_POST['csrf_token'] ?? '');
    return $sessionToken !== '' && $posted !== '' && hash_equals($sessionToken, $posted);
}

// Helper to count rows safely only when a table exists
function safeCount(mysqli $conn, string $table, string $sql, string $types, array $params): int
{
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if (!$chk || $chk->num_rows === 0) {
        return 0;
    }
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['cnt'] ?? 0);
}

// Handle POST actions (all require valid CSRF token and session user ID)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $me > 0) {
    $action = (string) ($_POST['action'] ?? '');

    if (!verifyCsrfToken($csrfToken)) {
        $target = ($action === 'change_password') ? 'password' : (($action === 'upload_avatar' || $action === 'remove_avatar') ? 'avatar' : 'profile');
        $messages[$target] = ['type' => 'danger', 'text' => 'Invalid security token. Please refresh and try again.'];
    } elseif ($action === 'upload_avatar') {
        if (!$hasAvatarCol) {
            $messages['avatar'] = ['type' => 'danger', 'text' => 'Import database/avatar.sql in phpMyAdmin to enable profile photos.'];
        } elseif (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] === UPLOAD_ERR_NO_FILE) {
            $messages['avatar'] = ['type' => 'danger', 'text' => 'Please choose a photo to upload.'];
        } elseif ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            $messages['avatar'] = ['type' => 'danger', 'text' => 'Upload failed. Please try again.'];
        } else {
            $maxBytes = 2 * 1024 * 1024; // 2 MB
            $tmpPath = (string) $_FILES['avatar']['tmp_name'];
            $fileSize = (int) $_FILES['avatar']['size'];

            if ($fileSize <= 0 || $fileSize > $maxBytes) {
                $messages['avatar'] = ['type' => 'danger', 'text' => 'Photo must be 2 MB or smaller.'];
            } else {
                // Detect real MIME type using finfo and getimagesize (never trust file name)
                $allowedTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ];

                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $realMime = $finfo ? (string) finfo_file($finfo, $tmpPath) : '';
                if ($finfo) {
                    finfo_close($finfo);
                }
                $imgInfo = @getimagesize($tmpPath);
                $imgMime = is_array($imgInfo) ? (string) ($imgInfo['mime'] ?? '') : '';

                if (!isset($allowedTypes[$realMime]) || $imgMime !== $realMime) {
                    $messages['avatar'] = ['type' => 'danger', 'text' => 'Only JPG, PNG, and WEBP images are allowed.'];
                } else {
                    $uploadDir = __DIR__ . '/uploads/avatars';
                    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                        $messages['avatar'] = ['type' => 'danger', 'text' => 'Could not prepare avatar folder.'];
                    } else {
                        // Fetch old path so we can remove it after saving the new photo
                        $oldStmt = $conn->prepare('SELECT avatar_path FROM users WHERE id = ? LIMIT 1');
                        $oldStmt->bind_param('i', $me);
                        $oldStmt->execute();
                        $oldRow = $oldStmt->get_result()->fetch_assoc();
                        $oldStmt->close();
                        $oldAvatar = (string) ($oldRow['avatar_path'] ?? '');

                        $ext = $allowedTypes[$realMime];
                        $newName = bin2hex(random_bytes(16)) . '.' . $ext;
                        $destPath = $uploadDir . '/' . $newName;
                        $relativePath = 'uploads/avatars/' . $newName;

                        if (move_uploaded_file($tmpPath, $destPath)) {
                            $upd = $conn->prepare('UPDATE users SET avatar_path = ? WHERE id = ?');
                            $upd->bind_param('si', $relativePath, $me);
                            if ($upd->execute()) {
                                $_SESSION['avatar_path'] = $relativePath;
                                $_SESSION['avatar_user_id'] = $me;
                                if ($oldAvatar !== '' && $oldAvatar !== $relativePath) {
                                    deleteAvatarFile($oldAvatar);
                                }
                                $messages['avatar'] = ['type' => 'success', 'text' => 'Profile photo updated.'];
                            } else {
                                @unlink($destPath);
                                $messages['avatar'] = ['type' => 'danger', 'text' => 'Could not save photo in database.'];
                            }
                            $upd->close();
                        } else {
                            $messages['avatar'] = ['type' => 'danger', 'text' => 'Could not save uploaded file.'];
                        }
                    }
                }
            }
        }
    } elseif ($action === 'remove_avatar') {
        if (!$hasAvatarCol) {
            $messages['avatar'] = ['type' => 'danger', 'text' => 'Import database/avatar.sql in phpMyAdmin first.'];
        } else {
            $oldStmt = $conn->prepare('SELECT avatar_path FROM users WHERE id = ? LIMIT 1');
            $oldStmt->bind_param('i', $me);
            $oldStmt->execute();
            $oldRow = $oldStmt->get_result()->fetch_assoc();
            $oldStmt->close();
            $oldAvatar = (string) ($oldRow['avatar_path'] ?? '');

            $upd = $conn->prepare('UPDATE users SET avatar_path = NULL WHERE id = ?');
            $upd->bind_param('i', $me);
            if ($upd->execute()) {
                deleteAvatarFile($oldAvatar);
                $_SESSION['avatar_path'] = null;
                $_SESSION['avatar_user_id'] = $me;
                $messages['avatar'] = ['type' => 'success', 'text' => 'Profile photo removed.'];
            } else {
                $messages['avatar'] = ['type' => 'danger', 'text' => 'Could not remove photo.'];
            }
            $upd->close();
        }
    } elseif ($action === 'update_profile') {
        $newFullName = trim((string) ($_POST['full_name'] ?? ''));
        $newUsername = trim((string) ($_POST['username'] ?? ''));
        $newEmail = trim((string) ($_POST['email'] ?? ''));

        if ($newFullName === '' || mb_strlen($newFullName) < 2 || mb_strlen($newFullName) > 100) {
            $messages['profile'] = ['type' => 'danger', 'text' => 'Full name must be between 2 and 100 characters.'];
        } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $newUsername)) {
            $messages['profile'] = ['type' => 'danger', 'text' => 'Username must be 3-30 characters (letters, numbers, underscore only).'];
        } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL) || strlen($newEmail) > 150) {
            $messages['profile'] = ['type' => 'danger', 'text' => 'Please enter a valid email address.'];
        } else {
            // Check username and email duplicates excluding current user
            $dup = $conn->prepare('SELECT username, email FROM users WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1');
            $dup->bind_param('ssi', $newUsername, $newEmail, $me);
            $dup->execute();
            $dupRow = $dup->get_result()->fetch_assoc();
            $dup->close();

            if ($dupRow) {
                if (strcasecmp((string) $dupRow['username'], $newUsername) === 0) {
                    $messages['profile'] = ['type' => 'danger', 'text' => 'That username is already taken.'];
                } else {
                    $messages['profile'] = ['type' => 'danger', 'text' => 'That email address is already registered.'];
                }
            } else {
                $upd = $conn->prepare('UPDATE users SET full_name = ?, username = ?, email = ? WHERE id = ?');
                $upd->bind_param('sssi', $newFullName, $newUsername, $newEmail, $me);
                if ($upd->execute()) {
                    $_SESSION['full_name'] = $newFullName;
                    $_SESSION['username'] = $newUsername;
                    $messages['profile'] = ['type' => 'success', 'text' => 'Profile details updated.'];
                } else {
                    $messages['profile'] = ['type' => 'danger', 'text' => 'Could not update profile. Please try again.'];
                }
                $upd->close();
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $messages['password'] = ['type' => 'danger', 'text' => 'Please fill in all password fields.'];
        } elseif (strlen($newPassword) < 8) {
            $messages['password'] = ['type' => 'danger', 'text' => 'New password must be at least 8 characters.'];
        } elseif ($newPassword !== $confirmPassword) {
            $messages['password'] = ['type' => 'danger', 'text' => 'New passwords do not match.'];
        } else {
            $pwStmt = $conn->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
            $pwStmt->bind_param('i', $me);
            $pwStmt->execute();
            $pwRow = $pwStmt->get_result()->fetch_assoc();
            $pwStmt->close();

            if (!$pwRow || !password_verify($currentPassword, (string) $pwRow['password'])) {
                $messages['password'] = ['type' => 'danger', 'text' => 'Current password is incorrect.'];
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $upd = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                $upd->bind_param('si', $newHash, $me);
                if ($upd->execute()) {
                    $messages['password'] = ['type' => 'success', 'text' => 'Password changed successfully.'];
                } else {
                    $messages['password'] = ['type' => 'danger', 'text' => 'Could not change password. Please try again.'];
                }
                $upd->close();
            }
        }
    }
}

// Fetch the logged-in user's fresh profile details
$selectCols = 'id, full_name, username, email, created_at';
if ($hasAvatarCol) {
    $selectCols .= ', avatar_path';
}
if ($hasPrivacyCol) {
    $selectCols .= ', show_liked_songs';
}

$uStmt = $conn->prepare("SELECT {$selectCols} FROM users WHERE id = ? LIMIT 1");
$uStmt->bind_param('i', $me);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();
$uStmt->close();

if (!$user) {
    header('Location: logout.php');
    exit;
}

$fullName = (string) $user['full_name'];
$username = (string) $user['username'];
$email = (string) $user['email'];
$avatarPath = $hasAvatarCol ? ($user['avatar_path'] ?? null) : null;
$showLikedSongs = $hasPrivacyCol ? ((int) $user['show_liked_songs'] === 1) : true;
$joinDate = !empty($user['created_at']) ? date('M j, Y', strtotime((string) $user['created_at'])) : 'Unknown';
$hasSavedPhoto = getSafeAvatarUrl($avatarPath) !== '';

// Keep header session values fresh
$_SESSION['full_name'] = $fullName;
$_SESSION['username'] = $username;
$_SESSION['avatar_path'] = $avatarPath;
$_SESSION['avatar_user_id'] = $me;

// Load dynamic stats (safe if optional tables are not imported yet)
$totalPlays = safeCount($conn, 'play_history', 'SELECT COUNT(*) AS cnt FROM play_history WHERE user_id = ?', 'i', [$me]);
$likedCount = safeCount($conn, 'liked_songs', 'SELECT COUNT(*) AS cnt FROM liked_songs WHERE user_id = ?', 'i', [$me]);
$playlistCount = safeCount($conn, 'playlists', 'SELECT COUNT(*) AS cnt FROM playlists WHERE user_id = ?', 'i', [$me]);
$friendCount = safeCount(
    $conn,
    'friendships',
    "SELECT COUNT(*) AS cnt FROM friendships WHERE status = 'accepted' AND (sender_id = ? OR receiver_id = ?)",
    'ii',
    [$me, $me]
);

$hasFriendNotes = ($r = $conn->query("SHOW TABLES LIKE 'friend_notes'")) && $r->num_rows > 0;
$currentStreak = $hasFriendNotes ? getNoteStreak($conn, $me) : 0;

$pageTitle = 'Profile & Settings';
require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1>Profile &amp; Settings</h1>
      <p>Manage your MusicSpot profile, photo, password, and privacy preferences.</p>
    </div>
    <a href="logout.php" class="btn-s"><i class="bi bi-box-arrow-right"></i>Logout</a>
  </div>

  <!-- Profile Card -->
  <section class="card-ms p-4 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-center align-items-md-start gap-4">
      <div class="text-center flex-shrink-0">
        <div id="profile-avatar-preview" class="d-inline-block">
          <?php echo renderAvatar($avatarPath, $fullName, $username, 'av sage', $fullName, 'width: 96px; height: 96px; font-size: 30px;'); ?>
        </div>
      </div>

      <div class="flex-grow-1 text-center text-md-start" style="min-width: 0">
        <h2 class="h1 mb-1" style="font-size: 24px; line-height: 32px">
          <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
        </h2>
        <div class="mono muted mb-1">@<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="s-sub mb-3">
          <i class="bi bi-calendar3 me-1"></i>Joined <?php echo htmlspecialchars($joinDate, ENT_QUOTES, 'UTF-8'); ?>
        </div>

        <?php if ($messages['avatar']['text'] !== ''): ?>
          <div class="alert alert-<?php echo $messages['avatar']['type']; ?> py-2 px-3 small mb-3" role="status">
            <?php echo htmlspecialchars($messages['avatar']['text'], ENT_QUOTES, 'UTF-8'); ?>
          </div>
        <?php endif; ?>

        <?php if (!$hasAvatarCol): ?>
          <p class="s-sub c-gold mb-0">Import <code>database/avatar.sql</code> in phpMyAdmin to enable profile photo uploads.</p>
        <?php else: ?>
          <div class="d-flex flex-wrap justify-content-center justify-content-md-start align-items-center gap-2">
            <form method="post" action="profile.php" enctype="multipart/form-data" class="d-flex flex-wrap justify-content-center justify-content-md-start align-items-center gap-2">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>" />
              <input type="hidden" name="action" value="upload_avatar" />
              <label for="avatar-input" class="btn-s btn-sm2 mb-0" style="cursor: pointer">
                <i class="bi bi-camera"></i>Choose Photo
              </label>
              <input
                id="avatar-input"
                name="avatar"
                type="file"
                class="d-none"
                accept="image/jpeg,image/png,image/webp"
              />
              <button id="avatar-upload-btn" type="submit" class="btn-p btn-sm2 d-none">
                <i class="bi bi-upload"></i>Upload Photo
              </button>
              <button id="avatar-cancel-btn" type="button" class="btn-s btn-sm2 d-none">Cancel</button>
            </form>

            <?php if ($hasSavedPhoto): ?>
              <form method="post" action="profile.php" onsubmit="return confirm('Remove your profile photo?');">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>" />
                <input type="hidden" name="action" value="remove_avatar" />
                <button type="submit" class="btn-s btn-sm2 btn-danger2">
                  <i class="bi bi-trash"></i>Remove Photo
                </button>
              </form>
            <?php endif; ?>
          </div>
          <div id="avatar-client-error" class="small c-rose mt-2 d-none" role="alert"></div>
          <div class="s-sub mt-2">JPG, PNG, or WEBP &bull; Max 2 MB</div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- Stats -->
  <section class="row g-3 mb-4" aria-label="Your music stats">
    <div class="col-6 col-md">
      <div class="card-ms p-3 text-center h-100">
        <div class="h2 mb-1"><?php echo $totalPlays; ?></div>
        <div class="mono muted" style="font-size: 11px">TOTAL PLAYS</div>
      </div>
    </div>
    <div class="col-6 col-md">
      <div class="card-ms p-3 text-center h-100">
        <div class="h2 mb-1"><?php echo $likedCount; ?></div>
        <div class="mono muted" style="font-size: 11px">LIKED SONGS</div>
      </div>
    </div>
    <div class="col-6 col-md">
      <div class="card-ms p-3 text-center h-100">
        <div class="h2 mb-1"><?php echo $playlistCount; ?></div>
        <div class="mono muted" style="font-size: 11px">PLAYLISTS</div>
      </div>
    </div>
    <div class="col-6 col-md">
      <div class="card-ms p-3 text-center h-100">
        <div class="h2 mb-1"><?php echo $friendCount; ?></div>
        <div class="mono muted" style="font-size: 11px">FRIENDS</div>
      </div>
    </div>
    <div class="col-12 col-md">
      <div class="card-ms p-3 text-center h-100">
        <div class="h2 mb-1 c-gold"><i class="bi bi-fire me-1"></i><?php echo $currentStreak; ?></div>
        <div class="mono muted" style="font-size: 11px">DAY STREAK</div>
      </div>
    </div>
  </section>

  <div class="row g-4 mb-4">
    <!-- Edit Profile -->
    <div class="col-12 col-lg-6">
      <section class="card-ms p-4 h-100">
        <h2 class="sec-t mb-3" style="font-size: 18px">Edit Profile</h2>

        <?php if ($messages['profile']['text'] !== ''): ?>
          <div class="alert alert-<?php echo $messages['profile']['type']; ?> py-2 px-3 small" role="status">
            <?php echo htmlspecialchars($messages['profile']['text'], ENT_QUOTES, 'UTF-8'); ?>
          </div>
        <?php endif; ?>

        <form method="post" action="profile.php" novalidate>
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>" />
          <input type="hidden" name="action" value="update_profile" />

          <div class="mb-3">
            <label class="flabel" for="pf-full-name">Full Name</label>
            <input
              id="pf-full-name"
              name="full_name"
              type="text"
              class="inp"
              maxlength="100"
              value="<?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>"
              required
            />
          </div>

          <div class="mb-3">
            <label class="flabel" for="pf-username">Username</label>
            <input
              id="pf-username"
              name="username"
              type="text"
              class="inp"
              maxlength="30"
              value="<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>"
              required
            />
            <div class="s-sub mt-1">3-30 characters: letters, numbers, underscore only.</div>
          </div>

          <div class="mb-3">
            <label class="flabel" for="pf-email">Email</label>
            <input
              id="pf-email"
              name="email"
              type="email"
              class="inp"
              maxlength="150"
              value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
              required
            />
          </div>

          <button type="submit" class="btn-p">Save Profile</button>
        </form>
      </section>
    </div>

    <!-- Change Password -->
    <div class="col-12 col-lg-6">
      <section class="card-ms p-4 h-100">
        <h2 class="sec-t mb-3" style="font-size: 18px">Change Password</h2>

        <?php if ($messages['password']['text'] !== ''): ?>
          <div class="alert alert-<?php echo $messages['password']['type']; ?> py-2 px-3 small" role="status">
            <?php echo htmlspecialchars($messages['password']['text'], ENT_QUOTES, 'UTF-8'); ?>
          </div>
        <?php endif; ?>

        <form method="post" action="profile.php" novalidate>
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>" />
          <input type="hidden" name="action" value="change_password" />

          <div class="mb-3">
            <label class="flabel" for="pw-current">Current Password</label>
            <input id="pw-current" name="current_password" type="password" class="inp" required />
          </div>

          <div class="mb-3">
            <label class="flabel" for="pw-new">New Password</label>
            <input id="pw-new" name="new_password" type="password" class="inp" minlength="8" placeholder="At least 8 characters" required />
          </div>

          <div class="mb-3">
            <label class="flabel" for="pw-confirm">Confirm New Password</label>
            <input id="pw-confirm" name="confirm_password" type="password" class="inp" minlength="8" placeholder="Re-enter new password" required />
          </div>

          <button type="submit" class="btn-p">Update Password</button>
        </form>
      </section>
    </div>
  </div>

  <!-- Privacy Settings -->
  <section class="card-ms p-4 mb-4">
    <h2 class="sec-t mb-2" style="font-size: 18px">Privacy Settings</h2>
    <div id="privacy-status" class="small mb-2 d-none" role="status"></div>
    <div class="form-check form-switch d-flex align-items-center justify-content-between ps-0">
      <label class="form-check-label" for="toggle-show-liked">Show my liked songs to friends</label>
      <input
        id="toggle-show-liked"
        class="form-check-input ms-2"
        type="checkbox"
        role="switch"
        <?php echo $showLikedSongs ? 'checked' : ''; ?>
        <?php echo !$hasPrivacyCol ? 'disabled' : ''; ?>
      />
    </div>
    <?php if (!$hasPrivacyCol): ?>
      <p class="s-sub c-gold mt-2 mb-0">Import <code>database/privacy.sql</code> in phpMyAdmin to enable privacy settings.</p>
    <?php endif; ?>
  </section>
</main>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    // 1. Live preview before uploading a profile photo
    var avatarInput = document.getElementById('avatar-input');
    var avatarPreview = document.getElementById('profile-avatar-preview');
    var uploadBtn = document.getElementById('avatar-upload-btn');
    var cancelBtn = document.getElementById('avatar-cancel-btn');
    var clientError = document.getElementById('avatar-client-error');
    var originalAvatarHtml = avatarPreview ? avatarPreview.innerHTML : '';
    var previewObjectUrl = null;

    function clearAvatarPreview() {
      if (previewObjectUrl) {
        URL.revokeObjectURL(previewObjectUrl);
        previewObjectUrl = null;
      }
      if (avatarInput) avatarInput.value = '';
      if (avatarPreview) avatarPreview.innerHTML = originalAvatarHtml;
      if (uploadBtn) uploadBtn.classList.add('d-none');
      if (cancelBtn) cancelBtn.classList.add('d-none');
      if (clientError) {
        clientError.textContent = '';
        clientError.classList.add('d-none');
      }
    }

    if (avatarInput && avatarPreview) {
      avatarInput.addEventListener('change', function () {
        if (clientError) {
          clientError.textContent = '';
          clientError.classList.add('d-none');
        }
        var file = avatarInput.files && avatarInput.files[0];
        if (!file) {
          clearAvatarPreview();
          return;
        }
        var allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (allowed.indexOf(file.type) === -1) {
          clearAvatarPreview();
          if (clientError) {
            clientError.textContent = 'Only JPG, PNG, and WEBP images are allowed.';
            clientError.classList.remove('d-none');
          }
          return;
        }
        if (file.size > 2 * 1024 * 1024) {
          clearAvatarPreview();
          if (clientError) {
            clientError.textContent = 'Photo must be 2 MB or smaller.';
            clientError.classList.remove('d-none');
          }
          return;
        }

        if (previewObjectUrl) URL.revokeObjectURL(previewObjectUrl);
        previewObjectUrl = URL.createObjectURL(file);

        var span = document.createElement('span');
        span.className = 'av sage';
        span.style.width = '96px';
        span.style.height = '96px';
        var img = document.createElement('img');
        img.src = previewObjectUrl;
        img.alt = 'Preview';
        img.className = 'av-img';
        span.appendChild(img);

        avatarPreview.textContent = '';
        avatarPreview.appendChild(span);
        if (uploadBtn) uploadBtn.classList.remove('d-none');
        if (cancelBtn) cancelBtn.classList.remove('d-none');
      });
    }
    if (cancelBtn) {
      cancelBtn.addEventListener('click', clearAvatarPreview);
    }

    // 2. Keep "Show my liked songs to friends" privacy switch working
    var sw = document.getElementById('toggle-show-liked');
    var statusBox = document.getElementById('privacy-status');

    function showStatus(msg, isError) {
      if (!statusBox) return;
      statusBox.textContent = msg;
      statusBox.className = isError ? 'small mb-2 c-rose' : 'small mb-2 c-sage';
    }

    if (sw) {
      sw.addEventListener('change', function () {
        var desired = sw.checked;
        sw.disabled = true;

        var body = new URLSearchParams({ action: 'toggle_all_friends' });
        fetch('api/privacy.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        })
          .then(function (res) { return res.json(); })
          .then(function (data) {
            sw.disabled = false;
            if (!data || !data.ok) {
              sw.checked = !desired;
              showStatus((data && data.error) ? data.error : 'Could not save privacy setting.', true);
              return;
            }
            sw.checked = Boolean(data.show_liked_songs);
            showStatus(data.message || 'Privacy setting updated.', false);
          })
          .catch(function () {
            sw.disabled = false;
            sw.checked = !desired;
            showStatus('Network error. Please try again.', true);
          });
      });
    }
  });
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
