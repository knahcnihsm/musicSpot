// musicSpot Player - Beginner-friendly HTML5 Audio Controller
document.addEventListener('DOMContentLoaded', function () {
  var audio = document.getElementById('audio-player');
  if (!audio) return;

  // Keys used to save player state in localStorage
  var STORAGE_KEY = 'musicspot_player_state';
  var CUSTOM_QUEUE_KEY = 'musicspot_custom_queue';
  var AUTOPLAY_KEY = 'musicspot_autoplay_song';
  var currentUserId = (document.body && document.body.getAttribute('data-user-id')) || '0';
  var PERSONAL_QUEUE_KEY = 'musicspot_personal_queue_' + currentUserId;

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

  // Load songs from the current page (only present on index.php / mood.php)
  var songs = [];
  var pageSongsList = [];
  var dataEl = document.getElementById('page-songs-data');
  if (dataEl) {
    try {
      songs = JSON.parse(dataEl.textContent) || [];
      pageSongsList = songs.slice();
    } catch (e) {
      songs = [];
      pageSongsList = [];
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
  // Queue tracking: 'library' uses the whole library (api/library.php), 'custom' keeps page/playlist queue
  var queueSource = 'custom';
  var librarySongs = null;
  var libraryPromise = null;
  var shufflePlayedIds = [];
  var upNextQueue = []; // Personal Up Next queue (per user ID in localStorage)
  var lastPlaybackReason = '';

  // Load/save personal Up Next queue per user ID
  function loadPersonalQueue() {
    try {
      var raw = localStorage.getItem(PERSONAL_QUEUE_KEY);
      var parsed = raw ? JSON.parse(raw) : null;
      return Array.isArray(parsed) ? parsed : [];
    } catch (e) {
      return [];
    }
  }

  function savePersonalQueue() {
    try {
      localStorage.setItem(PERSONAL_QUEUE_KEY, JSON.stringify(upNextQueue));
    } catch (e) {
      // Ignore storage errors
    }
    window.dispatchEvent(new CustomEvent('musicspot:queue-changed', {
      detail: { queue: upNextQueue.slice() }
    }));
  }

  upNextQueue = loadPersonalQueue();
  // Optional callbacks set ONLY while inside a Group Listening room (null everywhere else)
  var roomHandler = null;
  var roomQueueHandler = null;
  var applyingFromRoom = false;

  // Fetch the full library once from api/library.php and cache it in memory
  function ensureLibraryLoaded() {
    if (Array.isArray(librarySongs) && librarySongs.length > 0) {
      return Promise.resolve(librarySongs);
    }
    if (libraryPromise) {
      return libraryPromise;
    }
    libraryPromise = fetch('api/library.php')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        libraryPromise = null;
        if (data && data.ok && Array.isArray(data.songs)) {
          librarySongs = data.songs;
          if (queueSource === 'library') {
            songs = librarySongs;
            if (currentSong) {
              currentIndex = songs.findIndex(function (item) {
                return Number(item.id) === Number(currentSong.id);
              });
            }
          }
          return librarySongs;
        }
        return [];
      })
      .catch(function () {
        libraryPromise = null;
        return [];
      });
    return libraryPromise;
  }

  // Mark a song ID as played in the current shuffle cycle
  function markShufflePlayed(songId) {
    var sid = Number(songId);
    if (!sid) return;
    if (shufflePlayedIds.indexOf(sid) === -1) {
      shufflePlayedIds.push(sid);
    }
  }

  // Pick a random index from songs that has not played yet in this shuffle cycle
  function pickNextShuffleIndex() {
    if (songs.length === 0) return -1;
    if (songs.length === 1) return 0;

    var curId = currentSong ? Number(currentSong.id) : 0;
    var unplayed = [];
    for (var i = 0; i < songs.length; i++) {
      var sid = Number(songs[i].id);
      if (shufflePlayedIds.indexOf(sid) === -1 && sid !== curId) {
        unplayed.push(i);
      }
    }

    // All songs played -> start a fresh cycle without repeating the current song immediately
    if (unplayed.length === 0) {
      shufflePlayedIds = curId ? [curId] : [];
      for (var j = 0; j < songs.length; j++) {
        if (Number(songs[j].id) !== curId) {
          unplayed.push(j);
        }
      }
    }

    var pick = unplayed[Math.floor(Math.random() * unplayed.length)];
    if (songs[pick]) {
      markShufflePlayed(songs[pick].id);
    }
    return pick;
  }

  // Save a custom queue (playlists, mood, friend profile) so it persists across pages
  function saveCustomQueue(list) {
    try {
      if (Array.isArray(list) && list.length > 0 && list.length <= 200) {
        localStorage.setItem(CUSTOM_QUEUE_KEY, JSON.stringify(list));
      } else {
        localStorage.removeItem(CUSTOM_QUEUE_KEY);
      }
    } catch (e) {
      // Ignore storage quota errors
    }
  }

  function loadCustomQueue() {
    try {
      var raw = localStorage.getItem(CUSTOM_QUEUE_KEY);
      var parsed = raw ? JSON.parse(raw) : null;
      return Array.isArray(parsed) ? parsed : [];
    } catch (e) {
      return [];
    }
  }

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

  // Save current song, position, volume, shuffle, repeat, and queue info in localStorage
  function saveState(overrideTime) {
    var pos = (typeof overrideTime === 'number' && isFinite(overrideTime) && overrideTime >= 0)
      ? overrideTime
      : (audio.currentTime || 0);
    var state = {
      song: currentSong,
      time: pos,
      volume: audio.muted ? 0 : audio.volume,
      shuffle: shuffleOn,
      repeat: repeatMode,
      queueSource: queueSource,
      shufflePlayedIds: shufflePlayedIds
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

  // Single function updating footer, song rows, search results, and sidebar play/pause buttons together
  function updatePlayIcons(isPlaying) {
    var active = Boolean(isPlaying && currentSong);
    var activeId = currentSong ? Number(currentSong.id) : 0;
    var iconClass = active ? 'bi bi-pause-fill' : 'bi bi-play-fill';
    if (dPlayIcon) dPlayIcon.className = iconClass;
    if (mPlayIcon) mPlayIcon.className = iconClass;

    var rowButtons = document.querySelectorAll('.js-row-play-btn, .js-play-song, .js-sidebar-play-btn');
    rowButtons.forEach(function (btn) {
      var sid = Number(btn.getAttribute('data-song-id') || 0);
      if (!sid) {
        var idxAttr = btn.getAttribute('data-song-index');
        if (idxAttr !== null) {
          var p = pageSongsList[Number(idxAttr)] || songs[Number(idxAttr)];
          if (p) sid = Number(p.id);
        } else {
          var parentRow = btn.closest('[data-song-id]');
          if (parentRow) sid = Number(parentRow.getAttribute('data-song-id') || 0);
        }
      }
      var isThisPlaying = active && activeId > 0 && sid === activeId;
      var icon = btn.querySelector('i');
      if (icon) {
        icon.className = isThisPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill';
      }
      btn.classList.toggle('is-playing', isThisPlaying);
      btn.setAttribute('aria-pressed', isThisPlaying ? 'true' : 'false');
      var songTitle = btn.getAttribute('data-song-title') || '';
      btn.setAttribute('aria-label', (isThisPlaying ? 'Pause' : 'Play') + (songTitle ? ' ' + songTitle : ''));
      btn.title = isThisPlaying ? 'Pause' : 'Play';
    });
  }

  // Build a round icon-only play/pause button wired to toggle play/pause (never navigates)
  function createRowPlayButton(song, onSelectNew) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ms-row-play-btn js-row-play-btn';
    btn.setAttribute('data-song-id', String(song.id));
    btn.setAttribute('data-song-title', song.title || '');
    btn.setAttribute('aria-label', 'Play ' + (song.title || 'song'));
    var icon = document.createElement('i');
    icon.className = 'bi bi-play-fill';
    btn.appendChild(icon);
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (currentSong && Number(currentSong.id) === Number(song.id)) {
        togglePlay();
      } else if (typeof onSelectNew === 'function') {
        onSelectNew(song);
      } else {
        loadSong(song, true, 0);
      }
    });
    return btn;
  }

  // Handle clicking a song row body: play/keep song, save state & queue, and open song-details.php
  // Inside a group room, queues the song and stays on the current page.
  function openSongFromRow(song, queueList, mode) {
    if (!song || !song.id) return;
    if (isRoomActive()) {
      window.musicSpotRoom.queueAdd([Number(song.id)], 'end');
      return;
    }

    var isSameSong = Boolean(currentSong && Number(currentSong.id) === Number(song.id));
    var detailsUrl = 'song-details.php?id=' + encodeURIComponent(song.id);

    if (isSameSong) {
      // Keep the current song and position without restarting
      var wasPlaying = !audio.paused;
      if (mode === 'library' && queueSource !== 'library') {
        queueSource = 'library';
        saveCustomQueue([]);
      }
      saveState();
      try {
        if (wasPlaying) sessionStorage.setItem(AUTOPLAY_KEY, String(song.id));
        else sessionStorage.removeItem(AUTOPLAY_KEY);
      } catch (e) {}
      window.location.href = detailsUrl;
      return;
    }

    // Switching to a different song: save queue + state + autoplay intent before navigating
    if (mode === 'library') {
      if (queueSource !== 'library') shufflePlayedIds = [];
      queueSource = 'library';
      saveCustomQueue([]);
    } else if (Array.isArray(queueList)) {
      queueSource = 'custom';
      songs = queueList;
      shufflePlayedIds = [];
      saveCustomQueue(queueList);
    }

    currentSong = song;
    currentIndex = songs.findIndex(function (item) {
      return Number(item.id) === Number(song.id);
    });
    saveState(0);
    recordPlay(song.id);
    try {
      sessionStorage.setItem(AUTOPLAY_KEY, String(song.id));
    } catch (e) {}
    window.location.href = detailsUrl;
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
  function updateFooterUI(song, reason) {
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
    // Keep Back button intact on song-details.php even when the footer song changes
    if (dDetails && dDetails.getAttribute('data-mode') !== 'back') {
      dDetails.setAttribute('href', detailsUrl);
    }
    if (dSongLink) dSongLink.setAttribute('href', detailsUrl);
    if (mDetails && mDetails.getAttribute('data-mode') !== 'back') {
      mDetails.setAttribute('href', detailsUrl);
    }
    if (mSongLink) mSongLink.setAttribute('href', detailsUrl);
    updateHeartUI(false);
    highlightActiveRow();
    emitPlaybackState(reason || 'load');
  }

  // Broadcast playback state so pages like Song Details stay in sync
  function emitPlaybackState(reason) {
    if (reason) lastPlaybackReason = reason;
    window.dispatchEvent(new CustomEvent('musicspot:playback-changed', {
      detail: {
        songId: currentSong ? Number(currentSong.id) : 0,
        song: currentSong || null,
        paused: audio.paused,
        currentTime: audio.currentTime || 0,
        duration: (isFinite(audio.duration) && audio.duration > 0) ? audio.duration : (currentSong ? Number(currentSong.duration) || 0 : 0),
        reason: reason || ''
      }
    }));
  }

  // Broadcast shuffle & repeat changes for the Now Playing page
  function emitModesState() {
    window.dispatchEvent(new CustomEvent('musicspot:modes-changed', {
      detail: {
        shuffle: shuffleOn,
        repeat: repeatMode
      }
    }));
  }

  // Broadcast volume & mute changes for the Now Playing page
  function emitVolumeState() {
    window.dispatchEvent(new CustomEvent('musicspot:volume-changed', {
      detail: {
        volume: audio.volume,
        muted: audio.muted
      }
    }));
  }

  // Update shuffle and repeat button colors
  function updateModeIcons() {
    if (dShuffle) {
      dShuffle.style.color = shuffleOn ? 'var(--accent)' : '';
    }
    if (dRepeat) {
      if (repeatMode === 'off') {
        dRepeat.className = 'bi bi-repeat sm';
        dRepeat.style.color = '';
      } else if (repeatMode === 'all') {
        dRepeat.className = 'bi bi-repeat sm';
        dRepeat.style.color = 'var(--accent)';
      } else {
        dRepeat.className = 'bi bi-repeat-1 sm';
        dRepeat.style.color = 'var(--accent)';
      }
    }
    emitModesState();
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
    emitVolumeState();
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
  function loadSong(song, autoPlay, startTime, bypassRoomQueue, reason) {
    if (!song || !song.audio_url) return;

    // While inside a room, clicking any song adds it to the shared room queue instead of playing locally
    if (autoPlay && roomQueueHandler && !applyingFromRoom && !bypassRoomQueue) {
      roomQueueHandler([Number(song.id)]);
      return;
    }

    currentSong = song;

    // Match the index inside the current queue
    currentIndex = songs.findIndex(function (item) {
      return Number(item.id) === Number(song.id);
    });
    if (shuffleOn && !bypassRoomQueue) {
      markShufflePlayed(song.id);
    }

    pendingSeekTime = startTime > 0 ? startTime : 0;
    audio.src = song.audio_url;
    audio.load();
    updateFooterUI(song, reason || 'load');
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
      if (roomHandler && !applyingFromRoom) {
        roomHandler({
          type: 'play',
          song: currentSong,
          position: audio.currentTime || 0,
          isPlaying: true
        });
      }
      audio.play().then(function () {
        updatePlayIcons(true);
      }).catch(function () {
        updatePlayIcons(false);
      });
    } else {
      audio.pause();
      updatePlayIcons(false);
      saveState();
      if (roomHandler && !applyingFromRoom) {
        roomHandler({
          type: 'pause',
          song: currentSong,
          position: audio.currentTime || 0,
          isPlaying: false
        });
      }
    }
  }

  // Play a song from Dashboard All Songs or search results using the full library queue
  function playFromLibrary(song) {
    if (!song) return;
    // While inside a room, queue the song instead of changing local queue
    if (roomQueueHandler && !applyingFromRoom) {
      roomQueueHandler([Number(song.id)]);
      return;
    }

    if (queueSource !== 'library') {
      shufflePlayedIds = [];
    }
    queueSource = 'library';
    saveCustomQueue([]);

    if (Array.isArray(librarySongs) && librarySongs.length > 0) {
      songs = librarySongs;
    }

    loadSong(song, true, 0);

    // Fetch full library in background if not cached yet so Next/Prev/Shuffle use every song
    if (!Array.isArray(librarySongs) || librarySongs.length === 0) {
      ensureLibraryLoaded();
    }
  }

  // Play previous song (or restart if past 3 seconds)
  function playPrevious() {
    if (!currentSong) return;
    if (audio.currentTime > 3) {
      audio.currentTime = 0;
      saveState();
      if (roomHandler && !applyingFromRoom) {
        roomHandler({
          type: 'seek',
          song: currentSong,
          position: 0,
          isPlaying: !audio.paused
        });
      }
      return;
    }

    // If using the full library queue and it hasn't loaded on this page yet, fetch it first
    if (!roomHandler && queueSource === 'library' && (!Array.isArray(librarySongs) || librarySongs.length === 0)) {
      ensureLibraryLoaded().then(function (lib) {
        if (lib.length > 0) {
          songs = lib;
          currentIndex = songs.findIndex(function (item) {
            return Number(item.id) === Number(currentSong.id);
          });
          playPrevious();
        }
      });
      return;
    }

    if (songs.length === 0) {
      audio.currentTime = 0;
      saveState();
      if (roomHandler && !applyingFromRoom) {
        roomHandler({
          type: 'seek',
          song: currentSong,
          position: 0,
          isPlaying: !audio.paused
        });
      }
      return;
    }

    var prevIndex = currentIndex <= 0 ? songs.length - 1 : currentIndex - 1;
    var target = songs[prevIndex];
    loadSong(target, true, 0, true);
    if (roomHandler && !applyingFromRoom) {
      roomHandler({
        type: 'prev',
        song: target,
        position: 0,
        isPlaying: true
      });
    }
  }

  // Play next song (handles non-repeating shuffle and repeat modes)
  function playNext(fromEnded) {
    if (!currentSong) {
      if (songs.length > 0) loadSong(songs[0], true, 0);
      return;
    }

    // When inside a room, let the room's shared queue handle Next and track end
    if (roomHandler && !applyingFromRoom) {
      roomHandler({
        type: fromEnded ? 'ended' : 'next',
        song: currentSong,
        position: 0,
        isPlaying: false
      });
      return;
    }

    if (fromEnded && repeatMode === 'one') {
      audio.currentTime = 0;
      audio.play().catch(function () {});
      return;
    }

    // Play songs from the personal Up Next queue FIRST (remove each as it plays)
    if (upNextQueue.length > 0) {
      var nextQueued = upNextQueue.shift();
      savePersonalQueue();
      if (nextQueued) {
        loadSong(nextQueued, true, 0, true);
        return;
      }
    }

    // If using the full library queue and it hasn't loaded on this page yet, fetch it first
    if (queueSource === 'library' && (!Array.isArray(librarySongs) || librarySongs.length === 0)) {
      ensureLibraryLoaded().then(function (lib) {
        if (lib.length > 0) {
          songs = lib;
          currentIndex = songs.findIndex(function (item) {
            return Number(item.id) === Number(currentSong.id);
          });
          playNext(fromEnded);
        }
      });
      return;
    }

    if (songs.length === 0) {
      audio.currentTime = 0;
      updatePlayIcons(false);
      return;
    }

    var nextIndex;
    if (shuffleOn && songs.length > 1) {
      nextIndex = pickNextShuffleIndex();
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
    var nextSong = songs[nextIndex];
    loadSong(nextSong, true, 0);
    if (roomHandler && !applyingFromRoom) {
      roomHandler({
        type: 'next',
        song: nextSong,
        position: 0,
        isPlaying: true
      });
    }
  }

  // Seek when clicking on desktop or mobile progress bar
  function handleSeek(barEl, event) {
    if (!barEl || !isFinite(audio.duration) || audio.duration <= 0) return;
    var rect = barEl.getBoundingClientRect();
    var ratio = (event.clientX - rect.left) / rect.width;
    ratio = Math.max(0, Math.min(1, ratio));
    var newTime = ratio * audio.duration;
    audio.currentTime = newTime;
    saveState();
    if (roomHandler && !applyingFromRoom && currentSong) {
      roomHandler({
        type: 'seek',
        song: currentSong,
        position: newTime,
        isPlaying: !audio.paused
      });
    }
  }

  // Button listeners: Play/Pause buttons on index.php (All Songs -> full library queue)
  document.querySelectorAll('.js-play-song').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var idx = Number(btn.getAttribute('data-song-index'));
      var picked = pageSongsList[idx] || songs[idx];
      if (!picked) return;
      if (currentSong && Number(currentSong.id) === Number(picked.id)) {
        togglePlay();
      } else {
        playFromLibrary(picked);
      }
    });
  });

  // Make clicking anywhere on a Dashboard All Songs row body play & open Song Details
  document.querySelectorAll('#song-list .js-song-row').forEach(function (row) {
    row.style.cursor = 'pointer';
    row.addEventListener('click', function (e) {
      if (e.target.closest('button, a, i[role="button"], .ms-more-btn, #ms-song-menu')) return;
      var id = Number(row.getAttribute('data-song-id'));
      var picked = pageSongsList.find(function (item) { return Number(item.id) === id; });
      if (picked) {
        openSongFromRow(picked, null, 'library');
      } else if (id) {
        window.location.href = 'song-details.php?id=' + encodeURIComponent(id);
      }
    });
  });

  // Click or keyboard Enter/Space on sidebar, friend-profile, or compatibility song rows
  function openSidebarSong(row) {
    var id = row.getAttribute('data-song-id');
    var song = id ? sidebarSongs[String(id)] : null;
    if (song) {
      openSongFromRow(song, null, 'keep');
    }
  }

  document.querySelectorAll('.js-sidebar-play').forEach(function (row) {
    if (row.classList.contains('js-artist-item')) return;
    row.style.cursor = 'pointer';
    row.addEventListener('click', function (e) {
      if (e.target.closest('button, a, i[role="button"], .ms-more-btn, #ms-song-menu')) return;
      openSidebarSong(row);
    });
    row.addEventListener('keydown', function (e) {
      if (e.target.closest('button, a')) return;
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        openSidebarSong(row);
      }
    });
  });

  document.querySelectorAll('.js-sidebar-play-btn').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var id = btn.getAttribute('data-song-id');
      if (!id) {
        var row = btn.closest('[data-song-id]');
        if (row) id = row.getAttribute('data-song-id');
      }
      var song = id ? sidebarSongs[String(id)] : null;
      if (!song) return;
      if (currentSong && Number(currentSong.id) === Number(song.id)) {
        togglePlay();
      } else {
        loadSong(song, true, 0);
      }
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

      var playBtn = createRowPlayButton(song, function (s) {
        playFromLibrary(s);
      });

      row.style.cursor = 'pointer';
      row.addEventListener('click', function (e) {
        if (e.target.closest('button, a, i[role="button"], .ms-more-btn, #ms-song-menu')) return;
        openSongFromRow(song, null, 'library');
      });

      end.appendChild(dur);
      end.appendChild(playBtn);
      if (window.musicSpotMenu && typeof window.musicSpotMenu.createButton === 'function') {
        end.appendChild(window.musicSpotMenu.createButton(song));
      }
      row.appendChild(main);
      row.appendChild(end);
      searchResults.appendChild(row);
    });
    updatePlayIcons(!audio.paused);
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
      if (shuffleOn) {
        shufflePlayedIds = currentSong ? [Number(currentSong.id)] : [];
      } else {
        shufflePlayedIds = [];
      }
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

  // ------------------------------------------------------------------
  // Footer Queue Popup (shows personal queue, or room queue in a room)
  // ------------------------------------------------------------------
  var queuePopupEl = null;

  function isRoomActive() {
    return Boolean(window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive());
  }

  function closeQueuePopup() {
    if (queuePopupEl) queuePopupEl.classList.add('d-none');
  }

  function makeQueueRow(song, coverUrl, titleText, artistText, onPlay, onRemove) {
    var row = document.createElement('div');
    row.className = 'pl-queue-row';

    var left = document.createElement('button');
    left.type = 'button';
    left.className = 'pl-queue-main';
    var cv = document.createElement('span');
    cv.className = coverUrl ? 'cv cv40 flex-shrink-0' : 'cv cv40 a flex-shrink-0';
    if (coverUrl) {
      cv.style.backgroundImage = 'url("' + coverUrl.replace(/"/g, '\\"') + '")';
      cv.style.backgroundSize = 'cover';
      cv.style.backgroundPosition = 'center';
    }
    var txt = document.createElement('div');
    txt.style.minWidth = '0';
    txt.style.flex = '1';
    var t = document.createElement('div');
    t.className = 's-title text-truncate';
    t.style.fontSize = '13px';
    t.textContent = titleText || '';
    var a = document.createElement('div');
    a.className = 's-sub text-truncate';
    a.textContent = artistText || '';
    txt.appendChild(t);
    txt.appendChild(a);
    left.appendChild(cv);
    left.appendChild(txt);
    if (typeof onPlay === 'function') {
      left.addEventListener('click', onPlay);
    }
    row.appendChild(left);

    if (typeof onRemove === 'function') {
      var rm = document.createElement('button');
      rm.type = 'button';
      rm.className = 'pl-queue-remove';
      rm.setAttribute('aria-label', 'Remove from queue');
      rm.textContent = '\u2715';
      rm.addEventListener('click', function (e) {
        e.stopPropagation();
        onRemove();
      });
      row.appendChild(rm);
    }
    return row;
  }

  function renderQueuePopup() {
    if (!queuePopupEl || queuePopupEl.classList.contains('d-none')) return;
    queuePopupEl.textContent = '';

    var inRoom = isRoomActive();
    var roomState = inRoom ? window.musicSpotRoom.getState() : null;
    var activeSong = inRoom
      ? (roomState && roomState.playback ? roomState.playback.song : null)
      : currentSong;
    queuePopupEl.setAttribute('data-now-id', activeSong ? String(activeSong.id) : '0');
    var list = inRoom
      ? (roomState && Array.isArray(roomState.queue) ? roomState.queue : [])
      : upNextQueue;

    // Header
    var head = document.createElement('div');
    head.className = 'd-flex align-items-center justify-content-between pb-2 mb-2 border-bottom';
    head.style.borderColor = 'var(--line)';
    var heading = document.createElement('div');
    heading.className = 'fw-semibold';
    heading.style.fontSize = '14px';
    heading.textContent = inRoom ? 'Room Queue' : 'Queue';
    head.appendChild(heading);

    if (!inRoom && list.length > 0) {
      var clearBtn = document.createElement('button');
      clearBtn.type = 'button';
      clearBtn.className = 'notif-mark-all';
      clearBtn.textContent = 'Clear';
      clearBtn.addEventListener('click', function () {
        upNextQueue = [];
        savePersonalQueue();
      });
      head.appendChild(clearBtn);
    } else {
      var xBtn = document.createElement('button');
      xBtn.type = 'button';
      xBtn.className = 'pl-queue-remove';
      xBtn.setAttribute('aria-label', 'Close queue');
      xBtn.textContent = '\u2715';
      xBtn.addEventListener('click', closeQueuePopup);
      head.appendChild(xBtn);
    }
    queuePopupEl.appendChild(head);

    // Now playing
    var npLabel = document.createElement('div');
    npLabel.className = 'mono muted mb-1';
    npLabel.style.fontSize = '10px';
    npLabel.textContent = 'NOW PLAYING';
    queuePopupEl.appendChild(npLabel);

    if (activeSong) {
      queuePopupEl.appendChild(
        makeQueueRow(activeSong, activeSong.cover_url || '', activeSong.title, activeSong.artist, null, null)
      );
    } else {
      var noSong = document.createElement('div');
      noSong.className = 's-sub mb-2';
      noSong.textContent = 'Nothing playing right now.';
      queuePopupEl.appendChild(noSong);
    }

    // Up next
    var upLabel = document.createElement('div');
    upLabel.className = 'mono muted mt-2 mb-1';
    upLabel.style.fontSize = '10px';
    upLabel.textContent = 'UP NEXT (' + list.length + ')';
    queuePopupEl.appendChild(upLabel);

    var listWrap = document.createElement('div');
    listWrap.className = 'pl-queue-list';
    if (list.length === 0) {
      var empty = document.createElement('div');
      empty.className = 's-sub py-2';
      empty.textContent = 'No songs in queue.';
      listWrap.appendChild(empty);
    } else {
      list.forEach(function (item, idx) {
        if (inRoom) {
          listWrap.appendChild(
            makeQueueRow(
              item,
              item.cover_url || '',
              item.title,
              item.artist,
              function () { window.musicSpotRoom.queuePlay(item.id); },
              function () { window.musicSpotRoom.queueRemove(item.id); }
            )
          );
        } else {
          listWrap.appendChild(
            makeQueueRow(
              item,
              item.cover_url || '',
              item.title,
              item.artist,
              function () {
                var picked = upNextQueue.splice(idx, 1)[0];
                savePersonalQueue();
                if (picked) loadSong(picked, true, 0, true);
              },
              function () {
                upNextQueue.splice(idx, 1);
                savePersonalQueue();
              }
            )
          );
        }
      });
    }
    queuePopupEl.appendChild(listWrap);
  }

  // Helper to toggle the shared Queue popup (works from footer or Now Playing view)
  function toggleQueuePopup(e) {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }
    if (!queuePopupEl) {
      queuePopupEl = document.createElement('div');
      queuePopupEl.id = 'pl-queue-popup';
      queuePopupEl.className = 'pl-queue-popup d-none';
      queuePopupEl.setAttribute('role', 'dialog');
      queuePopupEl.setAttribute('aria-label', 'Queue');
      queuePopupEl.addEventListener('click', function (ev) { ev.stopPropagation(); });
      document.body.appendChild(queuePopupEl);
    }
    var opening = queuePopupEl.classList.contains('d-none');
    queuePopupEl.classList.toggle('d-none', !opening);
    if (opening) {
      renderQueuePopup();
    }
  }

  if (dQueue) {
    dQueue.addEventListener('click', toggleQueuePopup);
  }

  document.addEventListener('click', closeQueuePopup);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeQueuePopup();
  });
  window.addEventListener('musicspot:queue-changed', renderQueuePopup);
  window.addEventListener('musicspot:room-state', renderQueuePopup);
  window.addEventListener('musicspot:playback-changed', function () {
    // Only re-render when song changes (not every timeupdate frame)
    if (queuePopupEl && !queuePopupEl.classList.contains('d-none')) {
      var renderedId = Number(queuePopupEl.getAttribute('data-now-id') || 0);
      var curId = currentSong ? Number(currentSong.id) : 0;
      if (renderedId !== curId) {
        queuePopupEl.setAttribute('data-now-id', String(curId));
        renderQueuePopup();
      }
    }
  });

  // Gracefully handle Song Details links (or Back chevron on song-details.php)
  function bindDetailsLink(el) {
    if (!el) return;
    el.addEventListener('click', function (e) {
      if (el.getAttribute('data-mode') === 'back') {
        e.preventDefault();
        var cameFromMusicSpot = false;
        if (document.referrer) {
          try {
            var refUrl = new URL(document.referrer);
            var appBase = new URL('.', window.location.href).pathname;
            cameFromMusicSpot = (
              refUrl.origin === window.location.origin &&
              refUrl.pathname.indexOf(appBase) === 0 &&
              window.history.length > 1
            );
          } catch (err) {
            cameFromMusicSpot = false;
          }
        }
        if (cameFromMusicSpot) {
          window.history.back();
        } else {
          window.location.href = 'index.php';
        }
        return;
      }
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

  // Toggle shuffle & repeat helpers
  function toggleShuffleMode() {
    shuffleOn = !shuffleOn;
    if (shuffleOn) {
      shufflePlayedIds = currentSong ? [Number(currentSong.id)] : [];
    } else {
      shufflePlayedIds = [];
    }
    updateModeIcons();
    saveState();
  }

  function cycleRepeatMode() {
    if (repeatMode === 'off') repeatMode = 'all';
    else if (repeatMode === 'all') repeatMode = 'one';
    else repeatMode = 'off';
    updateModeIcons();
    saveState();
  }

  function setVolumeRatio(ratio) {
    var r = Math.max(0, Math.min(1, Number(ratio) || 0));
    audio.muted = false;
    audio.volume = r;
    if (r > 0) lastVolume = r;
    updateVolumeUI();
    saveState();
  }

  function toggleMuteAudio() {
    if (audio.muted || audio.volume === 0) {
      audio.muted = false;
      audio.volume = lastVolume > 0 ? lastVolume : 0.75;
    } else {
      lastVolume = audio.volume;
      audio.muted = true;
    }
    updateVolumeUI();
    saveState();
  }

  function seekToRatio(ratio) {
    if (!isFinite(audio.duration) || audio.duration <= 0) return;
    var r = Math.max(0, Math.min(1, Number(ratio) || 0));
    var newTime = r * audio.duration;
    audio.currentTime = newTime;
    saveState();
    emitPlaybackState('seek');
    if (roomHandler && !applyingFromRoom && currentSong) {
      roomHandler({
        type: 'seek',
        song: currentSong,
        position: newTime,
        isPlaying: !audio.paused
      });
    }
  }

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
    togglePlay: togglePlay,
    playPrev: playPrevious,
    playNext: function () { playNext(false); },
    toggleShuffle: toggleShuffleMode,
    cycleRepeat: cycleRepeatMode,
    getModes: function () { return { shuffle: shuffleOn, repeat: repeatMode }; },
    seekToRatio: seekToRatio,
    setVolumeRatio: setVolumeRatio,
    toggleMute: toggleMuteAudio,
    getVolumeState: function () { return { volume: audio.volume, muted: audio.muted }; },
    toggleQueuePopup: toggleQueuePopup,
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
        song: currentSong || null,
        paused: audio.paused,
        currentTime: audio.currentTime || 0,
        duration: (isFinite(audio.duration) && audio.duration > 0) ? audio.duration : (currentSong ? Number(currentSong.duration) || 0 : 0),
        reason: lastPlaybackReason
      };
    },
    setSongs: function (list) {
      if (Array.isArray(list)) {
        queueSource = 'custom';
        songs = list;
        shufflePlayedIds = [];
        saveCustomQueue(list);
        saveState();
      }
    },
    // Attach or detach Group Listening sync handler (null outside rooms)
    setRoomHandler: function (handler) {
      roomHandler = typeof handler === 'function' ? handler : null;
    },
    setRoomQueueHandler: function (handler) {
      roomQueueHandler = typeof handler === 'function' ? handler : null;
    },
    // Apply playback state received from the room server WITHOUT triggering roomHandler
    applyRemoteState: function (song, positionSec, isPlaying, forceSeek) {
      applyingFromRoom = true;
      var targetPos = Math.max(0, Number(positionSec) || 0);

      if (!song || !song.audio_url) {
        audio.pause();
        updatePlayIcons(false);
        applyingFromRoom = false;
        return Promise.resolve({ blocked: false });
      }

      var songChanged = (!currentSong || Number(currentSong.id) !== Number(song.id));
      if (songChanged) {
        currentSong = song;
        currentIndex = songs.findIndex(function (item) {
          return Number(item.id) === Number(song.id);
        });
        pendingSeekTime = targetPos;
        audio.src = song.audio_url;
        audio.load();
        updateFooterUI(song, 'remote');
        if (dCurrent) dCurrent.textContent = formatTime(targetPos);
      } else if (audio.readyState >= 1) {
        var drift = Math.abs((audio.currentTime || 0) - targetPos);
        if (forceSeek || drift > 2) {
          var clamped = (isFinite(audio.duration) && audio.duration > 0)
            ? Math.min(targetPos, audio.duration)
            : targetPos;
          audio.currentTime = clamped;
          if (dCurrent) dCurrent.textContent = formatTime(clamped);
        }
      } else {
        pendingSeekTime = targetPos;
      }

      if (isPlaying) {
        var playPromise = audio.play();
        applyingFromRoom = false;
        return playPromise.then(function () {
          updatePlayIcons(true);
          if (songChanged) recordPlay(song.id);
          return { blocked: false };
        }).catch(function () {
          updatePlayIcons(false);
          return { blocked: true };
        });
      }

      audio.pause();
      updatePlayIcons(false);
      applyingFromRoom = false;
      return Promise.resolve({ blocked: false });
    },
    showNotice: showNotice,
    getQueue: function () { return upNextQueue.slice(); },
    addToQueue: function (song) {
      if (!song || !song.id) return;
      if (isRoomActive()) {
        window.musicSpotRoom.queueAdd([Number(song.id)], 'end');
        return;
      }
      upNextQueue.push(song);
      savePersonalQueue();
      showNotice('Added to queue');
    },
    playNextInQueue: function (song) {
      if (!song || !song.id) return;
      if (isRoomActive()) {
        window.musicSpotRoom.queueAdd([Number(song.id)], 'first');
        return;
      }
      upNextQueue.unshift(song);
      savePersonalQueue();
      showNotice('Playing next');
    },
    removeFromQueue: function (index) {
      if (index >= 0 && index < upNextQueue.length) {
        upNextQueue.splice(index, 1);
        savePersonalQueue();
      }
    },
    clearQueue: function () {
      upNextQueue = [];
      savePersonalQueue();
    },
    getCurrentSong: function () { return currentSong; },
    syncRowPlayButtons: function () { updatePlayIcons(!audio.paused); },
    createRowPlayButton: createRowPlayButton,
    openSongFromRow: openSongFromRow
  };

  // Watch dynamically added song lists so their play/pause icons always stay in sync
  if (typeof MutationObserver !== 'undefined') {
    var iconSyncQueued = false;
    var rowObserver = new MutationObserver(function (mutations) {
      if (iconSyncQueued) return;
      for (var i = 0; i < mutations.length; i++) {
        var added = mutations[i].addedNodes;
        for (var j = 0; j < added.length; j++) {
          var node = added[j];
          if (node.nodeType === 1 && (
            (node.matches && node.matches('.js-row-play-btn, .js-play-song, .js-sidebar-play-btn')) ||
            (node.querySelector && node.querySelector('.js-row-play-btn, .js-play-song, .js-sidebar-play-btn'))
          )) {
            iconSyncQueued = true;
            requestAnimationFrame(function () {
              iconSyncQueued = false;
              updatePlayIcons(!audio.paused);
            });
            return;
          }
        }
      }
    });
    rowObserver.observe(document.body, { childList: true, subtree: true });
  }

  window.addEventListener('musicspot:room-state', function () {
    updatePlayIcons(!audio.paused);
  });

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

  // Restore saved state when page loads (skip solo restore if server says we are in a room)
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
    queueSource = saved.queueSource === 'library' ? 'library' : 'custom';
    shufflePlayedIds = Array.isArray(saved.shufflePlayedIds) ? saved.shufflePlayedIds.map(Number) : [];
    updateVolumeUI();
    updateModeIcons();

    if (queueSource === 'custom') {
      var savedCustom = loadCustomQueue();
      if (savedCustom.length > 0) {
        songs = savedCustom;
      }
    }

    if (saved.song) {
      var wantAutoplay = false;
      try {
        var autoId = sessionStorage.getItem(AUTOPLAY_KEY);
        if (autoId && Number(autoId) === Number(saved.song.id)) {
          wantAutoplay = true;
          sessionStorage.removeItem(AUTOPLAY_KEY);
        }
      } catch (e) {}

      // Load immediately; auto-play if navigated from a song row click
      loadSong(saved.song, false, Number(saved.time) || 0, true, wantAutoplay ? 'row-click' : 'restore');
      if (dCurrent) dCurrent.textContent = formatTime(Number(saved.time) || 0);

      if (wantAutoplay) {
        audio.play().then(function () {
          updatePlayIcons(true);
        }).catch(function () {
          updatePlayIcons(false);
          showNotice('Tap to play');
          window.dispatchEvent(new CustomEvent('musicspot:autoplay-blocked', {
            detail: { songId: Number(saved.song.id) }
          }));
        });
      }
    }

    // Re-load the full library queue in background after navigating to another page
    if (queueSource === 'library') {
      ensureLibraryLoaded();
    }
  } else {
    audio.volume = 0.75;
    updateVolumeUI();
    updateModeIcons();
  }
});
