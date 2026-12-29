<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = $pageTitle ?? 'MusicSpot';
$currentPage = $activePage ?? basename($_SERVER['PHP_SELF']);
$navUsername = $_SESSION['username'] ?? '';

$navItems = [
    'index.php' => 'Dashboard',
    'analytics.php' => 'Analytics',
    'my-music.php' => 'My Music',
    'memories.php' => 'Memories',
    'friends.php' => 'Friends',
    'compatibility.php' => 'Compatibility',
    'leaderboard.php' => 'Leaderboard',
];
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?> | MusicSpot</title>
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
    <link href="assets/css/style.css?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/css/style.css'); ?>" rel="stylesheet" />
  </head>
  <body>
    <header class="topbar">
      <input type="checkbox" id="menu-toggle" aria-hidden="true" />
      <div class="wrap bar">
        <div class="d-flex align-items-center">
          <a href="index.php" class="logo" aria-label="MusicSpot" style="width: auto; height: auto; background: transparent; padding: 0"
            ><img
              src="assets/images/logo.svg"
              alt="MusicSpot"
              style="height: 44px; width: auto; display: block; border-radius: 6px"
          /></a>
          <nav class="nav-ms" aria-label="Primary">
            <?php foreach ($navItems as $file => $label): ?>
              <a href="<?php echo $file; ?>"<?php echo $currentPage === $file ? ' class="active"' : ''; ?>><?php echo $label; ?></a>
            <?php endforeach; ?>
          </nav>
        </div>
        <div class="tb-right">
          <a href="#" class="mood"
            ><i class="bi bi-emoji-smile"></i
            ><span class="d-none d-lg-inline">Mood &amp; Emotion</span
            ><span class="d-lg-none">Mood</span
            ><i class="bi bi-chevron-down"></i
          ></a>
          <a href="#" class="bell" aria-label="Notifications"
            ><i class="bi bi-bell"></i
          ></a>
          <a href="profile.php" class="user-pill"
            ><span class="av"></span>@<?php echo htmlspecialchars($navUsername, ENT_QUOTES, 'UTF-8'); ?></a
          >
          <a href="logout.php" class="btn-s btn-sm2 d-none d-lg-inline-flex"
            ><i class="bi bi-box-arrow-right"></i>Logout</a
          >
          <label for="menu-toggle" class="burger d-lg-none" aria-label="Menu"
            ><i class="bi bi-list"></i
          ></label>
        </div>
      </div>
      <nav class="mobile-menu" aria-label="Mobile">
        <?php foreach ($navItems as $file => $label): ?>
          <a href="<?php echo $file; ?>"<?php echo $currentPage === $file ? ' class="active"' : ''; ?>><?php echo $label; ?></a>
        <?php endforeach; ?>
        <a href="profile.php"<?php echo $currentPage === 'profile.php' ? ' class="active"' : ''; ?>>Profile &amp; Settings (@<?php echo htmlspecialchars($navUsername, ENT_QUOTES, 'UTF-8'); ?>)</a>
        <a href="logout.php" class="c-rose">Logout</a>
      </nav>
    </header>
