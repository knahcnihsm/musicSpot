<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Profile & Settings';

require_once __DIR__ . '/config/db.php';

$me = (int) ($_SESSION['user_id'] ?? 0);
$hasPrivacyCol = ($r = $conn->query("SHOW COLUMNS FROM users LIKE 'show_liked_songs'")) && $r->num_rows > 0;
$showLikedSongs = true;

if ($hasPrivacyCol && $me > 0) {
    $ps = $conn->prepare('SELECT show_liked_songs FROM users WHERE id = ? LIMIT 1');
    $ps->bind_param('i', $me);
    $ps->execute();
    $pRow = $ps->get_result()->fetch_assoc();
    $ps->close();
    if ($pRow) {
        $showLikedSongs = ((int) $pRow['show_liked_songs'] === 1);
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
      <div class="d-none d-lg-block">
        <div
          class="d-flex justify-content-between align-items-center py-4 border-bottom mb-4"
          style="border-color: var(--line) !important"
        >
          <div class="d-flex align-items-center gap-4">
            <span
              class="cv cv100 round"
              style="width: 94px; height: 94px"
            ></span>
            <div>
              <div class="h1" style="font-size: 24px; line-height: 32px">
                @mohankumar
              </div>
              <div class="muted my-1">
                Indie electronic listener, late-night train traveller, and
                memory archivist.
              </div>
              <div class="mono">
                <span class="muted">24</span> Followers
                <span class="muted ms-2">18</span> Following
                <span class="c-gold ms-2"
                  ><i class="bi bi-fire"></i> 14 Days Music Streak</span
                >
              </div>
            </div>
          </div>
          <div class="d-flex gap-2">
            <a href="#" class="btn-s">Edit Profile</a
            ><a href="logout.php" class="btn-p">Logout</a>
          </div>
        </div>
        <div
          class="row gx-5 sec pb-4 border-bottom"
          style="border-color: var(--line) !important"
        >
          <div class="col-6">
            <h2 class="sec-t">Public Playlists</h2>
            <div class="line-row" style="padding: 8px 4px">
              <span style="font-size: 16px">Harris Jayaraj Hits</span
              ><span class="mono muted" style="font-size: 11px"
                >24 tracks • Public</span
              >
            </div>
            <div class="line-row" style="padding: 8px 4px">
              <span style="font-size: 16px">Morning Focus</span
              ><span class="mono muted" style="font-size: 11px"
                >16 tracks • Public</span
              >
            </div>
          </div>
          <div class="col-6">
            <h2 class="sec-t">Liked Playlists</h2>
            <div class="line-row" style="padding: 8px 4px">
              <span style="font-size: 16px">Rainy Commute (by AKASH J)</span
              ><span class="mono c-lav" style="font-size: 11px">18 tracks</span>
            </div>
            <div class="line-row" style="padding: 8px 4px">
              <span style="font-size: 16px"
                >Tamil Night Vibes Study (Curated)</span
              ><span class="mono c-lav" style="font-size: 11px">30 tracks</span>
            </div>
          </div>
        </div>
        <div class="tabs-ms">
          <a href="#" class="on">Edit Profile</a><a href="#">Account Settings</a
          ><a href="#">Privacy Settings</a><a href="#">Notification Settings</a
          ><a href="#">Music Preferences</a>
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="flabel" for="dn">Display Name</label
            ><input
              id="dn"
              class="inp"
              style="height: 40px"
              value="Mohankumar"
            />
          </div>
          <div class="col-6">
            <label class="flabel" for="un">Username</label
            ><input
              id="un"
              class="inp"
              style="height: 40px"
              value="@mohankumar"
            />
          </div>
          <div class="col-12">
            <label class="flabel" for="bio">Bio</label
            ><textarea id="bio" class="inp" rows="2">
Indie electronic listener, late-night train traveller, and memory archivist.</textarea
            >
          </div>
          <div class="col-12"><a href="#" class="btn-p">Save Profile</a></div>
        </div>
        <div class="card-ms p-3 mt-4">
          <h2 class="sec-t mb-2" style="font-size: 18px">Privacy Settings</h2>
          <div id="privacy-status-d" class="small mb-2 d-none" role="status"></div>
          <div class="form-check form-switch d-flex align-items-center justify-content-between ps-0">
            <label class="form-check-label" for="toggle-show-liked-d">Show my liked songs to friends</label>
            <input
              id="toggle-show-liked-d"
              class="form-check-input ms-2 js-toggle-show-liked"
              type="checkbox"
              role="switch"
              <?php echo $showLikedSongs ? 'checked' : ''; ?>
              <?php echo !$hasPrivacyCol ? 'disabled' : ''; ?>
            />
          </div>
          <?php if (!$hasPrivacyCol): ?>
            <p class="s-sub c-gold mt-2 mb-0">Import <code>database/privacy.sql</code> in phpMyAdmin to enable privacy settings.</p>
          <?php endif; ?>
        </div>
      </div>
      <div class="d-lg-none text-center">
        <div class="pt-5 pb-3">
          <div class="h1" style="font-size: 24px; line-height: 32px">
            Mohankumar
          </div>
          <div class="mono muted">@mohankumar</div>
          <p class="muted my-2">
            Tamil film music enthusiast, Harris Jayaraj melody collector, and
            late-night listener.
          </p>
          <a href="#" class="btn-s btn-block">Edit Profile</a>
        </div>
        <div
          class="row border-top border-bottom py-3 mb-4 text-center"
          style="border-color: var(--line) !important"
        >
          <div
            class="col-6 border-end"
            style="border-color: var(--line) !important"
          >
            <div class="h1" style="font-size: 24px">62</div>
            <div class="mono muted">FOLLOWERS</div>
          </div>
          <div class="col-6">
            <div class="h1" style="font-size: 24px">48</div>
            <div class="mono muted">FOLLOWING</div>
          </div>
        </div>
        <div class="text-start">
          <h2 class="sec-t">Music Profile</h2>
          <div class="sec">
            <div class="line-row" style="padding: 8px 4px">
              <span style="font-size: 16px">Liked Playlists</span
              ><span class="mono muted" style="font-size: 11px"
                >6 playlists</span
              >
            </div>
            <div class="line-row" style="padding: 8px 4px">
              <span style="font-size: 16px">Public Playlists</span
              ><span class="mono muted" style="font-size: 11px"
                >4 playlists</span
              >
            </div>
            <div class="line-row" style="padding: 8px 4px">
              <span style="font-size: 16px">Music Listening Streak</span
              ><span class="mono c-gold" style="font-size: 12px"
                ><i class="bi bi-fire"></i> 14 Days</span
              >
            </div>
          </div>
          <h2
            class="sec-t pt-3 border-top"
            style="border-color: var(--line) !important"
          >
            Privacy Settings
          </h2>
          <div class="sec">
            <div class="linkrow">
              <label for="toggle-show-liked-m" class="mb-0">Show my liked songs to friends</label>
              <div class="form-check form-switch mb-0">
                <input
                  id="toggle-show-liked-m"
                  class="form-check-input js-toggle-show-liked"
                  type="checkbox"
                  role="switch"
                  <?php echo $showLikedSongs ? 'checked' : ''; ?>
                  <?php echo !$hasPrivacyCol ? 'disabled' : ''; ?>
                />
              </div>
            </div>
            <div id="privacy-status-m" class="small px-1 pt-1 d-none" role="status"></div>
            <div class="linkrow">
              <span>Public Playlists</span
              ><i
                class="bi bi-check-circle-fill c-sage"
                style="font-size: 22px"
              ></i>
            </div>
            <div class="linkrow">
              <span>Private Playlists</span
              ><i
                class="bi bi-check-circle-fill c-sage"
                style="font-size: 22px"
              ></i>
            </div>
            <div class="linkrow">
              <span>Listening Activity</span
              ><i
                class="bi bi-check-circle-fill c-sage"
                style="font-size: 22px"
              ></i>
            </div>
            <div class="linkrow">
              <span>Music Notes</span
              ><i
                class="bi bi-check-circle-fill c-sage"
                style="font-size: 22px"
              ></i>
            </div>
            <div class="linkrow">
              <span>Social Activity</span><span class="chk off"></span>
            </div>
          </div>
          <h2
            class="sec-t pt-3 border-top"
            style="border-color: var(--line) !important"
          >
            Profile Settings
          </h2>
          <div class="sec">
            <a href="#" class="linkrow"
              ><span>Account Settings</span
              ><i class="bi bi-chevron-right muted"></i></a
            ><a href="#" class="linkrow"
              ><span>Notification Settings</span
              ><i class="bi bi-chevron-right muted"></i></a
            ><a href="#" class="linkrow"
              ><span>Music Preferences</span
              ><i class="bi bi-chevron-right muted"></i
            ></a>
          </div>
          <a href="logout.php" class="btn-s btn-block btn-danger2 mb-4"
            ><i class="bi bi-box-arrow-right"></i>Logout</a
          >
        </div>
      </div>
    </main>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    var switches = document.querySelectorAll('.js-toggle-show-liked');
    var statusBoxes = [
      document.getElementById('privacy-status-d'),
      document.getElementById('privacy-status-m')
    ];

    function showStatus(msg, isError) {
      statusBoxes.forEach(function (box) {
        if (!box) return;
        box.textContent = msg;
        box.className = isError ? 'small mt-1 c-rose' : 'small mt-1 c-sage';
      });
    }

    switches.forEach(function (sw) {
      sw.addEventListener('change', function () {
        var desired = sw.checked;
        switches.forEach(function (el) { el.disabled = true; });

        var body = new URLSearchParams({ action: 'toggle_all_friends' });
        fetch('api/privacy.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        })
          .then(function (res) { return res.json(); })
          .then(function (data) {
            switches.forEach(function (el) { el.disabled = false; });
            if (!data || !data.ok) {
              // Revert switch if saving failed
              switches.forEach(function (el) { el.checked = !desired; });
              showStatus((data && data.error) ? data.error : 'Could not save privacy setting.', true);
              return;
            }
            var val = Boolean(data.show_liked_songs);
            switches.forEach(function (el) { el.checked = val; });
            showStatus(data.message || 'Privacy setting updated.', false);
          })
          .catch(function () {
            switches.forEach(function (el) {
              el.disabled = false;
              el.checked = !desired;
            });
            showStatus('Network error. Please try again.', true);
          });
      });
    });
  });
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
