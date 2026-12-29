<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Music Analytics';

require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
  <div class="page-head">
    <div>
      <h1>Music Analytics</h1>
      <p>
        Listening intelligence across songs, artists, genres, and historical trends.
      </p>
    </div>
    <div class="seg" role="group" aria-label="Analytics time range">
      <a href="#" class="js-range-btn" data-range="weekly">Weekly</a>
      <a href="#" class="js-range-btn on" data-range="monthly">Monthly</a>
      <a href="#" class="js-range-btn" data-range="yearly">Yearly</a>
    </div>
  </div>

  <div id="analytics-status" class="alert alert-warning py-2 px-3 small d-none" role="status"></div>

  <!-- 1. Dynamic Statistics Cards -->
  <div class="row statrow gx-4 gy-3">
    <div class="col-6 col-lg-3 stat">
      <div class="k">Total minutes</div>
      <div id="stat-minutes" class="v c-blue">&ndash;</div>
      <div id="stat-growth" class="n muted">Loading&hellip;</div>
    </div>
    <div class="col-6 col-lg-3 stat">
      <div class="k">Unique tracks</div>
      <div id="stat-unique" class="v c-lav">&ndash;</div>
      <div id="stat-plays" class="n muted">Loading&hellip;</div>
    </div>
    <div class="col-6 col-lg-3 stat">
      <div class="k">Repeat rate</div>
      <div id="stat-repeat" class="v">&ndash;</div>
      <div id="stat-repeat-note" class="n muted">Share of repeated plays</div>
    </div>
    <div class="col-6 col-lg-3 stat">
      <div class="k">Most played song</div>
      <div id="stat-top-song" class="v c-gold text-truncate" style="font-size: 20px; line-height: 30px">&ndash;</div>
      <div id="stat-top-song-note" class="n muted text-truncate">Loading&hellip;</div>
    </div>
  </div>

  <!-- 2. Listening Chart & Genres -->
  <div class="row gx-5 gy-4 sec">
    <div class="col-12 col-lg-6">
      <div class="d-flex justify-content-between align-items-center mb-1">
        <h2 id="chart-title">Monthly Listening Statistics</h2>
        <span id="chart-avg" class="mono c-blue">Avg 0 min/day</span>
      </div>
      <div id="chart-subtitle" class="s-sub mb-3">Minutes listened per day</div>
      <div style="position: relative; height: 220px; width: 100%">
        <canvas id="listening-chart" aria-label="Listening statistics chart" role="img"></canvas>
      </div>
    </div>

    <div class="col-12 col-lg-6">
      <div class="d-flex justify-content-between align-items-center">
        <h2>Most Listened Music Genres</h2>
        <span id="genres-count" class="mono muted">0 Genres</span>
      </div>
      <div class="s-sub mb-3">Share of total plays by genre</div>
      <div id="genres-container">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
  </div>

  <!-- 3. Most Listened / Most Liked / Most Repeated Songs -->
  <div class="row gx-5 gy-4 sec">
    <div class="col-12 col-lg-4">
      <h2 class="sec-t">Most Listened Songs</h2>
      <div id="most-listened-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
    <div class="col-12 col-lg-4">
      <h2 class="sec-t">Most Liked Songs</h2>
      <div id="most-liked-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
    <div class="col-12 col-lg-4">
      <h2 class="sec-t">Most Repeated Songs</h2>
      <div id="most-repeated-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
  </div>

  <!-- 4. Most Listened Artists & Recently Played Songs -->
  <div class="row gx-5 gy-4 sec">
    <div class="col-12 col-lg-4">
      <h2 class="sec-t">Most Listened Artists</h2>
      <div id="most-listened-artists">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
    <div class="col-12 col-lg-8">
      <div class="d-flex justify-content-between align-items-center sec-t">
        <h2>Recently Played Songs</h2>
        <span class="mono muted">LIVE HISTORY</span>
      </div>
      <div id="recently-played-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
  </div>

  <!-- 5. Previous Years' Favourites & Most Played of the Year -->
  <div class="row gx-5 gy-4 sec">
    <div class="col-12 col-lg-6">
      <div class="d-flex justify-content-between align-items-center sec-t">
        <h2>Previous Years&rsquo; Favourite Songs</h2>
        <span class="tag">History</span>
      </div>
      <div id="prev-years-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
    <div class="col-12 col-lg-6">
      <div class="d-flex justify-content-between align-items-center sec-t">
        <h2 id="top-year-heading">Most Played Songs of the Year (<?php echo date('Y'); ?>)</h2>
        <span class="tag c-sage"><?php echo date('Y'); ?></span>
      </div>
      <div id="top-year-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
  </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
<script src="assets/js/analytics.js" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
