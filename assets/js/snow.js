// musicSpot Subtle Snowfall & Settling Effect (vanilla Canvas 2D, no libraries)
// - Flakes drift gently and settle on the top edge of the page heading's letter shapes
//   and the first visible song row (max ~8px pile).
// - Follows scroll and resize live; pile clears naturally on page refresh.
// - Fewer flakes on mobile, pauses when tab is hidden, disabled on prefers-reduced-motion.
// - On/off toggle remembered in localStorage (musicspot_snow_enabled).
(function () {
  var STORAGE_KEY = 'musicspot_snow_enabled';
  var MAX_PILE = 8;
  var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function loadEnabled() {
    try {
      var val = localStorage.getItem(STORAGE_KEY);
      if (val === '0') return false;
      if (val === '1') return true;
    } catch (e) {
      // Ignore storage errors
    }
    return true;
  }

  function saveEnabled(on) {
    try {
      localStorage.setItem(STORAGE_KEY, on ? '1' : '0');
    } catch (e) {
      // Ignore storage errors
    }
  }

  var enabled = loadEnabled();
  var running = false;
  var rafId = 0;
  var canvas = null;
  var ctx = null;
  var width = 0;
  var height = 0;
  var dpr = 1;
  var flakes = [];
  var lastTime = 0;

  // Settling targets (in-memory only, never saved to localStorage)
  var headingEl = null;
  var headingContour = null; // Float32Array of top-edge Y relative to element top per 1px X
  var headingPile = null;    // Float32Array of settled snow height per 1px X
  var headingWidth = 0;
  var headingHeight = 0;
  var headingOffsetX = 0;
  var headingTextKey = '';

  var rowEl = null;
  var rowPile = null;        // Float32Array of settled snow height per 2px bucket
  var rowBucket = 2;
  var rowWidth = 0;

  function updateToggleUI() {
    var active = enabled && !prefersReduced;
    document.querySelectorAll('.js-snow-toggle').forEach(function (btn) {
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
      var label = btn.querySelector('.js-snow-label');
      var icon = btn.querySelector('i');
      if (label) {
        label.textContent = prefersReduced
          ? 'Snow: Off (Reduced Motion)'
          : (enabled ? 'Snow: On' : 'Snow: Off');
      }
      if (icon) {
        icon.className = (active ? 'bi bi-snow' : 'bi bi-snow2') + ' me-2';
      }
      btn.disabled = prefersReduced;
    });
  }

  function ensureCanvas() {
    if (canvas) return canvas;
    canvas = document.createElement('canvas');
    canvas.id = 'ms-snow-canvas';
    canvas.className = 'ms-snow-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.appendChild(canvas);
    ctx = canvas.getContext('2d');
    resizeCanvas();
    return canvas;
  }

  function isVisible(el) {
    if (!el) return false;
    var rect = el.getBoundingClientRect();
    if (rect.width < 12 || rect.height < 8) return false;
    var style = window.getComputedStyle(el);
    return style.display !== 'none' && style.visibility !== 'hidden' && Number(style.opacity) > 0;
  }

  function pickHeading() {
    var candidates = document.querySelectorAll('main h1, main .h1, .np-title, h1');
    for (var i = 0; i < candidates.length; i++) {
      if (isVisible(candidates[i])) return candidates[i];
    }
    return null;
  }

  function pickFirstSongRow() {
    var candidates = document.querySelectorAll('#search-results:not(.d-none) .srow, #song-list:not(.d-none) .srow, main .srow');
    for (var i = 0; i < candidates.length; i++) {
      if (isVisible(candidates[i])) return candidates[i];
    }
    return null;
  }

  // Sample actual rendered letter shapes on an offscreen canvas to build a top-edge contour
  function rebuildHeadingContour(forceReset) {
    var nextEl = pickHeading();
    if (!nextEl) {
      headingEl = null;
      headingContour = null;
      headingPile = null;
      return;
    }

    var rect = nextEl.getBoundingClientRect();
    var text = (nextEl.innerText || nextEl.textContent || '').trim();
    var key = text + '|' + Math.round(rect.width) + '|' + Math.round(rect.height);
    if (!forceReset && nextEl === headingEl && key === headingTextKey && headingContour) {
      return;
    }

    headingEl = nextEl;
    headingTextKey = key;
    headingWidth = Math.max(1, Math.ceil(rect.width));
    headingHeight = Math.max(1, Math.ceil(rect.height));
    headingOffsetX = 0;

    if (!text) {
      headingContour = null;
      headingPile = null;
      return;
    }

    var cs = window.getComputedStyle(nextEl);
    var off = document.createElement('canvas');
    off.width = headingWidth;
    off.height = headingHeight;
    var octx = off.getContext('2d', { willReadFrequently: true });
    if (!octx) return;

    octx.clearRect(0, 0, off.width, off.height);
    octx.fillStyle = '#ffffff';
    octx.textBaseline = 'top';
    octx.font = cs.fontStyle + ' ' + cs.fontWeight + ' ' + cs.fontSize + ' ' + cs.fontFamily;

    // Use Range API so each wrapped line / word aligns accurately with DOM rendering
    var drewViaRange = false;
    try {
      var walker = document.createTreeWalker(nextEl, NodeFilter.SHOW_TEXT, null);
      var node;
      while ((node = walker.nextNode())) {
        var val = node.nodeValue || '';
        if (!val.trim()) continue;
        var range = document.createRange();
        range.selectNodeContents(node);
        var lineRects = range.getClientRects();
        if (lineRects.length === 1) {
          var lr = lineRects[0];
          octx.fillText(val, lr.left - rect.left, lr.top - rect.top);
          drewViaRange = true;
        } else if (lineRects.length > 1) {
          // Multi-line wrapped heading: place character-by-character along each line
          var lineStart = 0;
          for (var c = 0; c < val.length; c++) {
            var ch = val[c];
            if (ch === '\n') { lineStart = c + 1; continue; }
            range.setStart(node, c);
            range.setEnd(node, c + 1);
            var cr = range.getBoundingClientRect();
            if (cr.width > 0 && cr.height > 0) {
              octx.fillText(ch, cr.left - rect.left, cr.top - rect.top);
              drewViaRange = true;
            }
          }
        }
      }
    } catch (e) {
      drewViaRange = false;
    }

    if (!drewViaRange) {
      var align = cs.textAlign || 'left';
      octx.textAlign = align === 'center' ? 'center' : (align === 'right' ? 'right' : 'left');
      var drawX = align === 'center' ? headingWidth / 2 : (align === 'right' ? headingWidth : 0);
      octx.fillText(text, drawX, 2);
    }

    var img;
    try {
      img = octx.getImageData(0, 0, off.width, off.height).data;
    } catch (e) {
      return;
    }

    var contour = new Float32Array(headingWidth);
    var pile = new Float32Array(headingWidth);
    for (var x = 0; x < headingWidth; x++) {
      contour[x] = -1;
      for (var y = 0; y < headingHeight; y++) {
        var alpha = img[(y * headingWidth + x) * 4 + 3];
        if (alpha > 85) {
          contour[x] = y;
          break;
        }
      }
    }

    // Keep existing pile heights only if width didn't change
    if (!forceReset && headingPile && headingPile.length === pile.length) {
      pile = headingPile;
    }
    headingContour = contour;
    headingPile = pile;
  }

  function refreshRowTarget(forceReset) {
    var nextRow = pickFirstSongRow();
    if (!nextRow) {
      rowEl = null;
      rowPile = null;
      rowWidth = 0;
      return;
    }
    var r = nextRow.getBoundingClientRect();
    var w = Math.max(1, Math.round(r.width));
    var buckets = Math.max(1, Math.ceil(w / rowBucket));
    if (forceReset || nextRow !== rowEl || !rowPile || Math.abs(w - rowWidth) > 20) {
      rowEl = nextRow;
      rowWidth = w;
      rowPile = new Float32Array(buckets);
    }
  }

  function flakeCountForWidth(w) {
    return w < 768 ? 30 : 72;
  }

  function makeFlake(randomY) {
    var size = 0.9 + Math.random() * 1.9;
    return {
      x: Math.random() * width,
      y: randomY ? Math.random() * height : (-8 - Math.random() * 40),
      r: size,
      speedY: 16 + size * 11 + Math.random() * 10,
      driftAmp: 0.25 + Math.random() * 0.55,
      driftSpeed: 0.5 + Math.random() * 1.1,
      phase: Math.random() * Math.PI * 2,
      alpha: 0.22 + Math.random() * 0.52
    };
  }

  function resetFlakes() {
    var count = flakeCountForWidth(width);
    flakes = [];
    for (var i = 0; i < count; i++) {
      flakes.push(makeFlake(true));
    }
  }

  function resizeCanvas() {
    if (!canvas || !ctx) return;
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    width = window.innerWidth;
    height = window.innerHeight;
    canvas.width = Math.floor(width * dpr);
    canvas.height = Math.floor(height * dpr);
    canvas.style.width = width + 'px';
    canvas.style.height = height + 'px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    var targetCount = flakeCountForWidth(width);
    if (flakes.length === 0) {
      resetFlakes();
    } else if (flakes.length > targetCount) {
      flakes.length = targetCount;
    } else {
      while (flakes.length < targetCount) {
        flakes.push(makeFlake(true));
      }
    }
  }

  // Softly add snow height with neighbor smoothing so drifts look natural
  function depositSnow(pile, index, amount) {
    if (!pile || index < 0 || index >= pile.length) return;
    pile[index] = Math.min(MAX_PILE, pile[index] + amount);
    if (index > 0) pile[index - 1] = Math.min(MAX_PILE, pile[index - 1] + amount * 0.55);
    if (index < pile.length - 1) pile[index + 1] = Math.min(MAX_PILE, pile[index + 1] + amount * 0.55);
    if (index > 1) pile[index - 2] = Math.min(MAX_PILE, pile[index - 2] + amount * 0.25);
    if (index < pile.length - 2) pile[index + 2] = Math.min(MAX_PILE, pile[index + 2] + amount * 0.25);
  }

  function drawSettledHeading(hRect) {
    if (!headingContour || !headingPile) return;
    if (hRect.bottom < -12 || hRect.top > height + 12) return;

    ctx.fillStyle = 'rgba(242, 246, 248, 0.86)';
    for (var x = 0; x < headingContour.length; x++) {
      var h = headingPile[x];
      if (h < 0.35 || headingContour[x] < 0) continue;
      var py = hRect.top + headingContour[x] - h + 1;
      ctx.fillRect(hRect.left + x + headingOffsetX, py, 1.5, h);
    }
  }

  function drawSettledRow(rRect) {
    if (!rowPile) return;
    if (rRect.bottom < -12 || rRect.top > height + 12) return;

    var len = rowPile.length;
    ctx.beginPath();
    var started = false;
    var lastX = rRect.left;
    var endCap = Math.min(14, len * 0.15);

    for (var i = 0; i < len; i++) {
      var raw = rowPile[i];
      if (raw < 0.25) {
        if (started) {
          ctx.lineTo(lastX, rRect.top + 1);
          ctx.closePath();
          started = false;
        }
        continue;
      }
      var x = rRect.left + i * rowBucket;
      var edgeFade = 1;
      if (i < endCap) edgeFade = i / endCap;
      else if (i > len - endCap) edgeFade = (len - i) / endCap;
      var y = rRect.top - (raw * edgeFade) + 1;

      if (!started) {
        ctx.moveTo(x, rRect.top + 1);
        ctx.lineTo(x, y);
        started = true;
      } else {
        ctx.lineTo(x, y);
      }
      lastX = x;
    }

    if (started) {
      ctx.lineTo(lastX + rowBucket, rRect.top + 1);
      ctx.closePath();
    }

    ctx.fillStyle = 'rgba(242, 246, 248, 0.80)';
    ctx.fill();
  }

  function step(now) {
    if (!running || !ctx) return;
    if (!lastTime) lastTime = now;
    var dt = Math.min(0.05, (now - lastTime) / 1000);
    lastTime = now;

    ctx.clearRect(0, 0, width, height);

    // Live bounding rects keep snow locked to elements during scroll & resize
    var hRect = (headingEl && isVisible(headingEl)) ? headingEl.getBoundingClientRect() : null;
    var rRect = (rowEl && isVisible(rowEl)) ? rowEl.getBoundingClientRect() : null;

    if (hRect) drawSettledHeading(hRect);
    if (rRect) drawSettledRow(rRect);

    var t = now * 0.001;
    for (var i = 0; i < flakes.length; i++) {
      var f = flakes[i];
      var prevY = f.y;
      f.y += f.speedY * dt;
      f.x += Math.sin(t * f.driftSpeed + f.phase) * f.driftAmp;

      // Wrap horizontally
      if (f.x < -8) f.x = width + 8;
      else if (f.x > width + 8) f.x = -8;

      var settled = false;

      // Check collision with heading letter contour
      if (hRect && headingContour && headingPile && f.x >= hRect.left && f.x <= hRect.right) {
        var hx = Math.floor(f.x - hRect.left);
        if (hx >= 0 && hx < headingContour.length) {
          var topY = headingContour[hx];
          if (topY >= 0 && headingPile[hx] < MAX_PILE) {
            var surfaceY = hRect.top + topY - headingPile[hx];
            if (prevY <= surfaceY + 2 && f.y >= surfaceY && f.y <= surfaceY + 8) {
              if (Math.random() < 0.75) {
                depositSnow(headingPile, hx, f.r * 0.52);
                settled = true;
              }
            }
          }
        }
      }

      // Check collision with first song row top edge
      if (!settled && rRect && rowPile && f.x >= rRect.left + 8 && f.x <= rRect.right - 8) {
        var bi = Math.floor((f.x - rRect.left) / rowBucket);
        if (bi >= 0 && bi < rowPile.length && rowPile[bi] < MAX_PILE) {
          var rSurfaceY = rRect.top - rowPile[bi];
          if (prevY <= rSurfaceY + 2 && f.y >= rSurfaceY && f.y <= rSurfaceY + 8) {
            if (Math.random() < 0.6) {
              depositSnow(rowPile, bi, f.r * 0.34);
              settled = true;
            }
          }
        }
      }

      if (settled || f.y > height + 10) {
        flakes[i] = makeFlake(false);
        continue;
      }

      ctx.beginPath();
      ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
      ctx.fillStyle = 'rgba(242, 246, 248, ' + f.alpha.toFixed(2) + ')';
      ctx.fill();
    }

    rafId = window.requestAnimationFrame(step);
  }

  function start() {
    if (prefersReduced || !enabled || document.hidden || running) return;
    ensureCanvas();
    canvas.classList.remove('d-none');
    rebuildHeadingContour(false);
    refreshRowTarget(false);
    running = true;
    lastTime = 0;
    rafId = window.requestAnimationFrame(step);
  }

  function stop(clear) {
    running = false;
    if (rafId) {
      window.cancelAnimationFrame(rafId);
      rafId = 0;
    }
    if (clear && canvas && ctx) {
      ctx.clearRect(0, 0, width, height);
      canvas.classList.add('d-none');
    }
  }

  function toggleSnow() {
    if (prefersReduced) return;
    enabled = !enabled;
    saveEnabled(enabled);
    updateToggleUI();
    if (enabled) start();
    else stop(true);
  }

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) stop(false);
    else start();
  });

  var resizeTimer = null;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      if (!canvas) return;
      resizeCanvas();
      rebuildHeadingContour(true);
      refreshRowTarget(true);
    }, 150);
  });

  // Update contour cleanly when Now Playing song changes without reload
  window.addEventListener('musicspot:song-details-changed', function () {
    setTimeout(function () {
      rebuildHeadingContour(true);
    }, 80);
  });

  // Re-check first song row when search input updates
  document.addEventListener('input', function (e) {
    if (e.target && e.target.id === 'song-search-input') {
      setTimeout(function () { refreshRowTarget(true); }, 360);
    }
  });

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.js-snow-toggle').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        toggleSnow();
      });
    });

    updateToggleUI();
    start();

    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(function () {
        if (running) rebuildHeadingContour(true);
      });
    }
  });
})();
