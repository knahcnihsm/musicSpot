<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/avatar.php';
require_once __DIR__ . '/moods.php';

$pageTitle = $pageTitle ?? 'MusicSpot';
$moodList = getAllowedMoods();
$currentPage = $activePage ?? basename($_SERVER['PHP_SELF']);
$navUserId = (int) ($_SESSION['user_id'] ?? 0);
$navUsername = (string) ($_SESSION['username'] ?? '');
$navFullName = (string) ($_SESSION['full_name'] ?? '');
$navAvatarPath = null;

// Load logged-in user's avatar path once per session (re-loads if user changed)
if ($navUserId > 0) {
    if (
        isset($_SESSION['avatar_user_id']) &&
        (int) $_SESSION['avatar_user_id'] === $navUserId &&
        array_key_exists('avatar_path', $_SESSION)
    ) {
        $navAvatarPath = $_SESSION['avatar_path'];
    } else {
        if (!isset($conn) || !($conn instanceof mysqli)) {
            require_once __DIR__ . '/../config/db.php';
        }
        if (isset($conn) && $conn instanceof mysqli && hasAvatarColumn($conn)) {
            $avStmt = $conn->prepare('SELECT avatar_path FROM users WHERE id = ? LIMIT 1');
            $avStmt->bind_param('i', $navUserId);
            $avStmt->execute();
            $avRow = $avStmt->get_result()->fetch_assoc();
            $avStmt->close();
            $navAvatarPath = $avRow['avatar_path'] ?? null;
        }
        $_SESSION['avatar_path'] = $navAvatarPath;
        $_SESSION['avatar_user_id'] = $navUserId;
    }
}

$navAvatarHtml = renderAvatar($navAvatarPath, $navFullName, $navUsername, 'av');

