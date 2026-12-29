// musicSpot Global Background Room Sync (loaded once on every logged-in page)
// Manages single 2s polling timer, server-backed room resume, queueing clicks,
// local note-clip muting, and the draggable floating Group Listening button/panel.
(function () {
  if (window.musicSpotRoom) return;

  var FAB_POS_KEY = 'musicspot_room_fab_pos';
  var POLL_MS = 2000;

  var state = {
    inRoom: false,
    room: null,
    members: [],
    playback: null,
    queue: [],
    audioBlocked: false,
    noteMuted: false,
    savedMutedBeforeNote: false,
    lastStateVersion: -1,
    sendingEndedForVersion: -1
  };

  var pollTimer = null;
  var fabEl = null;
  var fabCountEl = null;
  var panelEl = null;
  var resumeBarEl = null;
  var panelOpen = false;

  // Dispatch room state updates so group-listening.php & friends.php stay live
  function emitRoomState() {
    window.dispatchEvent(new CustomEvent('musicspot:room-state', {
      detail: {
        inRoom: state.inRoom,
        room: state.room,
        members: state.members,
        playback: state.playback,
        queue: state.queue,
        audioBlocked: state.audioBlocked
      }
    }));
    updateFriendsButton();
    updateFloatingUI();
  }

  // Keep the Friends page button synced ("Group Listening" vs "Return to room")
  function updateFriendsButton() {
    var btn = document.getElementById('friends-gl-btn');
    var lbl = document.getElementById('friends-gl-label');
    if (!btn || !lbl) return;

    if (state.inRoom && state.room && state.room.code) {
      lbl.textContent = 'Return to room';
      btn.setAttribute('href', 'group-listening.php?code=' + encodeURIComponent(state.room.code));
      btn.className = 'btn-p';
    } else {
      lbl.textContent = 'Group Listening';
      btn.setAttribute('href', 'group-listening.php');
      btn.className = 'btn-s';
    }
  }

  function showNotice(msg) {
    if (window.musicSpotPlayer && typeof window.musicSpotPlayer.showNotice === 'function') {
      window.musicSpotPlayer.showNotice(msg);
    }
  }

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

  function stopPolling() {
    if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
  }

  function startPolling() {
    stopPolling();
    pollTimer = setInterval(pollRoomState, POLL_MS);
  }

  // Attach/detach footer player room hooks
  function attachPlayerHooks() {
    var player = window.musicSpotPlayer;
    if (!player) return;
    if (typeof player.setRoomHandler === 'function') {
      player.setRoomHandler(handleLocalPlayerAction);
    }
    if (typeof player.setRoomQueueHandler === 'function') {
      player.setRoomQueueHandler(function (songIds) {
        queueAdd(songIds);
      });
    }
  }

  function detachPlayerHooks() {
    var player = window.musicSpotPlayer;
    if (!player) return;
    if (typeof player.setRoomHandler === 'function') {
      player.setRoomHandler(null);
    }
    if (typeof player.setRoomQueueHandler === 'function') {
      player.setRoomQueueHandler(null);
    }
  }

  // Apply playback received from the server (never triggers a control request back)
  function applyServerPlayback(playback, forceSeek) {
    if (!playback) {
      state.playback = null;
      return;
    }

    state.playback = playback;
    var version = Number(playback.state_version || 0);
    var isNewVersion = (version !== state.lastStateVersion);
    var player = window.musicSpotPlayer;

    if (!playback.song) {
      state.lastStateVersion = version;
      state.audioBlocked = false;
      if (player && typeof player.applyRemoteState === 'function') {
        player.applyRemoteState(null, 0, false, false);
      }
      return;
    }

    // Decide if we need to update local audio
    var needsSync = isNewVersion || Boolean(forceSeek);
    if (!needsSync && player && typeof player.getAudioState === 'function') {
      var local = player.getAudioState();
      var sameSong = Number(local.songId) === Number(playback.song.id);
      var drift = Math.abs(Number(local.currentTime || 0) - Number(playback.position_sec || 0));
      if (!sameSong || (playback.is_playing && drift > 2)) {
        needsSync = true;
      }
    }

    state.lastStateVersion = version;

    if (needsSync && player && typeof player.applyRemoteState === 'function') {
      player.applyRemoteState(
        playback.song,
        Number(playback.position_sec || 0),
        Boolean(playback.is_playing),
        Boolean(forceSeek || isNewVersion)
      ).then(function (result) {
        state.audioBlocked = Boolean(result && result.blocked);
        updateFloatingUI();
        window.dispatchEvent(new CustomEvent('musicspot:room-state', {
          detail: {
            inRoom: state.inRoom,
            room: state.room,
            members: state.members,
            playback: state.playback,
            queue: state.queue,
            audioBlocked: state.audioBlocked
          }
        }));
      });
    }
  }

  function applyFullRoomPayload(data, forceSeek) {
    state.inRoom = true;
    state.room = data.room;
    state.members = Array.isArray(data.members) ? data.members : [];
    state.queue = Array.isArray(data.queue) ? data.queue : [];
    attachPlayerHooks();
    if (data.playback) {
      applyServerPlayback(data.playback, forceSeek);
    }
    startPolling();
    emitRoomState();
  }

  function clearRoomState(noticeMessage) {
    stopPolling();
    state.inRoom = false;
    state.room = null;
    state.members = [];
    state.playback = null;
    state.queue = [];
    state.audioBlocked = false;
    state.lastStateVersion = -1;
    state.sendingEndedForVersion = -1;
    panelOpen = false;

    if (state.noteMuted) {
      muteForNoteClip(false);
    }
    detachPlayerHooks();
    emitRoomState();
    if (noticeMessage) {
      showNotice(noticeMessage);
    }
  }

  // Single 2-second poll shared across the entire app
  function pollRoomState() {
    if (!state.inRoom || !state.room || !state.room.code) {
      stopPolling();
      return;
    }

    fetch('api/rooms.php?action=state&code=' + encodeURIComponent(state.room.code))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          clearRoomState((data && data.error) ? data.error : 'Disconnected from room.');
          return;
        }
        if (!data.room || !data.room.is_active) {
          clearRoomState('This room has ended.');
          return;
        }
        state.room = data.room;
        state.members = Array.isArray(data.members) ? data.members : [];
        state.queue = Array.isArray(data.queue) ? data.queue : [];
        if (data.playback) {
          applyServerPlayback(data.playback, false);
        }
        emitRoomState();
      })
      .catch(function () {
        // Keep polling silently on brief network blip
      });
  }

  // Send control action (play / pause / seek / prev) to the server
  function sendControl(songId, positionSec, isPlaying, applyLocally) {
    if (!state.inRoom || !state.room || !state.room.code) return Promise.resolve(null);

    var body = new URLSearchParams({
      action: 'control',
      code: state.room.code,
      song_id: String(songId || 0),
      position_sec: String(Math.max(0, Number(positionSec) || 0).toFixed(2)),
      is_playing: isPlaying ? '1' : '0'
    });

    return fetch('api/rooms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          showNotice((data && data.error) ? data.error : 'Could not sync playback.');
          return data;
        }
        state.room = data.room;
        state.members = Array.isArray(data.members) ? data.members : [];
        state.queue = Array.isArray(data.queue) ? data.queue : [];
        if (data.playback) {
          state.audioBlocked = false;
          if (applyLocally) {
            applyServerPlayback(data.playback, true);
          } else {
            state.playback = data.playback;
            state.lastStateVersion = Number(data.playback.state_version || 0);
          }
        }
        emitRoomState();
        return data;
      })
      .catch(function () {
        showNotice('Network error syncing playback.');
        return null;
      });
  }

  // Add one or up to 50 songs to the shared room queue (position: 'end' or 'first')
  function queueAdd(songIds, position) {
    if (!state.inRoom || !state.room || !state.room.code) return Promise.resolve(null);
    var arr = Array.isArray(songIds) ? songIds : [songIds];
    var clean = [];
    for (var i = 0; i < arr.length && clean.length < 50; i++) {
      var id = Number(arr[i]);
      if (id > 0) clean.push(id);
    }
    if (clean.length === 0) return Promise.resolve(null);

    var body = new URLSearchParams();
    body.append('action', 'queue_add');
    body.append('code', state.room.code);
    if (position === 'first') {
      body.append('position', 'first');
    }
    clean.forEach(function (sid) { body.append('song_ids[]', String(sid)); });

    return fetch('api/rooms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          showNotice((data && data.error) ? data.error : 'Could not add to queue.');
          return data;
        }
        state.members = Array.isArray(data.members) ? data.members : [];
        state.queue = Array.isArray(data.queue) ? data.queue : [];
        showNotice(data.message || 'Added to queue');
        emitRoomState();
        return data;
      })
      .catch(function () {
        showNotice('Network error adding to queue.');
        return null;
      });
  }

  function queueRemove(queueId) {
    if (!state.inRoom || !state.room || !state.room.code) return Promise.resolve(null);
    var body = new URLSearchParams({
      action: 'queue_remove',
      code: state.room.code,
      queue_id: String(queueId)
    });

    return fetch('api/rooms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          showNotice((data && data.error) ? data.error : 'Could not remove from queue.');
          return data;
        }
        state.queue = Array.isArray(data.queue) ? data.queue : [];
        emitRoomState();
        return data;
      })
      .catch(function () {
        showNotice('Network error updating queue.');
        return null;
      });
  }

  function queuePlay(queueId) {
    if (!state.inRoom || !state.room || !state.room.code) return Promise.resolve(null);
    var body = new URLSearchParams({
      action: 'queue_play',
      code: state.room.code,
      queue_id: String(queueId)
    });

    return fetch('api/rooms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          showNotice((data && data.error) ? data.error : 'Could not play queued song.');
          return data;
        }
        state.audioBlocked = false;
        state.members = Array.isArray(data.members) ? data.members : [];
        state.queue = Array.isArray(data.queue) ? data.queue : [];
        if (data.playback) {
          applyServerPlayback(data.playback, true);
        }
        emitRoomState();
        return data;
      })
      .catch(function () {
        showNotice('Network error playing queued song.');
        return null;
      });
  }

  function queueNext(finishedSongId, isManual) {
    if (!state.inRoom || !state.room || !state.room.code) return Promise.resolve(null);
    var body = new URLSearchParams({
      action: 'queue_next',
      code: state.room.code,
      finished_song_id: String(finishedSongId || 0),
      manual: isManual ? '1' : '0'
    });

    return fetch('api/rooms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          showNotice((data && data.error) ? data.error : 'Could not advance queue.');
          return data;
        }
        state.members = Array.isArray(data.members) ? data.members : [];
        state.queue = Array.isArray(data.queue) ? data.queue : [];
        if (data.playback && !data.duplicate_ignored) {
          state.audioBlocked = false;
          applyServerPlayback(data.playback, true);
        }
        emitRoomState();
        return data;
      })
      .catch(function () {
        showNotice('Network error advancing queue.');
        return null;
      });
  }

  function createRoom() {
    var body = new URLSearchParams({ action: 'create' });
    return fetch('api/rooms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.ok) {
          state.lastStateVersion = -1;
          state.sendingEndedForVersion = -1;
          state.audioBlocked = false;
          applyFullRoomPayload(data, true);
        }
        return data;
      });
  }

  function joinRoom(code, switchRoom) {
    var params = {
      action: 'join',
      code: String(code || '').trim().toUpperCase()
    };
    if (switchRoom) {
      params.switch_room = '1';
    }
    var body = new URLSearchParams(params);
    return fetch('api/rooms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        // Ask before leaving another active room
        if (data && !data.ok && data.confirm_switch) {
          if (window.confirm(data.error || 'Leave your current room and join this one?')) {
            return joinRoom(code, true);
          }
          return { ok: false, cancelled: true };
        }
        if (data && data.ok) {
          state.lastStateVersion = -1;
          state.sendingEndedForVersion = -1;
          state.audioBlocked = false;
          applyFullRoomPayload(data, true);
        }
        return data;
      });
  }

  // Shared "Invite friends" modal (usable from room page & floating panel on any page)
  var inviteModalEl = null;
  function closeInviteModal() {
    if (inviteModalEl) inviteModalEl.classList.add('d-none');
    document.body.classList.remove('ms-modal-open');
  }

  function ensureInviteModal() {
    if (inviteModalEl) return inviteModalEl;
    inviteModalEl = document.createElement('div');
    inviteModalEl.id = 'gl-invite-modal';
    inviteModalEl.className = 'ms-modal-backdrop d-none';
    inviteModalEl.setAttribute('role', 'dialog');
    inviteModalEl.setAttribute('aria-modal', 'true');
    inviteModalEl.setAttribute('aria-label', 'Invite friends to room');

    var box = document.createElement('div');
    box.className = 'ms-modal';
    box.style.width = '420px';
    box.style.maxWidth = 'calc(100vw - 24px)';

    var head = document.createElement('div');
    head.className = 'ms-modal-head';
    var h2 = document.createElement('h2');
    h2.className = 'mb-0';
    h2.style.fontSize = '18px';
    h2.textContent = 'Invite friends';
    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn btn-sm border-0 bg-transparent muted p-1';
    closeBtn.setAttribute('aria-label', 'Close');
    var xi = document.createElement('i');
    xi.className = 'bi bi-x-lg';
    closeBtn.appendChild(xi);
    closeBtn.addEventListener('click', closeInviteModal);
    head.appendChild(h2);
    head.appendChild(closeBtn);

    var body = document.createElement('div');
    body.className = 'ms-modal-body';
    body.id = 'gl-invite-list';
    body.style.maxHeight = '55vh';
    body.style.overflowY = 'auto';

    box.appendChild(head);
    box.appendChild(body);
    inviteModalEl.appendChild(box);
    inviteModalEl.addEventListener('click', function (e) {
      if (e.target === inviteModalEl) closeInviteModal();
    });
    document.body.appendChild(inviteModalEl);
    return inviteModalEl;
  }

  function sendRoomInvite(friendId, btn) {
    if (!state.inRoom || !state.room || !state.room.code) return;
    if (btn) btn.disabled = true;

    var body = new URLSearchParams({
      action: 'invite',
      code: state.room.code,
      friend_id: String(friendId)
    });
    fetch('api/rooms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          if (btn) btn.disabled = false;
          showNotice((data && data.error) ? data.error : 'Could not send invite.');
          return;
        }
        if (btn) {
          btn.textContent = 'Invited';
          btn.className = 'btn-s btn-sm2 flex-shrink-0';
          btn.disabled = true;
        }
        showNotice(data.message || 'Invite sent!');
      })
      .catch(function () {
        if (btn) btn.disabled = false;
        showNotice('Network error sending invite.');
      });
  }

  function openInviteModal() {
    if (!state.inRoom || !state.room || !state.room.code) return;
    panelOpen = false;
    updateFloatingUI();

    var modal = ensureInviteModal();
    var listEl = document.getElementById('gl-invite-list');
    listEl.textContent = '';
    var loading = document.createElement('p');
    loading.className = 'muted small mb-0';
    loading.textContent = 'Loading friends...';
    listEl.appendChild(loading);

    modal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');

    fetch('api/rooms.php?action=friends_to_invite&code=' + encodeURIComponent(state.room.code))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        listEl.textContent = '';
        if (!data || !data.ok) {
          var err = document.createElement('p');
          err.className = 'c-rose small mb-0';
          err.textContent = (data && data.error) ? data.error : 'Could not load friends.';
          listEl.appendChild(err);
          return;
        }
        var friends = Array.isArray(data.friends) ? data.friends : [];
        if (friends.length === 0) {
          var empty = document.createElement('p');
          empty.className = 'muted small mb-0';
          empty.textContent = 'You have no accepted friends to invite yet.';
          listEl.appendChild(empty);
          return;
        }
        friends.forEach(function (fr) {
          var row = document.createElement('div');
          row.className = 'd-flex align-items-center justify-content-between gap-2 py-2 border-bottom';
          row.style.borderColor = 'var(--line)';

          var left = document.createElement('div');
          left.className = 'd-flex align-items-center gap-2 min-w-0';
          var av = window.musicSpotAvatar.create(fr.avatar_url || '', fr.full_name, fr.username, 'av l36 sage flex-shrink-0');
          var txt = document.createElement('div');
          txt.style.minWidth = '0';
          var name = document.createElement('div');
          name.className = 's-title text-truncate';
          name.style.fontSize = '14px';
          name.textContent = fr.full_name || fr.username;
          var uname = document.createElement('div');
          uname.className = 's-sub text-truncate';
          uname.textContent = '@' + fr.username;
          txt.appendChild(name);
          txt.appendChild(uname);
          left.appendChild(av);
          left.appendChild(txt);

          var actionBtn = document.createElement('button');
          actionBtn.type = 'button';
          if (fr.already_in_room) {
            actionBtn.className = 'btn-s btn-sm2 flex-shrink-0';
            actionBtn.textContent = 'In room';
            actionBtn.disabled = true;
          } else if (fr.already_invited) {
            actionBtn.className = 'btn-s btn-sm2 flex-shrink-0';
            actionBtn.textContent = 'Invited';
            actionBtn.disabled = true;
          } else {
            actionBtn.className = 'btn-p btn-sm2 flex-shrink-0';
            actionBtn.textContent = 'Invite';
            actionBtn.addEventListener('click', function () {
              sendRoomInvite(fr.user_id, actionBtn);
            });
          }

          row.appendChild(left);
          row.appendChild(actionBtn);
          listEl.appendChild(row);
        });
      })
      .catch(function () {
        listEl.textContent = '';
        var err = document.createElement('p');
        err.className = 'c-rose small mb-0';
        err.textContent = 'Network error loading friends.';
        listEl.appendChild(err);
      });
  }

  function leaveRoom() {
    if (!state.inRoom || !state.room || !state.room.code) {
      clearRoomState();
      return Promise.resolve({ ok: true, message: 'Left room.' });
    }
    var leavingCode = state.room.code;
    stopPolling();
    var body = new URLSearchParams({ action: 'leave', code: leavingCode });
    return fetch('api/rooms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        clearRoomState((data && data.message) ? data.message : 'You left the room.');
        return data;
      })
      .catch(function () {
        clearRoomState('Left room.');
        return { ok: true };
      });
  }

  function resumeAudio() {
    state.audioBlocked = false;
    if (state.playback && state.playback.song) {
      applyServerPlayback(state.playback, true);
    }
    updateFloatingUI();
  }

  // Mute/unmute room audio locally ONLY while a Friend Note clip plays (never pauses others)
  function muteForNoteClip(shouldMute) {
    var audio = document.getElementById('audio-player');
    if (!audio) return;

    if (shouldMute) {
      if (!state.noteMuted) {
        state.savedMutedBeforeNote = audio.muted;
        state.noteMuted = true;
      }
      audio.muted = true;
    } else if (state.noteMuted) {
      state.noteMuted = false;
      audio.muted = state.savedMutedBeforeNote;
      // Re-sync local position smoothly after the clip ends
      if (state.inRoom && state.playback && state.playback.song) {
        pollRoomState();
      }
    }
  }

  // Hook invoked by player.js for footer controls while inside a room
  function handleLocalPlayerAction(event) {
    if (!state.inRoom || !event) return;
    if (event.type === 'ended') {
      if (state.sendingEndedForVersion === state.lastStateVersion) return;
      state.sendingEndedForVersion = state.lastStateVersion;
      var endedId = event.song ? Number(event.song.id) : 0;
      queueNext(endedId, false);
      return;
    }
    if (event.type === 'next') {
      var curId = event.song ? Number(event.song.id) : 0;
      queueNext(curId, true);
      return;
    }
    var songId = event.song ? Number(event.song.id) : 0;
    if (!songId) return;
    sendControl(songId, event.position || 0, Boolean(event.isPlaying), false);
  }

  // ------------------------------------------------------------------
  // Draggable Floating Group Button + Mini Panel + "Tap to resume" bar
  // ------------------------------------------------------------------
  function loadFabPosition() {
    try {
      var raw = localStorage.getItem(FAB_POS_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }

  function saveFabPosition(left, top) {
    try {
      localStorage.setItem(FAB_POS_KEY, JSON.stringify({ left: Math.round(left), top: Math.round(top) }));
    } catch (e) {
      // Ignore storage errors
    }
  }

  function clampFabPosition(left, top) {
    var margin = 12;
    var size = 54;
    var maxLeft = Math.max(margin, window.innerWidth - size - margin);
    var maxTop = Math.max(margin, window.innerHeight - size - 88);
    return {
      left: Math.max(margin, Math.min(maxLeft, left)),
      top: Math.max(margin, Math.min(maxTop, top))
    };
  }

  function positionPanelNearFab() {
    if (!fabEl || !panelEl) return;
    var rect = fabEl.getBoundingClientRect();
    var pWidth = Math.min(320, window.innerWidth - 24);
    panelEl.style.width = pWidth + 'px';

    var left = rect.right - pWidth;
    left = Math.max(12, Math.min(window.innerWidth - pWidth - 12, left));
    panelEl.style.left = left + 'px';

    if (rect.top > 360) {
      panelEl.style.top = 'auto';
      panelEl.style.bottom = (window.innerHeight - rect.top + 10) + 'px';
    } else {
      panelEl.style.bottom = 'auto';
      panelEl.style.top = (rect.bottom + 10) + 'px';
    }
  }

  function ensureFloatingElements() {
    if (fabEl) return;

    // 1. "Tap to resume" pill when browser blocks autoplay on navigation
    resumeBarEl = document.createElement('button');
    resumeBarEl.type = 'button';
    resumeBarEl.id = 'gl-tap-resume-btn';
    resumeBarEl.className = 'gl-resume-pill d-none';
    var ri = document.createElement('i');
    ri.className = 'bi bi-volume-up-fill';
    var rs = document.createElement('span');
    rs.textContent = 'Tap to resume room audio';
    resumeBarEl.appendChild(ri);
    resumeBarEl.appendChild(rs);
    resumeBarEl.addEventListener('click', resumeAudio);
    document.body.appendChild(resumeBarEl);

    // 2. Round draggable floating button
    fabEl = document.createElement('button');
    fabEl.type = 'button';
    fabEl.id = 'gl-fab';
    fabEl.className = 'gl-fab d-none';
    fabEl.setAttribute('aria-label', 'Group Listening room');
    fabEl.setAttribute('aria-expanded', 'false');

    var icon = document.createElement('i');
    icon.className = 'bi bi-people-fill';
    fabCountEl = document.createElement('span');
    fabCountEl.className = 'gl-fab-count';
    fabCountEl.textContent = '0';
    fabEl.appendChild(icon);
    fabEl.appendChild(fabCountEl);

    var saved = loadFabPosition();
    var initPos = saved
      ? clampFabPosition(Number(saved.left), Number(saved.top))
      : clampFabPosition(window.innerWidth - 72, window.innerHeight - 160);
    fabEl.style.left = initPos.left + 'px';
    fabEl.style.top = initPos.top + 'px';

    // Pointer Events drag (mouse + touch), keeping button inside screen & ignoring drags on click
    var dragging = false;
    var didDrag = false;
    var startX = 0;
    var startY = 0;
    var originLeft = 0;
    var originTop = 0;

    fabEl.addEventListener('pointerdown', function (e) {
      dragging = true;
      didDrag = false;
      startX = e.clientX;
      startY = e.clientY;
      var rect = fabEl.getBoundingClientRect();
      originLeft = rect.left;
      originTop = rect.top;
      fabEl.setPointerCapture(e.pointerId);
    });

    fabEl.addEventListener('pointermove', function (e) {
      if (!dragging) return;
      var dx = e.clientX - startX;
      var dy = e.clientY - startY;
      if (Math.hypot(dx, dy) > 6) {
        didDrag = true;
      }
      if (!didDrag) return;
      var pos = clampFabPosition(originLeft + dx, originTop + dy);
      fabEl.style.left = pos.left + 'px';
      fabEl.style.top = pos.top + 'px';
      if (panelOpen) positionPanelNearFab();
    });

    function endDrag(e) {
      if (!dragging) return;
      dragging = false;
      if (didDrag) {
        var rect = fabEl.getBoundingClientRect();
        saveFabPosition(rect.left, rect.top);
      }
    }

    fabEl.addEventListener('pointerup', endDrag);
    fabEl.addEventListener('pointercancel', endDrag);
    fabEl.addEventListener('click', function () {
      if (didDrag) {
        didDrag = false;
        return;
      }
      panelOpen = !panelOpen;
      updateFloatingUI();
    });

    document.body.appendChild(fabEl);

    // 3. Compact floating panel
    panelEl = document.createElement('div');
    panelEl.id = 'gl-fab-panel';
    panelEl.className = 'gl-fab-panel d-none';
    panelEl.setAttribute('role', 'dialog');
    panelEl.setAttribute('aria-label', 'Group Listening room panel');
    document.body.appendChild(panelEl);

    document.addEventListener('click', function (e) {
      if (!panelOpen) return;
      if (fabEl.contains(e.target) || panelEl.contains(e.target)) return;
      panelOpen = false;
      updateFloatingUI();
    });

    window.addEventListener('resize', function () {
      if (!fabEl) return;
      var rect = fabEl.getBoundingClientRect();
      var pos = clampFabPosition(rect.left, rect.top);
      fabEl.style.left = pos.left + 'px';
      fabEl.style.top = pos.top + 'px';
      if (panelOpen) positionPanelNearFab();
    });
  }

  function renderPanelContents() {
    if (!panelEl || !state.inRoom || !state.room) return;
    panelEl.textContent = '';

    // Header
    var head = document.createElement('div');
    head.className = 'd-flex justify-content-between align-items-center pb-2 mb-2 border-bottom';
    head.style.borderColor = 'var(--line)';
    var codeWrap = document.createElement('div');
    var k = document.createElement('div');
    k.className = 'mono muted';
    k.style.fontSize = '10px';
    k.textContent = 'GROUP ROOM';
    var code = document.createElement('div');
    code.className = 'mono c-sage fw-bold';
    code.style.letterSpacing = '2px';
    code.textContent = state.room.code;
    codeWrap.appendChild(k);
    codeWrap.appendChild(code);

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn btn-sm border-0 bg-transparent muted p-1';
    closeBtn.setAttribute('aria-label', 'Close panel');
    var xi = document.createElement('i');
    xi.className = 'bi bi-x-lg';
    closeBtn.appendChild(xi);
    closeBtn.addEventListener('click', function () {
      panelOpen = false;
      updateFloatingUI();
    });
    head.appendChild(codeWrap);
    head.appendChild(closeBtn);
    panelEl.appendChild(head);

    // Now Playing
    var npLabel = document.createElement('div');
    npLabel.className = 'mono muted mb-1';
    npLabel.style.fontSize = '10px';
    npLabel.textContent = 'NOW PLAYING';
    panelEl.appendChild(npLabel);

    var npRow = document.createElement('div');
    npRow.className = 'd-flex align-items-center gap-2 mb-2';
    var npCover = document.createElement('span');
    npCover.className = 'cv cv40 flex-shrink-0';
    npCover.style.backgroundSize = 'cover';
    npCover.style.backgroundPosition = 'center';
    var npTxt = document.createElement('div');
    npTxt.style.minWidth = '0';
    npTxt.style.flex = '1';
    var npTitle = document.createElement('div');
    npTitle.className = 's-title text-truncate';
    npTitle.style.fontSize = '13px';
    var npArtist = document.createElement('div');
    npArtist.className = 's-sub text-truncate';

    if (state.playback && state.playback.song) {
      setCover(npCover, state.playback.song.cover_url || '');
      npTitle.textContent = state.playback.song.title;
      npArtist.textContent = state.playback.song.artist + (state.playback.is_playing ? ' \u2022 Playing' : ' \u2022 Paused');
    } else {
      setCover(npCover, '');
      npTitle.textContent = 'No song playing';
      npArtist.textContent = 'Pick a song in the room';
    }
    npTxt.appendChild(npTitle);
    npTxt.appendChild(npArtist);
    npRow.appendChild(npCover);
    npRow.appendChild(npTxt);
    panelEl.appendChild(npRow);

    if (state.audioBlocked && state.playback && state.playback.is_playing) {
      var resBtn = document.createElement('button');
      resBtn.type = 'button';
      resBtn.className = 'btn-p btn-sm2 btn-block mb-2';
      resBtn.textContent = 'Tap to resume';
      resBtn.addEventListener('click', resumeAudio);
      panelEl.appendChild(resBtn);
    }

    // Members
    var mLabel = document.createElement('div');
    mLabel.className = 'mono muted mt-2 mb-1';
    mLabel.style.fontSize = '10px';
    mLabel.textContent = 'MEMBERS (' + state.members.length + ')';
    panelEl.appendChild(mLabel);

    var mWrap = document.createElement('div');
    mWrap.className = 'd-flex flex-wrap gap-1 mb-2';
    state.members.forEach(function (m) {
      var av = window.musicSpotAvatar.create(
        m.avatar_url || '',
        m.full_name,
        m.username,
        m.is_host ? 'av l28 gold' : 'av l28 sage'
      );
      av.title = (m.full_name || m.username) + (m.is_host ? ' (Host)' : '');
      mWrap.appendChild(av);
    });
    panelEl.appendChild(mWrap);

    // Queue preview
    var qLabel = document.createElement('div');
    qLabel.className = 'mono muted mt-2 mb-1';
    qLabel.style.fontSize = '10px';
    qLabel.textContent = 'UP NEXT (' + state.queue.length + ')';
    panelEl.appendChild(qLabel);

    var qList = document.createElement('div');
    qList.className = 'gl-fab-queue mb-3';
    if (state.queue.length === 0) {
      var qEmpty = document.createElement('div');
      qEmpty.className = 's-sub';
      qEmpty.textContent = 'Queue is empty';
      qList.appendChild(qEmpty);
    } else {
      state.queue.slice(0, 5).forEach(function (item) {
        var qRow = document.createElement('div');
        qRow.className = 's-title text-truncate py-1';
        qRow.style.fontSize = '12px';
        qRow.textContent = item.title + ' \u2022 ' + item.artist;
        qList.appendChild(qRow);
      });
      if (state.queue.length > 5) {
        var more = document.createElement('div');
        more.className = 's-sub';
        more.textContent = '+ ' + (state.queue.length - 5) + ' more';
        qList.appendChild(more);
      }
    }
    panelEl.appendChild(qList);

    // Actions: Invite friends, Open room, Leave
    var inviteBtn = document.createElement('button');
    inviteBtn.type = 'button';
    inviteBtn.className = 'btn-p btn-sm2 btn-block mb-2';
    inviteBtn.textContent = 'Invite friends';
    inviteBtn.addEventListener('click', openInviteModal);
    panelEl.appendChild(inviteBtn);

    var actions = document.createElement('div');
    actions.className = 'd-flex gap-2';
    var openLink = document.createElement('a');
    openLink.href = 'group-listening.php?code=' + encodeURIComponent(state.room.code);
    openLink.className = 'btn-s btn-sm2 flex-fill';
    openLink.textContent = 'Open room';

    var leaveBtn = document.createElement('button');
    leaveBtn.type = 'button';
    leaveBtn.className = 'btn-s btn-sm2 btn-danger2 flex-fill';
    leaveBtn.textContent = state.room.is_host ? 'Close Room' : 'Leave';
    leaveBtn.addEventListener('click', function () {
      leaveBtn.disabled = true;
      leaveRoom();
    });

    actions.appendChild(openLink);
    actions.appendChild(leaveBtn);
    panelEl.appendChild(actions);
  }

  function updateFloatingUI() {
    ensureFloatingElements();
    if (!fabEl || !panelEl || !resumeBarEl) return;

    fabEl.classList.toggle('d-none', !state.inRoom);
    if (fabCountEl) {
      fabCountEl.textContent = String(state.members.length);
    }

    var showResumePill = state.inRoom && state.audioBlocked && Boolean(state.playback && state.playback.is_playing);
    resumeBarEl.classList.toggle('d-none', !showResumePill);

    if (state.inRoom && panelOpen) {
      renderPanelContents();
      positionPanelNearFab();
      panelEl.classList.remove('d-none');
      fabEl.setAttribute('aria-expanded', 'true');
    } else {
      panelEl.classList.add('d-none');
      fabEl.setAttribute('aria-expanded', 'false');
    }
  }

  // Ask the server if I am already in an active room on page load
  function bootstrap() {
    ensureFloatingElements();
    fetch('api/rooms.php?action=my_active')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.ok && data.in_room && data.room) {
          state.lastStateVersion = -1;
          state.sendingEndedForVersion = -1;
          applyFullRoomPayload(data, true);
        } else {
          emitRoomState();
        }
      })
      .catch(function () {
        // Ignore silently if rooms table is not imported yet
      });
  }

  window.musicSpotRoom = {
    isActive: function () { return state.inRoom; },
    getState: function () {
      return {
        inRoom: state.inRoom,
        room: state.room,
        members: state.members,
        playback: state.playback,
        queue: state.queue,
        audioBlocked: state.audioBlocked
      };
    },
    createRoom: createRoom,
    joinRoom: joinRoom,
    leaveRoom: leaveRoom,
    sendControl: sendControl,
    queueAdd: queueAdd,
    queueRemove: queueRemove,
    queuePlay: queuePlay,
    queueNext: queueNext,
    resumeAudio: resumeAudio,
    openInviteModal: openInviteModal,
    muteForNoteClip: muteForNoteClip
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrap);
  } else {
    bootstrap();
  }
})();
