<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Analytics';
$currentYear = (int) date('Y');
$prevYear = $currentYear - 1;

require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap analytics-page">
  <!-- 1. Title left, Week / Month / Year filter right -->
  <div class="page-head">
    <h1>Analytics</h1>
    <div class="seg an-filter-seg" role="group" aria-label="Analytics time range">
      <a href="#" class="js-range-btn" data-range="week">Week</a>
      <a href="#" class="js-range-btn on" data-range="month">Month</a>
      <a href="#" class="js-range-btn" data-range="year">Year</a>
    </div>
  </div>

  <div id="analytics-status" class="alert alert-warning py-2 px-3 small d-none mb-3" role="status"></div>

  <!-- 2. Four stats (borderless, directly on page background) -->
  <section class="an-section" aria-label="Summary statistics">
    <div class="an-stats-grid">
      <div class="an-stat-card">
        <div class="v" id="stat-total-plays">&ndash;</div>
        <div class="k">Total Plays</div>
      </div>
      <div class="an-stat-card">
        <div class="v" id="stat-listening-time">&ndash;</div>
        <div class="k">Listening Time <span class="an-approx">(approx.)</span></div>
      </div>
      <div class="an-stat-card">
        <div class="v" id="stat-unique-songs">&ndash;</div>
        <div class="k">Unique Songs</div>
      </div>
      <div class="an-stat-card">
        <div class="v d-flex align-items-center gap-2">
          <span id="stat-top-artist-avatar" class="ms-artist-thumb-32 d-none" aria-hidden="true"></span>
          <span id="stat-top-artist" class="an-stat-song-title">&ndash;</span>
        </div>
        <div id="stat-top-artist-note" class="k">Top Artist</div>
      </div>
    </div>
  </section>

  <!-- 3. Monthly Listening Statistics (last 12 months, unaffected by filter) -->
  <section class="an-section" aria-label="Monthly Listening Statistics">
    <h2 class="an-sec-pill">
      <span>Monthly Listening Statistics</span>
      <span class="mono muted an-pill-meta">Last 12 months</span>
    </h2>
    <div class="an-chart-wrap">
      <canvas id="listening-chart" aria-label="Monthly plays chart" role="img"></canvas>
    </div>
  </section>

  <!-- 4. Three columns: Most Listened, Recently Played, Most Repeated (top 5 each) -->
  <section class="an-section an-grid-3" aria-label="Top songs">
    <div class="an-col">
      <h2 class="an-sec-pill">Most Listened</h2>
      <div id="most-listened-list" class="an-song-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>

    <div class="an-col">
      <h2 class="an-sec-pill">Recently Played</h2>
      <div id="recently-played-list" class="an-song-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>

    <div class="an-col">
      <h2 class="an-sec-pill">Most Repeated</h2>
      <div id="most-repeated-list" class="an-song-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
  </section>

  <!-- 5. Most Listened Artists (5 round covers in one row) -->
  <section class="an-section" aria-label="Most Listened Artists">
    <h2 class="an-sec-pill">Most Listened Artists</h2>
    <div id="most-listened-artists" class="an-artists-row">
      <p class="muted small mb-0">Loading&hellip;</p>
    </div>
  </section>

  <!-- 6. Two columns: fixed current & previous year headings (unaffected by filter) -->
  <section class="an-section an-grid-2" aria-label="Yearly top songs">
    <div class="an-col">
      <h2 id="year-current-heading" class="an-sec-pill">Most Played <?php echo $currentYear; ?></h2>
      <div id="year-current-list" class="an-song-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>

    <div class="an-col">
      <h2 id="year-prev-heading" class="an-sec-pill">Previous Year <?php echo $prevYear; ?></h2>
      <div id="year-prev-list" class="an-song-list">
        <p class="muted small mb-0">Loading&hellip;</p>
      </div>
    </div>
  </section>
</main>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
<script src="assets/js/analytics.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/analytics.js'); ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
