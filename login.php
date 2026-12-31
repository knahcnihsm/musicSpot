<?php
session_start();

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/config/db.php';

$error = '';
$identifier = '';
$registered = isset($_GET['registered']) && $_GET['registered'] === '1';
$resetSuccess = isset($_GET['reset']) && $_GET['reset'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($identifier === '') {
        $error = 'Please enter your email or username.';
    } elseif ($password === '') {
        $error = 'Please enter your password.';
    } else {
        $stmt = $conn->prepare('SELECT id, full_name, username, email, password FROM users WHERE email = ? OR username = ? LIMIT 1');
        $stmt->bind_param('ss', $identifier, $identifier);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['username'] = $user['username'];
            header('Location: index.php');
            exit;
        } else {
            $error = 'Invalid email/username or password.';
        }
    }
}
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Login | MusicSpot</title>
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
          <h1 class="h2 mb-1">Welcome Back</h1>
          <p class="muted">Log in to continue listening on MusicSpot.</p>
        </div>

        <?php if ($registered): ?>
          <div class="alert alert-success py-2 px-3 small" role="status">
            Account created! Please log in.
          </div>
        <?php endif; ?>

        <?php if ($resetSuccess): ?>
          <div class="alert alert-success py-2 px-3 small" role="status">
            Password updated. Please log in.
          </div>
        <?php endif; ?>

        <div
          id="form-error"
          class="alert alert-danger py-2 px-3 small <?php echo $error === '' ? 'd-none' : ''; ?>"
          role="alert"
        ><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>

        <form id="login-form" method="post" action="login.php" novalidate>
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

          <div class="mb-4">
            <label class="flabel" for="password">Password</label>
            <div class="pw-field">
              <input
                id="password"
                name="password"
                type="password"
                class="inp pw-inp"
                placeholder="Enter your password"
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
            <div class="text-end mt-2">
              <a href="forgot-password.php" class="small c-sage">Forgot password?</a>
            </div>
          </div>

          <button type="submit" class="btn-p btn-block">Login</button>
        </form>

        <p class="text-center muted mt-4 mb-0">
          Don&apos;t have an account?
          <a href="signup.php" class="c-sage fw-semibold">Sign Up</a>
        </p>
      </div>
    </main>
    <script src="assets/js/main.js" defer></script>
    <script src="assets/js/password-toggle.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/password-toggle.js'); ?>" defer></script>
  </body>
</html>
