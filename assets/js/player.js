// musicSpot Player - Beginner-friendly HTML5 Audio Controller
document.addEventListener('DOMContentLoaded', function () {
  var audio = document.getElementById('audio-player');
  if (!audio) return;

  // Keys used to save player state in localStorage
  var STORAGE_KEY = 'musicspot_player_state';

  // Desktop and mobile elements from includes/footer.php
  var dCover = document.getElementById('pl-d-cover');
  var dTitle = document.getElementById('pl-d-title');
  var dArtist = document.getElementById('pl-d-artist');
  var dPlay = document.getElementById('pl-d-play');
  var dPlayIcon = document.getElementById('pl-d-play-icon');
  var dPrev = document.getElementById('pl-d-prev');
  var dNext = document.getElementById('pl-d-next');
  var dShuffle = document.getElementById('pl-d-shuffle');
  var dRepeat = document.getElementById('pl-d-repeat');
  var dCurrent = document.getElementById('pl-d-current');
  var dDuration = document.getElementById('pl-d-duration');
  var dSeek = document.getElementById('pl-d-seek');
  var dProgress = document.getElementById('pl-d-progress');
  var dVolIcon = document.getElementById('pl-d-vol-icon');
  var dVolTrack = document.getElementById('pl-d-vol-track');
  var dVolFill = document.getElementById('pl-d-vol-fill');
  var dHeart = document.getElementById('pl-d-heart');
  var dLyrics = document.getElementById('pl-d-lyrics');
  var dQueue = document.getElementById('pl-d-queue');
  var dDetails = document.getElementById('pl-d-details');
  var dSongLink = document.getElementById('pl-d-song-link');

  var mCover = document.getElementById('pl-m-cover');
  var mTitle = document.getElementById('pl-m-title');
  var mArtist = document.getElementById('pl-m-artist');
  var mPlay = document.getElementById('pl-m-play');
  var mPlayIcon = document.getElementById('pl-m-play-icon');
  var mPrev = document.getElementById('pl-m-prev');
  var mNext = document.getElementById('pl-m-next');
  var mSeek = document.getElementById('pl-m-seek');
  var mProgress = document.getElementById('pl-m-progress');
  var mDetails = document.getElementById('pl-m-details');
  var mSongLink = document.getElementById('pl-m-song-link');

  var noticeEl = document.getElementById('player-notice');
  var noticeTimer = null;

  // Load songs from the current page (only present on index.php)
  var songs = [];
  var dataEl = document.getElementById('page-songs-data');
  if (dataEl) {
    try {
      songs = JSON.parse(dataEl.textContent) || [];
    } catch (e) {
      songs = [];
    }
  }

  // Load lookup map for Recently Played / Most Listened sidebar songs
  var sidebarSongs = {};
  var sidebarDataEl = document.getElementById('sidebar-songs-data');
  if (sidebarDataEl) {
    try {
      sidebarSongs = JSON.parse(sidebarDataEl.textContent) || {};
    } catch (e) {
      sidebarSongs = {};
    }
  }

  // Player state
  var currentSong = null;
  var currentIndex = -1;
  var shuffleOn = false;
  var repeatMode = 'off'; // 'off', 'all', 'one'
  var lastVolume = 0.75;
  var pendingSeekTime = 0;
  var likedSongIds = new Set();

  // Update footer heart icon (outline vs filled)
  function updateHeartUI(animate) {
    if (!dHeart) return;
    var isLiked = Boolean(currentSong && likedSongIds.has(Number(currentSong.id)));
    if (isLiked) {
      dHeart.className = 'bi bi-heart-fill flex-shrink-0 heart-liked';
      dHeart.setAttribute('aria-label', 'Unlike song');
      dHeart.setAttribute('aria-pressed', 'true');
    } else {
      dHeart.className = 'bi bi-heart flex-shrink-0';
      dHeart.setAttribute('aria-label', 'Like song');
      dHeart.setAttribute('aria-pressed', 'false');
    }
    if (animate) {
      dHeart.classList.remove('heart-animate');
      void dHeart.offsetWidth; // restart animation cleanly
      dHeart.classList.add('heart-animate');
    }
  }

  // Load current user's liked song IDs so heart state stays in sync across all pages
  function fetchLikedIds() {
    fetch('api/likes.php')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.ok && Array.isArray(data.liked_ids)) {
          likedSongIds = new Set(data.liked_ids.map(Number));
          updateHeartUI(false);
          window.dispatchEvent(new CustomEvent('musicspot:likes-loaded', {
            detail: { likedIds: data.liked_ids.map(Number) }
          }));
        }
      })
      .catch(function () {
        // Ignore network errors silently
      });
  }

  // Toggle like for the currently loaded song
  function toggleCurrentLike() {
    if (!currentSong) {
      showNotice('Play a song first to like it');
      return;
    }
    var songId = Number(currentSong.id);
    var body = new URLSearchParams({ song_id: String(songId), action: 'toggle' });

    fetch('api/likes.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          showNotice((data && data.error) ? data.error : 'Could not update liked song');
          return;
        }
        if (data.liked) {
          likedSongIds.add(songId);
        } else {
          likedSongIds.delete(songId);
        }
        updateHeartUI(true);
        showNotice(data.message || (data.liked ? 'Added to Liked Songs' : 'Removed from Liked Songs'));

        window.dispatchEvent(new CustomEvent('musicspot:likes-changed', {
          detail: { songId: songId, liked: Boolean(data.liked), count: data.count }
        }));
      })
      .catch(function () {
        showNotice('Could not update liked song');
      });
  }

  // Show a short message (used for Heart, Lyrics, Queue)
  function showNotice(text) {
    if (!noticeEl) return;
    noticeEl.textContent = text;
    noticeEl.classList.remove('d-none');
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(function () {
      noticeEl.classList.add('d-none');
    }, 2000);
  }

  // Convert seconds into m:ss (example: 95 -> 1:35)
  function formatTime(seconds) {
    if (!isFinite(seconds) || seconds < 0) return '0:00';
    var mins = Math.floor(seconds / 60);
    var secs = Math.floor(seconds % 60);
    return mins + ':' + (secs < 10 ? '0' : '') + secs;
  }

  // Save current song, position, volume, shuffle, and repeat in localStorage
  function saveState() {
    var state = {
      song: currentSong,
      time: audio.currentTime || 0,
      volume: audio.muted ? 0 : audio.volume,
      shuffle: shuffleOn,
      repeat: repeatMode
    };
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
    } catch (e) {
      // Ignore storage errors (for example, private mode)
    }
  }

  // Load saved state from localStorage
  function loadState() {
    try {
      var raw = localStorage.getItem(STORAGE_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }

  // Update the cover image element on desktop and mobile
  function setCover(el, coverUrl) {
    if (!el) return;
    if (coverUrl) {
      el.style.backgroundImage = 'url("' + coverUrl.replace(/"/g, '\\"') + '")';
      el.classList.remove('a');
    } else {
      el.style.backgroundImage = '';
      el.classList.add('a');
    }
  }

  // Update play/pause icons on both desktop and mobile
  function updatePlayIcons(isPlaying) {
    var iconClass = isPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill';
    if (dPlayIcon) dPlayIcon.className = iconClass;
    if (mPlayIcon) mPlayIcon.className = iconClass;
  }

  // Highlight the active song row on index.php
  function highlightActiveRow() {
    var rows = document.querySelectorAll('.js-song-row');
    rows.forEach(function (row) {
      var id = Number(row.getAttribute('data-song-id'));
      if (currentSong && id === Number(currentSong.id)) {
        row.classList.add('active');
      } else {
        row.classList.remove('active');
      }
    });
  }

  // Update footer player text, cover, and duration
  function updateFooterUI(song) {
    if (!song) return;
    if (dTitle) dTitle.textContent = song.title;
    if (dArtist) dArtist.textContent = song.artist;
    if (mTitle) mTitle.textContent = song.title;
    if (mArtist) mArtist.textContent = song.artist;
    setCover(dCover, song.cover_url || '');
    setCover(mCover, song.cover_url || '');
    if (dDuration && song.duration) {
      dDuration.textContent = formatTime(song.duration);
    }
    var detailsUrl = 'song-details.php?id=' + encodeURIComponent(song.id);
    if (dDetails) dDetails.setAttribute('href', detailsUrl);
    if (dSongLink) dSongLink.setAttribute('href', detailsUrl);
    if (mDetails) mDetails.setAttribute('href', detailsUrl);
    if (mSongLink) mSongLink.setAttribute('href', detailsUrl);
    updateHeartUI(false);
    highlightActiveRow();
    emitPlaybackState();
  }

  // Broadcast playback state so pages like Song Details stay in sync
  function emitPlaybackState() {
    window.dispatchEvent(new CustomEvent('musicspot:playback-changed', {
      detail: {
        songId: currentSong ? Number(currentSong.id) : 0,
        paused: audio.paused,
        currentTime: audio.currentTime || 0,
        duration: (isFinite(audio.duration) && audio.duration > 0) ? audio.duration : (currentSong ? Number(currentSong.duration) || 0 : 0)
      }
    }));
  }

  // Update shuffle and repeat button colors
  function updateModeIcons() {
    if (dShuffle) {
      dShuffle.style.color = shuffleOn ? 'var(--sage)' : '';
    }
    if (dRepeat) {
      if (repeatMode === 'off') {
        dRepeat.className = 'bi bi-repeat sm';
        dRepeat.style.color = '';
      } else if (repeatMode === 'all') {
        dRepeat.className = 'bi bi-repeat sm';
        dRepeat.style.color = 'var(--sage)';
      } else {
        dRepeat.className = 'bi bi-repeat-1 sm';
        dRepeat.style.color = 'var(--sage)';
      }
    }
  }

  // Update volume bar and speaker icon
  function updateVolumeUI() {
    var vol = audio.muted ? 0 : audio.volume;
    if (dVolFill) dVolFill.style.width = Math.round(vol * 100) + '%';
    if (dVolIcon) {
      if (vol === 0) {
        dVolIcon.className = 'bi bi-volume-mute';
      } else if (vol < 0.5) {
        dVolIcon.className = 'bi bi-volume-down';
      } else {
        dVolIcon.className = 'bi bi-volume-up';
      }
    }
  }

  // Save play event in the play_history table
  function recordPlay(songId) {
    if (!songId) return;
    var body = new URLSearchParams({ song_id: String(songId) });
    fetch('api/record-play.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    }).catch(function () {
      // Ignore network errors so playback is not interrupted
    });
  }

  // Load a song and optionally start playing it
  function loadSong(song, autoPlay, startTime) {
    if (!song || !song.audio_url) return;
    currentSong = song;

    // Match the index inside the current page's song list (if present)
    currentIndex = songs.findIndex(function (item) {
      return Number(item.id) === Number(song.id);
    });

    pendingSeekTime = startTime > 0 ? startTime : 0;
    audio.src = song.audio_url;
    audio.load();
    updateFooterUI(song);
    saveState();

    if (autoPlay) {
      audio.play().then(function () {
        updatePlayIcons(true);
        recordPlay(song.id);
      }).catch(function () {
        updatePlayIcons(false);
      });
    } else {
      updatePlayIcons(false);
    }
  }

  // Toggle play / pause
  function togglePlay() {
    if (!currentSong) {
      if (songs.length > 0) {
        loadSong(songs[0], true, 0);
      } else {
        showNotice('Go to Dashboard to pick a song');
      }
      return;
    }

    if (audio.paused) {
      audio.play().then(function () {
        updatePlayIcons(true);
      }).catch(function () {
        updatePlayIcons(false);
      });
    } else {
      audio.pause();
      updatePlayIcons(false);
      saveState();
    }
  }

  // Play previous song (or restart if past 3 seconds)
  function playPrevious() {
    if (!currentSong) return;
    if (audio.currentTime > 3 || songs.length === 0) {
      audio.currentTime = 0;
      saveState();
      return;
    }
    var prevIndex = currentIndex <= 0 ? songs.length - 1 : currentIndex - 1;
    loadSong(songs[prevIndex], true, 0);
  }

  // Play next song (handles shuffle and repeat modes)
  function playNext(fromEnded) {
    if (!currentSong) {
      if (songs.length > 0) loadSong(songs[0], true, 0);
      return;
    }

    if (fromEnded && repeatMode === 'one') {
      audio.currentTime = 0;
      audio.play().catch(function () {});
      return;
    }

    if (songs.length === 0) {
      audio.currentTime = 0;
      updatePlayIcons(false);
      return;
    }

    var nextIndex;
    if (shuffleOn && songs.length > 1) {
      do {
        nextIndex = Math.floor(Math.random() * songs.length);
      } while (nextIndex === currentIndex);
    } else {
      nextIndex = currentIndex + 1;
      if (nextIndex >= songs.length) {
        if (fromEnded && repeatMode === 'off') {
          updatePlayIcons(false);
          return;
        }
        nextIndex = 0;
      }
    }
    loadSong(songs[nextIndex], true, 0);
  }

  // Seek when clicking on desktop or mobile progress bar
  function handleSeek(barEl, event) {
    if (!barEl || !isFinite(audio.duration) || audio.duration <= 0) return;
    var rect = barEl.getBoundingClientRect();
    var ratio = (event.clientX - rect.left) / rect.width;
    ratio = Math.max(0, Math.min(1, ratio));
    audio.currentTime = ratio * audio.duration;
    saveState();
  }

  // Button listeners: Play buttons on index.php
  document.querySelectorAll('.js-play-song').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var idx = Number(btn.getAttribute('data-song-index'));
      if (songs[idx]) {
        loadSong(songs[idx], true, 0);
      }
    });
  });

  // Make clicking anywhere on a Dashboard All Songs row open Song Details
  document.querySelectorAll('#song-list .js-song-row').forEach(function (row) {
    row.style.cursor = 'pointer';
    row.addEventListener('click', function (e) {
      if (e.target.closest('button, a, i[role="button"]')) return;
      var id = row.getAttribute('data-song-id');
      if (id) {
        window.location.href = 'song-details.php?id=' + encodeURIComponent(id);
      }
    });
  });

  // Overflow menu helpers for Recently Played and Most Listened cards
  function closeAllOverflowMenus() {
    document.querySelectorAll('.overflow-panel').forEach(function (panel) {
      panel.classList.add('d-none');
    });
    document.querySelectorAll('.js-overflow-toggle').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'false');
    });
  }

  document.querySelectorAll('.js-overflow-toggle').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var targetId = btn.getAttribute('aria-controls');
      var panel = targetId ? document.getElementById(targetId) : null;
      if (!panel) return;
      var wasOpen = !panel.classList.contains('d-none');
      closeAllOverflowMenus();
      if (!wasOpen) {
        panel.classList.remove('d-none');
        btn.setAttribute('aria-expanded', 'true');
      }
    });
  });

  // Prevent clicks inside an open overflow panel from closing via document click
  document.querySelectorAll('.overflow-panel').forEach(function (panel) {
    panel.addEventListener('click', function (e) {
      e.stopPropagation();
    });
  });

  document.addEventListener('click', closeAllOverflowMenus);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeAllOverflowMenus();
    }
  });

  // Click or keyboard Enter/Space on sidebar or overflow song rows
  function playSidebarSong(row) {
    var id = row.getAttribute('data-song-id');
    var song = id ? sidebarSongs[String(id)] : null;
    if (song) {
      closeAllOverflowMenus();
      loadSong(song, true, 0);
    }
  }

  document.querySelectorAll('.js-sidebar-play').forEach(function (row) {
    row.addEventListener('click', function () {
      playSidebarSong(row);
    });
    row.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        playSidebarSong(row);
      }
    });
  });

  document.querySelectorAll('.js-sidebar-play-btn').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      playSidebarSong(btn);
    });
  });

  // Dynamic Search Bar on index.php
  var searchInput = document.getElementById('song-search-input');
  var searchClear = document.getElementById('song-search-clear');
  var searchResults = document.getElementById('search-results');
  var songListEl = document.getElementById('song-list');
  var songPagination = document.getElementById('song-pagination');
  var songListHeading = document.getElementById('song-list-heading');
  var songListMeta = document.getElementById('song-list-meta');
  var searchTimer = null;

  function resetSearchView() {
    if (searchClear) searchClear.classList.add('d-none');
    if (searchResults) {
      searchResults.classList.add('d-none');
      searchResults.innerHTML = '';
    }
    if (songListEl) songListEl.classList.remove('d-none');
    if (songPagination) songPagination.classList.remove('d-none');
    if (songListHeading) songListHeading.textContent = 'All Songs';
    if (songListMeta) {
      songListMeta.textContent = songListMeta.getAttribute('data-default-text') || '';
    }
  }

  function renderSearchResults(results, headingText) {
    if (!searchResults) return;
    searchResults.innerHTML = '';
    searchResults.classList.remove('d-none');
    if (songListEl) songListEl.classList.add('d-none');
    if (songPagination) songPagination.classList.add('d-none');
    if (songListHeading) songListHeading.textContent = headingText || 'Search Results';
    if (songListMeta) {
      songListMeta.textContent = results.length + (results.length === 1 ? ' match' : ' matches');
    }

    if (results.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'card-ms p-4 text-center muted';
      empty.textContent = 'No songs found';
      searchResults.appendChild(empty);
      return;
    }

    results.forEach(function (song, idx) {
      var row = document.createElement('div');
      row.className = 'srow js-song-row';
      row.setAttribute('data-song-id', String(song.id));
      if (currentSong && Number(currentSong.id) === Number(song.id)) {
        row.classList.add('active');
      }

      var main = document.createElement('div');
      main.className = 's-main';

      var num = document.createElement('span');
      num.className = 's-idx';
      num.textContent = String(idx + 1);

      var cover = document.createElement('span');
      cover.className = song.cover_url ? 'cv cv44' : 'cv cv44 a';
      if (song.cover_url) {
        cover.style.backgroundImage = 'url("' + song.cover_url.replace(/"/g, '\\"') + '")';
        cover.style.backgroundSize = 'cover';
        cover.style.backgroundPosition = 'center';
      }

      var txt = document.createElement('div');
      txt.className = 's-txt';

      var title = document.createElement('div');
      title.className = 's-title';
      title.textContent = song.title;

      var sub = document.createElement('div');
      sub.className = 's-sub';
      sub.textContent = song.album ? song.artist + ' \u2022 ' + song.album : song.artist;

      txt.appendChild(title);
      txt.appendChild(sub);
      main.appendChild(num);
      main.appendChild(cover);
      main.appendChild(txt);

      var end = document.createElement('div');
      end.className = 's-end';

      var dur = document.createElement('span');
      dur.className = 'd-none d-sm-inline';
      dur.textContent = song.duration_f;

      var playBtn = document.createElement('button');
      playBtn.type = 'button';
      playBtn.className = 'btn-p btn-sm2';
      playBtn.setAttribute('aria-label', 'Play ' + song.title);
      playBtn.innerHTML = '<i class="bi bi-play-fill"></i><span class="d-none d-sm-inline">Play</span>';
      playBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        loadSong(song, true, 0);
      });

      row.style.cursor = 'pointer';
      row.addEventListener('click', function (e) {
        if (e.target.closest('button, a')) return;
        window.location.href = 'song-details.php?id=' + encodeURIComponent(song.id);
      });

      end.appendChild(dur);
      end.appendChild(playBtn);
      row.appendChild(main);
      row.appendChild(end);
      searchResults.appendChild(row);
    });
  }

  function runSearch(query) {
    fetch('api/search-songs.php?q=' + encodeURIComponent(query))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!searchInput || searchInput.value.trim() !== query) return;
        renderSearchResults(data && Array.isArray(data.songs) ? data.songs : []);
      })
      .catch(function () {
        if (searchResults) {
          searchResults.innerHTML = '';
          searchResults.classList.remove('d-none');
          var err = document.createElement('div');
          err.className = 'card-ms p-4 text-center muted';
          err.textContent = 'Could not search songs right now. Please try again.';
          searchResults.appendChild(err);
        }
      });
  }

  if (searchInput) {
    searchInput.addEventListener('input', function () {
      var q = searchInput.value.trim();
      clearTimeout(searchTimer);

      if (q === '') {
        resetSearchView();
        return;
      }

      if (searchClear) searchClear.classList.remove('d-none');
      searchTimer = setTimeout(function () {
        runSearch(q);
      }, 250);
    });

    searchInput.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        searchInput.value = '';
        resetSearchView();
      }
    });
  }

  if (searchClear) {
    searchClear.addEventListener('click', function () {
      if (!searchInput) return;
      searchInput.value = '';
      resetSearchView();
      searchInput.focus();
    });
  }

  // Load all songs by a clicked artist from Recommended Artists
  function loadArtistSongs(artistName) {
    if (!artistName) return;
    closeAllOverflowMenus();
    if (searchInput) searchInput.value = artistName;
    if (searchClear) searchClear.classList.remove('d-none');

    fetch('api/artist-songs.php?artist=' + encodeURIComponent(artistName))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        var list = data && Array.isArray(data.songs) ? data.songs : [];
        renderSearchResults(list, 'Songs by ' + artistName);
        if (songListHeading) {
          songListHeading.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      })
      .catch(function () {
        showNotice('Could not load songs for this artist');
      });
  }

  document.querySelectorAll('.js-artist-item').forEach(function (item) {
    item.addEventListener('click', function () {
      loadArtistSongs(item.getAttribute('data-artist'));
    });
    item.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        loadArtistSongs(item.getAttribute('data-artist'));
      }
    });
  });

  // Footer control listeners (desktop + mobile)
  if (dPlay) dPlay.addEventListener('click', togglePlay);
  if (mPlay) mPlay.addEventListener('click', togglePlay);
  if (dPrev) dPrev.addEventListener('click', playPrevious);
  if (mPrev) mPrev.addEventListener('click', playPrevious);
  if (dNext) dNext.addEventListener('click', function () { playNext(false); });
  if (mNext) mNext.addEventListener('click', function () { playNext(false); });

  if (dShuffle) {
    dShuffle.addEventListener('click', function () {
      shuffleOn = !shuffleOn;
      updateModeIcons();
      saveState();
    });
  }

  if (dRepeat) {
    dRepeat.addEventListener('click', function () {
      if (repeatMode === 'off') repeatMode = 'all';
      else if (repeatMode === 'all') repeatMode = 'one';
      else repeatMode = 'off';
      updateModeIcons();
      saveState();
    });
  }

  if (dSeek) dSeek.addEventListener('click', function (e) { handleSeek(dSeek, e); });
  if (mSeek) mSeek.addEventListener('click', function (e) { handleSeek(mSeek, e); });

  // Volume bar click
  if (dVolTrack) {
    dVolTrack.addEventListener('click', function (e) {
      var rect = dVolTrack.getBoundingClientRect();
      var ratio = (e.clientX - rect.left) / rect.width;
      ratio = Math.max(0, Math.min(1, ratio));
      audio.muted = false;
      audio.volume = ratio;
      if (ratio > 0) lastVolume = ratio;
      updateVolumeUI();
      saveState();
    });
  }

  // Mute / unmute icon click
  if (dVolIcon) {
    dVolIcon.addEventListener('click', function () {
      if (audio.muted || audio.volume === 0) {
        audio.muted = false;
        audio.volume = lastVolume > 0 ? lastVolume : 0.75;
      } else {
        lastVolume = audio.volume;
        audio.muted = true;
      }
      updateVolumeUI();
      saveState();
    });
  }

  // Coming soon placeholders (Lyrics & Queue)
  function bindComingSoon(el) {
    if (!el) return;
    el.addEventListener('click', function (e) {
      e.preventDefault();
      showNotice('Coming soon');
    });
  }
  if (dHeart) {
    dHeart.addEventListener('click', function (e) {
      e.preventDefault();
      toggleCurrentLike();
    });
  }
  bindComingSoon(dLyrics);
  bindComingSoon(dQueue);

  // Gracefully handle Song Details links when no song is selected yet
  function bindDetailsLink(el) {
    if (!el) return;
    el.addEventListener('click', function (e) {
      if (!currentSong || !currentSong.id) {
        e.preventDefault();
        showNotice('Select a song first');
      }
    });
  }
  bindDetailsLink(dDetails);
  bindDetailsLink(dSongLink);
  bindDetailsLink(mDetails);
  bindDetailsLink(mSongLink);

  // Sync heart icon if another page control (e.g. My Music) unlikes a song
  window.addEventListener('musicspot:likes-changed', function (e) {
    var detail = e && e.detail ? e.detail : null;
    if (!detail) return;
    var sid = Number(detail.songId);
    if (detail.liked) {
      likedSongIds.add(sid);
    } else {
      likedSongIds.delete(sid);
    }
    if (currentSong && Number(currentSong.id) === sid) {
      updateHeartUI(false);
    }
  });

  // Expose helper so pages like My Music & Song Details stay synced with the footer player
  window.musicSpotPlayer = {
    playSong: function (song) {
      if (song) {
        loadSong(song, true, 0);
      }
    },
    toggleSong: function (song) {
      if (!song) return;
      if (currentSong && Number(currentSong.id) === Number(song.id)) {
        togglePlay();
      } else {
        loadSong(song, true, 0);
      }
    },
    isLiked: function (songId) {
      return likedSongIds.has(Number(songId));
    },
    toggleLikeById: function (songId) {
      var sid = Number(songId);
      if (!sid) return;
      var body = new URLSearchParams({ song_id: String(sid), action: 'toggle' });
      fetch('api/likes.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (!data || !data.ok) {
            showNotice((data && data.error) ? data.error : 'Could not update liked song');
            return;
          }
          if (data.liked) likedSongIds.add(sid);
          else likedSongIds.delete(sid);
          if (currentSong && Number(currentSong.id) === sid) {
            updateHeartUI(true);
          }
          showNotice(data.message || (data.liked ? 'Added to Liked Songs' : 'Removed from Liked Songs'));
          window.dispatchEvent(new CustomEvent('musicspot:likes-changed', {
            detail: { songId: sid, liked: Boolean(data.liked), count: data.count }
          }));
        })
        .catch(function () {
          showNotice('Could not update liked song');
        });
    },
    getAudioState: function () {
      return {
        songId: currentSong ? Number(currentSong.id) : 0,
        paused: audio.paused,
        currentTime: audio.currentTime || 0,
        duration: (isFinite(audio.duration) && audio.duration > 0) ? audio.duration : (currentSong ? Number(currentSong.duration) || 0 : 0)
      };
    },
    setSongs: function (list) {
      if (Array.isArray(list)) {
        songs = list;
      }
    },
    showNotice: showNotice,
    getCurrentSong: function () { return currentSong; }
  };

  fetchLikedIds();

  // Audio element events
  audio.addEventListener('loadedmetadata', function () {
    if (dDuration) dDuration.textContent = formatTime(audio.duration);
    if (pendingSeekTime > 0 && pendingSeekTime < audio.duration) {
      audio.currentTime = pendingSeekTime;
      pendingSeekTime = 0;
    }
  });

  audio.addEventListener('timeupdate', function () {
    if (!isFinite(audio.duration) || audio.duration <= 0) return;
    var pct = (audio.currentTime / audio.duration) * 100;
    if (dProgress) dProgress.style.width = pct + '%';
    if (mProgress) mProgress.style.width = pct + '%';
    if (dCurrent) dCurrent.textContent = formatTime(audio.currentTime);
    if (dDuration) dDuration.textContent = formatTime(audio.duration);
    emitPlaybackState();
  });

  audio.addEventListener('play', function () { updatePlayIcons(true); emitPlaybackState(); });
  audio.addEventListener('pause', function () { updatePlayIcons(false); emitPlaybackState(); });
  audio.addEventListener('ended', function () { playNext(true); emitPlaybackState(); });

  // Save playback position periodically and when leaving the page
  setInterval(function () {
    if (currentSong && !audio.paused) saveState();
  }, 2000);
  window.addEventListener('beforeunload', saveState);

  // Restore saved state when page loads
  var saved = loadState();
  if (saved) {
    if (typeof saved.volume === 'number') {
      var v = Math.max(0, Math.min(1, saved.volume));
      audio.volume = v;
      if (v > 0) lastVolume = v;
    } else {
      audio.volume = 0.75;
    }
    shuffleOn = Boolean(saved.shuffle);
    repeatMode = (saved.repeat === 'all' || saved.repeat === 'one') ? saved.repeat : 'off';
    updateVolumeUI();
    updateModeIcons();

    if (saved.song) {
      // Load without auto-play so browsers do not block resume after navigation
      loadSong(saved.song, false, Number(saved.time) || 0);
      if (dCurrent) dCurrent.textContent = formatTime(Number(saved.time) || 0);
    }
  } else {
    audio.volume = 0.75;
    updateVolumeUI();
    updateModeIcons();
  }
});
