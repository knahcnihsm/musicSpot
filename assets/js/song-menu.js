// Shared Three-Dot (⋮) Song Menu + Reusable Add to Playlist & Share Modals
// Loaded once globally via includes/footer.php. Uses textContent for all user/song text.
(function () {
  if (window.musicSpotMenu) return;

  var hiddenSongIds = new Set();
  var menuEl = null;
  var activeSong = null;
  var activeAnchor = null;

  function showMsg(text) {
    if (window.musicSpotPlayer && typeof window.musicSpotPlayer.showNotice === 'function') {
      window.musicSpotPlayer.showNotice(text);
    } else {
      window.alert(text);
    }
  }

  function isInRoom() {
    return Boolean(window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive());
  }

  // Load hidden song IDs once so the menu always shows the right Hide/Show label
  function loadHiddenIds() {
    fetch('api/privacy.php?action=hidden_ids')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.ok && Array.isArray(data.hidden_ids)) {
          hiddenSongIds = new Set(data.hidden_ids.map(Number));
        }
      })
      .catch(function () {});
  }

  function toggleHideSong(song) {
    if (!song || !song.id) return;
    var sid = Number(song.id);
    var body = new URLSearchParams({ action: 'toggle_song', song_id: String(sid) });
    fetch('api/privacy.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          showMsg((data && data.error) ? data.error : 'Could not update song privacy.');
          return;
        }
        var hidden = Boolean(data.is_hidden);
        if (hidden) hiddenSongIds.add(sid);
        else hiddenSongIds.delete(sid);
        showMsg(data.message || (hidden ? 'Song hidden from friends.' : 'Song is now visible to friends.'));
        window.dispatchEvent(new CustomEvent('musicspot:song-hidden-changed', {
          detail: { songId: sid, isHidden: hidden }
        }));
      })
      .catch(function () {
        showMsg('Network error. Please try again.');
      });
  }

  // ------------------------------------------------------------------
  // Reusable Add to Playlist Modal
  // ------------------------------------------------------------------
  var plModal = null;
  var plError = null;
  var plList = null;
  var plSaveBtn = null;
  var plSong = null;
  var plSelected = new Set();

  function ensurePlaylistModal() {
    if (plModal) return plModal;
    plModal = document.createElement('div');
    plModal.id = 'msm-playlist-modal';
    plModal.className = 'ms-modal-backdrop d-none';
    plModal.setAttribute('role', 'dialog');
    plModal.setAttribute('aria-modal', 'true');
    plModal.setAttribute('aria-label', 'Add to Playlist');

    var box = document.createElement('div');
    box.className = 'ms-modal';
    box.style.width = '480px';
    box.style.maxWidth = 'calc(100vw - 24px)';

    var head = document.createElement('div');
    head.className = 'ms-modal-head';
    var h2 = document.createElement('h2');
    h2.className = 'mb-0';
    h2.style.fontSize = '20px';
    h2.textContent = 'Add to Playlist';
    var xBtn = document.createElement('button');
    xBtn.type = 'button';
    xBtn.className = 'btn btn-sm border-0 bg-transparent muted p-1';
    xBtn.setAttribute('aria-label', 'Close');
    xBtn.innerHTML = '<i class="bi bi-x-lg"></i>';
    xBtn.addEventListener('click', closePlaylistModal);
    head.appendChild(h2);
    head.appendChild(xBtn);

    var body = document.createElement('div');
    body.className = 'ms-modal-body';
    plError = document.createElement('div');
    plError.className = 'alert alert-danger py-2 px-3 small d-none';
    plList = document.createElement('div');
    plList.className = 'ms-scroll-list';
    plList.style.maxHeight = '320px';
    body.appendChild(plError);
    body.appendChild(plList);

    var foot = document.createElement('div');
    foot.className = 'ms-modal-foot';
    var cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'btn-s';
    cancelBtn.textContent = 'Cancel';
    cancelBtn.addEventListener('click', closePlaylistModal);
    plSaveBtn = document.createElement('button');
    plSaveBtn.type = 'button';
    plSaveBtn.className = 'btn-p';
    plSaveBtn.textContent = 'Save';
    plSaveBtn.addEventListener('click', savePlaylistSelection);
    foot.appendChild(cancelBtn);
    foot.appendChild(plSaveBtn);

    box.appendChild(head);
    box.appendChild(body);
    box.appendChild(foot);
    plModal.appendChild(box);
    plModal.addEventListener('click', function (e) {
      if (e.target === plModal) closePlaylistModal();
    });
    document.body.appendChild(plModal);
    return plModal;
  }

  function closePlaylistModal() {
    if (plModal) plModal.classList.add('d-none');
    document.body.classList.remove('ms-modal-open');
  }

  function setPlError(msg) {
    if (!plError) return;
    plError.textContent = msg || '';
    plError.classList.toggle('d-none', !msg);
  }

  function openPlaylistModal(song) {
    if (!song || !song.id) return;
    plSong = song;
    plSelected = new Set();
    ensurePlaylistModal();
    setPlError('');
    plList.textContent = '';
    var loading = document.createElement('p');
    loading.className = 'muted small text-center py-3 mb-0';
    loading.textContent = 'Loading playlists...';
    plList.appendChild(loading);
    plModal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');

    fetch('api/playlists.php?for_song_id=' + encodeURIComponent(song.id))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        plList.textContent = '';
        if (!data || !data.ok) {
          setPlError((data && data.error) ? data.error : 'Could not load playlists.');
          return;
        }
        var lists = Array.isArray(data.playlists) ? data.playlists : [];
        if (lists.length === 0) {
          var empty = document.createElement('div');
          empty.className = 'text-center py-3';
          var p = document.createElement('p');
          p.className = 'muted small mb-3';
          p.textContent = "You haven't created any playlists yet.";
          var link = document.createElement('a');
          link.href = 'my-music.php';
          link.className = 'btn-p btn-sm2';
          link.textContent = 'Create Playlist';
          empty.appendChild(p);
          empty.appendChild(link);
          plList.appendChild(empty);
          return;
        }

        lists.forEach(function (pl) {
          var pid = Number(pl.id);
          if (pl.contains_song) plSelected.add(pid);

          var row = document.createElement('div');
          row.className = 'd-flex align-items-center justify-content-between gap-2 py-2 border-bottom';
          row.style.borderColor = 'var(--line)';

          var info = document.createElement('div');
          info.style.minWidth = '0';
          info.style.flex = '1';
          var name = document.createElement('div');
          name.className = 's-title text-truncate';
          name.style.fontSize = '14px';
          name.textContent = pl.name;
          var meta = document.createElement('div');
          meta.className = 's-sub';
          var cnt = Number(pl.song_count || 0);
          meta.textContent = cnt + (cnt === 1 ? ' song' : ' songs');
          info.appendChild(name);
          info.appendChild(meta);

          var toggleBtn = document.createElement('button');
          toggleBtn.type = 'button';
          toggleBtn.className = plSelected.has(pid) ? 'btn-p btn-sm2 flex-shrink-0' : 'btn-s btn-sm2 flex-shrink-0';
          toggleBtn.setAttribute('aria-label', pl.name);
          toggleBtn.textContent = plSelected.has(pid) ? '\u2212' : '+';
          toggleBtn.addEventListener('click', function () {
            if (plSelected.has(pid)) {
              plSelected.delete(pid);
              toggleBtn.className = 'btn-s btn-sm2 flex-shrink-0';
              toggleBtn.textContent = '+';
            } else {
              plSelected.add(pid);
              toggleBtn.className = 'btn-p btn-sm2 flex-shrink-0';
              toggleBtn.textContent = '\u2212';
            }
          });

          row.appendChild(info);
          row.appendChild(toggleBtn);
          plList.appendChild(row);
        });
      })
      .catch(function () {
        plList.textContent = '';
        setPlError('Could not load playlists right now.');
      });
  }

  function savePlaylistSelection() {
    if (!plSong || !plSaveBtn) return;
    plSaveBtn.disabled = true;
    setPlError('');
    fetch('api/playlists.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'set_song_playlists',
        song_id: Number(plSong.id),
        playlist_ids: Array.from(plSelected)
      })
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        plSaveBtn.disabled = false;
        if (!data || !data.ok) {
          setPlError((data && data.error) ? data.error : 'Could not save playlist changes.');
          return;
        }
        closePlaylistModal();
        showMsg(data.message || 'Playlists updated!');
      })
      .catch(function () {
        plSaveBtn.disabled = false;
        setPlError('Could not save playlist changes right now.');
      });
  }

  // ------------------------------------------------------------------
  // Reusable Share Song Modal (also works on plain HTTP IP addresses)
  // ------------------------------------------------------------------
  var shModal = null;
  var shError = null;
  var shCover = null;
  var shTitle = null;
  var shArtist = null;
  var shMsg = null;
  var shCount = null;
  var shSearch = null;
  var shList = null;
  var shSendBtn = null;
  var shSong = null;
  var shFriends = [];
  var shSelected = new Set();

  function copyTextFallback(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
    document.body.removeChild(ta);
    return ok;
  }

  function ensureShareModal() {
    if (shModal) return shModal;
    shModal = document.createElement('div');
    shModal.id = 'msm-share-modal';
    shModal.className = 'ms-modal-backdrop d-none';
    shModal.setAttribute('role', 'dialog');
    shModal.setAttribute('aria-modal', 'true');
    shModal.setAttribute('aria-label', 'Share Song');

    var box = document.createElement('div');
    box.className = 'ms-modal';
    box.style.width = '480px';
    box.style.maxWidth = 'calc(100vw - 24px)';

    var head = document.createElement('div');
    head.className = 'ms-modal-head';
    var h2 = document.createElement('h2');
    h2.className = 'mb-0';
    h2.style.fontSize = '20px';
    h2.textContent = 'Share Song';
    var xBtn = document.createElement('button');
    xBtn.type = 'button';
    xBtn.className = 'btn btn-sm border-0 bg-transparent muted p-1';
    xBtn.setAttribute('aria-label', 'Close');
    xBtn.innerHTML = '<i class="bi bi-x-lg"></i>';
    xBtn.addEventListener('click', closeShareModal);
    head.appendChild(h2);
    head.appendChild(xBtn);

    var body = document.createElement('div');
    body.className = 'ms-modal-body';
    shError = document.createElement('div');
    shError.className = 'alert alert-danger py-2 px-3 small d-none';
    body.appendChild(shError);

    var prev = document.createElement('div');
    prev.className = 'd-flex align-items-center gap-3 p-2 rounded-3 mb-3';
    prev.style.background = 'var(--s2)';
    shCover = document.createElement('span');
    shCover.className = 'cv cv48 a flex-shrink-0';
    shCover.style.backgroundSize = 'cover';
    shCover.style.backgroundPosition = 'center';
    var pTxt = document.createElement('div');
    pTxt.style.minWidth = '0';
    pTxt.style.flex = '1';
    shTitle = document.createElement('div');
    shTitle.className = 's-title text-truncate';
    shTitle.style.fontSize = '15px';
    shArtist = document.createElement('div');
    shArtist.className = 's-sub text-truncate';
    pTxt.appendChild(shTitle);
    pTxt.appendChild(shArtist);
    prev.appendChild(shCover);
    prev.appendChild(pTxt);
    body.appendChild(prev);

    var msgWrap = document.createElement('div');
    msgWrap.className = 'mb-3';
    var msgHead = document.createElement('div');
    msgHead.className = 'd-flex justify-content-between align-items-center mb-1';
    var msgLbl = document.createElement('label');
    msgLbl.className = 'flabel mb-0';
    msgLbl.textContent = 'Message (optional)';
    shCount = document.createElement('span');
    shCount.className = 'mono muted';
    shCount.style.fontSize = '11px';
    shCount.textContent = '0/100';
    msgHead.appendChild(msgLbl);
    msgHead.appendChild(shCount);
    shMsg = document.createElement('input');
    shMsg.type = 'text';
    shMsg.className = 'inp';
    shMsg.maxLength = 100;
    shMsg.placeholder = 'Write a short note...';
    shMsg.addEventListener('input', function () {
      shCount.textContent = shMsg.value.length + '/100';
    });
    msgWrap.appendChild(msgHead);
    msgWrap.appendChild(shMsg);
    body.appendChild(msgWrap);

    var field = document.createElement('div');
    field.className = 'field mb-2';
    var si = document.createElement('i');
    si.className = 'bi bi-search';
    shSearch = document.createElement('input');
    shSearch.type = 'search';
    shSearch.placeholder = 'Search friends...';
    shSearch.setAttribute('aria-label', 'Search friends');
    shSearch.addEventListener('input', renderShareFriends);
    field.appendChild(si);
    field.appendChild(shSearch);
    body.appendChild(field);

    shList = document.createElement('div');
    shList.className = 'ms-scroll-list';
    shList.style.maxHeight = '220px';
    body.appendChild(shList);

    var foot = document.createElement('div');
    foot.className = 'ms-modal-foot justify-content-between align-items-center flex-wrap gap-2';
    var copyBtn = document.createElement('button');
    copyBtn.type = 'button';
    copyBtn.className = 'btn-s';
    copyBtn.innerHTML = '<i class="bi bi-link-45deg"></i>Copy link';
    copyBtn.addEventListener('click', function () {
      if (!shSong) return;
      var url = new URL('song-details.php?id=' + encodeURIComponent(shSong.id), window.location.href).href;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url)
          .then(function () { showMsg('Link copied!'); })
          .catch(function () {
            if (copyTextFallback(url)) showMsg('Link copied!');
            else window.prompt('Copy this song link:', url);
          });
      } else if (copyTextFallback(url)) {
        showMsg('Link copied!');
      } else {
        window.prompt('Copy this song link:', url);
      }
    });

    var right = document.createElement('div');
    right.className = 'd-flex gap-2';
    var cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'btn-s';
    cancelBtn.textContent = 'Cancel';
    cancelBtn.addEventListener('click', closeShareModal);
    shSendBtn = document.createElement('button');
    shSendBtn.type = 'button';
    shSendBtn.className = 'btn-p';
    shSendBtn.textContent = 'Send';
    shSendBtn.disabled = true;
    shSendBtn.addEventListener('click', sendShare);
    right.appendChild(cancelBtn);
    right.appendChild(shSendBtn);

    foot.appendChild(copyBtn);
    foot.appendChild(right);
    box.appendChild(head);
    box.appendChild(body);
    box.appendChild(foot);
    shModal.appendChild(box);
    shModal.addEventListener('click', function (e) {
      if (e.target === shModal) closeShareModal();
    });
    document.body.appendChild(shModal);
    return shModal;
  }

  function closeShareModal() {
    if (shModal) shModal.classList.add('d-none');
    document.body.classList.remove('ms-modal-open');
  }

  function setShError(msg) {
    if (!shError) return;
    shError.textContent = msg || '';
    shError.classList.toggle('d-none', !msg);
  }

  function updateShSendBtn() {
    if (!shSendBtn) return;
    shSendBtn.disabled = (shSelected.size === 0);
    shSendBtn.textContent = shSelected.size > 0 ? ('Send (' + shSelected.size + ')') : 'Send';
  }

  function renderShareFriends() {
    if (!shList) return;
    shList.textContent = '';
    var q = shSearch ? shSearch.value.trim().toLowerCase() : '';
    var filtered = shFriends.filter(function (f) {
      if (q === '') return true;
      return (f.full_name || '').toLowerCase().indexOf(q) !== -1 ||
        (f.username || '').toLowerCase().indexOf(q) !== -1;
    });
    if (shFriends.length === 0) {
      var none = document.createElement('p');
      none.className = 'muted small text-center py-3 mb-0';
      none.textContent = 'You have no accepted friends to share with yet.';
      shList.appendChild(none);
      return;
    }
    if (filtered.length === 0) {
      var empty = document.createElement('p');
      empty.className = 'muted small text-center py-3 mb-0';
      empty.textContent = 'No matching friends.';
      shList.appendChild(empty);
      return;
    }
    filtered.forEach(function (fr) {
      var fid = Number(fr.user_id);
      var lbl = document.createElement('label');
      lbl.className = 'd-flex align-items-center justify-content-between gap-2 py-2 px-1 border-bottom';
      lbl.style.borderColor = 'var(--line)';
      lbl.style.cursor = 'pointer';

      var left = document.createElement('div');
      left.className = 'd-flex align-items-center gap-2 min-w-0';
      var av = window.musicSpotAvatar.create(fr.avatar_url || '', fr.full_name, fr.username, 'av l36 sage flex-shrink-0');
      var txt = document.createElement('div');
      txt.style.minWidth = '0';
      var nm = document.createElement('div');
      nm.className = 's-title text-truncate';
      nm.style.fontSize = '14px';
      nm.textContent = fr.full_name || fr.username;
      var un = document.createElement('div');
      un.className = 's-sub text-truncate';
      un.textContent = '@' + fr.username;
      txt.appendChild(nm);
      txt.appendChild(un);
      left.appendChild(av);
      left.appendChild(txt);

      var cb = document.createElement('input');
      cb.type = 'checkbox';
      cb.className = 'form-check-input m-0 flex-shrink-0';
      cb.checked = shSelected.has(fid);
      cb.addEventListener('change', function () {
        setShError('');
        if (cb.checked) {
          if (shSelected.size >= 20) {
            cb.checked = false;
            setShError('You can share with up to 20 friends at once.');
            return;
          }
          shSelected.add(fid);
        } else {
          shSelected.delete(fid);
        }
        updateShSendBtn();
      });

      lbl.appendChild(left);
      lbl.appendChild(cb);
      shList.appendChild(lbl);
    });
  }

  function openShareModal(song) {
    if (!song || !song.id) return;
    shSong = song;
    shSelected = new Set();
    ensureShareModal();
    setShError('');
    if (song.cover_url) {
      shCover.style.backgroundImage = 'url("' + song.cover_url.replace(/"/g, '\\"') + '")';
      shCover.classList.remove('a');
    } else {
      shCover.style.backgroundImage = '';
      shCover.classList.add('a');
    }
    shTitle.textContent = song.title || '';
    shArtist.textContent = song.artist || '';
    shMsg.value = '';
    shCount.textContent = '0/100';
    shSearch.value = '';
    updateShSendBtn();

    shList.textContent = '';
    var loading = document.createElement('p');
    loading.className = 'muted small text-center py-3 mb-0';
    loading.textContent = 'Loading friends...';
    shList.appendChild(loading);
    shModal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');

    fetch('api/friends.php?action=list')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          setShError((data && data.error) ? data.error : 'Could not load friends.');
          return;
        }
        shFriends = Array.isArray(data.friends) ? data.friends : [];
        renderShareFriends();
      })
      .catch(function () {
        setShError('Could not load friends right now.');
      });
  }

  function sendShare() {
    if (!shSong || shSelected.size === 0) return;
    shSendBtn.disabled = true;
    setShError('');
    var body = new URLSearchParams();
    body.append('action', 'share');
    body.append('song_id', String(shSong.id));
    body.append('message', shMsg.value.trim());
    shSelected.forEach(function (fid) { body.append('friend_ids[]', String(fid)); });

    fetch('api/notifications.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          updateShSendBtn();
          setShError((data && data.error) ? data.error : 'Could not share song.');
          return;
        }
        closeShareModal();
        showMsg(data.message || 'Shared');
      })
      .catch(function () {
        updateShSendBtn();
        setShError('Network error. Please try again.');
      });
  }

  // ------------------------------------------------------------------
  // Floating Three-Dot (⋮) Menu (never cut off by footer player)
  // ------------------------------------------------------------------
  function closeMenu() {
    if (menuEl) menuEl.classList.add('d-none');
    activeAnchor = null;
  }

  function makeMenuItem(iconClass, label, onClick) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ms-song-menu-item';
    btn.setAttribute('role', 'menuitem');
    var i = document.createElement('i');
    i.className = 'bi ' + iconClass;
    var s = document.createElement('span');
    s.textContent = label;
    btn.appendChild(i);
    btn.appendChild(s);
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var song = activeSong;
      closeMenu();
      if (song) onClick(song);
    });
    return btn;
  }

  function openMenu(song, anchorEl, extraItems) {
    if (!song || !song.id || !anchorEl) return;

    // Clicking the same button closes it
    if (menuEl && !menuEl.classList.contains('d-none') && activeAnchor === anchorEl) {
      closeMenu();
      return;
    }

    if (!menuEl) {
      menuEl = document.createElement('div');
      menuEl.id = 'ms-song-menu';
      menuEl.className = 'ms-song-menu d-none';
      menuEl.setAttribute('role', 'menu');
      menuEl.addEventListener('click', function (e) { e.stopPropagation(); });
      document.body.appendChild(menuEl);
    }

    activeSong = song;
    activeAnchor = anchorEl;
    menuEl.textContent = '';

    var hidden = hiddenSongIds.has(Number(song.id));

    menuEl.appendChild(makeMenuItem('bi-music-note-list', 'Add to Queue', function (s) {
      if (window.musicSpotPlayer && typeof window.musicSpotPlayer.addToQueue === 'function') {
        window.musicSpotPlayer.addToQueue(s);
      }
    }));

    menuEl.appendChild(makeMenuItem('bi-skip-end', 'Play Next', function (s) {
      if (window.musicSpotPlayer && typeof window.musicSpotPlayer.playNextInQueue === 'function') {
        window.musicSpotPlayer.playNextInQueue(s);
      }
    }));

    menuEl.appendChild(makeMenuItem('bi-plus-square', 'Add to Playlist', openPlaylistModal));
    menuEl.appendChild(makeMenuItem('bi-share', 'Share', openShareModal));
    menuEl.appendChild(makeMenuItem(hidden ? 'bi-eye' : 'bi-eye-slash', hidden ? 'Show to friends' : 'Hide from friends', toggleHideSong));

    if (Array.isArray(extraItems) && extraItems.length > 0) {
      extraItems.forEach(function (extra) {
        if (extra && extra.label && typeof extra.onClick === 'function') {
          menuEl.appendChild(makeMenuItem(extra.icon || 'bi-dash-circle', extra.label, extra.onClick));
        }
      });
    }

    menuEl.classList.remove('d-none');

    // Position safely inside viewport & ABOVE the footer player (unless footer is hidden on Now Playing)
    var rect = anchorEl.getBoundingClientRect();
    var mWidth = menuEl.offsetWidth || 200;
    var mHeight = menuEl.offsetHeight || 210;
    var safeBottom = window.innerHeight - (document.body.classList.contains('is-now-playing') ? 16 : 84);

    var left = rect.right - mWidth;
    left = Math.max(10, Math.min(window.innerWidth - mWidth - 10, left));

    var top = rect.bottom + 6;
    if (top + mHeight > safeBottom) {
      top = Math.max(10, rect.top - mHeight - 6);
    }

    menuEl.style.left = left + 'px';
    menuEl.style.top = top + 'px';
  }

  function createButton(song, extraClass, extraItems) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn-s btn-sm2 ms-more-btn flex-shrink-0' + (extraClass ? ' ' + extraClass : '');
    btn.title = 'More options';
    btn.setAttribute('aria-label', 'More options for ' + (song.title || 'song'));
    var icon = document.createElement('i');
    icon.className = 'bi bi-three-dots-vertical';
    btn.appendChild(icon);
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      openMenu(song, btn, extraItems);
    });
    return btn;
  }

  // Auto-attach ⋮ menu buttons to PHP-rendered song rows across Dashboard, Mood, Friend Profile
  function attachToStaticRows() {
    var pageSongs = [];
    var pageMap = {};
    var pageDataEl = document.getElementById('page-songs-data');
    if (pageDataEl) {
      try { pageSongs = JSON.parse(pageDataEl.textContent) || []; } catch (e) { pageSongs = []; }
      pageSongs.forEach(function (s) { pageMap[String(s.id)] = s; });
    }

    var sidebarMap = {};
    var sideDataEl = document.getElementById('sidebar-songs-data');
    if (sideDataEl) {
      try { sidebarMap = JSON.parse(sideDataEl.textContent) || {}; } catch (e) { sidebarMap = {}; }
    }

    function addToRow(row, song) {
      if (!row || !song || row.querySelector('.ms-more-btn')) return;
      var end = row.querySelector('.s-end');
      if (!end) {
        end = document.createElement('div');
        end.className = 's-end';
        row.appendChild(end);
      }
      end.appendChild(createButton(song));
    }

    document.querySelectorAll('#song-list .js-song-row').forEach(function (row) {
      var id = row.getAttribute('data-song-id');
      if (id && pageMap[String(id)]) addToRow(row, pageMap[String(id)]);
    });

    document.querySelectorAll('.js-mood-song-row').forEach(function (row) {
      var id = row.getAttribute('data-song-id');
      if (id && pageMap[String(id)]) addToRow(row, pageMap[String(id)]);
    });

    document.querySelectorAll('.js-sidebar-play').forEach(function (row) {
      var id = row.getAttribute('data-song-id');
      if (id && sidebarMap[String(id)]) addToRow(row, sidebarMap[String(id)]);
    });

    // Attach to any static .js-sd-more buttons on song-details.php (always reads live song)
    if (document.getElementById('song-details-data')) {
      document.querySelectorAll('.js-sd-more').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          var liveEl = document.getElementById('song-details-data');
          if (!liveEl) return;
          try {
            var liveSong = JSON.parse(liveEl.textContent);
            if (liveSong && liveSong.id) {
              openMenu(liveSong, btn);
            }
          } catch (err) {}
        });
      });
    }
  }

  document.addEventListener('click', closeMenu);
  window.addEventListener('scroll', closeMenu, true);
  window.addEventListener('resize', closeMenu);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeMenu();
      closePlaylistModal();
      closeShareModal();
    }
  });

  window.musicSpotMenu = {
    createButton: createButton,
    open: openMenu,
    openPlaylist: openPlaylistModal,
    openShare: openShareModal,
    toggleHide: toggleHideSong,
    isHidden: function (songId) { return hiddenSongIds.has(Number(songId)); }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      loadHiddenIds();
      attachToStaticRows();
    });
  } else {
    loadHiddenIds();
    attachToStaticRows();
  }
})();
