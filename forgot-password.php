<?php
header('Cache-Control: no-store');
session_start();

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/config/db.php';

// Create a CSRF token matching the project pattern in profile.php
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = (string) $_SESSION['csrf_token'];

$error = '';
$identifier = '';

// Session-based rate limit: max 5 attempts per 10 minutes
$maxAttempts = 5;
$windowSeconds = 600;
$now = time();
$attempts = isset($_SESSION['pw_reset_attempts']) && is_array($_SESSION['pw_reset_attempts'])
    ? $_SESSION['pw_reset_attempts']
    : [];
$attempts = array_values(array_filter($attempts, function ($ts) use ($now, $windowSeconds) {
    return is_int($ts) && ($now - $ts) < $windowSeconds;
}));
$_SESSION['pw_reset_attempts'] = $attempts;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $postedCsrf = (string) ($_POST['csrf_token'] ?? '');

    if ($csrfToken === '' || $postedCsrf === '' || !hash_equals($csrfToken, $postedCsrf)) {
        $error = 'Invalid security token. Please refresh and try again.';
    } elseif (count($attempts) >= $maxAttempts) {
        $error = 'Too many attempts. Please try again later.';
    } else {
        // Count every reset attempt in the 10-minute session window
        $attempts[] = $now;
        $_SESSION['pw_reset_attempts'] = $attempts;

        if ($identifier === '') {
            $error = 'Please enter your email or username.';
        } elseif (strlen($newPassword) < 6) {
            $error = 'New password must be at least 6 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Passwords do not match.';
        } else {
            $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1');
            $stmt->bind_param('ss', $identifier, $identifier);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$user) {
                $error = 'No account found with that email or username.';
            } else {
                $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
                $userId = (int) $user['id'];
                $upd = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                $upd->bind_param('si', $hashed, $userId);
                $ok = $upd->execute();
                $upd->close();

                if ($ok) {
                    header('Location: login.php?reset=1');
                    exit;
                }
                $error = 'Could not update password. Please try again.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Reset Password | MusicSpot</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Code+Pro:wght@500;600&family=Space+Grotesk:wght@500;600;700&display=swap"
      rel="stylesheet"
    />
    <link
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet"
    />
    <link
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
      rel="stylesheet"
    />
    <link href="assets/css/style.css" rel="stylesheet" />
  </head>
  <body class="pb-0">
    <main class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
      <div class="card-ms p-4 p-md-5 w-100" style="max-width: 440px">
        <div class="text-center mb-4">
          <div class="d-inline-flex mb-3">
            <span class="logo" aria-label="MusicSpot"
              ><b
                ><span style="color: #e5484d">M</span
                ><span style="color: #f5a524">u</span
                ><span style="color: #f1d54a">s</span
                ><span style="color: #4cc38a">i</span
                ><span style="color: #5b8def">c</span></b
              ><i>Spot</i></span
            >
          </div>
          <h1 class="h2 mb-1">Reset Password</h1>
          <p class="muted">Enter your account details to choose a new password.</p>
        </div>

        <div
          id="form-error"
          class="alert alert-danger py-2 px-3 small <?php echo $error === '' ? 'd-none' : ''; ?>"
          role="alert"
        ><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>

        <form id="forgot-password-form" method="post" action="forgot-password.php" novalidate>
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>" />

          <div class="mb-3">
            <label class="flabel" for="identifier">Email or Username</label>
            <input
              id="identifier"
              name="identifier"
              type="text"
              class="inp"
              placeholder="you@example.com or mohankumar"
              value="<?php echo htmlspecialchars($identifier, ENT_QUOTES, 'UTF-8'); ?>"
              required
            />
          </div>

          <div class="mb-3">
            <label class="flabel" for="new_password">New Password</label>
            <div class="pw-field">
              <input
                id="new_password"
                name="new_password"
                type="password"
                class="inp pw-inp"
                placeholder="At least 6 characters"
                required
              />
              <button
                type="button"
                class="pw-toggle-btn"
                data-toggle-password="#new_password"
                aria-label="Show password"
                aria-pressed="false"
              >
                <i class="bi bi-eye" aria-hidden="true"></i>
              </button>
            </div>
          </div>

          <div class="mb-4">
            <label class="flabel" for="confirm_password">Confirm New Password</label>
            <div class="pw-field">
              <input
                id="confirm_password"
                name="confirm_password"
                type="password"
                class="inp pw-inp"
                placeholder="Re-enter new password"
                required
              />
              <button
                type="button"
                class="pw-toggle-btn"
                data-toggle-password="#confirm_password"
                aria-label="Show password"
                aria-pressed="false"
              >
                <i class="bi bi-eye" aria-hidden="true"></i>
              </button>
            </div>
          </div>

          <button type="submit" class="btn-p btn-block">Reset Password</button>
        </form>

        <p class="text-center muted mt-4 mb-0">
          <a href="login.php" class="c-sage fw-semibold">Back to Login</a>
        </p>
      </div>
    </main>
    <script src="assets/js/password-toggle.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/password-toggle.js'); ?>" defer></script>
  </body>
</html>
