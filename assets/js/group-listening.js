// musicSpot Group Listening Page UI (delegates polling & sync to room-sync.js)
document.addEventListener('DOMContentLoaded', function () {
  var alertBox = document.getElementById('gl-alert');
  var lobbySection = document.getElementById('gl-lobby');
  var roomSection = document.getElementById('gl-room');

  var createBtn = document.getElementById('gl-create-btn');
  var joinForm = document.getElementById('gl-join-form');
  var codeInput = document.getElementById('gl-code-input');
  var joinBtn = document.getElementById('gl-join-btn');

  var roomCodeEl = document.getElementById('gl-room-code');
  var roleBadgeEl = document.getElementById('gl-role-badge');
  var inviteBtn = document.getElementById('gl-invite-btn');
  var copyBtn = document.getElementById('gl-copy-link');
  var leaveBtn = document.getElementById('gl-leave-btn');
  var membersCountEl = document.getElementById('gl-members-count');
  var membersListEl = document.getElementById('gl-members-list');

  var npCover = document.getElementById('gl-np-cover');
  var npTitle = document.getElementById('gl-np-title');
  var npArtist = document.getElementById('gl-np-artist');
  var playStatusBadge = document.getElementById('gl-play-status');
  var lastActionEl = document.getElementById('gl-last-action');
  var joinAudioBtn = document.getElementById('gl-join-audio-btn');
  var songSearchInput = document.getElementById('gl-song-search');
  var searchResultsEl = document.getElementById('gl-search-results');
  var queueCountEl = document.getElementById('gl-queue-count');
  var queueListEl = document.getElementById('gl-queue-list');

  var searchTimer = null;
  var alertTimer = null;
  var activeCode = '';

  function showAlert(text, isError) {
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

  function clearAlert() {
    if (!alertBox) return;
    alertBox.classList.add('d-none');
    alertBox.textContent = '';
  }

  function setRoomUrl(code) {
    var url = code ? ('group-listening.php?code=' + encodeURIComponent(code)) : 'group-listening.php';
    window.history.replaceState({}, '', url);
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

  function renderNowPlaying(playback, audioBlocked) {
    if (!playback || !playback.song) {
      setCover(npCover, '');
      if (npTitle) npTitle.textContent = 'No song selected';
      if (npArtist) npArtist.textContent = 'Search for a song to start listening';
      if (playStatusBadge) {
        playStatusBadge.textContent = 'Idle';
        playStatusBadge.className = 'tag';
      }
      if (lastActionEl) lastActionEl.textContent = 'Waiting for someone to pick a song.';
      if (joinAudioBtn) joinAudioBtn.classList.add('d-none');
      return;
    }

    setCover(npCover, playback.song.cover_url || '');
    if (npTitle) npTitle.textContent = playback.song.title;
    if (npArtist) npArtist.textContent = playback.song.artist;
    if (playStatusBadge) {
      playStatusBadge.textContent = playback.is_playing ? 'Playing' : 'Paused';
      playStatusBadge.className = playback.is_playing ? 'tag c-sage' : 'tag c-gold';
    }
    if (lastActionEl) {
      lastActionEl.textContent = playback.updated_by_name
        ? ('Last action by ' + playback.updated_by_name)
        : 'Synced playback active';
    }
    if (joinAudioBtn) {
      joinAudioBtn.classList.toggle('d-none', !(audioBlocked && playback.is_playing));
    }
  }

  function renderMembers(members) {
    if (!membersListEl) return;
    membersListEl.textContent = '';
    var list = Array.isArray(members) ? members : [];
    if (membersCountEl) membersCountEl.textContent = String(list.length);

    if (list.length === 0) {
      var empty = document.createElement('p');
      empty.className = 'muted small mb-0';
      empty.textContent = 'Waiting for members to appear...';
      membersListEl.appendChild(empty);
      return;
    }

    list.forEach(function (member) {
      var row = document.createElement('div');
      row.className = 'gl-member-row';

      var left = document.createElement('div');
      left.className = 'd-flex align-items-center gap-3 min-w-0';

      var av = window.musicSpotAvatar.create(
        member.avatar_url || '',
        member.full_name,
        member.username,
        member.is_host ? 'av l40 gold' : 'av l40 sage'
      );

      var txt = document.createElement('div');
      txt.style.minWidth = '0';

      var name = document.createElement('div');
      name.className = 's-title text-truncate';
      name.style.fontSize = '15px';
      name.textContent = (member.full_name || member.username) + (member.is_me ? ' (You)' : '');

      var uname = document.createElement('div');
      uname.className = 's-sub text-truncate';
      uname.textContent = '@' + member.username;

      txt.appendChild(name);
      txt.appendChild(uname);
      left.appendChild(av);
      left.appendChild(txt);
      row.appendChild(left);

      if (member.is_host) {
        var badge = document.createElement('span');
        badge.className = 'tag c-gold flex-shrink-0';
        badge.textContent = 'Host';
        row.appendChild(badge);
      }

      membersListEl.appendChild(row);
    });
  }

  function renderQueue(queue) {
    if (!queueListEl) return;
    queueListEl.textContent = '';
    var list = Array.isArray(queue) ? queue : [];
    if (queueCountEl) queueCountEl.textContent = String(list.length);

    if (list.length === 0) {
      var empty = document.createElement('p');
      empty.className = 'muted small mb-0';
      empty.textContent = 'Queue is empty. Add songs from the search box above.';
      queueListEl.appendChild(empty);
      return;
    }

    list.forEach(function (item) {
      var row = document.createElement('div');
      row.className = 'gl-queue-row flex-wrap';

      var left = document.createElement('div');
      left.className = 'd-flex align-items-center gap-3';
      left.style.minWidth = '0';
      left.style.flex = '1';

      var cover = document.createElement('span');
      cover.className = item.cover_url ? 'cv cv44 flex-shrink-0' : 'cv cv44 a flex-shrink-0';
      if (item.cover_url) {
        cover.style.backgroundImage = 'url("' + item.cover_url.replace(/"/g, '\\"') + '")';
        cover.style.backgroundSize = 'cover';
        cover.style.backgroundPosition = 'center';
      }

      var info = document.createElement('div');
      info.style.minWidth = '0';
      info.style.flex = '1';

      var title = document.createElement('div');
      title.className = 's-title text-truncate';
      title.style.fontSize = '14px';
      title.textContent = item.title;

      var artist = document.createElement('div');
      artist.className = 's-sub text-truncate';
      artist.textContent = item.artist;

      var addedWrap = document.createElement('div');
      addedWrap.className = 'd-inline-flex align-items-center gap-1 mt-1';
      var by = item.added_by || {};
      var av = window.musicSpotAvatar.create(
        by.avatar_url || '',
        by.full_name || '',
        by.username || '',
        'av l24 sage'
      );
      var byTxt = document.createElement('span');
      byTxt.className = 's-sub';
      byTxt.textContent = 'Added by @' + (by.username || 'user');
      addedWrap.appendChild(av);
      addedWrap.appendChild(byTxt);

      info.appendChild(title);
      info.appendChild(artist);
      info.appendChild(addedWrap);
      left.appendChild(cover);
      left.appendChild(info);

      var actions = document.createElement('div');
      actions.className = 'd-flex align-items-center gap-2 flex-shrink-0';

      var playBtn = document.createElement('button');
      playBtn.type = 'button';
      playBtn.className = 'btn-p btn-sm2';
      playBtn.textContent = 'Play';
      playBtn.addEventListener('click', function () {
        playBtn.disabled = true;
        window.musicSpotRoom.queuePlay(item.id).then(function () {
          playBtn.disabled = false;
        });
      });

      var removeBtn = document.createElement('button');
      removeBtn.type = 'button';
      removeBtn.className = 'btn-s btn-sm2 btn-danger2';
      removeBtn.textContent = 'Remove';
      removeBtn.addEventListener('click', function () {
        removeBtn.disabled = true;
        window.musicSpotRoom.queueRemove(item.id).then(function () {
          removeBtn.disabled = false;
        });
      });

      actions.appendChild(playBtn);
      actions.appendChild(removeBtn);
      row.appendChild(left);
      row.appendChild(actions);
      queueListEl.appendChild(row);
    });
  }

  // Render full room UI from the shared room-sync state event
  function renderState(detail) {
    if (!detail || !detail.inRoom || !detail.room) {
      activeCode = '';
      if (roomSection) roomSection.classList.add('d-none');
      if (lobbySection) lobbySection.classList.remove('d-none');
      return;
    }

    activeCode = String(detail.room.code || '');
    if (roomCodeEl) roomCodeEl.textContent = activeCode;
    if (roleBadgeEl) {
      roleBadgeEl.textContent = detail.room.is_host ? 'Host' : 'Member';
      roleBadgeEl.className = detail.room.is_host ? 'tag c-gold' : 'tag c-sage';
    }
    if (leaveBtn) {
      leaveBtn.textContent = detail.room.is_host ? 'Close Room' : 'Leave';
    }

    renderMembers(detail.members || []);
    renderQueue(detail.queue || []);
    renderNowPlaying(detail.playback || null, Boolean(detail.audioBlocked));

    if (lobbySection) lobbySection.classList.add('d-none');
    if (roomSection) roomSection.classList.remove('d-none');
    setRoomUrl(activeCode);
  }

  window.addEventListener('musicspot:room-state', function (e) {
    renderState(e.detail);
  });

  // Render search results with "Play now" and "Add to queue"
  function renderSongResults(songs) {
    if (!searchResultsEl) return;
    searchResultsEl.textContent = '';

    if (!songs || songs.length === 0) {
      var empty = document.createElement('p');
      empty.className = 'muted small mb-0';
      empty.textContent = 'No songs found.';
      searchResultsEl.appendChild(empty);
      return;
    }

    songs.forEach(function (song) {
      var row = document.createElement('div');
      row.className = 'gl-song-row flex-wrap';

      var cover = document.createElement('span');
      cover.className = song.cover_url ? 'cv cv40 flex-shrink-0' : 'cv cv40 a flex-shrink-0';
      if (song.cover_url) {
        cover.style.backgroundImage = 'url("' + song.cover_url.replace(/"/g, '\\"') + '")';
        cover.style.backgroundSize = 'cover';
        cover.style.backgroundPosition = 'center';
      }

      var txt = document.createElement('div');
      txt.style.minWidth = '0';
      txt.style.flex = '1';

      var title = document.createElement('div');
      title.className = 's-title text-truncate';
      title.style.fontSize = '14px';
      title.textContent = song.title;

      var artist = document.createElement('div');
      artist.className = 's-sub text-truncate';
      artist.textContent = song.artist;

      txt.appendChild(title);
      txt.appendChild(artist);

      var btns = document.createElement('div');
      btns.className = 'd-flex align-items-center gap-2 flex-shrink-0';

      var playNowBtn = document.createElement('button');
      playNowBtn.type = 'button';
      playNowBtn.className = 'btn-p btn-sm2';
      playNowBtn.textContent = 'Play now';
      playNowBtn.addEventListener('click', function () {
        if (!window.musicSpotRoom) return;
        window.musicSpotRoom.sendControl(song.id, 0, true, true);
      });

      var addQueueBtn = document.createElement('button');
      addQueueBtn.type = 'button';
      addQueueBtn.className = 'btn-s btn-sm2';
      addQueueBtn.textContent = 'Add to queue';
      addQueueBtn.addEventListener('click', function () {
        if (!window.musicSpotRoom) return;
        addQueueBtn.disabled = true;
        window.musicSpotRoom.queueAdd([song.id]).then(function () {
          addQueueBtn.disabled = false;
        });
      });

      btns.appendChild(playNowBtn);
      btns.appendChild(addQueueBtn);
      row.appendChild(cover);
      row.appendChild(txt);
      row.appendChild(btns);
      searchResultsEl.appendChild(row);
    });
  }

  function runSongSearch(query) {
    fetch('api/search-songs.php?q=' + encodeURIComponent(query))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!songSearchInput || songSearchInput.value.trim() !== query) return;
        renderSongResults(data && Array.isArray(data.songs) ? data.songs : []);
      })
      .catch(function () {
        showAlert('Could not search songs right now.', true);
      });
  }

  if (songSearchInput) {
    songSearchInput.addEventListener('input', function () {
      var q = songSearchInput.value.trim();
      clearTimeout(searchTimer);
      if (q === '') {
        searchResultsEl.textContent = '';
        var p = document.createElement('p');
        p.className = 'muted small mb-0';
        p.textContent = 'Type a song name to play it for everyone in the room.';
        searchResultsEl.appendChild(p);
        return;
      }
      searchTimer = setTimeout(function () {
        runSongSearch(q);
      }, 250);
    });
  }

  if (joinAudioBtn) {
    joinAudioBtn.addEventListener('click', function () {
      if (window.musicSpotRoom) {
        window.musicSpotRoom.resumeAudio();
      }
    });
  }

  if (createBtn) {
    createBtn.addEventListener('click', function () {
      if (!window.musicSpotRoom) return;
      clearAlert();
      createBtn.disabled = true;
      window.musicSpotRoom.createRoom()
        .then(function (data) {
          createBtn.disabled = false;
          if (!data || !data.ok) {
            showAlert((data && data.error) ? data.error : 'Could not create room.', true);
          }
        })
        .catch(function () {
          createBtn.disabled = false;
          showAlert('Network error. Please try again.', true);
        });
    });
  }

  if (joinForm) {
    joinForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!window.musicSpotRoom) return;
      clearAlert();
      var code = codeInput ? codeInput.value.trim().toUpperCase() : '';
      if (!/^[A-Z0-9]{6}$/.test(code)) {
        showAlert('Enter a valid 6-character room code.', true);
        return;
      }

      if (joinBtn) joinBtn.disabled = true;
      window.musicSpotRoom.joinRoom(code)
        .then(function (data) {
          if (joinBtn) joinBtn.disabled = false;
          if (data && data.cancelled) return;
          if (!data || !data.ok) {
            showAlert((data && data.error) ? data.error : 'Could not join room.', true);
          }
        })
        .catch(function () {
          if (joinBtn) joinBtn.disabled = false;
          showAlert('Network error. Please try again.', true);
        });
    });
  }

  if (codeInput) {
    codeInput.addEventListener('input', function () {
      codeInput.value = codeInput.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6);
    });
  }

  if (inviteBtn) {
    inviteBtn.addEventListener('click', function () {
      if (window.musicSpotRoom && typeof window.musicSpotRoom.openInviteModal === 'function') {
        window.musicSpotRoom.openInviteModal();
      }
    });
  }

  if (copyBtn) {
    copyBtn.addEventListener('click', function () {
      if (!activeCode) return;
      var inviteUrl = new URL('group-listening.php?code=' + encodeURIComponent(activeCode), window.location.href).href;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(inviteUrl)
          .then(function () { showAlert('Invite link copied!', false); })
          .catch(function () { window.prompt('Copy this invite link:', inviteUrl); });
      } else {
        window.prompt('Copy this invite link:', inviteUrl);
      }
    });
  }

  if (leaveBtn) {
    leaveBtn.addEventListener('click', function () {
      if (!window.musicSpotRoom) return;
      leaveBtn.disabled = true;
      window.musicSpotRoom.leaveRoom().then(function (data) {
        leaveBtn.disabled = false;
        setRoomUrl('');
        showAlert((data && data.message) ? data.message : 'You left the room.', false);
      });
    });
  }

  // Paint immediately if room-sync already hydrated before this script ran
  if (window.musicSpotRoom) {
    renderState(window.musicSpotRoom.getState());
  }
});
