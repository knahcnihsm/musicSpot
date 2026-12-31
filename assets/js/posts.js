// musicSpot Post & Audio Feed + Upload Modal (vanilla JS, CSRF-protected)
document.addEventListener('DOMContentLoaded', function () {
  var postsSection = document.getElementById('posts-section');
  if (!postsSection) return;

  var csrfToken = postsSection.getAttribute('data-csrf') || '';
  var alertBox = document.getElementById('posts-alert');
  var feedEl = document.getElementById('posts-feed');
  var loadMoreBtn = document.getElementById('posts-load-more');
  var openNewPostBtn = document.getElementById('open-new-post-btn');

  // New Post modal elements
  var modal = document.getElementById('new-post-modal');
  var modalClose = document.getElementById('np-modal-close');
  var modalCancel = document.getElementById('np-cancel-btn');
  var errorBox = document.getElementById('np-error');
  var fileInput = document.getElementById('np-file-input');
  var previewWrap = document.getElementById('np-preview-wrap');
  var videoPreview = document.getElementById('np-video-preview');
  var audioPreview = document.getElementById('np-audio-preview');
  var fileMeta = document.getElementById('np-file-meta');
  var captionInput = document.getElementById('np-caption');
  var captionCount = document.getElementById('np-caption-count');
  var songSearch = document.getElementById('np-song-search');
  var songResults = document.getElementById('np-song-results');
  var songPicked = document.getElementById('np-song-picked');
  var songPickedLabel = document.getElementById('np-song-picked-label');
  var songClear = document.getElementById('np-song-clear');
  var progressWrap = document.getElementById('np-progress-wrap');
  var progressBar = document.getElementById('np-progress-bar');
  var progressPct = document.getElementById('np-progress-pct');
  var submitBtn = document.getElementById('np-submit-btn');

  var MAX_VIDEO_BYTES = 50 * 1024 * 1024;
  var MAX_AUDIO_BYTES = 10 * 1024 * 1024;
  var MAX_VIDEO_SEC = 60;

  var offset = 0;
  var loadedAny = false;
  var alertTimer = null;

  // Upload state
  var selectedFile = null;
  var selectedFileValid = false;
  var previewObjectUrl = null;
  var pickedSongId = 0;
  var songSearchTimer = null;

  // Media coordination state (only one post plays with sound at a time)
  var activeSoundMedia = null; // currently audible <video> or <audio> element
  var footerAudio = document.getElementById('audio-player');
  var footerWasPlaying = false;
  var videoObserver = null;
  var audioDecodeObserver = null;
  var sharedAudioCtx = null;
  var waveformPeakCache = {}; // postId -> Array of normalized peak heights [0..1] | 'failed'
  var audioPlayerControls = []; // { playerEl, redraw } for resize updates
  var SPEED_OPTIONS = [1, 1.5, 2];

  function formatAudioTime(sec) {
    var s = Math.max(0, Math.floor(Number(sec) || 0));
    var mins = Math.floor(s / 60);
    var rem = s % 60;
    return mins + ':' + (rem < 10 ? '0' : '') + rem;
  }

  function getSharedAudioContext() {
    if (sharedAudioCtx) return sharedAudioCtx;
    var Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return null;
    try {
      sharedAudioCtx = new Ctx();
    } catch (err) {
      sharedAudioCtx = null;
    }
    return sharedAudioCtx;
  }

  // Decode an audio file once into ~60 normalized peak values
  function decodePeaksForPost(postId, url, targetBars) {
    var key = String(postId);
    if (waveformPeakCache[key]) {
      return Promise.resolve(waveformPeakCache[key]);
    }
    var ctx = getSharedAudioContext();
    if (!ctx || typeof ctx.decodeAudioData !== 'function') {
      waveformPeakCache[key] = 'failed';
      return Promise.resolve('failed');
    }
    return fetch(url)
      .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.arrayBuffer();
      })
      .then(function (buf) {
        return new Promise(function (resolve, reject) {
          var p = ctx.decodeAudioData(buf, resolve, reject);
          if (p && typeof p.then === 'function') {
            p.then(resolve, reject);
          }
        });
      })
      .then(function (audioBuffer) {
        var ch = audioBuffer.getChannelData(0);
        var count = Math.max(24, targetBars || 60);
        var block = Math.max(1, Math.floor(ch.length / count));
        var peaks = [];
        var maxPeak = 0.001;
        for (var i = 0; i < count; i++) {
          var start = i * block;
          var end = Math.min(ch.length, start + block);
          var sum = 0;
          var peak = 0;
          for (var j = start; j < end; j += Math.max(1, Math.floor((end - start) / 120))) {
            var v = Math.abs(ch[j]);
            if (v > peak) peak = v;
            sum += v;
          }
          var val = (peak * 0.65) + ((sum / Math.max(1, Math.ceil((end - start) / Math.max(1, Math.floor((end - start) / 120))))) * 0.35);
          peaks.push(val);
          if (val > maxPeak) maxPeak = val;
        }
        var norm = peaks.map(function (v) {
          return Math.max(0.12, Math.min(1, v / maxPeak));
        });
        waveformPeakCache[key] = norm;
        return norm;
      })
      .catch(function () {
        waveformPeakCache[key] = 'failed';
        return 'failed';
      });
  }

  // Lazy-decode waveform only when the audio card nears the screen
  if ('IntersectionObserver' in window) {
    audioDecodeObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var el = entry.target;
        audioDecodeObserver.unobserve(el);
        if (typeof el._startWaveformDecode === 'function') {
          el._startWaveformDecode();
        }
      });
    }, { rootMargin: '250px 0px' });
  }

  var waveResizeTimer = null;
  window.addEventListener('resize', function () {
    clearTimeout(waveResizeTimer);
    waveResizeTimer = setTimeout(function () {
      audioPlayerControls.forEach(function (item) {
        if (document.body.contains(item.playerEl)) item.redraw();
      });
    }, 120);
  });

  function showAlert(msg, isError) {
    if (!alertBox) return;
    alertBox.textContent = msg;
    alertBox.className = isError
      ? 'alert alert-danger py-2 px-3 small mb-3'
      : 'alert alert-success py-2 px-3 small mb-3';
    clearTimeout(alertTimer);
    if (!isError) {
      alertTimer = setTimeout(function () {
        alertBox.classList.add('d-none');
      }, 2500);
    }
  }

  function setModalError(msg) {
    if (!errorBox) return;
    if (!msg) {
      errorBox.textContent = '';
      errorBox.classList.add('d-none');
    } else {
      errorBox.textContent = msg;
      errorBox.classList.remove('d-none');
    }
  }

  function isInRoom() {
    return Boolean(window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive());
  }

  // Pause solo footer player OR mute only my audio inside a group room
  function duckFooterForPostSound() {
    if (isInRoom()) {
      window.musicSpotRoom.muteForNoteClip(true);
    } else if (footerAudio && !footerAudio.paused) {
      footerWasPlaying = true;
      footerAudio.pause();
    }
  }

  function restoreFooterAfterPostSound() {
    if (activeSoundMedia) return;
    if (isInRoom()) {
      window.musicSpotRoom.muteForNoteClip(false);
    } else if (footerWasPlaying && footerAudio) {
      footerWasPlaying = false;
      footerAudio.play().catch(function () {});
    }
  }

  // Claim exclusive audible playback for one post element
  function claimSound(mediaEl) {
    if (activeSoundMedia && activeSoundMedia !== mediaEl) {
      if (activeSoundMedia.tagName === 'VIDEO') {
        activeSoundMedia.muted = true;
        updateVideoSoundBadge(activeSoundMedia);
      } else {
        activeSoundMedia.pause();
      }
    }
    activeSoundMedia = mediaEl;
    duckFooterForPostSound();
  }

  function releaseSound(mediaEl) {
    if (activeSoundMedia === mediaEl) {
      activeSoundMedia = null;
      restoreFooterAfterPostSound();
    }
  }

  function updateVideoSoundBadge(videoEl) {
    var wrap = videoEl.closest('.post-video-wrap');
    if (!wrap) return;
    var badge = wrap.querySelector('.post-sound-badge');
    if (!badge) return;
    badge.textContent = '';
    var icon = document.createElement('i');
    icon.className = videoEl.muted ? 'bi bi-volume-mute-fill' : 'bi bi-volume-up-fill';
    var lbl = document.createElement('span');
    lbl.textContent = videoEl.muted ? ' Tap for sound' : ' Sound on';
    badge.appendChild(icon);
    badge.appendChild(lbl);
  }

  // Autoplay muted videos when in view, pause when out of view
  if ('IntersectionObserver' in window) {
    videoObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        var video = entry.target;
        if (entry.isIntersecting) {
          if (video.paused && video.muted) {
            video.play().catch(function () {});
          }
        } else {
          if (!video.muted) {
            video.muted = true;
            updateVideoSoundBadge(video);
            releaseSound(video);
          }
          video.pause();
        }
      });
    }, { threshold: 0.55 });
  }

  // Build one comment DOM row safely with textContent
  function buildCommentRow(comment, postId, countEl, commentsWrap) {
    var row = document.createElement('div');
    row.className = 'post-comment-row';

    var av = window.musicSpotAvatar.create(
      comment.avatar_url || '',
      comment.full_name,
      comment.username,
      'av l28 sage flex-shrink-0'
    );

    var body = document.createElement('div');
    body.style.minWidth = '0';
    body.style.flex = '1';

    var line = document.createElement('div');
    line.className = 'small';
    line.style.wordBreak = 'break-word';
    var nameEl = document.createElement('strong');
    nameEl.textContent = comment.full_name + ' ';
    var textEl = document.createElement('span');
    textEl.textContent = comment.comment;
    line.appendChild(nameEl);
    line.appendChild(textEl);

    var meta = document.createElement('div');
    meta.className = 'mono muted';
    meta.style.fontSize = '10px';
    meta.textContent = comment.time_ago || '';

    body.appendChild(line);
    body.appendChild(meta);

    row.appendChild(av);
    row.appendChild(body);

    if (comment.is_mine) {
      var delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-sm border-0 bg-transparent muted p-1 flex-shrink-0';
      delBtn.setAttribute('aria-label', 'Delete comment');
      var di = document.createElement('i');
      di.className = 'bi bi-trash';
      delBtn.appendChild(di);

      delBtn.addEventListener('click', function () {
        if (!window.confirm('Delete this comment?')) return;
        delBtn.disabled = true;
        var b = new URLSearchParams({
          action: 'delete_comment',
          comment_id: String(comment.id),
          csrf_token: csrfToken
        });
        fetch('api/posts.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: b.toString()
        })
          .then(function (res) { return res.json(); })
          .then(function (data) {
            if (!data || !data.ok) {
              delBtn.disabled = false;
              showAlert((data && data.error) ? data.error : 'Could not delete comment.', true);
              return;
            }
            row.remove();
            if (countEl) countEl.textContent = String(data.comment_count);
            if (commentsWrap && commentsWrap.children.length === 0) {
              var empty = document.createElement('p');
              empty.className = 's-sub mb-2 js-no-comments';
              empty.textContent = 'No comments yet.';
              commentsWrap.appendChild(empty);
            }
          })
          .catch(function () {
            delBtn.disabled = false;
            showAlert('Network error deleting comment.', true);
          });
      });
      row.appendChild(delBtn);
    }

    return row;
  }

  // Build one Post card safely with textContent
  function buildPostCard(post) {
    var card = document.createElement('article');
    card.className = 'card-ms p-3 post-card';
    card.setAttribute('data-post-id', String(post.id));

    // Header: avatar, name, time ago, optional delete
    var head = document.createElement('div');
    head.className = 'd-flex align-items-center justify-content-between gap-2 mb-3';

    var author = document.createElement('div');
    author.className = 'd-flex align-items-center gap-2 min-w-0';
    var av = window.musicSpotAvatar.create(post.avatar_url || '', post.full_name, post.username, 'av l40 sage flex-shrink-0');
    var info = document.createElement('div');
    info.style.minWidth = '0';
    var name = document.createElement('div');
    name.className = 's-title text-truncate';
    name.style.fontSize = '15px';
    name.textContent = post.full_name;
    var sub = document.createElement('div');
    sub.className = 's-sub text-truncate';
    sub.textContent = '@' + post.username + ' \u2022 ' + (post.time_ago || '');
    info.appendChild(name);
    info.appendChild(sub);
    author.appendChild(av);
    author.appendChild(info);
    head.appendChild(author);

    if (post.is_mine) {
      var delPostBtn = document.createElement('button');
      delPostBtn.type = 'button';
      delPostBtn.className = 'btn-s btn-sm2 btn-danger2 flex-shrink-0';
      delPostBtn.setAttribute('aria-label', 'Delete post');
      var delIcon = document.createElement('i');
      delIcon.className = 'bi bi-trash';
      delPostBtn.appendChild(delIcon);
      delPostBtn.addEventListener('click', function () {
        if (!window.confirm('Delete this post permanently?')) return;
        delPostBtn.disabled = true;
        var b = new URLSearchParams({
          action: 'delete',
          post_id: String(post.id),
          csrf_token: csrfToken
        });
        fetch('api/posts.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: b.toString()
        })
          .then(function (res) { return res.json(); })
          .then(function (data) {
            if (!data || !data.ok) {
              delPostBtn.disabled = false;
              showAlert((data && data.error) ? data.error : 'Could not delete post.', true);
              return;
            }
            var mediaEl = card.querySelector('video, audio');
            if (mediaEl) {
              mediaEl.pause();
              releaseSound(mediaEl);
              if (videoObserver && mediaEl.tagName === 'VIDEO') {
                videoObserver.unobserve(mediaEl);
              }
            }
            var apEl = card.querySelector('.post-audio-player');
            if (apEl && audioDecodeObserver) {
              audioDecodeObserver.unobserve(apEl);
            }
            card.remove();
            showAlert('Post deleted.', false);
            if (feedEl && feedEl.children.length === 0) {
              renderEmptyFeed();
            }
          })
          .catch(function () {
            delPostBtn.disabled = false;
            showAlert('Network error deleting post.', true);
          });
      });
      head.appendChild(delPostBtn);
    }
    card.appendChild(head);

    // Media player
    if (post.type === 'video') {
      var vWrap = document.createElement('div');
      vWrap.className = 'post-video-wrap mb-3';

      var video = document.createElement('video');
      video.src = post.file_url;
      video.className = 'post-video';
      video.muted = true;
      video.loop = true;
      video.playsInline = true;
      video.preload = 'metadata';

      var badge = document.createElement('span');
      badge.className = 'post-sound-badge';
      vWrap.appendChild(video);
      vWrap.appendChild(badge);
      updateVideoSoundBadge(video);

      vWrap.addEventListener('click', function () {
        if (video.muted) {
          video.muted = false;
          claimSound(video);
          video.play().catch(function () {});
        } else {
          video.muted = true;
          releaseSound(video);
        }
        updateVideoSoundBadge(video);
      });

      video.addEventListener('pause', function () {
        if (!video.muted) {
          releaseSound(video);
        }
      });

      if (videoObserver) {
        videoObserver.observe(video);
      }
      card.appendChild(vWrap);
    } else {
      // Custom vinyl + real Web Audio waveform player
      var playerEl = document.createElement('div');
      playerEl.className = 'post-audio-player mb-3';

      var audioEl = document.createElement('audio');
      audioEl.src = post.file_url;
      audioEl.preload = 'metadata';
      audioEl.className = 'd-none';

      // Left: Vinyl disc with tagged song cover, else uploader photo, else initials
      var vinylWrap = document.createElement('div');
      vinylWrap.className = 'post-vinyl-wrap';

      var disc = document.createElement('div');
      disc.className = 'post-vinyl-disc';
      disc.setAttribute('aria-hidden', 'true');

      var grooves = document.createElement('span');
      grooves.className = 'post-vinyl-grooves';
      var shine = document.createElement('span');
      shine.className = 'post-vinyl-shine';

      var center = document.createElement('span');
      center.className = 'post-vinyl-center';
      var coverUrl = (post.song && post.song.cover_url) ? post.song.cover_url : (post.avatar_url || '');
      if (coverUrl) {
        var cImg = document.createElement('img');
        cImg.src = coverUrl;
        cImg.alt = '';
        cImg.className = 'av-img';
        center.appendChild(cImg);
      } else if (window.musicSpotAvatar && typeof window.musicSpotAvatar.getInitials === 'function') {
        center.textContent = window.musicSpotAvatar.getInitials(post.full_name, post.username);
      } else {
        center.textContent = (post.full_name || post.username || '?').slice(0, 2).toUpperCase();
      }

      var hole = document.createElement('span');
      hole.className = 'post-vinyl-hole';

      disc.appendChild(grooves);
      disc.appendChild(shine);
      disc.appendChild(center);
      disc.appendChild(hole);

      var playBtn = document.createElement('button');
      playBtn.type = 'button';
      playBtn.className = 'post-vinyl-play';
      playBtn.setAttribute('aria-label', 'Play audio');
      var playIcon = document.createElement('i');
      playIcon.className = 'bi bi-play-fill';
      playBtn.appendChild(playIcon);

      vinylWrap.appendChild(disc);
      vinylWrap.appendChild(playBtn);

      // Right: Real waveform canvas (fallback progress bar), times, and speed button
      var bodyWrap = document.createElement('div');
      bodyWrap.className = 'post-audio-body';

      var waveWrap = document.createElement('div');
      waveWrap.className = 'post-wave-wrap';

      var canvas = document.createElement('canvas');
      canvas.className = 'post-wave-canvas';
      canvas.setAttribute('role', 'slider');
      canvas.setAttribute('tabindex', '0');
      canvas.setAttribute('aria-label', 'Seek audio');
      canvas.setAttribute('aria-valuemin', '0');
      canvas.setAttribute('aria-valuemax', '100');
      canvas.setAttribute('aria-valuenow', '0');

      var fallbackTrack = document.createElement('div');
      fallbackTrack.className = 'post-wave-fallback d-none';
      fallbackTrack.setAttribute('role', 'slider');
      fallbackTrack.setAttribute('tabindex', '0');
      fallbackTrack.setAttribute('aria-label', 'Seek audio');
      fallbackTrack.setAttribute('aria-valuemin', '0');
      fallbackTrack.setAttribute('aria-valuemax', '100');
      fallbackTrack.setAttribute('aria-valuenow', '0');
      var fallbackFill = document.createElement('i');
      fallbackTrack.appendChild(fallbackFill);

      waveWrap.appendChild(canvas);
      waveWrap.appendChild(fallbackTrack);

      var metaRow = document.createElement('div');
      metaRow.className = 'post-audio-meta';

      var timesEl = document.createElement('span');
      timesEl.className = 'mono post-audio-times';
      var curTimeEl = document.createElement('span');
      curTimeEl.textContent = '0:00';
      var sepEl = document.createTextNode(' / ');
      var durTimeEl = document.createElement('span');
      durTimeEl.textContent = '0:00';
      timesEl.appendChild(curTimeEl);
      timesEl.appendChild(sepEl);
      timesEl.appendChild(durTimeEl);

      var speedBtn = document.createElement('button');
      speedBtn.type = 'button';
      speedBtn.className = 'post-speed-btn';
      speedBtn.textContent = '1x';
      speedBtn.setAttribute('aria-label', 'Playback speed 1x');
      var speedIdx = 0;

      speedBtn.addEventListener('click', function () {
        speedIdx = (speedIdx + 1) % SPEED_OPTIONS.length;
        var rate = SPEED_OPTIONS[speedIdx];
        audioEl.playbackRate = rate;
        speedBtn.textContent = rate + 'x';
        speedBtn.setAttribute('aria-label', 'Playback speed ' + rate + 'x');
      });

      metaRow.appendChild(timesEl);
      metaRow.appendChild(speedBtn);
      bodyWrap.appendChild(waveWrap);
      bodyWrap.appendChild(metaRow);

      playerEl.appendChild(vinylWrap);
      playerEl.appendChild(bodyWrap);
      playerEl.appendChild(audioEl);

      var peaks = null;
      var usingFallback = false;
      var decodeStarted = false;
      var dragging = false;

      function getProgressRatio() {
        if (!isFinite(audioEl.duration) || audioEl.duration <= 0) return 0;
        return Math.max(0, Math.min(1, audioEl.currentTime / audioEl.duration));
      }

      function drawWaveform() {
        var ratio = getProgressRatio();
        var pct = Math.round(ratio * 100);
        canvas.setAttribute('aria-valuenow', String(pct));
        fallbackTrack.setAttribute('aria-valuenow', String(pct));
        curTimeEl.textContent = formatAudioTime(audioEl.currentTime);
        if (isFinite(audioEl.duration) && audioEl.duration > 0) {
          durTimeEl.textContent = formatAudioTime(audioEl.duration);
        }

        if (usingFallback) {
          fallbackFill.style.width = (ratio * 100).toFixed(2) + '%';
          return;
        }

        var cssW = canvas.clientWidth || 200;
        var cssH = canvas.clientHeight || 52;
        var dpr = Math.min(2, window.devicePixelRatio || 1);
        if (canvas.width !== Math.round(cssW * dpr) || canvas.height !== Math.round(cssH * dpr)) {
          canvas.width = Math.round(cssW * dpr);
          canvas.height = Math.round(cssH * dpr);
        }
        var c2d = canvas.getContext('2d');
        if (!c2d) return;
        c2d.setTransform(dpr, 0, 0, dpr, 0, 0);
        c2d.clearRect(0, 0, cssW, cssH);

        // Fewer bars on small screens (380px), ~60 bars on desktop
        var barCount = window.innerWidth <= 420 ? 36 : 60;
        var source = Array.isArray(peaks) && peaks.length > 0 ? peaks : null;
        var gap = 2;
        var barW = Math.max(2, (cssW - (gap * (barCount - 1))) / barCount);
        var actualCount = Math.max(12, Math.floor((cssW + gap) / (barW + gap)));
        var midY = cssH / 2;

        for (var i = 0; i < actualCount; i++) {
          var norm = 0.22;
          if (source) {
            var sIdx = Math.min(source.length - 1, Math.floor((i / actualCount) * source.length));
            norm = source[sIdx];
          }
          var h = Math.max(4, norm * (cssH - 6));
          var x = i * (barW + gap);
          var barRatio = (i + 0.5) / actualCount;
          c2d.fillStyle = barRatio <= ratio ? '#A9C0B0' : 'rgba(154, 163, 175, 0.36)';
          if (typeof c2d.roundRect === 'function') {
            c2d.beginPath();
            c2d.roundRect(x, midY - h / 2, barW, h, Math.min(2, barW / 2));
            c2d.fill();
          } else {
            c2d.fillRect(x, midY - h / 2, barW, h);
          }
        }
      }

      function showFallbackBar() {
        usingFallback = true;
        canvas.classList.add('d-none');
        fallbackTrack.classList.remove('d-none');
        drawWaveform();
      }

      function startDecode() {
        if (decodeStarted) return;
        decodeStarted = true;
        decodePeaksForPost(post.id, post.file_url, 60).then(function (result) {
          if (result === 'failed' || !Array.isArray(result) || result.length === 0) {
            showFallbackBar();
          } else {
            peaks = result;
            drawWaveform();
          }
        });
      }

      playerEl._startWaveformDecode = startDecode;
      audioPlayerControls.push({ playerEl: playerEl, redraw: drawWaveform });

      function seekFromClientX(el, clientX) {
        if (!isFinite(audioEl.duration) || audioEl.duration <= 0) return;
        var rect = el.getBoundingClientRect();
        if (rect.width <= 0) return;
        var ratio = Math.max(0, Math.min(1, (clientX - rect.left) / rect.width));
        audioEl.currentTime = ratio * audioEl.duration;
        drawWaveform();
      }

      function bindSeekEvents(el) {
        el.addEventListener('pointerdown', function (e) {
          dragging = true;
          if (el.setPointerCapture) {
            try { el.setPointerCapture(e.pointerId); } catch (err) {}
          }
          seekFromClientX(el, e.clientX);
        });
        el.addEventListener('pointermove', function (e) {
          if (!dragging) return;
          seekFromClientX(el, e.clientX);
        });
        el.addEventListener('pointerup', function () {
          dragging = false;
        });
        el.addEventListener('pointercancel', function () {
          dragging = false;
        });
        el.addEventListener('keydown', function (e) {
          if (e.key === ' ' || e.key === 'Enter') {
            e.preventDefault();
            playBtn.click();
            return;
          }
          if (!isFinite(audioEl.duration) || audioEl.duration <= 0) return;
          if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
            e.preventDefault();
            audioEl.currentTime = Math.min(audioEl.duration, audioEl.currentTime + 5);
            drawWaveform();
          } else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
            e.preventDefault();
            audioEl.currentTime = Math.max(0, audioEl.currentTime - 5);
            drawWaveform();
          } else if (e.key === 'Home') {
            e.preventDefault();
            audioEl.currentTime = 0;
            drawWaveform();
          } else if (e.key === 'End') {
            e.preventDefault();
            audioEl.currentTime = audioEl.duration;
            drawWaveform();
          }
        });
      }

      bindSeekEvents(canvas);
      bindSeekEvents(fallbackTrack);

      function syncPlayUI() {
        var playing = !audioEl.paused && !audioEl.ended;
        playerEl.classList.toggle('is-playing', playing);
        playIcon.className = playing ? 'bi bi-pause-fill' : 'bi bi-play-fill';
        playBtn.setAttribute('aria-label', playing ? 'Pause audio' : 'Play audio');
      }

      playBtn.addEventListener('click', function () {
        if (!decodeStarted) startDecode();
        if (audioEl.paused || audioEl.ended) {
          if (audioEl.ended) audioEl.currentTime = 0;
          claimSound(audioEl);
          audioEl.play().catch(function () {
            releaseSound(audioEl);
            syncPlayUI();
          });
        } else {
          audioEl.pause();
        }
      });

      audioEl.addEventListener('loadedmetadata', drawWaveform);
      audioEl.addEventListener('timeupdate', drawWaveform);
      audioEl.addEventListener('seeked', drawWaveform);
      audioEl.addEventListener('play', function () {
        claimSound(audioEl);
        syncPlayUI();
      });
      audioEl.addEventListener('pause', function () {
        releaseSound(audioEl);
        syncPlayUI();
      });
      audioEl.addEventListener('ended', function () {
        releaseSound(audioEl);
        syncPlayUI();
        drawWaveform();
      });

      // Draw initial placeholder bars right away and lazy-decode when near viewport
      drawWaveform();
      if (audioDecodeObserver) {
        audioDecodeObserver.observe(playerEl);
      } else {
        startDecode();
      }

      card.appendChild(playerEl);
      requestAnimationFrame(drawWaveform);
    }

    // Caption (safe textContent)
    if (post.caption) {
      var cap = document.createElement('p');
      cap.className = 'mb-2';
      cap.style.whiteSpace = 'pre-wrap';
      cap.style.wordBreak = 'break-word';
      cap.textContent = post.caption;
      card.appendChild(cap);
    }

    // Optional tagged song chip
    if (post.song && post.song.id) {
      var chip = document.createElement('a');
      chip.href = 'song-details.php?id=' + encodeURIComponent(post.song.id);
      chip.className = 'post-song-chip mb-3 d-inline-flex text-decoration-none';
      var mi = document.createElement('i');
      mi.className = 'bi bi-music-note-beamed c-sage me-1';
      var mt = document.createElement('span');
      mt.className = 'text-truncate';
      mt.textContent = post.song.title + (post.song.artist ? (' \u2022 ' + post.song.artist) : '');
      chip.appendChild(mi);
      chip.appendChild(mt);
      card.appendChild(chip);
    }

    // Actions row: Like & Comments toggle
    var actions = document.createElement('div');
    actions.className = 'd-flex align-items-center gap-3 pt-2 border-top';
    actions.style.borderColor = 'var(--line)';

    var likeBtn = document.createElement('button');
    likeBtn.type = 'button';
    likeBtn.className = 'post-action-btn' + (post.liked_by_me ? ' is-liked' : '');
    var likeIcon = document.createElement('i');
    likeIcon.className = post.liked_by_me ? 'bi bi-heart-fill' : 'bi bi-heart';
    var likeCountEl = document.createElement('span');
    likeCountEl.textContent = String(post.like_count || 0);
    likeBtn.appendChild(likeIcon);
    likeBtn.appendChild(likeCountEl);

    likeBtn.addEventListener('click', function () {
      likeBtn.disabled = true;
      var b = new URLSearchParams({
        action: 'like',
        post_id: String(post.id),
        csrf_token: csrfToken
      });
      fetch('api/posts.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: b.toString()
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          likeBtn.disabled = false;
          if (!data || !data.ok) {
            showAlert((data && data.error) ? data.error : 'Could not update like.', true);
            return;
          }
          likeBtn.classList.toggle('is-liked', Boolean(data.liked));
          likeIcon.className = data.liked ? 'bi bi-heart-fill' : 'bi bi-heart';
          likeCountEl.textContent = String(data.like_count);
        })
        .catch(function () {
          likeBtn.disabled = false;
          showAlert('Network error updating like.', true);
        });
    });

    var commentToggleBtn = document.createElement('button');
    commentToggleBtn.type = 'button';
    commentToggleBtn.className = 'post-action-btn';
    var cIcon = document.createElement('i');
    cIcon.className = 'bi bi-chat';
    var commentCountEl = document.createElement('span');
    commentCountEl.textContent = String(post.comment_count || 0);
    commentToggleBtn.appendChild(cIcon);
    commentToggleBtn.appendChild(commentCountEl);

    actions.appendChild(likeBtn);
    actions.appendChild(commentToggleBtn);
    card.appendChild(actions);

    // Collapsible comments section
    var commentsBox = document.createElement('div');
    commentsBox.className = 'post-comments-box mt-2 pt-2 border-top d-none';
    commentsBox.style.borderColor = 'var(--line)';

    var commentsList = document.createElement('div');
    commentsList.className = 'mb-2';
    var existingComments = Array.isArray(post.comments) ? post.comments : [];
    if (existingComments.length === 0) {
      var noC = document.createElement('p');
      noC.className = 's-sub mb-2 js-no-comments';
      noC.textContent = 'No comments yet.';
      commentsList.appendChild(noC);
    } else {
      existingComments.forEach(function (c) {
        commentsList.appendChild(buildCommentRow(c, post.id, commentCountEl, commentsList));
      });
    }

    var cForm = document.createElement('form');
    cForm.className = 'd-flex gap-2';
    var cInput = document.createElement('input');
    cInput.type = 'text';
    cInput.className = 'inp flex-grow-1';
    cInput.style.height = '36px';
    cInput.maxLength = 200;
    cInput.placeholder = 'Write a comment...';
    cInput.setAttribute('aria-label', 'Write a comment');
    var cSubmit = document.createElement('button');
    cSubmit.type = 'submit';
    cSubmit.className = 'btn-s btn-sm2 flex-shrink-0';
    cSubmit.textContent = 'Post';
    cForm.appendChild(cInput);
    cForm.appendChild(cSubmit);

    cForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var txt = cInput.value.trim();
      if (!txt) return;
      cSubmit.disabled = true;

      var b = new URLSearchParams({
        action: 'comment',
        post_id: String(post.id),
        comment: txt,
        csrf_token: csrfToken
      });
      fetch('api/posts.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: b.toString()
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          cSubmit.disabled = false;
          if (!data || !data.ok || !data.comment) {
            showAlert((data && data.error) ? data.error : 'Could not post comment.', true);
            return;
          }
          var placeholder = commentsList.querySelector('.js-no-comments');
          if (placeholder) placeholder.remove();
          commentsList.appendChild(buildCommentRow(data.comment, post.id, commentCountEl, commentsList));
          commentCountEl.textContent = String(data.comment_count);
          cInput.value = '';
        })
        .catch(function () {
          cSubmit.disabled = false;
          showAlert('Network error posting comment.', true);
        });
    });

    commentsBox.appendChild(commentsList);
    commentsBox.appendChild(cForm);
    card.appendChild(commentsBox);

    commentToggleBtn.addEventListener('click', function () {
      commentsBox.classList.toggle('d-none');
    });

    return card;
  }

  function renderEmptyFeed() {
    if (!feedEl) return;
    feedEl.textContent = '';
    var empty = document.createElement('div');
    empty.className = 'card-ms p-4 text-center muted small';
    empty.textContent = 'No posts yet. Click "New Post" to share a video or audio clip with your friends!';
    feedEl.appendChild(empty);
  }

  function loadFeed(reset) {
    if (reset) {
      offset = 0;
      loadedAny = false;
      if (feedEl) feedEl.textContent = '';
    }

    fetch('api/posts.php?action=feed&offset=' + encodeURIComponent(offset))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          if (feedEl && !loadedAny) {
            feedEl.textContent = '';
            var err = document.createElement('div');
            err.className = 'card-ms p-4 text-center muted small';
            err.textContent = (data && data.error) ? data.error : 'Could not load posts.';
            feedEl.appendChild(err);
          }
          if (loadMoreBtn) loadMoreBtn.classList.add('d-none');
          return;
        }

        var posts = Array.isArray(data.posts) ? data.posts : [];
        if (reset && posts.length === 0) {
          renderEmptyFeed();
        } else {
          posts.forEach(function (post) {
            loadedAny = true;
            feedEl.appendChild(buildPostCard(post));
          });
        }

        offset = Number(data.next_offset || offset + posts.length);
        if (loadMoreBtn) {
          loadMoreBtn.classList.toggle('d-none', !data.has_more);
        }
      })
      .catch(function () {
        if (!loadedAny) {
          showAlert('Could not load posts right now.', true);
        }
      });
  }

  if (loadMoreBtn) {
    loadMoreBtn.addEventListener('click', function () {
      loadFeed(false);
    });
  }

  // ------------------------------------------------------------------
  // New Post Modal + Validation + Live Preview + Upload Progress Bar
  // ------------------------------------------------------------------
  function clearPreview() {
    if (previewObjectUrl) {
      URL.revokeObjectURL(previewObjectUrl);
      previewObjectUrl = null;
    }
    if (videoPreview) {
      videoPreview.pause();
      videoPreview.removeAttribute('src');
      videoPreview.classList.add('d-none');
    }
    if (audioPreview) {
      audioPreview.pause();
      audioPreview.removeAttribute('src');
      audioPreview.classList.add('d-none');
    }
    if (previewWrap) previewWrap.classList.add('d-none');
    if (fileMeta) fileMeta.textContent = '';
  }

  function clearSongTag() {
    pickedSongId = 0;
    if (songPicked) songPicked.classList.add('d-none');
    if (songPickedLabel) songPickedLabel.textContent = '';
    if (songSearch) songSearch.value = '';
    if (songResults) {
      songResults.classList.add('d-none');
      songResults.textContent = '';
    }
  }

  function resetNewPostModal() {
    selectedFile = null;
    selectedFileValid = false;
    setModalError('');
    clearPreview();
    clearSongTag();
    if (fileInput) fileInput.value = '';
    if (captionInput) captionInput.value = '';
    if (captionCount) captionCount.textContent = '0/200';
    if (progressWrap) progressWrap.classList.add('d-none');
    if (progressBar) progressBar.style.width = '0%';
    if (progressPct) progressPct.textContent = '0%';
    if (submitBtn) submitBtn.disabled = true;
  }

  function openNewPostModal() {
    resetNewPostModal();
    if (modal) {
      modal.classList.remove('d-none');
      document.body.classList.add('ms-modal-open');
    }
  }

  function closeNewPostModal() {
    clearPreview();
    if (modal) {
      modal.classList.add('d-none');
      document.body.classList.remove('ms-modal-open');
    }
  }

  if (openNewPostBtn) openNewPostBtn.addEventListener('click', openNewPostModal);
  if (modalClose) modalClose.addEventListener('click', closeNewPostModal);
  if (modalCancel) modalCancel.addEventListener('click', closeNewPostModal);
  if (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target === modal) closeNewPostModal();
    });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal && !modal.classList.contains('d-none')) {
      closeNewPostModal();
    }
  });

  if (captionInput && captionCount) {
    captionInput.addEventListener('input', function () {
      captionCount.textContent = captionInput.value.length + '/200';
    });
  }

  // Validate selected file (type, size, and max 60s video duration in browser)
  if (fileInput) {
    fileInput.addEventListener('change', function () {
      setModalError('');
      clearPreview();
      selectedFile = null;
      selectedFileValid = false;
      if (submitBtn) submitBtn.disabled = true;

      var file = fileInput.files && fileInput.files[0];
      if (!file) return;

      var ext = (file.name.split('.').pop() || '').toLowerCase();
      var isVideo = (file.type === 'video/mp4' || file.type === 'video/webm' || ext === 'mp4' || ext === 'webm') && ext !== 'm4a';
      var isAudio = (file.type === 'audio/mpeg' || file.type === 'audio/mp3' || file.type === 'audio/mp4' || file.type === 'audio/x-m4a' || ext === 'mp3' || ext === 'm4a');

      if (!isVideo && !isAudio) {
        setModalError('Only MP4/WebM videos and MP3/M4A audio files are allowed.');
        return;
      }

      if (isVideo && file.size > MAX_VIDEO_BYTES) {
        setModalError('Videos must be 50 MB or smaller.');
        return;
      }
      if (isAudio && file.size > MAX_AUDIO_BYTES) {
        setModalError('Audio files must be 10 MB or smaller.');
        return;
      }

      previewObjectUrl = URL.createObjectURL(file);
      selectedFile = file;
      var sizeMb = (file.size / (1024 * 1024)).toFixed(1) + ' MB';

      if (isVideo && videoPreview) {
        videoPreview.src = previewObjectUrl;
        videoPreview.classList.remove('d-none');
        if (previewWrap) previewWrap.classList.remove('d-none');
        if (fileMeta) fileMeta.textContent = 'Checking video duration...';

        videoPreview.onloadedmetadata = function () {
          var dur = Number(videoPreview.duration || 0);
          if (dur > MAX_VIDEO_SEC) {
            setModalError('Videos must be 60 seconds or shorter (this video is ' + Math.round(dur) + 's).');
            selectedFileValid = false;
            if (submitBtn) submitBtn.disabled = true;
            if (fileMeta) fileMeta.textContent = sizeMb + ' \u2022 ' + Math.round(dur) + 's (too long)';
          } else {
            selectedFileValid = true;
            if (submitBtn) submitBtn.disabled = false;
            if (fileMeta) fileMeta.textContent = sizeMb + ' \u2022 ' + Math.round(dur) + 's';
          }
        };
      } else if (isAudio && audioPreview) {
        audioPreview.src = previewObjectUrl;
        audioPreview.classList.remove('d-none');
        if (previewWrap) previewWrap.classList.remove('d-none');
        selectedFileValid = true;
        if (submitBtn) submitBtn.disabled = false;
        if (fileMeta) fileMeta.textContent = sizeMb + ' \u2022 Audio';
      }
    });
  }

  // Optional song tag search
  if (songClear) songClear.addEventListener('click', clearSongTag);
  if (songSearch && songResults) {
    songSearch.addEventListener('input', function () {
      var q = songSearch.value.trim();
      clearTimeout(songSearchTimer);
      if (q === '') {
        songResults.classList.add('d-none');
        songResults.textContent = '';
        return;
      }
      songSearchTimer = setTimeout(function () {
        fetch('api/search-songs.php?q=' + encodeURIComponent(q))
          .then(function (res) { return res.json(); })
          .then(function (data) {
            if (songSearch.value.trim() !== q) return;
            var list = (data && Array.isArray(data.songs)) ? data.songs : [];
            songResults.textContent = '';
            songResults.classList.remove('d-none');
            if (list.length === 0) {
              var empty = document.createElement('p');
              empty.className = 'muted small mb-0 px-1 py-2';
              empty.textContent = 'No songs found.';
              songResults.appendChild(empty);
              return;
            }
            list.slice(0, 15).forEach(function (song) {
              var btn = document.createElement('button');
              btn.type = 'button';
              btn.className = 'w-100 text-start border-0 bg-transparent text-white py-2 px-2 rounded-2 d-block';
              btn.style.fontSize = '13px';
              btn.textContent = song.title + ' \u2022 ' + song.artist;
              btn.addEventListener('click', function () {
                pickedSongId = Number(song.id);
                if (songPickedLabel) songPickedLabel.textContent = song.title + ' \u2022 ' + song.artist;
                if (songPicked) songPicked.classList.remove('d-none');
                songResults.classList.add('d-none');
                songResults.textContent = '';
                songSearch.value = '';
              });
              songResults.appendChild(btn);
            });
          })
          .catch(function () {});
      }, 250);
    });
  }

  // Upload via XMLHttpRequest to show real progress bar
  if (submitBtn) {
    submitBtn.addEventListener('click', function () {
      if (!selectedFile || !selectedFileValid) return;
      setModalError('');
      submitBtn.disabled = true;
      if (progressWrap) progressWrap.classList.remove('d-none');
      if (progressBar) progressBar.style.width = '0%';
      if (progressPct) progressPct.textContent = '0%';

      var fd = new FormData();
      fd.append('action', 'create');
      fd.append('csrf_token', csrfToken);
      fd.append('media', selectedFile);
      fd.append('caption', captionInput ? captionInput.value.trim() : '');
      if (pickedSongId > 0) {
        fd.append('song_id', String(pickedSongId));
      }

      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'api/posts.php', true);
      xhr.upload.onprogress = function (e) {
        if (e.lengthComputable) {
          var pct = Math.min(100, Math.round((e.loaded / e.total) * 100));
          if (progressBar) progressBar.style.width = pct + '%';
          if (progressPct) progressPct.textContent = pct + '%';
        }
      };
      xhr.onload = function () {
        submitBtn.disabled = false;
        var data = null;
        try { data = JSON.parse(xhr.responseText); } catch (err) { data = null; }
        if (!data || !data.ok) {
          if (progressWrap) progressWrap.classList.add('d-none');
          setModalError((data && data.error) ? data.error : 'Upload failed.');
          return;
        }
        closeNewPostModal();
        showAlert(data.message || 'Post shared!', false);
        if (data.post && feedEl) {
          if (!loadedAny) feedEl.textContent = '';
          loadedAny = true;
          feedEl.insertBefore(buildPostCard(data.post), feedEl.firstChild);
        } else {
          loadFeed(true);
        }
      };
      xhr.onerror = function () {
        submitBtn.disabled = false;
        if (progressWrap) progressWrap.classList.add('d-none');
        setModalError('Network error during upload.');
      };
      xhr.send(fd);
    });
  }

  // Initial feed load
  loadFeed(true);
});
