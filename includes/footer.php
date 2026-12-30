    <?php
    $isSongDetailsPage = (basename($_SERVER['PHP_SELF'] ?? '') === 'song-details.php');
    $footerChevronHref = $isSongDetailsPage ? 'index.php' : 'song-details.php';
    $footerChevronMode = $isSongDetailsPage ? 'back' : 'details';
    $footerChevronLabel = $isSongDetailsPage ? 'Back' : 'Song details';
    $footerChevronIcon = $isSongDetailsPage ? 'bi-chevron-down' : 'bi-chevron-up';
    ?>
    <audio id="audio-player" preload="metadata"></audio>
    <div id="player-notice" class="position-fixed top-0 start-50 translate-middle-x mt-3 px-3 py-2 rounded-3 small d-none" style="z-index: 1080; background: var(--s2); border: 1px solid var(--line); color: var(--tx);" role="status" aria-live="polite"></div>
    <footer class="player">
      <div class="pbar-m d-lg-none" id="pl-m-seek" style="cursor: pointer"><i id="pl-m-progress" style="width: 0%"></i></div>
      <div class="wrap pl-in">
        <div
          class="d-flex d-lg-none align-items-center justify-content-between w-100 pl-m gap-2"
        >
          <a id="pl-m-song-link" href="song-details.php" class="pl-song flex-grow-1" style="min-width: 0; overflow: hidden"
            ><span id="pl-m-cover" class="cv cv40" style="background-size: cover; background-position: center"></span
            ><span class="d-block" style="min-width: 0; overflow: hidden"
              ><span id="pl-m-title" class="t d-block text-truncate">Select a song</span
              ><span id="pl-m-artist" class="a d-block text-truncate">musicSpot</span></span
            ></a
          >
          <div class="ctl flex-shrink-0">
            <i id="pl-m-prev" class="bi bi-skip-start-fill" role="button" aria-label="Previous" style="cursor: pointer"></i
            ><span id="pl-m-play" class="playbtn" role="button" aria-label="Play or pause" style="cursor: pointer"><i id="pl-m-play-icon" class="bi bi-play-fill"></i></span
            ><i id="pl-m-next" class="bi bi-skip-end-fill" role="button" aria-label="Next" style="cursor: pointer"></i>
          </div>
          <a id="pl-m-details" href="<?php echo $footerChevronHref; ?>" data-mode="<?php echo $footerChevronMode; ?>" class="btn-s btn-sm2 pl-details-btn flex-shrink-0" title="<?php echo $footerChevronLabel; ?>" aria-label="<?php echo $footerChevronLabel; ?>"
            ><i class="bi <?php echo $footerChevronIcon; ?>"></i
          ></a>
        </div>
        <div class="pl-d pl-left align-items-center gap-2" style="min-width: 0">
          <a id="pl-d-song-link" href="song-details.php" class="pl-song" style="min-width: 0; overflow: hidden; flex: 1"
            ><span id="pl-d-cover" class="cv cv48" style="background-size: cover; background-position: center"></span
            ><span id="pl-d-song-meta" class="d-block" style="min-width: 0; overflow: hidden"
              ><span id="pl-d-title" class="t d-block text-truncate">Select a song</span
              ><span id="pl-d-artist" class="a d-block text-truncate">musicSpot</span></span
            ></a
          >
          <i id="pl-d-heart" class="bi bi-heart flex-shrink-0" role="button" aria-label="Like song" style="font-size: 20px; cursor: pointer"></i>
        </div>
        <div class="pl-d pl-mid flex-column align-items-center gap-1">
          <div class="ctl">
            <i id="pl-d-shuffle" class="bi bi-shuffle sm" role="button" aria-label="Shuffle" style="cursor: pointer"></i
            ><i id="pl-d-prev" class="bi bi-skip-start-fill" role="button" aria-label="Previous" style="cursor: pointer"></i
            ><span id="pl-d-play" class="playbtn" role="button" aria-label="Play or pause" style="cursor: pointer"><i id="pl-d-play-icon" class="bi bi-play-fill"></i></span
            ><i id="pl-d-next" class="bi bi-skip-end-fill" role="button" aria-label="Next" style="cursor: pointer"></i
            ><i id="pl-d-repeat" class="bi bi-repeat sm" role="button" aria-label="Repeat" style="cursor: pointer"></i>
          </div>
          <div class="pl-seek-row d-flex align-items-center gap-2 w-100">
            <span id="pl-d-current" class="mono muted">0:00</span>
            <div id="pl-d-seek" class="track flex-grow-1" style="cursor: pointer"><i id="pl-d-progress" class="" style="width: 0%"></i></div>
            <span id="pl-d-duration" class="mono muted">0:00</span>
          </div>
        </div>
        <div class="pl-d pl-right align-items-center justify-content-end gap-2">
          <i id="pl-d-vol-icon" class="bi bi-volume-up" role="button" aria-label="Mute or unmute" style="font-size: 18px; cursor: pointer"></i>
          <div id="pl-d-vol-track" class="track" style="width: 80px; cursor: pointer">
            <i id="pl-d-vol-fill" class="" style="width: 75%"></i>
          </div>
          <a id="pl-d-lyrics" href="#" class="btn-s btn-sm2 flex-shrink-0">Lyrics</a
          ><a id="pl-d-queue" href="#" class="btn-s btn-sm2 flex-shrink-0">Queue</a
          ><a id="pl-d-details" href="<?php echo $footerChevronHref; ?>" data-mode="<?php echo $footerChevronMode; ?>" class="btn-s btn-sm2 pl-details-btn flex-shrink-0" title="<?php echo $footerChevronLabel; ?>" aria-label="<?php echo $footerChevronLabel; ?>"
            ><i class="bi <?php echo $footerChevronIcon; ?>"></i
          ></a
          ><button id="pl-d-expand" type="button" class="btn-s btn-sm2 pl-expand-btn flex-shrink-0" title="Expand player" aria-label="Expand full player"
            ><i class="bi bi-arrows-expand-vertical"></i
          ></button>
        </div>
      </div>
    </footer>
    <script src="assets/js/main.js" defer></script>
    <script src="assets/js/player.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/player.js'); ?>" defer></script>
    <script src="assets/js/room-sync.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/room-sync.js'); ?>" defer></script>
    <script src="assets/js/song-menu.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/song-menu.js'); ?>" defer></script>
    <script src="assets/js/notifications.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/notifications.js'); ?>" defer></script>
    <script src="assets/js/theme-fx.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/theme-fx.js'); ?>" defer></script>
    <script src="assets/js/snow.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/snow.js'); ?>" defer></script>
    <script>
      // Morph footer player smoothly between full width and floating glass capsule on scroll
      document.addEventListener('DOMContentLoaded', function () {
        var footer = document.querySelector('footer.player');
        if (!footer || document.body.classList.contains('is-now-playing')) return;

        var expandBtn = document.getElementById('pl-d-expand');
        var heart = document.getElementById('pl-d-heart');
        var seek = document.getElementById('pl-d-seek');
        var left = footer.querySelector('.pl-left');
        var right = footer.querySelector('.pl-right');
        var seekRow = footer.querySelector('.pl-seek-row');
        var songMeta = document.getElementById('pl-d-song-meta');
        var durEl = document.getElementById('pl-d-duration');

        var pinnedFull = false;
        var isCapsule = false;

        function setCapsuleMode(next) {
          if (next === isCapsule) return;
          isCapsule = next;
          footer.classList.toggle('is-capsule', isCapsule);
          document.body.classList.toggle('pl-is-capsule', isCapsule);

          // Move the exact same DOM elements (keeps all IDs and event listeners intact)
          if (heart && left && right) {
            if (isCapsule) right.insertBefore(heart, right.firstChild);
            else left.appendChild(heart);
          }
          if (seek && songMeta && seekRow) {
            if (isCapsule) songMeta.appendChild(seek);
            else seekRow.insertBefore(seek, durEl || null);
          }
        }

        function onScroll() {
          var y = window.scrollY || window.pageYOffset || 0;
          if (y <= 16) {
            pinnedFull = false;
            setCapsuleMode(false);
          } else if (y > 80 && !pinnedFull) {
            setCapsuleMode(true);
          }
        }

        if (seek) {
          seek.addEventListener('click', function (e) {
            if (isCapsule) {
              e.preventDefault();
            }
          });
        }

        if (expandBtn) {
          expandBtn.addEventListener('click', function () {
            pinnedFull = true;
            setCapsuleMode(false);
          });
        }

        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
      });
    </script>
  </body>
</html>