// Main desktop links (always visible >= 1200px) and secondary links inside "More"
$primaryNavItems = [
    'index.php' => 'Dashboard',
    'analytics.php' => 'Analytics',
    'my-music.php' => 'My Music',
    'friends.php' => 'Friends',
];
$moreNavItems = [
    'memories.php' => 'Memories',
    'compatibility.php' => 'Compatibility',
    'leaderboard.php' => 'Leaderboard',
];
$allNavItems = array_merge($primaryNavItems, $moreNavItems);
$moreIsActive = array_key_exists($currentPage, $moreNavItems);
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
      href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=Figtree:wght@400;500;600;700&family=Source+Code+Pro:wght@500;600&display=swap"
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
    <script src="assets/js/avatar.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/avatar.js'); ?>" defer></script>
  </head>
  <body data-user-id="<?php echo (int) $navUserId; ?>">
    <div class="ms-bg-drift" aria-hidden="true"></div>
    <div class="ms-ambient-top" aria-hidden="true"></div>
    <header class="topbar">
      <input type="checkbox" id="menu-toggle" aria-hidden="true" />
      <div class="wrap bar">
        <div class="tb-left">
          <a href="index.php" class="logo" aria-label="MusicSpot" style="width: auto; height: auto; background: transparent; padding: 0"
            ><img
              src="assets/images/logo.svg"
              alt="MusicSpot"
              style="height: 40px; width: auto; display: block; border-radius: 8px"
          /></a>
          <nav class="nav-ms" aria-label="Primary">
            <?php foreach ($primaryNavItems as $file => $label): ?>
              <?php $isNavActive = ($currentPage === $file); ?>
              <a href="<?php echo $file; ?>"<?php echo $isNavActive ? ' class="active" aria-current="page"' : ''; ?>><?php echo $label; ?><?php if ($isNavActive): ?><span class="nav-indicator" aria-hidden="true"></span><?php endif; ?></a>
            <?php endforeach; ?>
            <div class="tb-dd" id="header-more-dd">
              <button
                type="button"
                id="header-more-btn"
                class="nav-more-btn<?php echo $moreIsActive ? ' active' : ''; ?>"
                aria-expanded="false"
                aria-haspopup="true"
                aria-controls="header-more-menu"
                <?php echo $moreIsActive ? 'aria-current="true"' : ''; ?>
              >
                <span>More</span><i class="bi bi-chevron-down" style="font-size: 11px"></i>
                <?php if ($moreIsActive): ?><span class="nav-indicator" aria-hidden="true"></span><?php endif; ?>
              </button>
              <div id="header-more-menu" class="tb-dd-menu d-none" role="menu" aria-label="More pages">
                <?php foreach ($moreNavItems as $file => $label): ?>
                  <a href="<?php echo $file; ?>" role="menuitem"<?php echo $currentPage === $file ? ' class="active"' : ''; ?>><?php echo $label; ?></a>
                <?php endforeach; ?>
              </div>
            </div>
          </nav>
        </div>
        <div class="tb-right">
          <div class="mood-dd" id="header-mood-dd">
            <button
              type="button"
              id="header-mood-btn"
              class="mood"
              aria-expanded="false"
              aria-haspopup="true"
              aria-controls="header-mood-menu"
            ><i class="bi bi-emoji-smile"></i
            ><span class="d-none d-sm-inline">Mood</span
            ><i class="bi bi-chevron-down"></i
            ></button>
            <div id="header-mood-menu" class="mood-dd-menu d-none" role="menu" aria-label="Mood &amp; Emotion">
              <?php foreach ($moodList as $mName): ?>
                <a href="mood.php?mood=<?php echo rawurlencode($mName); ?>" role="menuitem">
                  <i class="bi <?php echo getMoodIcon($mName); ?> me-2"></i><?php echo htmlspecialchars($mName, ENT_QUOTES, 'UTF-8'); ?>
                </a>
              <?php endforeach; ?>
              <div class="mood-dd-sep"></div>
              <a href="mood-tag.php" role="menuitem">
                <i class="bi bi-tags me-2"></i>Tag Songs
              </a>
            </div>
          </div>
          <div class="notif-dd" id="header-bell-dd">
            <button
              type="button"
              id="header-bell-btn"
              class="bell"
              aria-label="Notifications"
              aria-expanded="false"
              aria-haspopup="true"
              aria-controls="header-bell-menu"
            >
              <i class="bi bi-bell"></i>
              <span id="header-bell-badge" class="bell-badge d-none">0</span>
            </button>
            <div id="header-bell-menu" class="notif-dd-menu d-none" role="dialog" aria-label="Notifications">
              <div class="notif-dd-head">
                <span class="fw-semibold" style="font-size: 13px">Notifications</span>
                <button type="button" id="header-bell-mark-all" class="notif-mark-all">Mark all as read</button>
              </div>
              <div id="header-bell-list" class="notif-list">
                <div class="muted small text-center py-3 px-2">Loading&hellip;</div>
              </div>
            </div>
          </div>
          <div class="tb-dd user-dd-wrap" id="header-user-dd">
            <button
              type="button"
              id="header-user-btn"
              class="user-pill"
              aria-expanded="false"
              aria-haspopup="true"
              aria-controls="header-user-menu"
              aria-label="Account menu"
            >
              <?php echo $navAvatarHtml; ?>
              <span class="user-pill-name">@<?php echo htmlspecialchars($navUsername, ENT_QUOTES, 'UTF-8'); ?></span>
              <i class="bi bi-chevron-down" style="font-size: 10px"></i>
            </button>
            <div id="header-user-menu" class="tb-dd-menu tb-dd-right d-none" role="menu" aria-label="Account menu">
              <div class="tb-dd-head">
                <div class="fw-semibold text-truncate" style="font-size: 13px"><?php echo htmlspecialchars($navFullName !== '' ? $navFullName : $navUsername, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="mono muted text-truncate" style="font-size: 11px">@<?php echo htmlspecialchars($navUsername, ENT_QUOTES, 'UTF-8'); ?></div>
              </div>
              <a href="profile.php" role="menuitem"><i class="bi bi-person me-2"></i>Profile &amp; Settings</a>
              <button type="button" class="tb-dd-item js-snow-toggle" role="menuitem" aria-pressed="true"><i class="bi bi-snow me-2"></i><span class="js-snow-label">Snow: On</span></button>
              <div class="mood-dd-sep"></div>
              <a href="logout.php" role="menuitem" class="c-rose"><i class="bi bi-box-arrow-right me-2"></i>Logout</a>
            </div>
          </div>
          <label for="menu-toggle" class="burger" aria-label="Menu"
            ><i class="bi bi-list"></i
          ></label>
        </div>
      </div>
      <label for="menu-toggle" class="mobile-menu-backdrop" aria-hidden="true"></label>
      <nav class="mobile-menu" aria-label="Mobile">
        <?php foreach ($allNavItems as $file => $label): ?>
          <a href="<?php echo $file; ?>"<?php echo $currentPage === $file ? ' class="active"' : ''; ?>><?php echo $label; ?></a>
        <?php endforeach; ?>
        <div class="mobile-mood-group">
          <div class="mono muted small px-2 pt-2 pb-1">MOOD &amp; EMOTION</div>
          <div class="mobile-mood-links">
            <?php foreach ($moodList as $mName): ?>
              <a href="mood.php?mood=<?php echo rawurlencode($mName); ?>"><?php echo htmlspecialchars($mName, ENT_QUOTES, 'UTF-8'); ?></a>
            <?php endforeach; ?>
            <a href="mood-tag.php" class="c-sage">Tag Songs</a>
          </div>
        </div>
        <a href="profile.php"<?php echo $currentPage === 'profile.php' ? ' class="active"' : ''; ?>>Profile &amp; Settings (@<?php echo htmlspecialchars($navUsername, ENT_QUOTES, 'UTF-8'); ?>)</a>
        <button type="button" class="mobile-menu-btn js-snow-toggle" aria-pressed="true"><i class="bi bi-snow me-2"></i><span class="js-snow-label">Snow: On</span></button>
        <a href="logout.php" class="c-rose">Logout</a>
      </nav>
    </header>
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        var menus = [
          { wrap: 'header-mood-dd', btn: 'header-mood-btn', menu: 'header-mood-menu' },
          { wrap: 'header-more-dd', btn: 'header-more-btn', menu: 'header-more-menu' },
          { wrap: 'header-user-dd', btn: 'header-user-btn', menu: 'header-user-menu' }
        ];

        function closeAllHeaderMenus(exceptMenuId) {
          menus.forEach(function (item) {
            if (item.menu === exceptMenuId) return;
            var m = document.getElementById(item.menu);
            var b = document.getElementById(item.btn);
            if (m) m.classList.add('d-none');
            if (b) b.setAttribute('aria-expanded', 'false');
          });
          if (exceptMenuId !== 'header-bell-menu') {
            var bellMenu = document.getElementById('header-bell-menu');
            var bellBtn = document.getElementById('header-bell-btn');
            if (bellMenu) bellMenu.classList.add('d-none');
            if (bellBtn) bellBtn.setAttribute('aria-expanded', 'false');
          }
        }

        menus.forEach(function (item) {
          var wrap = document.getElementById(item.wrap);
          var btn = document.getElementById(item.btn);
          var menu = document.getElementById(item.menu);
          if (!wrap || !btn || !menu) return;

          btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var willOpen = menu.classList.contains('d-none');
            closeAllHeaderMenus(willOpen ? item.menu : '');
            menu.classList.toggle('d-none', !willOpen);
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
          });
        });

        document.addEventListener('click', function (e) {
          var insideAny = menus.some(function (item) {
            var w = document.getElementById(item.wrap);
            return w && w.contains(e.target);
          });
          if (!insideAny) closeAllHeaderMenus('header-bell-menu');
        });

        // Sync body scroll lock and Escape/outside close for the mobile menu
        var menuToggleEl = document.getElementById('menu-toggle');
        function syncMobileMenuLock() {
          document.body.classList.toggle('menu-is-open', !!(menuToggleEl && menuToggleEl.checked));
        }
        if (menuToggleEl) {
          menuToggleEl.addEventListener('change', syncMobileMenuLock);
          syncMobileMenuLock();
        }
        window.addEventListener('pagehide', function () {
          if (menuToggleEl) menuToggleEl.checked = false;
          document.body.classList.remove('menu-is-open');
        });

        document.addEventListener('keydown', function (e) {
          if (e.key === 'Escape') {
            closeAllHeaderMenus('');
            if (menuToggleEl && menuToggleEl.checked) {
              menuToggleEl.checked = false;
              syncMobileMenuLock();
            }
          }
        });

        // Close mobile menu when clicking outside the header capsule or menu
        document.addEventListener('click', function (e) {
          var hdr = document.querySelector('header.topbar');
          if (menuToggleEl && menuToggleEl.checked && hdr && !hdr.contains(e.target)) {
            menuToggleEl.checked = false;
            syncMobileMenuLock();
          }
        });

        // Ensure nav-indicator only sits on a single active desktop nav item
        var indicators = document.querySelectorAll('header.topbar .nav-indicator');
        for (var i = 1; i < indicators.length; i++) {
          indicators[i].parentNode.removeChild(indicators[i]);
        }

        // Darken navbar capsule when page is scrolled so content behind doesn't bleed through
        var topbarEl = document.querySelector('header.topbar');
        if (topbarEl) {
          var syncTopbarScroll = function () {
            topbarEl.classList.toggle('is-scrolled', (window.scrollY || window.pageYOffset || 0) > 12);
          };
          window.addEventListener('scroll', syncTopbarScroll, { passive: true });
          syncTopbarScroll();
        }
      });
    </script>
