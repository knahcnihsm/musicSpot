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

  // My Note centered popup elements (box-less CD + owner bottom sheet)
  var mnsModal = document.getElementById('my-note-modal');
  var mnsCloseBtn = document.getElementById('mns-close-btn');
  var mnsDiscStage = document.getElementById('mns-disc-stage');
  var mnsDisc = document.getElementById('mns-disc');
  var mnsWave = document.getElementById('mns-wave');
  var mnsAvatar = document.getElementById('mns-avatar');
  var mnsCover = document.getElementById('mns-cover');
  var mnsSong = document.getElementById('mns-song');
  var mnsArtist = document.getElementById('mns-artist');
  var mnsPlayBtn = document.getElementById('mns-play-btn');
  var mnsPlayIcon = document.getElementById('mns-play-icon');
  var mnsPlayLabel = document.getElementById('mns-play-label');
  var mnsProgress = document.getElementById('mns-progress');
  var mnsClipLabel = document.getElementById('mns-clip-label');
  var mnsText = document.getElementById('mns-text');
  var mnsNewBtn = document.getElementById('mns-new-btn');
  var mnsDeleteBtn = document.getElementById('mns-delete-btn');
  var mnsLikeBtn = document.getElementById('mns-like-btn');
  var mnsLikeCount = document.getElementById('mns-like-count');
  var mnsSheetPanel = document.getElementById('mns-sheet-panel');
  var mnsSheetClose = document.getElementById('mns-sheet-close');
  var mnsSheetTitle = document.getElementById('mns-sheet-title');
  var mnsSheetList = document.getElementById('mns-sheet-list');
  var mnsSheetError = document.getElementById('mns-sheet-error');

  // Friend Note centered popup elements
  var fnsModal = document.getElementById('friend-note-view-modal');
  var fnsAvatar = document.getElementById('fns-avatar');
  var fnsName = document.getElementById('fns-name');
  var fnsTime = document.getElementById('fns-time');
  var fnsCloseBtn = document.getElementById('fns-close-btn');
  var fnsDiscStage = document.getElementById('fns-disc-stage');
  var fnsDisc = document.getElementById('fns-disc');
  var fnsWave = document.getElementById('fns-wave');
  var fnsCover = document.getElementById('fns-cover');
  var fnsSongTitle = document.getElementById('fns-song-title');
  var fnsSongArtist = document.getElementById('fns-song-artist');
  var fnsPlayBtn = document.getElementById('fns-play-btn');
  var fnsPlayIcon = document.getElementById('fns-play-icon');
  var fnsPlayLabel = document.getElementById('fns-play-label');
  var fnsProgress = document.getElementById('fns-progress');
  var fnsClipLabel = document.getElementById('fns-clip-label');
  var fnsNoteText = document.getElementById('fns-note-text');
  var fnsProfileLink = document.getElementById('fns-profile-link');
  var fnsLikeBtn = document.getElementById('fns-like-btn');
  var fnsLikeIcon = document.getElementById('fns-like-icon');
  var fnsLikeCount = document.getElementById('fns-like-count');
  var fnsLikeInFlight = false;

  // Separate Audio object for 30-second note clips (does NOT log to play_history)
  var CLIP_LENGTH = 30;
  var noteAudio = new Audio();
  noteAudio.preload = 'metadata';
  var footerAudio = document.getElementById('audio-player');
  var footerWasPlaying = false;
  var clipSongId = 0;
  var clipStartTime = 0;
  var clipEndTime = CLIP_LENGTH;
  var clipTargetUI = null; // 'mine', 'friend', or 'preview'
  var pendingClipSeek = null;

  var noteStreaks = {}; // { user_id: streakCount }
  var myInfo = null;
  var myActiveNote = null;
  var activeFriendNote = null;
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

  // Update clip Play/Pause buttons for My Note and Friend Note popups
  function updateClipButtons() {
    var isPlaying = !noteAudio.paused && !noteAudio.ended;
    var minePlaying = isPlaying && clipTargetUI === 'mine';
    var friendPlaying = isPlaying && clipTargetUI === 'friend';
    var previewPlaying = isPlaying && clipTargetUI === 'preview';

    if (mnsPlayIcon) mnsPlayIcon.className = minePlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill';
    if (mnsPlayLabel) mnsPlayLabel.textContent = minePlaying ? 'Pause' : 'Play';
    if (mnsDisc) mnsDisc.classList.toggle('is-playing', minePlaying);
    if (mnsDiscStage) mnsDiscStage.classList.toggle('is-playing', minePlaying);
    if (mnsWave) mnsWave.classList.toggle('is-playing', minePlaying);
    if (fnsPlayIcon) fnsPlayIcon.className = friendPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill';
    if (fnsPlayLabel) fnsPlayLabel.textContent = friendPlaying ? 'Pause' : 'Play';
    if (fnsDisc) fnsDisc.classList.toggle('is-playing', friendPlaying);
    if (fnsDiscStage) fnsDiscStage.classList.toggle('is-playing', friendPlaying);
    if (fnsWave) fnsWave.classList.toggle('is-playing', friendPlaying);
    if (fnClipPlayIcon) fnClipPlayIcon.className = previewPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill';
    if (fnClipPlayLabel) fnClipPlayLabel.textContent = previewPlaying ? 'Pause' : 'Play';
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
    if (mnsProgress) mnsProgress.style.width = '0%';
    if (fnsProgress) fnsProgress.style.width = '0%';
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

    if (clipTargetUI === 'mine' && mnsProgress) mnsProgress.style.width = pct + '%';
    if (clipTargetUI === 'friend' && fnsProgress) fnsProgress.style.width = pct + '%';

    // Update whole-song playhead inside the waveform clipper
    if (clipTargetUI === 'preview' && fnWholePlayhead && pickedSong && pickedSong.duration > 0) {
      var headPct = Math.max(0, Math.min(100, (noteAudio.currentTime / pickedSong.duration) * 100));
      fnWholePlayhead.style.left = headPct + '%';
    }

    // Stop automatically after 30 seconds
    if (noteAudio.currentTime >= clipEndTime) {
      noteAudio.pause();
      noteAudio.currentTime = clipStartTime;
      if (clipTargetUI === 'mine' && mnsProgress) mnsProgress.style.width = '100%';
      if (clipTargetUI === 'friend' && fnsProgress) fnsProgress.style.width = '100%';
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
      onClick: function () {
        if (myActiveNote) {
          openMyNoteSheet();
        } else {
          openNoteModal();
        }
      }
    }));

    // 2. Friends with active notes (<24h, not deleted)
    var fNotes = Array.isArray(data.friend_notes) ? data.friend_notes : [];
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
        onClick: function () {
          openFriendNoteSheet(note);
        }
      }));
    });

    if (window.musicSpotPlayer && typeof window.musicSpotPlayer.getAudioState === 'function') {
      syncPlayingIndicators(window.musicSpotPlayer.getAudioState());
    }
  }

  // Friend Note like & owner liked-by sheet helpers
  function setFnsLikeUI(liked, count, animate) {
    var safeCount = Math.max(0, Number(count) || 0);
    if (fnsLikeCount) fnsLikeCount.textContent = String(safeCount);
    if (fnsLikeIcon) fnsLikeIcon.className = liked ? 'bi bi-heart-fill' : 'bi bi-heart';
    if (fnsLikeBtn) {
      fnsLikeBtn.classList.toggle('is-liked', !!liked);
      fnsLikeBtn.setAttribute('aria-pressed', liked ? 'true' : 'false');
      fnsLikeBtn.setAttribute('aria-label', liked ? 'Unlike note' : 'Like note');
      if (animate) {
        fnsLikeBtn.classList.remove('fns-heart-pop');
        void fnsLikeBtn.offsetWidth;
        fnsLikeBtn.classList.add('fns-heart-pop');
      }
    }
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

  function closeMnsLikesSheet() {
    setInlineError(mnsSheetError, '');
    if (mnsSheetPanel) {
      mnsSheetPanel.classList.remove('is-open');
      mnsSheetPanel.setAttribute('aria-hidden', 'true');
    }
    if (mnsModal) {
      mnsModal.classList.remove('has-sheet-open');
    }
    if (mnsLikeBtn) {
      mnsLikeBtn.classList.remove('is-active');
      mnsLikeBtn.setAttribute('aria-expanded', 'false');
    }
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

  function setMnsLikeCount(likeCount) {
    if (mnsLikeCount) mnsLikeCount.textContent = String(Math.max(0, Number(likeCount) || 0));
  }

  function refreshMyNoteCounts(noteId) {
    fetchNoteJson('api/friend-notes.php?action=list', undefined, 'refresh my_note likes')
      .then(function (data) {
        if (!data || !data.ok || !data.my_note || data.my_note.id !== noteId) return;
        myActiveNote = data.my_note;
        setMnsLikeCount(myActiveNote.like_count);
      })
      .catch(function () {});
  }

  function loadMnsLikes(noteId) {
    if (!noteId || !mnsSheetList) return;
    setInlineError(mnsSheetError, '');
    setListState(mnsSheetList, 'Loading likes…');
    fetchNoteJson(
      'api/friend-notes.php?action=likes&note_id=' + encodeURIComponent(noteId),
      undefined,
      'likes note_id=' + noteId
    )
      .then(function (data) {
        if (!myActiveNote || myActiveNote.id !== noteId) return;
        if (!data || !data.ok) {
          setListState(mnsSheetList, (data && data.error) ? data.error : 'Could not load likes.');
          return;
        }
        myActiveNote.like_count = Number(data.like_count) || 0;
        setMnsLikeCount(myActiveNote.like_count);

        var list = Array.isArray(data.likes) ? data.likes : [];
        if (list.length === 0) {
          setListState(mnsSheetList, 'No likes yet');
          return;
        }
        mnsSheetList.textContent = '';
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
          mnsSheetList.appendChild(row);
        });
      })
      .catch(function (err) {
        console.error('[FriendNotes] loadMnsLikes failed', err);
        if (myActiveNote && myActiveNote.id === noteId) {
          setListState(mnsSheetList, 'Network error loading likes.');
        }
      });
  }

  function toggleMnsLikesSheet() {
    if (!myActiveNote || !myActiveNote.id || !mnsSheetPanel) return;
    if (mnsSheetPanel.classList.contains('is-open')) {
      closeMnsLikesSheet();
      return;
    }
    setInlineError(mnsSheetError, '');
    if (mnsSheetTitle) mnsSheetTitle.textContent = 'Liked by';
    mnsSheetPanel.classList.add('is-open');
    mnsSheetPanel.setAttribute('aria-hidden', 'false');
    if (mnsModal) mnsModal.classList.add('has-sheet-open');
    if (mnsLikeBtn) {
      mnsLikeBtn.classList.add('is-active');
      mnsLikeBtn.setAttribute('aria-expanded', 'true');
    }
    loadMnsLikes(myActiveNote.id);
  }

  // Centered modal helpers (My Note and Friend Note)
  function closeAllNotePopups(shouldStopClip) {
    closeMnsLikesSheet();
    if (mnsSheetList) mnsSheetList.textContent = '';
    if (mnsDisc) mnsDisc.classList.remove('is-playing');
    if (mnsDiscStage) mnsDiscStage.classList.remove('is-playing');
    if (mnsWave) mnsWave.classList.remove('is-playing');
    if (fnsDisc) fnsDisc.classList.remove('is-playing');
    if (fnsDiscStage) fnsDiscStage.classList.remove('is-playing');
    if (fnsWave) fnsWave.classList.remove('is-playing');
    if (mnsModal) mnsModal.classList.add('d-none');
    if (fnsModal) fnsModal.classList.add('d-none');
    if (shouldStopClip !== false) {
      stopNoteClip(true);
    }
    if (!fnModal || fnModal.classList.contains('d-none')) {
      document.body.classList.remove('ms-modal-open');
    }
  }

  function openMyNoteSheet() {
    if (!myActiveNote || !myActiveNote.song) return;
    closeAllNotePopups(false);
    if (mnsAvatar && myInfo) {
      window.musicSpotAvatar.fill(mnsAvatar, myInfo.avatar_url || '', myInfo.full_name, myInfo.username);
    }
    if (mnsCover) {
      if (myActiveNote.song.cover_url) {
        mnsCover.style.backgroundImage = 'url("' + myActiveNote.song.cover_url.replace(/"/g, '\\"') + '")';
        mnsCover.classList.remove('a');
      } else {
        mnsCover.style.backgroundImage = '';
        mnsCover.classList.add('a');
      }
    }
    if (mnsSong) mnsSong.textContent = myActiveNote.song.title;
    if (mnsArtist) mnsArtist.textContent = myActiveNote.song.artist;
    if (mnsClipLabel) {
      mnsClipLabel.textContent = formatClipRange(myActiveNote.start_time || 0, myActiveNote.song.duration || 0);
    }
    if (mnsText) {
      mnsText.textContent = myActiveNote.note_text || '';
      mnsText.classList.toggle('d-none', !myActiveNote.note_text);
    }
    setMnsLikeCount(myActiveNote.like_count);
    if (mnsModal) mnsModal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');

    // Refresh latest owner like count in background
    refreshMyNoteCounts(myActiveNote.id);
    playNoteClip(myActiveNote.song, myActiveNote.start_time || 0, 'mine');
  }

  function openFriendNoteSheet(note) {
    if (!note || !note.song) return;
    closeAllNotePopups(false);
    activeFriendNote = note;

    if (fnsAvatar) {
      window.musicSpotAvatar.fill(fnsAvatar, note.avatar_url || '', note.full_name, note.username);
    }
    if (fnsName) fnsName.textContent = note.full_name || ('@' + note.username);
    if (fnsTime) fnsTime.textContent = note.time_ago || 'Just now';

    if (fnsCover) {
      if (note.song.cover_url) {
        fnsCover.style.backgroundImage = 'url("' + note.song.cover_url.replace(/"/g, '\\"') + '")';
        fnsCover.classList.remove('a');
      } else {
        fnsCover.style.backgroundImage = '';
        fnsCover.classList.add('a');
      }
    }
    if (fnsSongTitle) fnsSongTitle.textContent = note.song.title;
    if (fnsSongArtist) fnsSongArtist.textContent = note.song.artist;
    if (fnsClipLabel) {
      fnsClipLabel.textContent = formatClipRange(note.start_time || 0, note.song.duration || 0);
    }
    if (fnsNoteText) {
      fnsNoteText.textContent = note.note_text || '';
      fnsNoteText.classList.toggle('d-none', !note.note_text);
    }
    if (fnsProfileLink) {
      fnsProfileLink.href = 'friend-profile.php?id=' + encodeURIComponent(note.user_id);
    }
    setFnsLikeUI(!!note.liked_by_me, note.like_count || 0, false);

    if (fnsModal) fnsModal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');

    // Play the friend's 30-second clip using the separate note Audio object
    playNoteClip(note.song, note.start_time || 0, 'friend');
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

  // My Note popup listeners
  if (mnsCloseBtn) mnsCloseBtn.addEventListener('click', function () { closeAllNotePopups(true); });
  if (mnsModal) {
    mnsModal.addEventListener('click', function (e) {
      var sheetOpen = mnsSheetPanel && mnsSheetPanel.classList.contains('is-open');
      if (sheetOpen) {
        var clickedInsideSheet = mnsSheetPanel.contains(e.target);
        var clickedToggle = mnsLikeBtn && mnsLikeBtn.contains(e.target);
        if (!clickedInsideSheet && !clickedToggle) {
          closeMnsLikesSheet();
        }
        return;
      }
      if (e.target === mnsModal || e.target.classList.contains('fns-modal--bare')) {
        closeAllNotePopups(true);
      }
    });
  }
  if (mnsPlayBtn) {
    mnsPlayBtn.addEventListener('click', function () {
      if (myActiveNote && myActiveNote.song) {
        toggleNoteClip(myActiveNote.song, myActiveNote.start_time || 0, 'mine');
      }
    });
  }
  if (mnsDisc) {
    mnsDisc.addEventListener('click', function () {
      if (mnsPlayBtn) mnsPlayBtn.click();
    });
    mnsDisc.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        if (mnsPlayBtn) mnsPlayBtn.click();
      }
    });
  }
  if (mnsLikeBtn) {
    mnsLikeBtn.addEventListener('click', toggleMnsLikesSheet);
  }
  if (mnsSheetClose) {
    mnsSheetClose.addEventListener('click', closeMnsLikesSheet);
  }
  if (mnsNewBtn) mnsNewBtn.addEventListener('click', openNoteModal);
  if (mnsDeleteBtn) {
    mnsDeleteBtn.addEventListener('click', function () {
      if (!myActiveNote || !myActiveNote.id) return;
      mnsDeleteBtn.disabled = true;
      var body = new URLSearchParams({ action: 'delete', note_id: String(myActiveNote.id) });
      fetch('api/friend-notes.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          mnsDeleteBtn.disabled = false;
          if (!data || !data.ok) {
            showMessage((data && data.error) ? data.error : 'Could not delete note.', true);
            return;
          }
          closeAllNotePopups(true);
          showMessage(data.message || 'Note deleted.', false);
          loadNotes();
        })
        .catch(function () {
          mnsDeleteBtn.disabled = false;
          showMessage('Network error. Please try again.', true);
        });
    });
  }

  // Friend Note popup listeners (closing popup stops the clip and resumes footer if needed)
  if (fnsCloseBtn) fnsCloseBtn.addEventListener('click', function () { closeAllNotePopups(true); });
  if (fnsModal) {
    fnsModal.addEventListener('click', function (e) {
      if (e.target === fnsModal || e.target.classList.contains('fns-modal--bare')) {
        closeAllNotePopups(true);
      }
    });
  }
  if (fnsPlayBtn) {
    fnsPlayBtn.addEventListener('click', function () {
      if (activeFriendNote && activeFriendNote.song) {
        toggleNoteClip(activeFriendNote.song, activeFriendNote.start_time || 0, 'friend');
      }
    });
  }
  if (fnsDisc) {
    fnsDisc.addEventListener('click', function () {
      if (fnsPlayBtn) fnsPlayBtn.click();
    });
    fnsDisc.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        if (fnsPlayBtn) fnsPlayBtn.click();
      }
    });
  }
  if (fnsLikeBtn) {
    fnsLikeBtn.addEventListener('click', function () {
      if (!activeFriendNote || !activeFriendNote.id || fnsLikeInFlight) return;
      var targetNote = activeFriendNote;
      var prevLiked = !!targetNote.liked_by_me;
      var prevCount = Number(targetNote.like_count) || 0;
      var nextLiked = !prevLiked;
      var nextCount = Math.max(0, prevCount + (nextLiked ? 1 : -1));

      // Optimistic update
      targetNote.liked_by_me = nextLiked;
      targetNote.like_count = nextCount;
      setFnsLikeUI(nextLiked, nextCount, true);
      fnsLikeInFlight = true;

      var body = new URLSearchParams({
        action: 'like',
        note_id: String(targetNote.id)
      });
      fetch('api/friend-notes.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          fnsLikeInFlight = false;
          if (!data || !data.ok) {
            targetNote.liked_by_me = prevLiked;
            targetNote.like_count = prevCount;
            if (activeFriendNote === targetNote) {
              setFnsLikeUI(prevLiked, prevCount, false);
            }
            showMessage((data && data.error) ? data.error : 'Could not update like.', true);
            return;
          }
          targetNote.liked_by_me = !!data.liked;
          targetNote.like_count = Number(data.like_count) || 0;
          if (activeFriendNote === targetNote) {
            setFnsLikeUI(targetNote.liked_by_me, targetNote.like_count, false);
          }
        })
        .catch(function () {
          fnsLikeInFlight = false;
          targetNote.liked_by_me = prevLiked;
          targetNote.like_count = prevCount;
          if (activeFriendNote === targetNote) {
            setFnsLikeUI(prevLiked, prevCount, false);
          }
          showMessage('Network error. Please try again.', true);
        });
    });
  }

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
      } else if ((mnsModal && !mnsModal.classList.contains('d-none')) || (fnsModal && !fnsModal.classList.contains('d-none'))) {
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
