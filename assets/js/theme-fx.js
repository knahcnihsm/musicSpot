// musicSpot Visual Effects (no behavior/API changes):
// 1. Samples the dominant color from the current song cover into --song-color.
// 2. Tags the clicked cover for CSS View Transitions into song-details.php.
// 3. Shows a gentle animated equalizer inside the active playing row.
// 4. Shows skeleton loading shimmer while Dashboard search results fetch.
(function () {
  var DEFAULT_COLOR = '#A9C0B0';
  var lastSampledUrl = '';
  var colorCache = {};
  var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function setSongColor(hex) {
    document.documentElement.style.setProperty('--song-color', hex || DEFAULT_COLOR);
  }

  // Convert RGB to a vivid, dark-theme-friendly ambient glow color
  function boostColor(r, g, b) {
    var max = Math.max(r, g, b);
    var min = Math.min(r, g, b);
    if (max < 45 || (max - min) < 18) {
      return DEFAULT_COLOR;
    }
    var avg = (r + g + b) / 3;
    var factor = 1.25;
    r = Math.max(0, Math.min(255, Math.round(avg + (r - avg) * factor)));
    g = Math.max(0, Math.min(255, Math.round(avg + (g - avg) * factor)));
    b = Math.max(0, Math.min(255, Math.round(avg + (b - avg) * factor)));
    return '#' + [r, g, b].map(function (v) {
      return v.toString(16).padStart(2, '0');
    }).join('');
  }

  function extractCoverColor(url) {
    if (!url) {
      lastSampledUrl = '';
      setSongColor(DEFAULT_COLOR);
      return;
    }
    if (url === lastSampledUrl) return;
    lastSampledUrl = url;

    if (colorCache[url]) {
      setSongColor(colorCache[url]);
      return;
    }

    var img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = function () {
      try {
        var canvas = document.createElement('canvas');
        canvas.width = 16;
        canvas.height = 16;
        var ctx = canvas.getContext('2d', { willReadFrequently: true });
        if (!ctx) {
          setSongColor(DEFAULT_COLOR);
          return;
        }
        ctx.drawImage(img, 0, 0, 16, 16);
        var data = ctx.getImageData(0, 0, 16, 16).data;
        var rSum = 0;
        var gSum = 0;
        var bSum = 0;
        var count = 0;

        for (var i = 0; i < data.length; i += 4) {
          var a = data[i + 3];
          var r = data[i];
          var g = data[i + 1];
          var b = data[i + 2];
          var lum = 0.299 * r + 0.587 * g + 0.114 * b;
          if (a < 180 || lum < 28 || lum > 228) continue;
          var sat = Math.max(r, g, b) - Math.min(r, g, b);
          var weight = 1 + (sat / 64);
          rSum += r * weight;
          gSum += g * weight;
          bSum += b * weight;
          count += weight;
        }

        var color = count > 0
          ? boostColor(rSum / count, gSum / count, bSum / count)
          : DEFAULT_COLOR;
        colorCache[url] = color;
        setSongColor(color);
      } catch (e) {
        setSongColor(DEFAULT_COLOR);
      }
    };
    img.onerror = function () {
      setSongColor(DEFAULT_COLOR);
    };
    img.src = url;
  }

  function getBgUrl(el) {
    if (!el) return '';
    var bg = el.style.backgroundImage || '';
    var match = bg.match(/url\(["']?([^"')]+)["']?\)/);
    return match ? match[1] : '';
  }

  function syncFromFooter() {
    var player = window.musicSpotPlayer;
    var song = (player && typeof player.getCurrentSong === 'function') ? player.getCurrentSong() : null;
    if (song && song.cover_url) {
      extractCoverColor(song.cover_url);
      return;
    }
    var coverEl = document.getElementById('pl-d-cover') || document.getElementById('pl-m-cover');
    var url = getBgUrl(coverEl);
    extractCoverColor(url);
  }

  // Toggle playing state class on body & active song row equalizer bars
  function syncPlayingVisuals(detail) {
    var isPlaying = Boolean(detail && !detail.paused && detail.songId > 0);
    document.body.classList.toggle('is-playing', isPlaying);

    var activeId = (detail && detail.songId) ? Number(detail.songId) : 0;
    document.querySelectorAll('.srow').forEach(function (row) {
      var rid = Number(row.getAttribute('data-song-id') || 0);
      var shouldPlay = isPlaying && activeId > 0 && rid === activeId;
      row.classList.toggle('is-row-playing', shouldPlay);

      var idxEl = row.querySelector('.s-idx');
      if (!idxEl) return;

      var existingEq = idxEl.querySelector('.ms-row-eq');
      if (shouldPlay && !prefersReduced) {
        if (!idxEl.hasAttribute('data-orig-idx')) {
          idxEl.setAttribute('data-orig-idx', idxEl.textContent);
        }
        if (!existingEq) {
          idxEl.textContent = '';
          var eq = document.createElement('span');
          eq.className = 'ms-row-eq';
          eq.setAttribute('aria-hidden', 'true');
          eq.appendChild(document.createElement('i'));
          eq.appendChild(document.createElement('i'));
          eq.appendChild(document.createElement('i'));
          idxEl.appendChild(eq);
        }
      } else if (existingEq) {
        idxEl.textContent = idxEl.getAttribute('data-orig-idx') || '';
        idxEl.removeAttribute('data-orig-idx');
      }
    });
  }

  // Tag clicked cover with view-transition-name for smooth cross-document transition
  function bindCoverTransition() {
    document.addEventListener('click', function (e) {
      var row = e.target.closest('#song-list .js-song-row, #search-results .js-song-row');
      if (!row || e.target.closest('button, a, i[role="button"]')) return;
      document.querySelectorAll('.vt-cover-active').forEach(function (el) {
        el.classList.remove('vt-cover-active');
      });
      var cover = row.querySelector('.cv');
      if (cover) {
        cover.classList.add('vt-cover-active');
      }
    }, true);
  }

  // Show shimmer skeletons inside Dashboard #search-results while fetching
  function bindSearchSkeleton() {
    var input = document.getElementById('song-search-input');
    var results = document.getElementById('search-results');
    var list = document.getElementById('song-list');
    var pager = document.getElementById('song-pagination');
    if (!input || !results) return;

    input.addEventListener('input', function () {
      if (input.value.trim() === '') return;
      if (list) list.classList.add('d-none');
      if (pager) pager.classList.add('d-none');
      results.classList.remove('d-none');
      results.textContent = '';

      for (var i = 0; i < 5; i++) {
        var sk = document.createElement('div');
        sk.className = 'ms-skel-row';
        sk.setAttribute('aria-hidden', 'true');
        var cv = document.createElement('span');
        cv.className = 'ms-skel ms-skel-cv';
        var lines = document.createElement('span');
        lines.className = 'ms-skel-lines';
        var l1 = document.createElement('span');
        l1.className = 'ms-skel ms-skel-line';
        var l2 = document.createElement('span');
        l2.className = 'ms-skel ms-skel-line short';
        lines.appendChild(l1);
        lines.appendChild(l2);
        sk.appendChild(cv);
        sk.appendChild(lines);
        results.appendChild(sk);
      }
    });
  }

  window.addEventListener('musicspot:playback-changed', function (e) {
    syncPlayingVisuals(e.detail);
    syncFromFooter();
  });

  document.addEventListener('DOMContentLoaded', function () {
    syncFromFooter();
    bindCoverTransition();
    bindSearchSkeleton();

    if (window.musicSpotPlayer && typeof window.musicSpotPlayer.getAudioState === 'function') {
      syncPlayingVisuals(window.musicSpotPlayer.getAudioState());
    }
  });
})();
