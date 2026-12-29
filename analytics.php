<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Music Analytics';

require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap analytics-page">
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

  <div id="analytics-status" class="alert alert-warning py-2 px-3 small d-none mb-3" role="status"></div>

  <!-- 1. Dynamic Statistics Cards -->
  <section class="an-section" aria-label="Summary statistics">
    <div class="an-stats-grid">
      <div class="an-stat-card">
        <div class="k">Total minutes</div>
        <div id="stat-minutes" class="v c-blue">&ndash;</div>
        <div id="stat-growth" class="n muted">Loading&hellip;</div>
      </div>
      <div class="an-stat-card">
        <div class="k">Unique tracks</div>
        <div id="stat-unique" class="v c-lav">&ndash;</div>
        <div id="stat-plays" class="n muted">Loading&hellip;</div>
      </div>
      <div class="an-stat-card">
        <div class="k">Repeat rate</div>
        <div id="stat-repeat" class="v">&ndash;</div>
        <div id="stat-repeat-note" class="n muted">Share of repeated plays</div>
      </div>
      <div class="an-stat-card">
        <div class="k">Most played song</div>
        <div class="v c-gold">
          <span id="stat-top-song" class="an-stat-song-title">&ndash;</span>
        </div>
        <div id="stat-top-song-note" class="n muted">Loading&hellip;</div>
      </div>
    </div>
  </section>

  <!-- 2. Listening Chart & Genres -->
  <section class="an-section an-grid-2" aria-label="Listening chart and genres">
    <div class="an-panel">
      <div class="an-panel-head an-panel-head-sub">
        <div class="an-panel-title-wrap">
          <h2 id="chart-title">Monthly Listening Statistics</h2>
          <div id="chart-subtitle" class="an-panel-sub">Minutes listened per day</div>
        </div>
        <span id="chart-avg" class="mono c-blue an-panel-meta">Avg 0 min/day</span>
      </div>
      <div class="an-panel-body">
        <div class="an-chart-wrap">
          <canvas id="listening-chart" aria-label="Listening statistics chart" role="img"></canvas>
        </div>
      </div>
    </div>

    <div class="an-panel">
      <div class="an-panel-head an-panel-head-sub">
        <div class="an-panel-title-wrap">
          <h2>Most Listened Music Genres</h2>
          <div class="an-panel-sub">Share of total plays by genre</div>
        </div>
        <span id="genres-count" class="mono muted an-panel-meta">0 Genres</span>
      </div>
      <div class="an-panel-body">
        <div id="genres-container" class="an-genres-list">
          <p class="muted small mb-0">Loading&hellip;</p>
        </div>
      </div>
    </div>
  </section>

  <!-- 3. Most Listened / Most Liked / Most Repeated Songs -->
  <section class="an-section an-grid-3" aria-label="Top songs breakdown">
    <div class="an-panel">
      <div class="an-panel-head an-panel-head-inline">
        <h2>Most Listened Songs</h2>
      </div>
      <div class="an-panel-body">
        <div id="most-listened-list" class="an-song-list">
          <p class="muted small mb-0">Loading&hellip;</p>
        </div>
      </div>
    </div>

    <div class="an-panel">
      <div class="an-panel-head an-panel-head-inline">
        <h2>Most Liked Songs</h2>
      </div>
      <div class="an-panel-body">
        <div id="most-liked-list" class="an-song-list">
          <p class="muted small mb-0">Loading&hellip;</p>
        </div>
      </div>
    </div>

    <div class="an-panel">
      <div class="an-panel-head an-panel-head-inline">
        <h2>Most Repeated Songs</h2>
      </div>
      <div class="an-panel-body">
        <div id="most-repeated-list" class="an-song-list">
          <p class="muted small mb-0">Loading&hellip;</p>
        </div>
      </div>
    </div>
  </section>

  <!-- 4. Most Listened Artists (1/3) & Recently Played Songs (2/3) -->
  <section class="an-section an-grid-1-2" aria-label="Artists and recent history">
    <div class="an-panel">
      <div class="an-panel-head an-panel-head-inline">
        <h2>Most Listened Artists</h2>
      </div>
      <div class="an-panel-body">
        <div id="most-listened-artists" class="an-artists-list">
          <p class="muted small mb-0">Loading&hellip;</p>
        </div>
      </div>
    </div>

    <div class="an-panel">
      <div class="an-panel-head an-panel-head-inline">
        <h2>Recently Played Songs</h2>
        <span class="mono muted an-panel-meta">LIVE HISTORY</span>
      </div>
      <div class="an-panel-body">
        <div id="recently-played-list" class="an-song-list">
          <p class="muted small mb-0">Loading&hellip;</p>
        </div>
      </div>
    </div>
  </section>

  <!-- 5. Previous Years' Favourites & Most Played of the Year -->
  <section class="an-section an-grid-2" aria-label="Yearly favorites">
    <div class="an-panel">
      <div class="an-panel-head an-panel-head-inline">
        <h2>Previous Years&rsquo; Favourite Songs</h2>
        <span class="tag an-panel-meta">History</span>
      </div>
      <div class="an-panel-body">
        <div id="prev-years-list" class="an-song-list">
          <p class="muted small mb-0">Loading&hellip;</p>
        </div>
      </div>
    </div>

    <div class="an-panel">
      <div class="an-panel-head an-panel-head-inline">
        <h2 id="top-year-heading">Most Played Songs of the Year (<?php echo date('Y'); ?>)</h2>
        <span class="tag c-sage an-panel-meta"><?php echo date('Y'); ?></span>
      </div>
      <div class="an-panel-body">
        <div id="top-year-list" class="an-song-list">
          <p class="muted small mb-0">Loading&hellip;</p>
        </div>
      </div>
    </div>
  </section>
</main>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
<script src="assets/js/analytics.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/analytics.js'); ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
