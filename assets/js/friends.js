// musicSpot Friend Request System (vanilla JS + fetch)
document.addEventListener('DOMContentLoaded', function () {
  var tabs = document.querySelectorAll('.js-fr-tab');
  var panels = {
    friends: document.getElementById('tab-friends'),
    requests: document.getElementById('tab-requests'),
    find: document.getElementById('tab-find')
  };

  var alertBox = document.getElementById('friends-alert');
  var countFriends = document.getElementById('count-friends');
  var countRequests = document.getElementById('count-requests');
  var countReceived = document.getElementById('count-received');
  var countSent = document.getElementById('count-sent');
  var pendingBadge = document.getElementById('friends-pending-badge');
  var friendsModal = document.getElementById('friends-modal');
  var openFriendsModalBtn = document.getElementById('open-friends-modal-btn');
  var closeFriendsModalBtn = document.getElementById('friends-modal-close');

  var friendsList = document.getElementById('friends-list');
  var receivedList = document.getElementById('received-list');
  var sentList = document.getElementById('sent-list');
  var searchInput = document.getElementById('people-search-input');
  var searchList = document.getElementById('search-people-list');

  var searchTimer = null;
  var alertTimer = null;

  // Song Notes & Streak elements
  var notesRow = document.getElementById('friend-notes-row');
  var myStreakBadge = document.getElementById('my-note-streak-badge');

  // Create modal elements (live bubble preview)
  var fnModal = document.getElementById('friend-note-modal');
  var fnClose = document.getElementById('fn-modal-close');
  var fnCancel = document.getElementById('fn-cancel-btn');
  var fnSave = document.getElementById('fn-save-btn');
  var fnError = document.getElementById('fn-modal-error');
  var fnSearch = document.getElementById('fn-song-search');
  var fnResults = document.getElementById('fn-song-results');
  var fnText = document.getElementById('fn-note-text');
  var fnCharCount = document.getElementById('fn-char-count');
  var fnPreviewSong = document.getElementById('fn-preview-song');
  var fnPreviewArtist = document.getElementById('fn-preview-artist');
  var fnPreviewText = document.getElementById('fn-preview-text');
  var fnPreviewAvatar = document.getElementById('fn-preview-avatar');

  // Two-view right column elements (List view & 30s Waveform Clipper view)
  var fnViewList = document.getElementById('fn-view-list');
  var fnViewClipper = document.getElementById('fn-view-clipper');
  var fnSuggestionsLabel = document.getElementById('fn-suggestions-label');
  var fnChosenBar = document.getElementById('fn-chosen-bar');
  var fnChosenCover = document.getElementById('fn-chosen-cover');
  var fnChosenTitle = document.getElementById('fn-chosen-title');
  var fnChosenMeta = document.getElementById('fn-chosen-meta');

  var fnClipBack = document.getElementById('fn-clip-back');
  var fnClipFinished = document.getElementById('fn-clip-finished');
  var fnClipCover = document.getElementById('fn-clip-cover');
  var fnClipSongTitle = document.getElementById('fn-clip-song-title');
  var fnClipSongArtist = document.getElementById('fn-clip-song-artist');
  var fnClipPlayBtn = document.getElementById('fn-clip-play-btn');
  var fnClipPlayIcon = document.getElementById('fn-clip-play-icon');
  var fnClipPlayLabel = document.getElementById('fn-clip-play-label');
  var fnWaveViewport = document.getElementById('fn-wave-viewport');
  var fnWaveTrack = document.getElementById('fn-wave-track');
  var fnWaveWindow = document.getElementById('fn-wave-window');
  var fnBadge30 = document.getElementById('fn-badge-30');
  var fnClipRangeLabel = document.getElementById('fn-clip-range-label');
  var fnClipHint = document.getElementById('fn-clip-hint');
  var fnWholeWindow = document.getElementById('fn-whole-window');
  var fnWholePlayhead = document.getElementById('fn-whole-playhead');

  var recentModalSongs = [];
  var waveDragging = false;
  var waveDragStartX = 0;
  var waveDragStartOffset = 0;
  var waveOffsetX = 0;
  var waveMinOffset = 0;
  var waveMaxOffset = 0;
  var waveTrackWidth = 0;
  var waveWindowWidth = 0;
  var waveWindowLeft = 0;

  // Single Notes Honeycomb Overlay (big center CD + medium honeycomb CDs)
  var hcModal = document.getElementById('notes-honeycomb-modal');
  var hcCloseBtn = document.getElementById('hc-close-btn');
  var hcPanStage = document.getElementById('hc-pan-stage');
  var hcCluster = document.getElementById('hc-cluster');
  var hcCds = document.getElementById('hc-cds');
  var hcUi = document.getElementById('hc-ui');
  var hcNoteText = document.getElementById('hc-note-text');
  var hcProfileLink = document.getElementById('hc-profile-link');
  var hcAvatar = document.getElementById('hc-avatar');
  var hcPlayBtn = document.getElementById('hc-play-btn');
  var hcPlayIcon = document.getElementById('hc-play-icon');
  var hcPlayLabel = document.getElementById('hc-play-label');
  var hcSongTitle = document.getElementById('hc-song-title');
  var hcWave = document.getElementById('hc-wave');
  var hcProgress = document.getElementById('hc-progress');
  var hcLikeBtn = document.getElementById('hc-like-btn');
  var hcLikeIcon = document.getElementById('hc-like-icon');
  var hcLikeCount = document.getElementById('hc-like-count');
  var hcOwnerActions = document.getElementById('hc-owner-actions');
  var hcNewBtn = document.getElementById('hc-new-btn');
  var hcDeleteBtn = document.getElementById('hc-delete-btn');
  var hcSheetPanel = document.getElementById('hc-sheet-panel');
  var hcSheetClose = document.getElementById('hc-sheet-close');
  var hcSheetTitle = document.getElementById('hc-sheet-title');
  var hcSheetList = document.getElementById('hc-sheet-list');
  var hcSheetError = document.getElementById('hc-sheet-error');

  // Honeycomb runtime state
  var HC_SWAP_MS = 500;
  var allActiveNotes = [];
  var hcCenterNoteId = 0;
  var hcSlotMap = [];      // noteId per honeycomb lattice slot
  var hcSlotCoords = [];   // { x, y } per lattice slot
  var hcCdEls = {};        // noteId -> single .fns-hc-cd DOM element
  var hcSwapping = false;
  var hcSwapTimer = null;
  var hcUiSwapTimer = null;
  var hcCloseTimer = null;
  var hcLastTriggerEl = null;
  var hcLikeInFlight = false;
  var hcPanX = 0;
  var hcPanY = 0;
  var hcPanMaxX = 0;
  var hcPanMaxY = 0;
  var hcPanning = false;
  var hcPanMoved = false;
  var hcPanStartX = 0;
  var hcPanStartY = 0;
  var hcPanBaseX = 0;
  var hcPanBaseY = 0;

  // Separate Audio object for 30-second note clips (does NOT log to play_history)
  var CLIP_LENGTH = 30;
  var noteAudio = new Audio();
  noteAudio.preload = 'metadata';
  var footerAudio = document.getElementById('audio-player');
  var footerWasPlaying = false;
  var clipSongId = 0;
  var clipStartTime = 0;
  var clipEndTime = CLIP_LENGTH;
  var clipTargetUI = null; // 'honeycomb' or 'preview'
  var pendingClipSeek = null;

  var noteStreaks = {}; // { user_id: streakCount }
  var myInfo = null;
  var myActiveNote = null;
  var pickedSong = null;
  var pickedStartTime = 0;
  var fnSearchTimer = null;

  // Show an error or success message banner at the top of the page
  function showMessage(text, isError) {
    if (!alertBox) return;
    alertBox.textContent = text;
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

  function clearMessage() {
    if (!alertBox) return;
    alertBox.classList.add('d-none');
    alertBox.textContent = '';
  }

  // Get up to 2 uppercase initials for the circular avatar
  function getInitials(fullName, username) {
    var source = (fullName || username || '?').trim();
    var parts = source.split(/\s+/);
    if (parts.length >= 2) {
      return (parts[0].charAt(0) + parts[1].charAt(0)).toUpperCase();
    }
    return source.slice(0, 2).toUpperCase();
  }

  // Create an empty message paragraph using textContent
  function renderEmpty(container, message) {
    if (!container) return;
    container.textContent = '';
    var p = document.createElement('p');
    p.className = 'muted small mb-0';
    p.textContent = message;
    container.appendChild(p);
  }

  // Create a small action button
  function makeButton(label, className, onClick) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = className;
    btn.textContent = label;
    btn.addEventListener('click', function () {
      onClick(btn);
    });
    return btn;
  }

  // Send a POST request to api/friends.php and refresh the lists
  function postAction(params, btn) {
    if (btn) btn.disabled = true;
    clearMessage();

    var body = new URLSearchParams(params);
    fetch('api/friends.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (btn) btn.disabled = false;
        if (!data || !data.ok) {
          showMessage((data && data.error) ? data.error : 'Request failed. Please try again.', true);
          return;
        }
        showMessage(data.message || 'Done.', false);
        loadLists();
        // Also refresh search results if a search term is typed
        if (searchInput && searchInput.value.trim() !== '') {
          runSearch(searchInput.value.trim());
        }
      })
      .catch(function () {
        if (btn) btn.disabled = false;
        showMessage('Network error. Please try again.', true);
      });
  }

  // Toggle per-friend "Show my liked songs" privacy switch
  function toggleFriendPrivacy(friendId, switchEl) {
    var desired = switchEl.checked;
    switchEl.disabled = true;
    clearMessage();

    var body = new URLSearchParams({ action: 'toggle_friend', friend_id: String(friendId) });
    fetch('api/privacy.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        switchEl.disabled = false;
        if (!data || !data.ok) {
          switchEl.checked = !desired;
          showMessage((data && data.error) ? data.error : 'Could not update privacy setting.', true);
          return;
        }
        switchEl.checked = Boolean(data.show_liked_songs);
        showMessage(data.message || 'Privacy setting updated.', false);
      })
      .catch(function () {
        switchEl.disabled = false;
        switchEl.checked = !desired;
        showMessage('Network error. Please try again.', true);
      });
  }

  // Build one user row safely (using textContent for all user text)
  function buildUserRow(person, buttons) {
    var row = document.createElement('div');
    row.className = 'line-row gap-3 flex-wrap';

    var left = document.createElement('div');
    left.className = 'd-flex align-items-center gap-3';
    left.style.minWidth = '0';
    left.style.flex = '1';

    var av = window.musicSpotAvatar.create(person.avatar_url || '', person.full_name, person.username, 'av sage');

    var txt = document.createElement('div');
    txt.style.minWidth = '0';

    var name = document.createElement('div');
    name.className = 's-title text-truncate';
    name.style.fontSize = '15px';
    name.textContent = person.full_name || person.username;

    var uname = document.createElement('div');
    uname.className = 's-sub text-truncate';
    uname.textContent = '@' + person.username;

    txt.appendChild(name);
    txt.appendChild(uname);

    // Show daily note streak badge in the Friends tab list
    if (person.status === 'friends' && Object.prototype.hasOwnProperty.call(noteStreaks, String(person.user_id))) {
      var st = Number(noteStreaks[String(person.user_id)] || 0);
      if (st > 0) {
        var streakSpan = document.createElement('div');
        streakSpan.className = 'mono c-gold';
        streakSpan.style.fontSize = '11px';
        streakSpan.textContent = '\uD83D\uDD25 ' + st + (st === 1 ? ' day' : ' days');
        txt.appendChild(streakSpan);
      }
    }

    left.appendChild(av);
    left.appendChild(txt);

    var right = document.createElement('div');
    right.className = 'd-flex align-items-center gap-2 flex-wrap flex-shrink-0';
    buttons.forEach(function (b) { right.appendChild(b); });

    row.appendChild(left);
    row.appendChild(right);
    return row;
  }

  // Render buttons based on relationship status (includePrivacyToggle only in Friends tab)
  function getButtonsForStatus(person, includePrivacyToggle) {
    if (person.status === 'friends') {
      var controls = [];

      if (includePrivacyToggle) {
        var wrap = document.createElement('label');
        wrap.className = 'form-check form-switch d-inline-flex align-items-center gap-2 mb-0 me-1';
        wrap.style.cursor = 'pointer';

        var sw = document.createElement('input');
        sw.type = 'checkbox';
        sw.className = 'form-check-input m-0';
        sw.setAttribute('role', 'switch');
        sw.checked = person.show_liked_songs !== false;
        sw.addEventListener('change', function () {
          toggleFriendPrivacy(person.user_id, sw);
        });

        var lbl = document.createElement('span');
        lbl.className = 's-sub';
        lbl.textContent = 'Show my liked songs';

        wrap.appendChild(sw);
        wrap.appendChild(lbl);
        controls.push(wrap);
      }

      // Link to read-only friend profile page
      var viewLink = document.createElement('a');
      viewLink.href = 'friend-profile.php?id=' + encodeURIComponent(person.user_id);
      viewLink.className = 'btn-s btn-sm2';
      viewLink.textContent = 'View Profile';
      controls.push(viewLink);

      var unfriendBtn = makeButton('Unfriend', 'btn-s btn-sm2 btn-danger2', function (btn) {
        var label = person.full_name ? person.full_name : '@' + person.username;
        if (!window.confirm('Remove ' + label + ' from your friends?')) return;
        postAction({ action: 'unfriend', friendship_id: person.friendship_id }, btn);
      });
      controls.push(unfriendBtn);

      return controls;
    }
    if (person.status === 'request sent') {
      return [
        makeButton('Cancel Request', 'btn-s btn-sm2', function (btn) {
          postAction({ action: 'cancel', friendship_id: person.friendship_id }, btn);
        })
      ];
    }
    if (person.status === 'request received') {
      return [
        makeButton('Accept', 'btn-p btn-sm2 btn-sage', function (btn) {
          postAction({ action: 'accept', friendship_id: person.friendship_id }, btn);
        }),
        makeButton('Reject', 'btn-s btn-sm2 btn-danger2', function (btn) {
          postAction({ action: 'reject', friendship_id: person.friendship_id }, btn);
        })
      ];
    }
    return [
      makeButton('Add Friend', 'btn-p btn-sm2', function (btn) {
        postAction({ action: 'send', user_id: person.user_id }, btn);
      })
    ];
  }

  // Load Friends, Received Requests, and Sent Requests
  function loadLists() {
    fetch('api/friends.php?action=list')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          showMessage((data && data.error) ? data.error : 'Could not load friends.', true);
          return;
        }

        var friends = data.friends || [];
        var received = data.received || [];
        var sent = data.sent || [];

        if (countFriends) countFriends.textContent = String(friends.length);
        if (countReceived) countReceived.textContent = String(received.length);
        if (countSent) countSent.textContent = String(sent.length);
        if (countRequests) countRequests.textContent = String(received.length + sent.length);
        if (pendingBadge) {
          if (received.length > 0) {
            pendingBadge.textContent = String(received.length);
            pendingBadge.classList.remove('d-none');
          } else {
            pendingBadge.textContent = '0';
            pendingBadge.classList.add('d-none');
          }
        }

        // Friends list
        if (friends.length === 0) {
          renderEmpty(friendsList, 'You have no friends yet. Use the Find People tab to connect!');
        } else {
          friendsList.textContent = '';
          friends.forEach(function (person) {
            person.status = 'friends';
            friendsList.appendChild(buildUserRow(person, getButtonsForStatus(person, true)));
          });
        }

        // Received requests
        if (received.length === 0) {
          renderEmpty(receivedList, 'No incoming friend requests right now.');
        } else {
          receivedList.textContent = '';
          received.forEach(function (person) {
            person.status = 'request received';
            receivedList.appendChild(buildUserRow(person, getButtonsForStatus(person)));
          });
        }

        // Sent requests
        if (sent.length === 0) {
          renderEmpty(sentList, 'You have no pending sent requests.');
        } else {
          sentList.textContent = '';
          sent.forEach(function (person) {
            person.status = 'request sent';
            sentList.appendChild(buildUserRow(person, getButtonsForStatus(person)));
          });
        }
      })
      .catch(function () {
        showMessage('Could not load friends right now. Please try again.', true);
      });
  }

  // Search users via api/friends.php?action=search
  function runSearch(query) {
    fetch('api/friends.php?action=search&q=' + encodeURIComponent(query))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!searchInput || searchInput.value.trim() !== query) return;
        if (!data || !data.ok) {
          showMessage((data && data.error) ? data.error : 'Search failed.', true);
          return;
        }
        var users = data.users || [];
        if (users.length === 0) {
          renderEmpty(searchList, 'No users found matching "' + query + '".');
          return;
        }
        searchList.textContent = '';
        users.forEach(function (person) {
          searchList.appendChild(buildUserRow(person, getButtonsForStatus(person)));
        });
      })
      .catch(function () {
        showMessage('Could not search people right now. Please try again.', true);
      });
  }

  // Tab switching
  function activateTab(target) {
    if (!target || !panels[target]) return;
    tabs.forEach(function (t) {
      var active = t.getAttribute('data-tab') === target;
      t.classList.toggle('on', active);
      t.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    Object.keys(panels).forEach(function (key) {
      if (panels[key]) {
        panels[key].classList.toggle('d-none', key !== target);
      }
    });
  }

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function (e) {
      e.preventDefault();
      activateTab(tab.getAttribute('data-tab'));
    });
  });

  // Friends popup modal open / close
  function openFriendsModal(tabName) {
    if (tabName) activateTab(tabName);
    if (friendsModal) {
      friendsModal.classList.remove('d-none');
      document.body.classList.add('ms-modal-open');
    }
  }

  function closeFriendsModal() {
    if (friendsModal) {
      friendsModal.classList.add('d-none');
      document.body.classList.remove('ms-modal-open');
    }
  }

  if (openFriendsModalBtn) {
    openFriendsModalBtn.addEventListener('click', function () {
      openFriendsModal();
    });
  }
  if (closeFriendsModalBtn) {
    closeFriendsModalBtn.addEventListener('click', closeFriendsModal);
  }
  if (friendsModal) {
    friendsModal.addEventListener('click', function (e) {
      if (e.target === friendsModal) closeFriendsModal();
    });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && friendsModal && !friendsModal.classList.contains('d-none')) {
      closeFriendsModal();
    }
  });

  // Allow deep-linking to tabs (e.g. friends.php?tab=requests from notification bell opens modal)
  var urlParams = new URLSearchParams(window.location.search);
  var requestedTab = (urlParams.get('tab') || window.location.hash.replace('#', '')).toLowerCase();
  if (requestedTab === 'requests' || requestedTab === 'find' || requestedTab === 'friends') {
    openFriendsModal(requestedTab);
  }

  // Search as user types with a short 250ms delay
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      var q = searchInput.value.trim();
      clearTimeout(searchTimer);
      if (q === '') {
        renderEmpty(searchList, 'Type a username or name to find people on MusicSpot.');
        return;
      }
      searchTimer = setTimeout(function () {
        runSearch(q);
      }, 250);
    });
  }

  // ------------------------------------------------------------------
  // Instagram-style Friend Song Notes + Daily Streak
  // ------------------------------------------------------------------
  function setFnError(msg) {
    if (!fnError) return;
    if (!msg) {
      fnError.textContent = '';
      fnError.classList.add('d-none');
    } else {
      fnError.textContent = msg;
      fnError.classList.remove('d-none');
    }
  }

  // Format seconds as m:ss (example: 65 -> 1:05)
  function formatTime(seconds) {
    var s = Math.max(0, Math.floor(Number(seconds) || 0));
    var mins = Math.floor(s / 60);
    var secs = s % 60;
    return mins + ':' + (secs < 10 ? '0' : '') + secs;
  }

  function formatClipRange(startSec, songDuration) {
    var endSec = startSec + CLIP_LENGTH;
    if (songDuration > 0 && endSec > songDuration) {
      endSec = songDuration;
    }
    return formatTime(startSec) + ' - ' + formatTime(endSec);
  }

  // Update clip Play/Pause buttons for Honeycomb center CD and clipper preview
  function updateClipButtons() {
    var isPlaying = !noteAudio.paused && !noteAudio.ended;
    var hcPlaying = isPlaying && clipTargetUI === 'honeycomb';
    var previewPlaying = isPlaying && clipTargetUI === 'preview';

    if (hcPlayIcon) hcPlayIcon.className = hcPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill';
    if (hcPlayLabel) hcPlayLabel.textContent = hcPlaying ? 'Pause' : 'Play';
    if (hcWave) hcWave.classList.toggle('is-playing', hcPlaying);
    if (fnClipPlayIcon) fnClipPlayIcon.className = previewPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill';
    if (fnClipPlayLabel) fnClipPlayLabel.textContent = previewPlaying ? 'Pause' : 'Play';

    // Only the active center CD spins (and only while playing)
    Object.keys(hcCdEls).forEach(function (idStr) {
      var el = hcCdEls[idStr];
      if (!el) return;
      var isCenter = Number(idStr) === hcCenterNoteId;
      el.classList.toggle('is-playing', isCenter && hcPlaying);
    });
  }

  // Resume footer player only if it was playing when the note clip paused it
  // While in a Group Listening room, unmute local audio instead of pausing/resuming others
  function resumeFooterIfNeeded() {
    if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
      window.musicSpotRoom.muteForNoteClip(false);
      return;
    }
    if (footerWasPlaying && footerAudio) {
      footerWasPlaying = false;
      footerAudio.play().catch(function () {});
    }
  }

  // Stop the note clip completely and restore footer playback if needed
  function stopNoteClip(shouldResumeFooter) {
    noteAudio.pause();
    pendingClipSeek = null;
    if (hcProgress) hcProgress.style.width = '0%';
    clipTargetUI = null;
    clipSongId = 0;
    updateClipButtons();
    syncPlayingIndicators();
    if (shouldResumeFooter !== false) {
      resumeFooterIfNeeded();
    }
  }

  // Play a 30-second clip using the separate note Audio object
  function playNoteClip(song, startSec, uiTarget) {
    if (!song || !song.audio_url) return;

    var start = Math.max(0, Math.floor(Number(startSec) || 0));
    var dur = Math.max(0, Number(song.duration) || 0);
    if (dur > 0 && start >= dur) start = 0;

    // While in a room, mute room audio locally ONLY (do NOT pause/send control to others)
    if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
      window.musicSpotRoom.muteForNoteClip(true);
    } else if (footerAudio && !footerAudio.paused) {
      // Pause footer player once before starting the clip
      footerWasPlaying = true;
      footerAudio.pause();
    }

    clipSongId = Number(song.id);
    clipStartTime = start;
    clipEndTime = (dur > 0) ? Math.min(dur, start + CLIP_LENGTH) : (start + CLIP_LENGTH);
    clipTargetUI = uiTarget;
    pendingClipSeek = start;

    // Set currentTime ONLY inside loadedmetadata
    var absoluteSrc = new URL(song.audio_url, window.location.href).href;
    if (noteAudio.src !== absoluteSrc) {
      noteAudio.src = song.audio_url;
      noteAudio.load();
    } else if (noteAudio.readyState >= 1) {
      noteAudio.currentTime = start;
      pendingClipSeek = null;
      noteAudio.play().catch(function () { updateClipButtons(); });
    } else {
      noteAudio.load();
    }

    updateClipButtons();
    syncPlayingIndicators();
  }

  // Toggle Play/Pause for the currently opened My Note or Friend Note popup
  function toggleNoteClip(song, startSec, uiTarget) {
    if (clipTargetUI === uiTarget && clipSongId === Number(song.id) && noteAudio.src) {
      if (noteAudio.paused) {
        if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
          window.musicSpotRoom.muteForNoteClip(true);
        } else if (footerAudio && !footerAudio.paused) {
          footerWasPlaying = true;
          footerAudio.pause();
        }
        if (noteAudio.currentTime >= clipEndTime - 0.1 || noteAudio.currentTime < clipStartTime) {
          noteAudio.currentTime = clipStartTime;
        }
        noteAudio.play().catch(function () {});
      } else {
        noteAudio.pause();
        resumeFooterIfNeeded();
      }
      updateClipButtons();
      syncPlayingIndicators();
      return;
    }
    playNoteClip(song, startSec, uiTarget);
  }

  // Separate note Audio events
  noteAudio.addEventListener('loadedmetadata', function () {
    if (pendingClipSeek !== null) {
      var target = Math.max(0, Math.min(pendingClipSeek, isFinite(noteAudio.duration) ? noteAudio.duration : pendingClipSeek));
      noteAudio.currentTime = target;
      if (isFinite(noteAudio.duration) && noteAudio.duration > 0) {
        clipEndTime = Math.min(noteAudio.duration, target + CLIP_LENGTH);
      }
      pendingClipSeek = null;
    }
    noteAudio.play().catch(function () {
      updateClipButtons();
    });
  });

  noteAudio.addEventListener('timeupdate', function () {
    var total = Math.max(1, clipEndTime - clipStartTime);
    var elapsed = Math.max(0, noteAudio.currentTime - clipStartTime);
    var pct = Math.min(100, (elapsed / total) * 100);

    if (clipTargetUI === 'honeycomb' && hcProgress) hcProgress.style.width = pct + '%';

    // Update whole-song playhead inside the waveform clipper
    if (clipTargetUI === 'preview' && fnWholePlayhead && pickedSong && pickedSong.duration > 0) {
      var headPct = Math.max(0, Math.min(100, (noteAudio.currentTime / pickedSong.duration) * 100));
      fnWholePlayhead.style.left = headPct + '%';
    }

    // Stop automatically after 30 seconds
    if (noteAudio.currentTime >= clipEndTime) {
      noteAudio.pause();
      noteAudio.currentTime = clipStartTime;
      if (clipTargetUI === 'honeycomb' && hcProgress) hcProgress.style.width = '100%';
      updateClipButtons();
      syncPlayingIndicators();
      resumeFooterIfNeeded();
    }
  });

  noteAudio.addEventListener('play', function () {
    updateClipButtons();
    syncPlayingIndicators();
  });
  noteAudio.addEventListener('pause', function () {
    updateClipButtons();
    syncPlayingIndicators();
  });
  noteAudio.addEventListener('ended', function () {
    updateClipButtons();
    syncPlayingIndicators();
    resumeFooterIfNeeded();
  });

  // Set cover artwork helper
  function setCoverStyle(el, coverUrl, fallbackClass) {
    if (!el) return;
    if (coverUrl) {
      el.style.backgroundImage = 'url("' + coverUrl.replace(/"/g, '\\"') + '")';
      el.classList.remove(fallbackClass || 'a');
    } else {
      el.style.backgroundImage = '';
      el.classList.add(fallbackClass || 'a');
    }
  }

  // Update the chosen song summary pill shown at the top of the list view
  function updateChosenBarUI() {
    if (!fnChosenBar) return;
    if (!pickedSong) {
      fnChosenBar.classList.add('d-none');
      return;
    }
    setCoverStyle(fnChosenCover, pickedSong.cover_url || '', 'a');
    if (fnChosenTitle) fnChosenTitle.textContent = pickedSong.title;
    if (fnChosenMeta) {
      fnChosenMeta.textContent =
        pickedSong.artist + ' \u2022 ' + formatClipRange(pickedStartTime, pickedSong.duration || 0);
    }
    fnChosenBar.classList.remove('d-none');
  }

  // Update waveform bar colors and whole-song progress bar
  function updateWaveformVisuals() {
    var dur = pickedSong ? Math.max(0, Math.floor(Number(pickedSong.duration) || 0)) : 0;
    var clipLen = dur > 0 ? Math.min(CLIP_LENGTH, dur) : CLIP_LENGTH;

    if (fnClipRangeLabel) {
      fnClipRangeLabel.textContent = formatClipRange(pickedStartTime, dur);
    }
    if (fnWaveTrack) {
      fnWaveTrack.style.transform = 'translateX(' + waveOffsetX + 'px)';
      var bars = fnWaveTrack.querySelectorAll('.fn-wave-bar');
      var barCount = bars.length;
      if (barCount > 0 && dur > 0) {
        var endSec = pickedStartTime + clipLen;
        bars.forEach(function (bar, i) {
          var t = (i / barCount) * dur;
          bar.classList.toggle('in-window', t >= pickedStartTime && t <= endSec);
        });
      }
    }
    if (fnWholeWindow && dur > 0) {
      var leftPct = (pickedStartTime / dur) * 100;
      var widthPct = (clipLen / dur) * 100;
      fnWholeWindow.style.left = leftPct + '%';
      fnWholeWindow.style.width = Math.min(100 - leftPct, widthPct) + '%';
    }
    if (fnWholePlayhead && dur > 0) {
      fnWholePlayhead.style.left = ((pickedStartTime / dur) * 100) + '%';
    }
  }

  // Build decorative waveform bars scaled so the full bar width represents the whole song
  function setupWaveform() {
    if (!fnWaveViewport || !fnWaveTrack || !fnWaveWindow || !pickedSong) return;

    var dur = Math.max(0, Math.floor(Number(pickedSong.duration) || 0));
    var vpWidth = fnWaveViewport.clientWidth || 400;
    var barStep = 6; // 3px bar + 3px gap

    if (dur <= CLIP_LENGTH) {
      // Short song (<= 30s): disable dragging, start_time = 0
      pickedStartTime = 0;
      waveWindowWidth = Math.max(120, vpWidth - 16);
      waveWindowLeft = (vpWidth - waveWindowWidth) / 2;
      waveTrackWidth = waveWindowWidth;
      waveMinOffset = waveWindowLeft;
      waveMaxOffset = waveWindowLeft;
      waveOffsetX = waveWindowLeft;
      fnWaveViewport.classList.add('is-short');
      if (fnBadge30) fnBadge30.textContent = dur > 0 ? String(dur) : '30';
      if (fnClipHint) fnClipHint.textContent = 'Song is 30 seconds or shorter';
    } else {
      // Longer song: fixed center window = 30s; drag whole-song track under it
      waveWindowWidth = Math.max(96, Math.round(vpWidth * 0.4));
      waveWindowLeft = (vpWidth - waveWindowWidth) / 2;
      waveTrackWidth = Math.max(waveWindowWidth + 40, Math.round((dur / CLIP_LENGTH) * waveWindowWidth));
      var maxStart = dur - CLIP_LENGTH;
      if (pickedStartTime > maxStart) pickedStartTime = maxStart;

      waveMaxOffset = waveWindowLeft; // start_time = 0
      waveMinOffset = waveWindowLeft - (waveTrackWidth - waveWindowWidth); // start_time = maxStart
      var ratio = maxStart > 0 ? (pickedStartTime / maxStart) : 0;
      waveOffsetX = waveMaxOffset - ratio * (waveMaxOffset - waveMinOffset);

      fnWaveViewport.classList.remove('is-short');
      if (fnBadge30) fnBadge30.textContent = '30';
      if (fnClipHint) fnClipHint.textContent = 'Drag waveform to choose 30s';
    }

    fnWaveWindow.style.width = waveWindowWidth + 'px';
    fnWaveTrack.style.width = waveTrackWidth + 'px';

    // Generate deterministic decorative bar heights based on song ID
    var count = Math.max(16, Math.floor(waveTrackWidth / barStep));
    var seed = Number(pickedSong.id) || 1;
    fnWaveTrack.textContent = '';
    for (var i = 0; i < count; i++) {
      var bar = document.createElement('span');
      bar.className = 'fn-wave-bar';
      var wave = Math.abs(Math.sin((i + seed) * 0.47) * 0.6 + Math.cos((i * 1.13 + seed) * 0.29) * 0.4);
      var h = Math.round(14 + wave * 48);
      bar.style.height = h + 'px';
      fnWaveTrack.appendChild(bar);
    }

    updateWaveformVisuals();
  }

  // Switch between List View and 30s Waveform Clipper View
  function showListView() {
    stopNoteClip(true);
    if (fnViewClipper) fnViewClipper.classList.add('d-none');
    if (fnViewList) fnViewList.classList.remove('d-none');
    updateChosenBarUI();
  }

  function showClipperView() {
    if (!pickedSong) return;
    setCoverStyle(fnClipCover, pickedSong.cover_url || '', 'a');
    if (fnClipSongTitle) fnClipSongTitle.textContent = pickedSong.title;
    if (fnClipSongArtist) fnClipSongArtist.textContent = pickedSong.artist;

    if (fnViewList) fnViewList.classList.add('d-none');
    if (fnViewClipper) fnViewClipper.classList.remove('d-none');

    // Measure viewport after becoming visible
    setTimeout(function () {
      setupWaveform();
      playNoteClip(pickedSong, pickedStartTime, 'preview');
    }, 20);
  }

  function updatePreviewBubble() {
    var textVal = fnText ? fnText.value : '';
    if (fnCharCount) fnCharCount.textContent = textVal.length + '/60';
    if (fnPreviewSong) {
      fnPreviewSong.textContent = pickedSong ? pickedSong.title : 'Pick a song...';
    }
    if (fnPreviewArtist) {
      fnPreviewArtist.textContent = pickedSong ? pickedSong.artist : '';
    }
    if (fnPreviewText) {
      var trimmed = textVal.trim();
      fnPreviewText.textContent = trimmed;
      fnPreviewText.classList.toggle('d-none', trimmed === '');
    }
    if (fnPreviewAvatar && myInfo) {
      window.musicSpotAvatar.fill(fnPreviewAvatar, myInfo.avatar_url || '', myInfo.full_name, myInfo.username);
    }
    if (fnSave) {
      fnSave.disabled = !(pickedSong && pickedSong.id);
    }
    updateChosenBarUI();
  }

  // Update animated equalizer bars on any note bubble whose song is playing (either note clip or footer)
  function syncPlayingIndicators(footerState) {
    var state = footerState;
    if (!state && window.musicSpotPlayer && typeof window.musicSpotPlayer.getAudioState === 'function') {
      state = window.musicSpotPlayer.getAudioState();
    }
    var footerPlayingId = (state && !state.paused) ? Number(state.songId) : 0;
    var notePlayingId = (!noteAudio.paused && !noteAudio.ended) ? clipSongId : 0;

    document.querySelectorAll('.ig-note-item').forEach(function (item) {
      var sid = Number(item.getAttribute('data-song-id') || 0);
      var eq = item.querySelector('.ig-eq');
      var icon = item.querySelector('.js-ig-music-icon');
      var isPlaying = sid > 0 && (sid === footerPlayingId || sid === notePlayingId);
      if (eq) eq.classList.toggle('d-none', !isPlaying);
      if (icon) icon.classList.toggle('d-none', isPlaying);
    });
  }

  // Create one Instagram-style tray item (uses textContent everywhere)
  function buildNoteItem(options) {
    var item = document.createElement('div');
    item.className = options.isMine ? 'ig-note-item is-mine' : 'ig-note-item';
    if (options.songId) {
      item.setAttribute('data-song-id', String(options.songId));
    }
    item.setAttribute('role', 'button');
    item.setAttribute('tabindex', '0');

    // Rounded speech bubble floating above the avatar
    var bubble = document.createElement('div');
    bubble.className = 'ig-note-bubble';

    if (!options.hasNote) {
      var emptyTxt = document.createElement('div');
      emptyTxt.className = 'ig-note-artist';
      emptyTxt.style.whiteSpace = 'normal';
      emptyTxt.style.textAlign = 'center';
      emptyTxt.textContent = 'Share a song...';
      bubble.appendChild(emptyTxt);
    } else {
      // Song line with music icon OR equalizer bars when playing
      var songLine = document.createElement('div');
      songLine.className = 'ig-song-line';

      var musicIcon = document.createElement('i');
      musicIcon.className = 'bi bi-music-note-beamed c-sage js-ig-music-icon flex-shrink-0';

      var eq = document.createElement('span');
      eq.className = 'ig-eq d-none';
      eq.appendChild(document.createElement('i'));
      eq.appendChild(document.createElement('i'));
      eq.appendChild(document.createElement('i'));

      var scroller = document.createElement('div');
      scroller.className = (options.songTitle && options.songTitle.length > 12)
        ? 'ig-song-scroll is-long'
        : 'ig-song-scroll';
      var titleSpan = document.createElement('span');
      titleSpan.textContent = options.songTitle || '';
      scroller.appendChild(titleSpan);

      songLine.appendChild(musicIcon);
      songLine.appendChild(eq);
      songLine.appendChild(scroller);
      bubble.appendChild(songLine);

      if (options.songArtist) {
        var artistEl = document.createElement('div');
        artistEl.className = 'ig-note-artist';
        artistEl.textContent = options.songArtist;
        bubble.appendChild(artistEl);
      }

      if (options.noteText) {
        var noteEl = document.createElement('div');
        noteEl.className = 'ig-note-text';
        noteEl.textContent = options.noteText;
        bubble.appendChild(noteEl);
      }
    }

    // Large 72px round avatar wrapper with corner badges
    var avWrap = document.createElement('div');
    avWrap.className = 'ig-av-wrap';

    var av = window.musicSpotAvatar.create(
      options.avatarUrl || '',
      options.fullName || options.label,
      options.username || '',
      'ig-av'
        + (options.isMine ? ' is-mine' : '')
        + (options.hasNote ? ' has-note' : ' is-empty')
    );
    avWrap.appendChild(av);

    // + badge when I have no active note; otherwise 🔥 streak badge (hidden if 0)
    if (options.isMine && !options.hasNote) {
      var plus = document.createElement('span');
      plus.className = 'ig-badge-plus';
      plus.textContent = '+';
      avWrap.appendChild(plus);
    } else if (options.streak > 0) {
      var streak = document.createElement('span');
      streak.className = 'ig-badge-streak';
      streak.textContent = '\uD83D\uDD25' + options.streak;
      avWrap.appendChild(streak);
    }

    var lbl = document.createElement('div');
    lbl.className = 'ig-note-name';
    lbl.textContent = options.label;

    item.appendChild(bubble);
    item.appendChild(avWrap);
    item.appendChild(lbl);

    item.addEventListener('click', options.onClick);
    item.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        options.onClick();
      }
    });

    return item;
  }

  function renderNotesRow(data) {
    if (!notesRow) return;
    notesRow.textContent = '';

    myInfo = data.me || {};
    myActiveNote = data.my_note || null;
    noteStreaks = data.streaks || {};

    if (myStreakBadge) {
      if (myInfo.streak > 0) {
        myStreakBadge.textContent = '\uD83D\uDD25 ' + myInfo.streak + ' day streak';
        myStreakBadge.classList.remove('d-none');
      } else {
        myStreakBadge.classList.add('d-none');
      }
    }

    // Keep all active notes (mine + friends, newest first) for the honeycomb
    var fNotes = Array.isArray(data.friend_notes) ? data.friend_notes.slice() : [];
    fNotes.sort(function (a, b) { return (Number(b.id) || 0) - (Number(a.id) || 0); });
    allActiveNotes = [];
    if (myActiveNote) {
      allActiveNotes.push(myActiveNote);
    }
    fNotes.forEach(function (n) {
      allActiveNotes.push(n);
    });

    // 1. "Your note" is always first
    notesRow.appendChild(buildNoteItem({
      isMine: true,
      hasNote: Boolean(myActiveNote),
      songId: myActiveNote && myActiveNote.song ? myActiveNote.song.id : 0,
      avatarUrl: myInfo.avatar_url || '',
      fullName: myInfo.full_name || '',
      username: myInfo.username || '',
      initials: getInitials(myInfo.full_name, myInfo.username),
      label: 'Your note',
      noteText: myActiveNote ? myActiveNote.note_text : '',
      songTitle: myActiveNote && myActiveNote.song ? myActiveNote.song.title : '',
      songArtist: myActiveNote && myActiveNote.song ? myActiveNote.song.artist : '',
      streak: Number(myInfo.streak || 0),
      onClick: function (e) {
        if (myActiveNote) {
          openHoneycomb(myActiveNote.id, e ? e.currentTarget : null);
        } else {
          openNoteModal();
        }
      }
    }));

    // 2. Friends with active notes (<24h, not deleted)
    fNotes.forEach(function (note) {
      notesRow.appendChild(buildNoteItem({
        isMine: false,
        hasNote: true,
        songId: note.song ? note.song.id : 0,
        avatarUrl: note.avatar_url || '',
        fullName: note.full_name || '',
        username: note.username || '',
        initials: getInitials(note.full_name, note.username),
        label: note.full_name || ('@' + note.username),
        noteText: note.note_text || '',
        songTitle: note.song ? note.song.title : '',
        songArtist: note.song ? note.song.artist : '',
        streak: Number(note.streak || 0),
        onClick: function (e) {
          openHoneycomb(note.id, e ? e.currentTarget : null);
        }
      }));
    });

    if (window.musicSpotPlayer && typeof window.musicSpotPlayer.getAudioState === 'function') {
      syncPlayingIndicators(window.musicSpotPlayer.getAudioState());
    }
  }

  // ------------------------------------------------------------------
  // CD Honeycomb Overlay (one GPU-scaled CD element per active note)
  // ------------------------------------------------------------------
  function isReducedMotion() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }

  function isOwnerNote(note) {
    return !!(note && myActiveNote && Number(note.id) === Number(myActiveNote.id));
  }

  function findNoteById(noteId) {
    var id = Number(noteId) || 0;
    for (var i = 0; i < allActiveNotes.length; i++) {
      if (Number(allActiveNotes[i].id) === id) {
        return allActiveNotes[i];
      }
    }
    return null;
  }

  function getHoneycombMetrics() {
    var isMobile = window.innerWidth < 576;
    var bigD = isMobile ? 184 : 240;
    var medD = isMobile ? 84 : 120;
    var gap = 12;
    return {
      isMobile: isMobile,
      bigD: bigD,
      medD: medD,
      medScale: isMobile ? 1 : (medD / bigD), // Desktop scales 240->120; mobile uses 84px grid cell
      gap: gap,
      colStartX: 236, // Clears big CD (120) + med CD (60) + overlapping badges & bottom UI
      colDx: 160,
      rowDy: 172
    };
  }

  // Symmetric left/right honeycomb columns (works cleanly for 1 to 20 friend notes on desktop)
  function computeSideColumnCounts(sideCount) {
    if (sideCount <= 0) return [];
    if (sideCount <= 3) return [sideCount];
    if (sideCount === 4) return [2, 2];
    if (sideCount === 5) return [3, 2];
    if (sideCount === 6) return [3, 3];
    if (sideCount === 7) return [3, 4];
    if (sideCount === 8) return [3, 3, 2];
    if (sideCount === 9) return [3, 4, 2];
    if (sideCount === 10) return [3, 4, 3];
    var cols = [3, 4, 3];
    var rem = sideCount - 10;
    while (rem > 0) {
      var cap = (cols.length % 2 === 1) ? 4 : 3;
      var take = Math.min(cap, rem);
      cols.push(take);
      rem -= take;
    }
    return cols;
  }

  function buildSideHexCoords(sideCount, sign, metrics) {
    var counts = computeSideColumnCounts(sideCount);
    var coords = [];
    for (var c = 0; c < counts.length; c++) {
      var n = counts[c];
      var x = sign * (metrics.colStartX + c * metrics.colDx);
      var colTop = -((n - 1) * metrics.rowDy) / 2;
      for (var r = 0; r < n; r++) {
        coords.push({
          x: x,
          y: colTop + r * metrics.rowDy
        });
      }
    }
    return coords;
  }

  function computeHexSlots(count, metrics) {
    if (count <= 0 || metrics.isMobile) return [];
    var leftCount = Math.ceil(count / 2);
    var rightCount = Math.floor(count / 2);
    var leftPts = buildSideHexCoords(leftCount, -1, metrics);
    var rightPts = buildSideHexCoords(rightCount, 1, metrics);

    // Interleave left/right so notes fill symmetrically from inside out
    var out = [];
    var maxLen = Math.max(leftPts.length, rightPts.length);
    for (var i = 0; i < maxLen; i++) {
      if (i < leftPts.length) out.push(leftPts[i]);
      if (i < rightPts.length) out.push(rightPts[i]);
    }
    return out;
  }

  function syncMobileCenterCdTop() {
    if (!hcCluster || !hcUi) return;
    var rim = hcUi.querySelector('.fns-hc-ui-rim');
    if (rim) {
      hcCluster.style.setProperty('--hc-mobile-cd-top', rim.offsetTop + 'px');
    }
  }

  function applyClusterTransform() {
    if (!hcCluster) return;
    hcCluster.style.setProperty('--hc-pan-x', hcPanX + 'px');
    hcCluster.style.setProperty('--hc-pan-y', hcPanY + 'px');
  }

  function updateHoneycombScaleAndBounds(slots, metrics) {
    if (!hcModal || !hcCluster) return;
    if (metrics.isMobile) {
      hcModal.style.setProperty('--hc-scale', '1');
      hcPanMaxX = 0;
      hcPanMaxY = 0;
      hcPanX = 0;
      hcPanY = 0;
      applyClusterTransform();
      syncMobileCenterCdTop();
      return;
    }

    var vw = window.innerWidth;
    var vh = window.innerHeight;
    var maxAbsX = metrics.colStartX + metrics.medD * 0.6;
    var maxAbsY = 300;
    slots.forEach(function (pt) {
      maxAbsX = Math.max(maxAbsX, Math.abs(pt.x) + metrics.medD * 0.72);
      maxAbsY = Math.max(maxAbsY, Math.abs(pt.y) + metrics.medD * 0.85);
    });

    // Fit full symmetric cluster cleanly on 1366x768, 1920x1080 and smaller laptops
    var fitX = (vw - 80) / Math.max(1, maxAbsX * 2);
    var fitY = (vh - 64) / Math.max(1, maxAbsY * 2);
    var scale = Math.min(1, fitX, fitY);
    scale = Math.max(0.58, scale);
    hcModal.style.setProperty('--hc-scale', scale.toFixed(3));

    hcPanMaxX = Math.max(0, (maxAbsX * scale) - (vw * 0.46));
    hcPanMaxY = Math.max(0, (maxAbsY * scale) - (vh * 0.46));
    hcPanX = Math.max(-hcPanMaxX, Math.min(hcPanMaxX, hcPanX));
    hcPanY = Math.max(-hcPanMaxY, Math.min(hcPanMaxY, hcPanY));
    applyClusterTransform();
  }

  function setInlineError(el, msg) {
    if (!el) return;
    var text = msg ? String(msg) : '';
    el.textContent = text;
    el.classList.toggle('d-none', text === '');
  }

  function setListState(listEl, text) {
    if (!listEl) return;
    listEl.textContent = '';
    var p = document.createElement('div');
    p.className = 'fns-sheet-state';
    p.textContent = text;
    listEl.appendChild(p);
  }

  function fetchNoteJson(url, options, label) {
    return fetch(url, options).then(function (res) {
      return res.text().then(function (raw) {
        var data = null;
        try {
          data = raw ? JSON.parse(raw) : null;
        } catch (parseErr) {
          console.error('[FriendNotes]', label, 'invalid JSON response', {
            status: res.status,
            ok: res.ok,
            body: raw.slice(0, 300),
            error: parseErr
          });
          return { ok: false, error: 'Server returned an invalid response.' };
        }
        if (!res.ok || !data || !data.ok) {
          console.error('[FriendNotes]', label, 'request failed', {
            status: res.status,
            ok: res.ok,
            response: data
          });
          if (!data) {
            return { ok: false, error: 'Request failed (HTTP ' + res.status + ').' };
          }
        }
        return data;
      });
    }).catch(function (err) {
      console.error('[FriendNotes]', label, 'network error', err);
      throw err;
    });
  }

  function createNoteAvatar(url, fullName, username, cls) {
    if (window.musicSpotAvatar && typeof window.musicSpotAvatar.create === 'function') {
      return window.musicSpotAvatar.create(url || '', fullName || username || '', username || '', cls);
    }
    var av = document.createElement('span');
    av.className = cls;
    av.textContent = getInitials(fullName, username);
    return av;
  }

  function setCenterLikeUI(note, animate) {
    var owner = isOwnerNote(note);
    var safeCount = Math.max(0, Number(note && note.like_count) || 0);
    if (hcLikeCount) {
      hcLikeCount.textContent = String(safeCount);
      hcLikeCount.classList.toggle('d-none', !owner);
    }
    if (!hcLikeBtn || !hcLikeIcon) return;

    if (owner) {
      hcLikeIcon.className = 'bi bi-heart';
      hcLikeBtn.classList.remove('is-liked');
      hcLikeBtn.setAttribute('aria-pressed', 'false');
      hcLikeBtn.setAttribute('aria-label', 'View likes');
      hcLikeBtn.setAttribute('aria-controls', 'hc-sheet-panel');
      var sheetOpen = hcSheetPanel && hcSheetPanel.classList.contains('is-open');
      hcLikeBtn.setAttribute('aria-expanded', sheetOpen ? 'true' : 'false');
      hcLikeBtn.classList.toggle('is-active', !!sheetOpen);
    } else {
      var liked = !!(note && note.liked_by_me);
      hcLikeIcon.className = liked ? 'bi bi-heart-fill' : 'bi bi-heart';
      hcLikeBtn.classList.toggle('is-liked', liked);
      hcLikeBtn.classList.remove('is-active');
      hcLikeBtn.setAttribute('aria-pressed', liked ? 'true' : 'false');
      hcLikeBtn.setAttribute('aria-label', liked ? 'Unlike note' : 'Like note');
      hcLikeBtn.removeAttribute('aria-expanded');
      if (animate) {
        hcLikeBtn.classList.remove('fns-heart-pop');
        void hcLikeBtn.offsetWidth;
        hcLikeBtn.classList.add('fns-heart-pop');
      }
    }
  }

  function renderCenterUI(note) {
    if (!note || !note.song) return;
    var owner = isOwnerNote(note);

    if (hcAvatar) {
      var avUrl = owner && myInfo ? (myInfo.avatar_url || note.avatar_url || '') : (note.avatar_url || '');
      var fullName = owner && myInfo ? (myInfo.full_name || note.full_name || '') : (note.full_name || '');
      var uname = owner && myInfo ? (myInfo.username || note.username || '') : (note.username || '');
      window.musicSpotAvatar.fill(hcAvatar, avUrl, fullName, uname);
    }
    if (hcProfileLink) {
      if (owner) {
        hcProfileLink.href = 'profile.php';
        hcProfileLink.setAttribute('aria-label', 'View your profile');
      } else {
        hcProfileLink.href = 'friend-profile.php?id=' + encodeURIComponent(note.user_id);
        hcProfileLink.setAttribute('aria-label', 'View ' + (note.full_name || note.username) + ' profile');
      }
    }
    if (hcSongTitle) hcSongTitle.textContent = note.song.title || '';
    if (hcNoteText) {
      hcNoteText.textContent = note.note_text || '';
      hcNoteText.classList.toggle('d-none', !note.note_text);
    }
    if (hcOwnerActions) {
      hcOwnerActions.classList.toggle('d-none', !owner);
    }
    if (hcProgress) hcProgress.style.width = '0%';
    setCenterLikeUI(note, false);
    if (window.innerWidth < 576) {
      requestAnimationFrame(syncMobileCenterCdTop);
    }
  }

  // Create ONE persistent full-size CD DOM element for a note
  function buildNoteCdEl(note, idx) {
    var owner = isOwnerNote(note);
    var cd = document.createElement('div');
    cd.className = 'fns-hc-cd';
    cd.setAttribute('data-note-id', String(note.id));

    var glow = document.createElement('div');
    glow.className = 'fns-disc-glow';
    glow.setAttribute('aria-hidden', 'true');
    cd.appendChild(glow);

    var floatWrap = document.createElement('div');
    floatWrap.className = 'fns-hc-cd-float';
    floatWrap.style.setProperty('--hc-float-dur', (4.2 + (idx % 5) * 0.55).toFixed(2) + 's');
    floatWrap.style.setProperty('--hc-float-delay', ((idx % 7) * -0.75).toFixed(2) + 's');

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'fns-hc-cd-btn';
    var who = owner ? 'Your note' : (note.full_name || ('@' + note.username));
    var songTitle = note.song && note.song.title ? note.song.title : '';
    var a11yLabel = songTitle ? (who + ' \u2014 ' + songTitle) : who;
    btn.setAttribute('aria-label', a11yLabel);
    btn.setAttribute('title', a11yLabel);

    var spin = document.createElement('div');
    spin.className = 'fns-hc-cd-spin';

    var grooves = document.createElement('span');
    grooves.className = 'fns-disc-grooves';
    grooves.setAttribute('aria-hidden', 'true');
    var shine = document.createElement('span');
    shine.className = 'fns-disc-shine';
    shine.setAttribute('aria-hidden', 'true');

    var cover = document.createElement('span');
    cover.className = note.song && note.song.cover_url ? 'fns-disc-cover' : 'fns-disc-cover a';
    cover.setAttribute('aria-hidden', 'true');
    if (note.song && note.song.cover_url) {
      cover.style.backgroundImage = 'url("' + note.song.cover_url.replace(/"/g, '\\"') + '")';
    }

    var hole = document.createElement('span');
    hole.className = 'fns-disc-hole';
    hole.setAttribute('aria-hidden', 'true');

    spin.appendChild(grooves);
    spin.appendChild(shine);
    spin.appendChild(cover);
    spin.appendChild(hole);
    btn.appendChild(spin);
    floatWrap.appendChild(btn);

    // Side-only avatar badge + optional note bubble + "You" pill
    var meta = document.createElement('div');
    meta.className = 'fns-hc-cd-meta';
    meta.setAttribute('aria-hidden', 'true');

    var avWrap = document.createElement('div');
    avWrap.className = 'fns-hc-cd-av-wrap';

    if (note.note_text) {
      var nb = document.createElement('span');
      nb.className = 'fns-hc-cd-note';
      nb.textContent = note.note_text;
      avWrap.appendChild(nb);
    }

    var avUrl = owner && myInfo ? (myInfo.avatar_url || note.avatar_url || '') : (note.avatar_url || '');
    var av = createNoteAvatar(avUrl, note.full_name, note.username, 'fns-hc-cd-av');
    avWrap.appendChild(av);
    meta.appendChild(avWrap);

    if (owner) {
      var you = document.createElement('span');
      you.className = 'fns-hc-cd-you';
      you.textContent = 'You';
      meta.appendChild(you);
    }

    floatWrap.appendChild(meta);
    cd.appendChild(floatWrap);

    btn.addEventListener('click', function () {
      var thisId = Number(note.id);
      if (thisId === hcCenterNoteId) {
        if (!hcSwapping && hcPlayBtn) hcPlayBtn.click();
        return;
      }
      swapHoneycombCd(thisId);
    });

    return cd;
  }

  function setCdTransform(el, x, y, s) {
    if (!el) return;
    el.style.setProperty('--hc-x', x.toFixed(1) + 'px');
    el.style.setProperty('--hc-y', y.toFixed(1) + 'px');
    el.style.setProperty('--hc-s', s.toFixed(3));
  }

  function positionAllCds() {
    var metrics = getHoneycombMetrics();
    hcSlotCoords = computeHexSlots(hcSlotMap.length, metrics);
    updateHoneycombScaleAndBounds(hcSlotCoords, metrics);

    var centerEl = hcCdEls[String(hcCenterNoteId)];
    if (centerEl) {
      centerEl.classList.add('is-center');
      setCdTransform(centerEl, 0, 0, 1);
    }

    for (var i = 0; i < hcSlotMap.length; i++) {
      var el = hcCdEls[String(hcSlotMap[i])];
      if (!el) continue;
      el.classList.remove('is-center');
      if (metrics.isMobile) {
        setCdTransform(el, 0, 0, 1);
        el.classList.toggle('is-staggered', (i % 3) === 1);
      } else {
        el.classList.remove('is-staggered');
        var pt = hcSlotCoords[i];
        if (pt) setCdTransform(el, pt.x, pt.y, metrics.medScale);
      }
    }
    if (metrics.isMobile) syncMobileCenterCdTop();
  }

  // Smooth GPU-accelerated swap: tapped CD flies to center (scale 1),
  // old center CD shrinks into vacated slot (scale ~0.5), all others stay still.
  function swapHoneycombCd(targetNoteId) {
    if (hcSwapping) return;
    var nextId = Number(targetNoteId) || 0;
    var oldId = hcCenterNoteId;
    if (!nextId || nextId === oldId) return;

    var nextNote = findNoteById(nextId);
    if (!nextNote || !nextNote.song) return;

    var slotIdx = hcSlotMap.indexOf(nextId);
    if (slotIdx === -1) return;

    closeHcLikesSheet();
    clearTimeout(hcSwapTimer);
    clearTimeout(hcUiSwapTimer);

    var reduce = isReducedMotion();
    var metrics = getHoneycombMetrics();
    var pt = hcSlotCoords[slotIdx];
    var newCenterEl = hcCdEls[String(nextId)];
    var oldCenterEl = hcCdEls[String(oldId)];

    // Swap state so old center occupies the exact tapped slot
    hcCenterNoteId = nextId;
    hcSlotMap[slotIdx] = oldId;

    // Immediately stop old CD's spin and start the new note's clip
    stopNoteClip(false);
    playNoteClip(nextNote.song, nextNote.start_time || 0, 'honeycomb');

    if (oldCenterEl) {
      oldCenterEl.classList.remove('is-center', 'is-playing');
      oldCenterEl.classList.add('is-leaving-center');
      if (metrics.isMobile) {
        setCdTransform(oldCenterEl, 0, 0, 1);
        oldCenterEl.classList.toggle('is-staggered', (slotIdx % 3) === 1);
      } else if (pt) {
        oldCenterEl.classList.remove('is-staggered');
        setCdTransform(oldCenterEl, pt.x, pt.y, metrics.medScale);
      }
    }
    if (newCenterEl) {
      newCenterEl.classList.remove('is-staggered');
      newCenterEl.classList.add('is-center');
      setCdTransform(newCenterEl, 0, 0, 1);
    }
    if (metrics.isMobile) {
      requestAnimationFrame(syncMobileCenterCdTop);
    }

    if (reduce) {
      if (oldCenterEl) oldCenterEl.classList.remove('is-leaving-center');
      renderCenterUI(nextNote);
      updateClipButtons();
      return;
    }

    hcSwapping = true;
    if (hcUi) hcUi.classList.add('is-swapping');

    // Update center UI content while faded out, then fade back in as CD settles
    hcUiSwapTimer = setTimeout(function () {
      if (hcCenterNoteId === nextId) {
        renderCenterUI(nextNote);
        updateClipButtons();
      }
      if (hcUi) hcUi.classList.remove('is-swapping');
    }, 170);

    hcSwapTimer = setTimeout(function () {
      if (oldCenterEl) oldCenterEl.classList.remove('is-leaving-center');
      hcSwapping = false;
    }, HC_SWAP_MS);
  }

  function closeHcLikesSheet() {
    setInlineError(hcSheetError, '');
    if (hcSheetPanel) {
      hcSheetPanel.classList.remove('is-open');
      hcSheetPanel.setAttribute('aria-hidden', 'true');
    }
    if (hcModal) {
      hcModal.classList.remove('has-sheet-open');
    }
    var centerNote = findNoteById(hcCenterNoteId);
    if (hcLikeBtn && isOwnerNote(centerNote)) {
      hcLikeBtn.classList.remove('is-active');
      hcLikeBtn.setAttribute('aria-expanded', 'false');
    }
  }

  function loadHcLikes(noteId) {
    if (!noteId || !hcSheetList) return;
    setInlineError(hcSheetError, '');
    setListState(hcSheetList, 'Loading likes\u2026');
    fetchNoteJson(
      'api/friend-notes.php?action=likes&note_id=' + encodeURIComponent(noteId),
      undefined,
      'likes note_id=' + noteId
    )
      .then(function (data) {
        if (hcCenterNoteId !== noteId) return;
        if (!data || !data.ok) {
          setListState(hcSheetList, (data && data.error) ? data.error : 'Could not load likes.');
          return;
        }
        var ownerNote = findNoteById(noteId);
        if (ownerNote) {
          ownerNote.like_count = Number(data.like_count) || 0;
          setCenterLikeUI(ownerNote, false);
        }

        var list = Array.isArray(data.likes) ? data.likes : [];
        if (list.length === 0) {
          setListState(hcSheetList, 'No likes yet');
          return;
        }
        hcSheetList.textContent = '';
        list.forEach(function (u) {
          var row = document.createElement('a');
          row.className = 'fns-like-item';
          row.href = 'friend-profile.php?id=' + encodeURIComponent(u.user_id);

          row.appendChild(createNoteAvatar(u.avatar_url, u.full_name, u.username, 'av l28 flex-shrink-0'));

          var body = document.createElement('div');
          body.className = 'fns-sheet-row-body';

          var top = document.createElement('div');
          top.className = 'fns-sheet-row-top';

          var name = document.createElement('span');
          name.className = 'fns-sheet-row-name';
          name.textContent = u.full_name || ('@' + (u.username || 'user'));

          var time = document.createElement('span');
          time.className = 'fns-sheet-row-meta mono';
          time.textContent = u.time_ago || 'Just now';

          top.appendChild(name);
          top.appendChild(time);

          var handle = document.createElement('div');
          handle.className = 'fns-sheet-row-meta';
          handle.textContent = u.username ? ('@' + u.username) : '';

          body.appendChild(top);
          if (u.username) body.appendChild(handle);
          row.appendChild(body);
          hcSheetList.appendChild(row);
        });
      })
      .catch(function (err) {
        console.error('[FriendNotes] loadHcLikes failed', err);
        if (hcCenterNoteId === noteId) {
          setListState(hcSheetList, 'Network error loading likes.');
        }
      });
  }

  function toggleHcLikesSheet() {
    var centerNote = findNoteById(hcCenterNoteId);
    if (!centerNote || !isOwnerNote(centerNote) || !hcSheetPanel) return;
    if (hcSheetPanel.classList.contains('is-open')) {
      closeHcLikesSheet();
      return;
    }
    setInlineError(hcSheetError, '');
    if (hcSheetTitle) hcSheetTitle.textContent = 'Liked by';
    hcSheetPanel.classList.add('is-open');
    hcSheetPanel.setAttribute('aria-hidden', 'false');
    if (hcModal) hcModal.classList.add('has-sheet-open');
    if (hcLikeBtn) {
      hcLikeBtn.classList.add('is-active');
      hcLikeBtn.setAttribute('aria-expanded', 'true');
    }
    loadHcLikes(centerNote.id);
  }

  function openHoneycomb(noteId, triggerEl) {
    var note = findNoteById(noteId);
    if (!note || !note.song || !hcCds) return;

    clearTimeout(hcCloseTimer);
    clearTimeout(hcSwapTimer);
    clearTimeout(hcUiSwapTimer);
    hcSwapping = false;

    if (hcModal) {
      hcModal.classList.remove('is-closing');
    }
    closeHcLikesSheet();
    hcLastTriggerEl = triggerEl || document.activeElement || null;
    hcCenterNoteId = Number(note.id);
    hcPanX = 0;
    hcPanY = 0;

    // Order surrounding notes: my note first (if not center), then rest newest first
    var others = allActiveNotes.filter(function (n) {
      return Number(n.id) !== hcCenterNoteId;
    });
    others.sort(function (a, b) {
      var aMine = isOwnerNote(a) ? 0 : 1;
      var bMine = isOwnerNote(b) ? 0 : 1;
      if (aMine !== bMine) return aMine - bMine;
      return (Number(b.id) || 0) - (Number(a.id) || 0);
    });
    hcSlotMap = others.map(function (n) { return Number(n.id); });

    // Build ONE CD element per active note
    hcCds.textContent = '';
    hcCdEls = {};
    var reduce = isReducedMotion();

    var centerEl = buildNoteCdEl(note, 0);
    centerEl.classList.add('is-center');
    if (!reduce) centerEl.classList.add('is-enter');
    hcCdEls[String(note.id)] = centerEl;
    hcCds.appendChild(centerEl);

    others.forEach(function (n, idx) {
      var el = buildNoteCdEl(n, idx + 1);
      if (!reduce) el.classList.add('is-enter');
      hcCdEls[String(n.id)] = el;
      hcCds.appendChild(el);
    });

    renderCenterUI(note);
    if (hcUi) hcUi.classList.remove('is-swapping');
    if (hcModal) hcModal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');

    if (reduce) {
      positionAllCds();
    } else {
      // Staggered scale-in from center outward (instant grid placement on mobile)
      var metrics = getHoneycombMetrics();
      hcSlotCoords = computeHexSlots(hcSlotMap.length, metrics);
      updateHoneycombScaleAndBounds(hcSlotCoords, metrics);
      requestAnimationFrame(function () {
        centerEl.classList.remove('is-enter');
        setCdTransform(centerEl, 0, 0, 1);
        if (metrics.isMobile) {
          for (var m = 0; m < hcSlotMap.length; m++) {
            var mEl = hcCdEls[String(hcSlotMap[m])];
            if (mEl) {
              mEl.classList.remove('is-enter');
              mEl.classList.toggle('is-staggered', (m % 3) === 1);
              setCdTransform(mEl, 0, 0, 1);
            }
          }
          syncMobileCenterCdTop();
          return;
        }
        for (var i = 0; i < hcSlotMap.length; i++) {
          (function (slotIndex) {
            var sid = String(hcSlotMap[slotIndex]);
            var sEl = hcCdEls[sid];
            var pt = hcSlotCoords[slotIndex];
            if (!sEl || !pt) return;
            setTimeout(function () {
              if (hcCdEls[sid] !== sEl) return;
              sEl.classList.remove('is-enter');
              setCdTransform(sEl, pt.x, pt.y, metrics.medScale);
            }, Math.min(260, 40 + slotIndex * 30));
          })(i);
        }
      });
    }

    if (hcCloseBtn) {
      setTimeout(function () {
        if (hcModal && !hcModal.classList.contains('d-none')) hcCloseBtn.focus();
      }, 40);
    }

    playNoteClip(note.song, note.start_time || 0, 'honeycomb');
  }

  function closeAllNotePopups(shouldStopClip) {
    clearTimeout(hcSwapTimer);
    clearTimeout(hcUiSwapTimer);
    clearTimeout(hcCloseTimer);
    hcSwapping = false;

    var wasOpen = hcModal && !hcModal.classList.contains('d-none');
    closeHcLikesSheet();
    if (shouldStopClip !== false) {
      stopNoteClip(true);
    }

    var finishClose = function () {
      if (hcCds) hcCds.textContent = '';
      if (hcSheetList) hcSheetList.textContent = '';
      hcCdEls = {};
      hcCenterNoteId = 0;
      hcSlotMap = [];
      hcPanX = 0;
      hcPanY = 0;
      applyClusterTransform();
      if (hcModal) {
        hcModal.classList.remove('is-closing');
        hcModal.classList.add('d-none');
      }
      if (!fnModal || fnModal.classList.contains('d-none')) {
        document.body.classList.remove('ms-modal-open');
      }
      if (wasOpen && hcLastTriggerEl && typeof hcLastTriggerEl.focus === 'function') {
        var toFocus = hcLastTriggerEl;
        hcLastTriggerEl = null;
        if (document.body.contains(toFocus)) toFocus.focus();
      }
    };

    if (wasOpen && shouldStopClip !== false && !isReducedMotion() && hcModal) {
      hcModal.classList.add('is-closing');
      hcCloseTimer = setTimeout(finishClose, 180);
    } else {
      finishClose();
    }
  }

  function loadNotes() {
    fetch('api/friend-notes.php?action=list')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          renderEmpty(notesRow, (data && data.error) ? data.error : 'Could not load song notes.');
          return;
        }
        renderNotesRow(data);
      })
      .catch(function () {
        renderEmpty(notesRow, 'Could not load song notes right now.');
      })
      .then(function () {
        // Always load friends list (with streaks if available)
        loadLists();
      });
  }

  // Render clickable song rows (NO Select buttons) inside the New Song Note list
  function renderSongSuggestions(list, emptyMsg) {
    if (!fnResults) return;
    if (!list || list.length === 0) {
      renderEmpty(fnResults, emptyMsg);
      return;
    }
    fnResults.textContent = '';
    list.forEach(function (song) {
      var row = document.createElement('div');
      row.className = 'fn-song-row';
      row.setAttribute('role', 'button');
      row.setAttribute('tabindex', '0');

      var cover = document.createElement('span');
      cover.className = song.cover_url ? 'cv cv40 flex-shrink-0' : 'cv cv40 a flex-shrink-0';
      if (song.cover_url) {
        cover.style.backgroundImage = 'url("' + song.cover_url.replace(/"/g, '\\"') + '")';
        cover.style.backgroundSize = 'cover';
        cover.style.backgroundPosition = 'center';
      }

      var info = document.createElement('div');
      info.style.minWidth = '0';
      info.style.flex = '1';

      var title = document.createElement('div');
      title.className = 's-title text-truncate';
      title.style.fontSize = '14px';
      title.textContent = song.title;

      var artist = document.createElement('div');
      artist.className = 's-sub text-truncate';
      artist.textContent = song.artist;

      info.appendChild(title);
      info.appendChild(artist);

      var dur = document.createElement('span');
      dur.className = 'mono muted flex-shrink-0';
      dur.style.fontSize = '11px';
      dur.textContent = song.duration_f || '';

      row.appendChild(cover);
      row.appendChild(info);
      row.appendChild(dur);

      function selectSong() {
        pickedSong = song;
        pickedStartTime = 0;
        updatePreviewBubble();
        showClipperView();
      }
      row.addEventListener('click', selectSong);
      row.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          selectSong();
        }
      });

      fnResults.appendChild(row);
    });
  }

  function loadRecentModalSongs() {
    if (fnSuggestionsLabel) fnSuggestionsLabel.textContent = 'RECENTLY PLAYED';
    fetch('api/friend-notes.php?action=recent')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        recentModalSongs = (data && Array.isArray(data.songs)) ? data.songs : [];
        if (fnSearch && fnSearch.value.trim() === '') {
          renderSongSuggestions(recentModalSongs, 'No recently played songs yet. Search above to pick a song.');
        }
      })
      .catch(function () {
        if (fnSearch && fnSearch.value.trim() === '') {
          renderEmpty(fnResults, 'Type above to search for a song.');
        }
      });
  }

  function openNoteModal() {
    closeAllNotePopups(true);
    setFnError('');
    pickedSong = null;
    pickedStartTime = 0;
    if (fnSearch) fnSearch.value = '';
    if (fnText) fnText.value = '';
    updatePreviewBubble();
    if (fnViewClipper) fnViewClipper.classList.add('d-none');
    if (fnViewList) fnViewList.classList.remove('d-none');
    if (fnModal) fnModal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');
    loadRecentModalSongs();
    if (fnSearch) fnSearch.focus();
  }

  function closeNoteModal() {
    stopNoteClip(true);
    waveDragging = false;
    if (fnModal) fnModal.classList.add('d-none');
    document.body.classList.remove('ms-modal-open');
    setFnError('');
  }

  function searchSongsForNote(query) {
    if (fnSuggestionsLabel) fnSuggestionsLabel.textContent = 'SEARCH RESULTS';
    fetch('api/search-songs.php?q=' + encodeURIComponent(query))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!fnSearch || fnSearch.value.trim() !== query) return;
        var list = (data && Array.isArray(data.songs)) ? data.songs : [];
        renderSongSuggestions(list, 'No songs found.');
      })
      .catch(function () {
        setFnError('Could not search songs right now.');
      });
  }

  // CD Honeycomb Overlay listeners (close, drag pan, play/pause, like, owner actions)
  if (hcCloseBtn) hcCloseBtn.addEventListener('click', function () { closeAllNotePopups(true); });

  if (hcPanStage) {
    hcPanStage.addEventListener('pointerdown', function (e) {
      var sheetOpen = hcSheetPanel && hcSheetPanel.classList.contains('is-open');
      if (sheetOpen) return;
      if (window.innerWidth < 576) return; // Native vertical scroll on mobile grid
      if (e.target.closest('button, a, .fns-bubble')) return;
      hcPanning = true;
      hcPanMoved = false;
      hcPanStartX = e.clientX;
      hcPanStartY = e.clientY;
      hcPanBaseX = hcPanX;
      hcPanBaseY = hcPanY;
      if (hcPanMaxX > 0 || hcPanMaxY > 0) {
        hcPanStage.classList.add('is-panning');
        if (hcPanStage.setPointerCapture) {
          try { hcPanStage.setPointerCapture(e.pointerId); } catch (err) {}
        }
      }
    });

    hcPanStage.addEventListener('pointermove', function (e) {
      if (!hcPanning) return;
      var dx = e.clientX - hcPanStartX;
      var dy = e.clientY - hcPanStartY;
      if (Math.abs(dx) > 5 || Math.abs(dy) > 5) hcPanMoved = true;
      if (hcPanMaxX > 0 || hcPanMaxY > 0) {
        hcPanX = Math.max(-hcPanMaxX, Math.min(hcPanMaxX, hcPanBaseX + dx));
        hcPanY = Math.max(-hcPanMaxY, Math.min(hcPanMaxY, hcPanBaseY + dy));
        applyClusterTransform();
      }
    });

    function endHoneycombPan(e) {
      if (!hcPanning) return;
      hcPanning = false;
      hcPanStage.classList.remove('is-panning');
      if (!hcPanMoved && e.target && !e.target.closest('button, a, .fns-bubble')) {
        closeAllNotePopups(true);
      }
    }

    hcPanStage.addEventListener('pointerup', endHoneycombPan);
    hcPanStage.addEventListener('pointercancel', function () {
      hcPanning = false;
      hcPanStage.classList.remove('is-panning');
    });
  }

  if (hcModal) {
    hcModal.addEventListener('click', function (e) {
      var sheetOpen = hcSheetPanel && hcSheetPanel.classList.contains('is-open');
      if (sheetOpen) {
        var clickedInsideSheet = hcSheetPanel.contains(e.target);
        var clickedToggle = hcLikeBtn && hcLikeBtn.contains(e.target);
        if (!clickedInsideSheet && !clickedToggle) {
          closeHcLikesSheet();
        }
        return;
      }
      if (window.innerWidth < 576 && (e.target === hcPanStage || e.target === hcCluster || e.target === hcCds)) {
        closeAllNotePopups(true);
      }
    });
  }

  if (hcPlayBtn) {
    hcPlayBtn.addEventListener('click', function () {
      var centerNote = findNoteById(hcCenterNoteId);
      if (centerNote && centerNote.song) {
        toggleNoteClip(centerNote.song, centerNote.start_time || 0, 'honeycomb');
      }
    });
  }
  if (hcLikeBtn) {
    hcLikeBtn.addEventListener('click', function () {
      var targetNote = findNoteById(hcCenterNoteId);
      if (!targetNote || !targetNote.id) return;

      // Owner mode: toggle Liked-by sheet
      if (isOwnerNote(targetNote)) {
        toggleHcLikesSheet();
        return;
      }

      // Friend mode: optimistic like toggle stored on the note object in memory
      if (hcLikeInFlight) return;
      var prevLiked = !!targetNote.liked_by_me;
      var prevCount = Number(targetNote.like_count) || 0;
      var nextLiked = !prevLiked;
      var nextCount = Math.max(0, prevCount + (nextLiked ? 1 : -1));

      targetNote.liked_by_me = nextLiked;
      targetNote.like_count = nextCount;
      setCenterLikeUI(targetNote, true);
      hcLikeInFlight = true;

      var body = new URLSearchParams({
        action: 'like',
        note_id: String(targetNote.id)
      });
      fetchNoteJson(
        'api/friend-notes.php',
        {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        },
        'like note_id=' + targetNote.id
      )
        .then(function (data) {
          hcLikeInFlight = false;
          if (!data || !data.ok) {
            targetNote.liked_by_me = prevLiked;
            targetNote.like_count = prevCount;
            if (hcCenterNoteId === Number(targetNote.id)) {
              setCenterLikeUI(targetNote, false);
            }
            showMessage((data && data.error) ? data.error : 'Could not update like.', true);
            return;
          }
          targetNote.liked_by_me = !!data.liked;
          targetNote.like_count = Number(data.like_count) || 0;
          if (hcCenterNoteId === Number(targetNote.id)) {
            setCenterLikeUI(targetNote, false);
          }
        })
        .catch(function () {
          hcLikeInFlight = false;
          targetNote.liked_by_me = prevLiked;
          targetNote.like_count = prevCount;
          if (hcCenterNoteId === Number(targetNote.id)) {
            setCenterLikeUI(targetNote, false);
          }
          showMessage('Network error. Please try again.', true);
        });
    });
  }
  if (hcSheetClose) {
    hcSheetClose.addEventListener('click', closeHcLikesSheet);
  }
  if (hcNewBtn) hcNewBtn.addEventListener('click', openNoteModal);
  if (hcDeleteBtn) {
    hcDeleteBtn.addEventListener('click', function () {
      if (!myActiveNote || !myActiveNote.id) return;
      hcDeleteBtn.disabled = true;
      var body = new URLSearchParams({ action: 'delete', note_id: String(myActiveNote.id) });
      fetchNoteJson(
        'api/friend-notes.php',
        {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        },
        'delete note_id=' + myActiveNote.id
      )
        .then(function (data) {
          hcDeleteBtn.disabled = false;
          if (!data || !data.ok) {
            showMessage((data && data.error) ? data.error : 'Could not delete note.', true);
            return;
          }
          closeAllNotePopups(true);
          showMessage(data.message || 'Note deleted.', false);
          loadNotes();
        })
        .catch(function () {
          hcDeleteBtn.disabled = false;
          showMessage('Network error. Please try again.', true);
        });
    });
  }

  window.addEventListener('resize', function () {
    if (hcModal && !hcModal.classList.contains('d-none')) {
      positionAllCds();
    }
  });

  // Waveform drag (mouse and touch via Pointer Events)
  if (fnWaveViewport) {
    fnWaveViewport.addEventListener('pointerdown', function (e) {
      var dur = pickedSong ? Math.floor(Number(pickedSong.duration) || 0) : 0;
      if (!pickedSong || dur <= CLIP_LENGTH) return;
      waveDragging = true;
      waveDragStartX = e.clientX;
      waveDragStartOffset = waveOffsetX;
      fnWaveViewport.setPointerCapture(e.pointerId);
    });

    fnWaveViewport.addEventListener('pointermove', function (e) {
      if (!waveDragging || !pickedSong) return;
      var dur = Math.floor(Number(pickedSong.duration) || 0);
      var maxStart = Math.max(0, dur - CLIP_LENGTH);
      var dx = e.clientX - waveDragStartX;
      waveOffsetX = Math.max(waveMinOffset, Math.min(waveMaxOffset, waveDragStartOffset + dx));
      var span = waveMaxOffset - waveMinOffset;
      var ratio = span > 0 ? ((waveMaxOffset - waveOffsetX) / span) : 0;
      pickedStartTime = Math.round(ratio * maxStart);
      updateWaveformVisuals();
    });

    function finishWaveDrag() {
      if (!waveDragging) return;
      waveDragging = false;
      if (pickedSong) {
        playNoteClip(pickedSong, pickedStartTime, 'preview');
      }
    }

    fnWaveViewport.addEventListener('pointerup', finishWaveDrag);
    fnWaveViewport.addEventListener('pointercancel', finishWaveDrag);
  }

  // Clipper buttons (Back, Play/Pause, Finished) and Chosen Bar
  if (fnClipBack) fnClipBack.addEventListener('click', showListView);
  if (fnClipFinished) fnClipFinished.addEventListener('click', showListView);
  if (fnClipPlayBtn) {
    fnClipPlayBtn.addEventListener('click', function () {
      if (pickedSong) {
        toggleNoteClip(pickedSong, pickedStartTime, 'preview');
      }
    });
  }
  if (fnChosenBar) {
    fnChosenBar.addEventListener('click', showClipperView);
    fnChosenBar.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        showClipperView();
      }
    });
  }

  // Create modal listeners
  if (fnClose) fnClose.addEventListener('click', closeNoteModal);
  if (fnCancel) fnCancel.addEventListener('click', closeNoteModal);
  if (fnModal) {
    fnModal.addEventListener('click', function (e) {
      if (e.target === fnModal) closeNoteModal();
    });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      if (fnModal && !fnModal.classList.contains('d-none')) {
        closeNoteModal();
      } else if (hcModal && !hcModal.classList.contains('d-none')) {
        closeAllNotePopups(true);
      }
    }
  });
  if (fnText) {
    fnText.addEventListener('input', updatePreviewBubble);
  }
  if (fnSearch) {
    fnSearch.addEventListener('input', function () {
      var q = fnSearch.value.trim();
      clearTimeout(fnSearchTimer);
      if (q === '') {
        if (fnSuggestionsLabel) fnSuggestionsLabel.textContent = 'RECENTLY PLAYED';
        renderSongSuggestions(recentModalSongs, 'No recently played songs yet. Search above to pick a song.');
        return;
      }
      fnSearchTimer = setTimeout(function () {
        searchSongsForNote(q);
      }, 250);
    });
  }
  if (fnSave) {
    fnSave.addEventListener('click', function () {
      setFnError('');
      if (!pickedSong || !pickedSong.id) {
        setFnError('Please select a song first.');
        return;
      }
      var text = fnText ? fnText.value.trim() : '';
      if (text.length > 60) {
        setFnError('Note text must be 60 characters or fewer.');
        return;
      }

      fnSave.disabled = true;
      var body = new URLSearchParams({
        action: 'create',
        song_id: String(pickedSong.id),
        note_text: text,
        start_time: String(pickedStartTime || 0)
      });
      fetch('api/friend-notes.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          fnSave.disabled = false;
          if (!data || !data.ok) {
            setFnError((data && data.error) ? data.error : 'Could not post note.');
            return;
          }
          closeNoteModal();
          showMessage(data.message || 'Song note shared!', false);
          loadNotes();
        })
        .catch(function () {
          fnSave.disabled = false;
          setFnError('Network error. Please try again.');
        });
    });
  }

  // Sync equalizer bars & sheet play/pause button with footer player
  window.addEventListener('musicspot:playback-changed', function (e) {
    syncPlayingIndicators(e.detail);
  });

  // Initial load
  loadNotes();
});
