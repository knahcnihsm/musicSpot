<?php
session_start();

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/config/db.php';

$error = '';
$full_name = '';
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($full_name === '' || strlen($full_name) < 2) {
        $error = 'Full name must be at least 2 characters.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        $error = 'Username must be 3-30 characters (letters, numbers, underscore only).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } else {
        $check = $conn->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
        $check->bind_param('ss', $username, $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $error = 'Username or email is already registered.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('INSERT INTO users (full_name, username, email, password) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('ssss', $full_name, $username, $email, $hashed);

            if ($stmt->execute()) {
                $stmt->close();
                $check->close();
                header('Location: login.php?registered=1');
                exit;
            } else {
                $error = 'Could not create account. Please try again.';
            }
            $stmt->close();
        }
        $check->close();
    }
}
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Sign Up | MusicSpot</title>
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
          <h1 class="h2 mb-1">Create Account</h1>
          <p class="muted">Join MusicSpot to track your listening journey.</p>
        </div>

        <div
          id="form-error"
          class="alert alert-danger py-2 px-3 small <?php echo $error === '' ? 'd-none' : ''; ?>"
          role="alert"
        ><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>

        <form id="signup-form" method="post" action="signup.php" novalidate>
          <div class="mb-3">
            <label class="flabel" for="full_name">Full Name</label>
            <input
              id="full_name"
              name="full_name"
              type="text"
              class="inp"
              placeholder="Mohankumar"
              value="<?php echo htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8'); ?>"
              required
            />
          </div>

          <div class="mb-3">
            <label class="flabel" for="username">Username</label>
            <input
              id="username"
              name="username"
              type="text"
              class="inp"
              placeholder="mohankumar"
              value="<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>"
              required
            />
          </div>

          <div class="mb-3">
            <label class="flabel" for="email">Email</label>
            <input
              id="email"
              name="email"
              type="email"
              class="inp"
              placeholder="you@example.com"
              value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
              required
            />
          </div>

          <div class="mb-3">
            <label class="flabel" for="password">Password</label>
            <div class="pw-field">
              <input
                id="password"
                name="password"
                type="password"
                class="inp pw-inp"
                placeholder="At least 6 characters"
                required
              />
              <button
                type="button"
                class="pw-toggle-btn"
                data-toggle-password="#password"
                aria-label="Show password"
                aria-pressed="false"
              >
                <i class="bi bi-eye" aria-hidden="true"></i>
              </button>
            </div>
          </div>

          <div class="mb-4">
            <label class="flabel" for="confirm_password">Confirm Password</label>
            <div class="pw-field">
              <input
                id="confirm_password"
                name="confirm_password"
                type="password"
                class="inp pw-inp"
                placeholder="Re-enter password"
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

          <button type="submit" class="btn-p btn-block">Sign Up</button>
        </form>

        <p class="text-center muted mt-4 mb-0">
          Already have an account?
          <a href="login.php" class="c-sage fw-semibold">Login</a>
        </p>
      </div>
    </main>
    <script src="assets/js/main.js" defer></script>
    <script src="assets/js/password-toggle.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/password-toggle.js'); ?>" defer></script>
  </body>
</html>
