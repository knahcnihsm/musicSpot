// musicSpot My Music - Playlists, Liked Songs & Followed Artists
document.addEventListener('DOMContentLoaded', function () {
  // Tabs
  var tabs = document.querySelectorAll('.js-mm-tab');
  var tabPlaylists = document.getElementById('tab-playlists');
  var tabLiked = document.getElementById('tab-liked');
  var tabArtists = document.getElementById('tab-artists');

  // Playlist elements
  var playlistsTabCount = document.getElementById('playlists-tab-count');
  var playlistsError = document.getElementById('playlists-error');
  var playlistsGridView = document.getElementById('playlists-grid-view');
  var playlistsGrid = document.getElementById('playlists-grid');
  var openCreateBtn = document.getElementById('open-create-playlist');

  // Playlist detail view elements
  var detailView = document.getElementById('playlist-detail-view');
  var backToPlaylistsBtn = document.getElementById('back-to-playlists');
  var pdCover = document.getElementById('pd-cover');
  var pdName = document.getElementById('pd-name');
  var pdMeta = document.getElementById('pd-meta');
  var pdPlayAllBtn = document.getElementById('pd-play-all');
  var pdShuffleBtn = document.getElementById('pd-shuffle');
  var pdEditBtn = document.getElementById('pd-edit');
  var pdDeleteBtn = document.getElementById('pd-delete');
  var pdSongsList = document.getElementById('pd-songs-list');

  // Create/Edit Playlist Modal elements
  var modal = document.getElementById('playlist-modal');
  var modalTitle = document.getElementById('pl-modal-title');
  var modalClose = document.getElementById('pl-modal-close');
  var modalCancel = document.getElementById('pl-modal-cancel');
  var modalSave = document.getElementById('pl-modal-save');
  var modalError = document.getElementById('pl-modal-error');
  var nameInput = document.getElementById('pl-name-input');
  var visibilityInput = document.getElementById('pl-visibility-input');
  var selectedCountEl = document.getElementById('pl-selected-count');
  var selectedListEl = document.getElementById('pl-selected-list');
  var suggestionsLabel = document.getElementById('pl-suggestions-label');
  var songSearchInput = document.getElementById('pl-song-search');
  var searchResultsEl = document.getElementById('pl-search-results');

  // Liked Songs elements
  var likedTabCount = document.getElementById('liked-tab-count');
  var likedListEl = document.getElementById('liked-songs-list');
  var likedErrorEl = document.getElementById('liked-songs-error');
  var playAllLikedBtn = document.getElementById('play-all-liked');

  // Followed Artists elements
  var artistsTabCount = document.getElementById('artists-tab-count');
  var artistsError = document.getElementById('artists-error');
  var artistsGridView = document.getElementById('artists-grid-view');
  var followedArtistsGrid = document.getElementById('followed-artists-grid');
  var openFollowBtn = document.getElementById('open-follow-artist');

  // Artist detail elements
  var artistDetailView = document.getElementById('artist-detail-view');
  var backToArtistsBtn = document.getElementById('back-to-artists');
  var adCover = document.getElementById('ad-cover');
  var adName = document.getElementById('ad-name');
  var adMeta = document.getElementById('ad-meta');
  var adPlayAllBtn = document.getElementById('ad-play-all');
  var adShuffleBtn = document.getElementById('ad-shuffle');
  var adUnfollowBtn = document.getElementById('ad-unfollow');
  var adSongsList = document.getElementById('ad-songs-list');

  // Follow Artist modal elements
  var faModal = document.getElementById('follow-artist-modal');
  var faClose = document.getElementById('fa-modal-close');
  var faDone = document.getElementById('fa-modal-done');
  var faError = document.getElementById('fa-modal-error');
  var faSearchInput = document.getElementById('fa-search-input');
  var faResultsEl = document.getElementById('fa-results');

  // State
  var likedSongs = [];
  var activeTab = 'playlists';
  var activePlaylist = null;
  var activeArtist = null;
  var activeArtistSongs = [];
  var modalMode = 'create';
  var editingPlaylistId = null;
  var selectedSongs = [];
  var suggestedSongs = [];
  var displayedCandidates = [];
  var searchTimer = null;
  var faSearchTimer = null;

  function notify(msg) {
    if (window.musicSpotPlayer && typeof window.musicSpotPlayer.showNotice === 'function') {
      window.musicSpotPlayer.showNotice(msg);
    }
  }

  function setBoxError(el, msg) {
    if (!el) return;
    if (!msg) {
      el.textContent = '';
      el.classList.add('d-none');
    } else {
      el.textContent = msg;
      el.classList.remove('d-none');
    }
  }

  function playViaFooter(song, queueList) {
    if (!window.musicSpotPlayer) return;
    if (Array.isArray(queueList)) {
      window.musicSpotPlayer.setSongs(queueList);
    }
    window.musicSpotPlayer.playSong(song);
  }

  function playShuffled(list) {
    if (!Array.isArray(list) || list.length === 0) return;
    var copy = list.slice();
    for (var i = copy.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var tmp = copy[i];
      copy[i] = copy[j];
      copy[j] = tmp;
    }
    if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
      window.musicSpotRoom.queueAdd(copy.slice(0, 50).map(function (s) { return s.id; }));
      return;
    }
    playViaFooter(copy[0], copy);
  }

  function playAll(list) {
    if (!Array.isArray(list) || list.length === 0) return;
    if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
      window.musicSpotRoom.queueAdd(list.slice(0, 50).map(function (s) { return s.id; }));
      return;
    }
    playViaFooter(list[0], list);
  }

  // 2x2 collage when 4+ covers; clean placeholder when fewer than 4 songs
  function renderCollage(container, covers) {
    if (!container) return;
    container.textContent = '';
    var list = Array.isArray(covers) ? covers.filter(Boolean) : [];
    if (list.length >= 4) {
      container.classList.remove('single');
      for (var i = 0; i < 4; i++) {
        var tile = document.createElement('span');
        tile.style.backgroundImage = 'url("' + list[i].replace(/"/g, '\\"') + '")';
        container.appendChild(tile);
      }
    } else {
      container.classList.add('single');
      var placeholder = document.createElement('span');
      placeholder.className = 'mm-collage-placeholder';
      if (list.length > 0 && list.length < 4) {
        placeholder.style.backgroundImage = 'url("' + list[0].replace(/"/g, '\\"') + '")';
        placeholder.style.backgroundSize = 'cover';
        placeholder.style.backgroundPosition = 'center';
      } else {
        var icon = document.createElement('i');
        icon.className = 'bi bi-music-note-list muted';
        icon.style.fontSize = '32px';
        placeholder.appendChild(icon);
      }
      container.appendChild(placeholder);
    }
  }

  function isSongLiked(songId) {
    if (window.musicSpotPlayer && typeof window.musicSpotPlayer.isLiked === 'function') {
      return window.musicSpotPlayer.isLiked(songId);
    }
    return likedSongs.some(function (s) { return Number(s.id) === Number(songId); });
  }

  // Reusable numbered song row: Play (round icon), Like (heart), ⋮ menu (optional Remove from playlist)
  function buildSongRow(song, index, queueList, options) {
    options = options || {};
    var row = document.createElement('div');
    row.className = 'mm-song-row js-song-row';
    row.setAttribute('data-song-id', String(song.id));
    row.style.cursor = 'pointer';

    var current = window.musicSpotPlayer ? window.musicSpotPlayer.getCurrentSong() : null;
    if (current && Number(current.id) === Number(song.id)) {
      row.classList.add('active');
    }

    var idx = document.createElement('span');
    idx.className = 's-idx';
    idx.textContent = String(index + 1);

    var cover = document.createElement('span');
    cover.className = song.cover_url ? 'cv cv44' : 'cv cv44 a';
    if (song.cover_url) {
      cover.style.backgroundImage = 'url("' + song.cover_url.replace(/"/g, '\\"') + '")';
      cover.style.backgroundSize = 'cover';
      cover.style.backgroundPosition = 'center';
    }

    var txt = document.createElement('div');
    txt.className = 'mm-song-txt';

    var title = document.createElement('div');
    title.className = 's-title text-truncate';
    title.textContent = song.title || '';

    var sub = document.createElement('div');
    sub.className = 's-sub text-truncate';
    sub.textContent = song.artist || '';

    txt.appendChild(title);
    txt.appendChild(sub);

    var end = document.createElement('div');
    end.className = 'mm-song-end';

    var dur = document.createElement('span');
    dur.className = 'mono muted d-none d-sm-inline';
    dur.style.fontSize = '12px';
    dur.textContent = song.duration_f || '0:00';

    var playBtn = (window.musicSpotPlayer && typeof window.musicSpotPlayer.createRowPlayButton === 'function')
      ? window.musicSpotPlayer.createRowPlayButton(song, function (s) {
        playViaFooter(s, queueList);
      })
      : document.createElement('button');

    // Like / Unlike heart button
    var likeBtn = document.createElement('button');
    likeBtn.type = 'button';
    likeBtn.className = 'mm-icon-action js-mm-like-btn';
    likeBtn.setAttribute('data-song-id', String(song.id));
    var heartIcon = document.createElement('i');
    var liked = options.forceLiked ? true : isSongLiked(song.id);
    heartIcon.className = liked ? 'bi bi-heart-fill heart-liked' : 'bi bi-heart';
    likeBtn.title = liked ? 'Unlike' : 'Like';
    likeBtn.setAttribute('aria-label', (liked ? 'Unlike ' : 'Like ') + (song.title || 'song'));
    likeBtn.appendChild(heartIcon);
    likeBtn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (options.onUnlike) {
        options.onUnlike(song.id);
      } else if (window.musicSpotPlayer && typeof window.musicSpotPlayer.toggleLikeById === 'function') {
        window.musicSpotPlayer.toggleLikeById(song.id);
      }
    });

    end.appendChild(dur);
    end.appendChild(playBtn);
    end.appendChild(likeBtn);

    if (window.musicSpotMenu && typeof window.musicSpotMenu.createButton === 'function') {
      var extraItems = Array.isArray(options.extraMenuItems) ? options.extraMenuItems : [];
      end.appendChild(window.musicSpotMenu.createButton(song, '', extraItems));
    }

    row.appendChild(idx);
    row.appendChild(cover);
    row.appendChild(txt);
    row.appendChild(end);

    row.addEventListener('click', function (e) {
      if (e.target.closest('button, a, i[role="button"], .ms-more-btn, #ms-song-menu')) return;
      if (window.musicSpotPlayer && typeof window.musicSpotPlayer.openSongFromRow === 'function') {
        window.musicSpotPlayer.openSongFromRow(song, queueList, 'custom');
      } else {
        playViaFooter(song, queueList);
      }
    });

    return row;
  }

  function syncAllLikeButtons() {
    document.querySelectorAll('.js-mm-like-btn').forEach(function (btn) {
      var sid = Number(btn.getAttribute('data-song-id') || 0);
      var liked = isSongLiked(sid);
      var icon = btn.querySelector('i');
      if (icon) {
        icon.className = liked ? 'bi bi-heart-fill heart-liked' : 'bi bi-heart';
      }
      btn.title = liked ? 'Unlike' : 'Like';
    });
  }

  // =========================================================================
  // TABS & HISTORY (so browser Back returns from detail views to grids)
  // =========================================================================
  function switchTab(target) {
    activeTab = target;
    tabs.forEach(function (t) {
      var active = t.getAttribute('data-tab') === target;
      t.classList.toggle('on', active);
      t.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    if (tabPlaylists) tabPlaylists.classList.toggle('d-none', target !== 'playlists');
    if (tabLiked) tabLiked.classList.toggle('d-none', target !== 'liked');
    if (tabArtists) tabArtists.classList.toggle('d-none', target !== 'artists');
  }

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function (e) {
      e.preventDefault();
      var target = tab.getAttribute('data-tab') || 'playlists';
      switchTab(target);
      if (target === 'playlists' && activePlaylist) showPlaylistGridView();
      if (target === 'artists' && activeArtist) showArtistGridView();
    });
  });

  window.addEventListener('popstate', function (e) {
    var st = e.state;
    if (st && st.mmView === 'playlist' && st.id) {
      switchTab('playlists');
      openPlaylistDetail(st.id, true);
    } else if (st && st.mmView === 'artist' && st.artist) {
      switchTab('artists');
      openArtistDetail(st.artist, true);
    } else {
      showPlaylistGridView();
      showArtistGridView();
    }
  });

  // =========================================================================
  // 1. MY PLAYLISTS: GRID VIEW (no card boxes, 2 columns on mobile)
  // =========================================================================
  function renderPlaylistsGrid(playlists) {
    var list = Array.isArray(playlists) ? playlists : [];
    if (playlistsTabCount) playlistsTabCount.textContent = String(list.length);
    if (!playlistsGrid) return;
    playlistsGrid.textContent = '';

    if (list.length === 0) {
      var col = document.createElement('div');
      col.className = 'col-12';
      var empty = document.createElement('div');
      empty.className = 'text-center py-5 muted';
      var p = document.createElement('p');
      p.className = 'mb-3';
      p.textContent = 'You have not created any playlists yet.';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn-p btn-sm2';
      btn.innerHTML = '<i class="bi bi-plus-lg"></i>Create Your First Playlist';
      btn.addEventListener('click', openCreateModal);
      empty.appendChild(p);
      empty.appendChild(btn);
      col.appendChild(empty);
      playlistsGrid.appendChild(col);
      return;
    }

    list.forEach(function (pl) {
      var col = document.createElement('div');
      col.className = 'col-6 col-md-4 col-lg-3';

      var item = document.createElement('div');
      item.className = 'mm-pl-item';
      item.setAttribute('role', 'button');
      item.setAttribute('tabindex', '0');

      var cover = document.createElement('div');
      cover.className = 'pl-collage mb-2';
      renderCollage(cover, pl.covers);

      var name = document.createElement('div');
      name.className = 's-title text-truncate';
      name.textContent = pl.name;

      var meta = document.createElement('div');
      meta.className = 's-sub';
      meta.textContent = pl.song_count + (pl.song_count === 1 ? ' song' : ' songs');

      item.appendChild(cover);
      item.appendChild(name);
      item.appendChild(meta);

      item.addEventListener('click', function () { openPlaylistDetail(pl.id, false); });
      item.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          openPlaylistDetail(pl.id, false);
        }
      });

      col.appendChild(item);
      playlistsGrid.appendChild(col);
    });
  }

  function loadPlaylists() {
    setBoxError(playlistsError, '');
    fetch('api/playlists.php')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          setBoxError(playlistsError, (data && data.error) ? data.error : 'Could not load playlists.');
          renderPlaylistsGrid([]);
          return;
        }
        renderPlaylistsGrid(data.playlists || []);
      })
      .catch(function () {
        setBoxError(playlistsError, 'Could not load playlists right now.');
      });
  }

  // =========================================================================
  // 2. PLAYLIST DETAIL VIEW
  // =========================================================================
  function showPlaylistGridView() {
    activePlaylist = null;
    if (detailView) detailView.classList.add('d-none');
    if (playlistsGridView) playlistsGridView.classList.remove('d-none');
  }

  function renderPlaylistDetail(pl) {
    activePlaylist = pl;
    if (playlistsGridView) playlistsGridView.classList.add('d-none');
    if (detailView) detailView.classList.remove('d-none');

    renderCollage(pdCover, pl.covers);
    if (pdName) pdName.textContent = pl.name;
    if (pdMeta) {
      pdMeta.textContent =
        pl.song_count + (pl.song_count === 1 ? ' song' : ' songs') +
        ' \u2022 ' + (pl.total_duration_f || '0 min');
    }
    var hasSongs = Array.isArray(pl.songs) && pl.songs.length > 0;
    if (pdPlayAllBtn) pdPlayAllBtn.classList.toggle('d-none', !hasSongs);
    if (pdShuffleBtn) pdShuffleBtn.classList.toggle('d-none', !hasSongs);
    if (pdEditBtn) pdEditBtn.classList.toggle('d-none', !pl.is_owner);
    if (pdDeleteBtn) pdDeleteBtn.classList.toggle('d-none', !pl.is_owner);

    if (!pdSongsList) return;
    pdSongsList.textContent = '';

    if (!hasSongs) {
      var empty = document.createElement('p');
      empty.className = 'muted small py-4 mb-0';
      empty.textContent = 'This playlist has no songs yet. Click Edit to add songs.';
      pdSongsList.appendChild(empty);
      return;
    }

    pl.songs.forEach(function (song, idx) {
      var extras = [];
      if (pl.is_owner) {
        extras.push({
          icon: 'bi-dash-circle',
          label: 'Remove from playlist',
          onClick: function (s) { removeSongFromPlaylist(pl.id, s.id); }
        });
      }
      pdSongsList.appendChild(buildSongRow(song, idx, pl.songs, { extraMenuItems: extras }));
    });
  }

  function openPlaylistDetail(playlistId, fromHistory) {
    setBoxError(playlistsError, '');
    fetch('api/playlists.php?id=' + encodeURIComponent(playlistId))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok || !data.playlist) {
          setBoxError(playlistsError, (data && data.error) ? data.error : 'Could not open playlist.');
          return;
        }
        if (!fromHistory && window.history && window.history.pushState) {
          window.history.pushState({ mmView: 'playlist', id: playlistId }, '', '#playlist-' + playlistId);
        }
        renderPlaylistDetail(data.playlist);
      })
      .catch(function () {
        setBoxError(playlistsError, 'Could not load playlist details.');
      });
  }

  function removeSongFromPlaylist(playlistId, songId) {
    fetch('api/playlists.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'remove_song', playlist_id: playlistId, song_id: songId })
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          setBoxError(playlistsError, (data && data.error) ? data.error : 'Could not remove song.');
          return;
        }
        notify('Removed from playlist');
        openPlaylistDetail(playlistId, true);
        loadPlaylists();
      })
      .catch(function () {
        setBoxError(playlistsError, 'Could not remove song.');
      });
  }

  if (backToPlaylistsBtn) {
    backToPlaylistsBtn.addEventListener('click', function () {
      if (window.history.state && window.history.state.mmView === 'playlist') {
        window.history.back();
      } else {
        showPlaylistGridView();
        loadPlaylists();
      }
    });
  }
  if (pdPlayAllBtn) {
    pdPlayAllBtn.addEventListener('click', function () {
      if (activePlaylist && activePlaylist.songs) playAll(activePlaylist.songs);
    });
  }
  if (pdShuffleBtn) {
    pdShuffleBtn.addEventListener('click', function () {
      if (activePlaylist && activePlaylist.songs) playShuffled(activePlaylist.songs);
    });
  }
  if (pdEditBtn) {
    pdEditBtn.addEventListener('click', function () {
      if (activePlaylist) openEditModal(activePlaylist);
    });
  }
  if (pdDeleteBtn) {
    pdDeleteBtn.addEventListener('click', function () {
      if (!activePlaylist) return;
      if (!window.confirm('Delete playlist "' + activePlaylist.name + '"? This cannot be undone.')) return;
      fetch('api/playlists.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'delete', playlist_id: activePlaylist.id })
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (!data || !data.ok) {
            setBoxError(playlistsError, (data && data.error) ? data.error : 'Could not delete playlist.');
            return;
          }
          notify('Playlist deleted');
          showPlaylistGridView();
          loadPlaylists();
        })
        .catch(function () {
          setBoxError(playlistsError, 'Could not delete playlist.');
        });
    });
  }

  // =========================================================================
  // CREATE / EDIT PLAYLIST MODAL (preserved)
  // =========================================================================
  function isSelected(songId) {
    return selectedSongs.some(function (s) { return Number(s.id) === Number(songId); });
  }
  function addSongToSelection(song) {
    if (!song || isSelected(song.id)) return;
    selectedSongs.push(song);
    renderSelectedSongs();
    renderCandidateSongs(displayedCandidates);
  }
  function removeSongFromSelection(songId) {
    selectedSongs = selectedSongs.filter(function (s) { return Number(s.id) !== Number(songId); });
    renderSelectedSongs();
    renderCandidateSongs(displayedCandidates);
  }

  function renderSelectedSongs() {
    if (selectedCountEl) selectedCountEl.textContent = String(selectedSongs.length);
    if (!selectedListEl) return;
    selectedListEl.textContent = '';

    if (selectedSongs.length === 0) {
      var p = document.createElement('p');
      p.className = 'muted small text-center py-2 mb-0';
      p.textContent = 'No songs added yet. Pick songs from the right.';
      selectedListEl.appendChild(p);
      return;
    }

    selectedSongs.forEach(function (song) {
      var row = document.createElement('div');
      row.className = 'srow py-1 mb-1';

      var main = document.createElement('div');
      main.className = 's-main gap-2';
      var cover = document.createElement('span');
      cover.className = song.cover_url ? 'cv cv40' : 'cv cv40 b';
      if (song.cover_url) {
        cover.style.backgroundImage = 'url("' + song.cover_url.replace(/"/g, '\\"') + '")';
        cover.style.backgroundSize = 'cover';
        cover.style.backgroundPosition = 'center';
      }
      var txt = document.createElement('div');
      txt.className = 's-txt';
      var t = document.createElement('div');
      t.className = 's-title';
      t.style.fontSize = '14px';
      t.textContent = song.title;
      var a = document.createElement('div');
      a.className = 's-sub';
      a.textContent = song.artist;
      txt.appendChild(t);
      txt.appendChild(a);
      main.appendChild(cover);
      main.appendChild(txt);

      var end = document.createElement('div');
      end.className = 's-end gap-2';
      var dur = document.createElement('span');
      dur.className = 'd-none d-sm-inline';
      dur.textContent = song.duration_f || '0:00';
      var rmBtn = document.createElement('button');
      rmBtn.type = 'button';
      rmBtn.className = 'btn-s btn-sm2 c-rose';
      rmBtn.textContent = 'Remove';
      rmBtn.addEventListener('click', function () { removeSongFromSelection(song.id); });

      end.appendChild(dur);
      end.appendChild(rmBtn);
      row.appendChild(main);
      row.appendChild(end);
      selectedListEl.appendChild(row);
    });
  }

  function renderCandidateSongs(list) {
    displayedCandidates = Array.isArray(list) ? list : [];
    if (!searchResultsEl) return;
    searchResultsEl.textContent = '';

    if (displayedCandidates.length === 0) {
      var p = document.createElement('p');
      p.className = 'muted small text-center py-2 mb-0';
      p.textContent = 'No matching songs found.';
      searchResultsEl.appendChild(p);
      return;
    }

    displayedCandidates.forEach(function (song) {
      var added = isSelected(song.id);
      var row = document.createElement('div');
      row.className = 'srow py-1 mb-1';

      var main = document.createElement('div');
      main.className = 's-main gap-2';
      var cover = document.createElement('span');
      cover.className = song.cover_url ? 'cv cv40' : 'cv cv40 a';
      if (song.cover_url) {
        cover.style.backgroundImage = 'url("' + song.cover_url.replace(/"/g, '\\"') + '")';
        cover.style.backgroundSize = 'cover';
        cover.style.backgroundPosition = 'center';
      }
      var txt = document.createElement('div');
      txt.className = 's-txt';
      var t = document.createElement('div');
      t.className = 's-title';
      t.style.fontSize = '14px';
      t.textContent = song.title;
      var a = document.createElement('div');
      a.className = 's-sub';
      a.textContent = song.artist;
      txt.appendChild(t);
      txt.appendChild(a);
      main.appendChild(cover);
      main.appendChild(txt);

      var end = document.createElement('div');
      end.className = 's-end gap-2';
      var dur = document.createElement('span');
      dur.className = 'd-none d-sm-inline';
      dur.textContent = song.duration_f || '0:00';
      var actionBtn = document.createElement('button');
      actionBtn.type = 'button';
      actionBtn.className = added ? 'btn-s btn-sm2 c-sage' : 'btn-p btn-sm2';
      actionBtn.textContent = added ? 'Added' : 'Add';
      actionBtn.addEventListener('click', function () {
        if (isSelected(song.id)) removeSongFromSelection(song.id);
        else addSongToSelection(song);
      });

      end.appendChild(dur);
      end.appendChild(actionBtn);
      row.appendChild(main);
      row.appendChild(end);
      searchResultsEl.appendChild(row);
    });
  }

  function loadSuggestedSongs() {
    if (suggestionsLabel) suggestionsLabel.textContent = 'Suggested Songs';
    fetch('api/playlists.php?suggested=1')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        suggestedSongs = (data && Array.isArray(data.songs)) ? data.songs : [];
        if (songSearchInput && songSearchInput.value.trim() === '') {
          renderCandidateSongs(suggestedSongs);
        }
      })
      .catch(function () {
        if (searchResultsEl) searchResultsEl.innerHTML = '<p class="muted small text-center py-2 mb-0">Could not load suggested songs.</p>';
      });
  }

  function openCreateModal() {
    modalMode = 'create';
    editingPlaylistId = null;
    selectedSongs = [];
    if (modalTitle) modalTitle.textContent = 'Create New Playlist';
    if (nameInput) nameInput.value = '';
    if (visibilityInput) visibilityInput.value = 'private';
    if (songSearchInput) songSearchInput.value = '';
    setBoxError(modalError, '');
    renderSelectedSongs();
    if (modal) modal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');
    loadSuggestedSongs();
    if (nameInput) nameInput.focus();
  }

  function openEditModal(pl) {
    modalMode = 'edit';
    editingPlaylistId = pl.id;
    selectedSongs = Array.isArray(pl.songs) ? pl.songs.slice() : [];
    if (modalTitle) modalTitle.textContent = 'Edit Playlist';
    if (nameInput) nameInput.value = pl.name || '';
    if (visibilityInput) visibilityInput.value = pl.visibility || 'private';
    if (songSearchInput) songSearchInput.value = '';
    setBoxError(modalError, '');
    renderSelectedSongs();
    if (modal) modal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');
    loadSuggestedSongs();
    if (nameInput) nameInput.focus();
  }

  function closeModal() {
    if (modal) modal.classList.add('d-none');
    document.body.classList.remove('ms-modal-open');
    setBoxError(modalError, '');
  }

  if (openCreateBtn) openCreateBtn.addEventListener('click', openCreateModal);
  if (modalClose) modalClose.addEventListener('click', closeModal);
  if (modalCancel) modalCancel.addEventListener('click', closeModal);
  if (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target === modal) closeModal();
    });
  }
  if (songSearchInput) {
    songSearchInput.addEventListener('input', function () {
      var q = songSearchInput.value.trim().toLowerCase();
      clearTimeout(searchTimer);
      if (q === '') {
        if (suggestionsLabel) suggestionsLabel.textContent = 'Suggested Songs';
        renderCandidateSongs(suggestedSongs);
        return;
      }
      if (suggestionsLabel) suggestionsLabel.textContent = 'Search Results';
      searchTimer = setTimeout(function () {
        var filtered = suggestedSongs.filter(function (song) {
          return (song.title || '').toLowerCase().indexOf(q) !== -1 ||
            (song.artist || '').toLowerCase().indexOf(q) !== -1;
        });
        renderCandidateSongs(filtered);
      }, 150);
    });
  }
  if (modalSave) {
    modalSave.addEventListener('click', function () {
      var name = nameInput ? nameInput.value.trim() : '';
      var visibility = visibilityInput ? visibilityInput.value : 'private';
      setBoxError(modalError, '');
      if (name === '') {
        setBoxError(modalError, 'Playlist name is required.');
        if (nameInput) nameInput.focus();
        return;
      }
      modalSave.disabled = true;
      var payload = {
        action: modalMode === 'edit' ? 'update' : 'create',
        name: name,
        visibility: visibility,
        song_ids: selectedSongs.map(function (s) { return Number(s.id); })
      };
      if (modalMode === 'edit' && editingPlaylistId) payload.playlist_id = editingPlaylistId;
      fetch('api/playlists.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          modalSave.disabled = false;
          if (!data || !data.ok) {
            setBoxError(modalError, (data && data.error) ? data.error : 'Could not save playlist.');
            return;
          }
          var editedId = editingPlaylistId;
          closeModal();
          switchTab('playlists');
          notify(data.message || (modalMode === 'edit' ? 'Playlist updated!' : 'Playlist created!'));
          loadPlaylists();
          if (modalMode === 'edit' && editedId && activePlaylist && activePlaylist.id === editedId) {
            openPlaylistDetail(editedId, true);
          }
        })
        .catch(function () {
          modalSave.disabled = false;
          setBoxError(modalError, 'Could not save playlist right now.');
        });
    });
  }

  // =========================================================================
  // 3. LIKED SONGS TAB
  // =========================================================================
  function unlikeSong(songId) {
    var body = new URLSearchParams({ song_id: String(songId), action: 'unlike' });
    fetch('api/likes.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          setBoxError(likedErrorEl, (data && data.error) ? data.error : 'Could not remove song.');
          return;
        }
        notify(data.message || 'Removed from Liked Songs');
        window.dispatchEvent(new CustomEvent('musicspot:likes-changed', {
          detail: { songId: Number(songId), liked: false, count: data.count }
        }));
      })
      .catch(function () {
        setBoxError(likedErrorEl, 'Could not update liked songs right now.');
      });
  }

  function renderLikedSongs(songs) {
    likedSongs = Array.isArray(songs) ? songs : [];
    if (likedTabCount) likedTabCount.textContent = String(likedSongs.length);
    if (playAllLikedBtn) playAllLikedBtn.classList.toggle('d-none', likedSongs.length === 0);
    if (!likedListEl) return;
    likedListEl.textContent = '';

    if (likedSongs.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'text-center py-5 muted';
      var p = document.createElement('p');
      p.className = 'mb-3';
      p.textContent = 'You have not liked any songs yet.';
      var link = document.createElement('a');
      link.href = 'index.php';
      link.className = 'btn-p btn-sm2';
      link.textContent = 'Browse Songs';
      empty.appendChild(p);
      empty.appendChild(link);
      likedListEl.appendChild(empty);
      return;
    }

    likedSongs.forEach(function (song, idx) {
      likedListEl.appendChild(buildSongRow(song, idx, likedSongs, {
        forceLiked: true,
        onUnlike: unlikeSong
      }));
    });
  }

  function loadLikedSongs() {
    setBoxError(likedErrorEl, '');
    fetch('api/likes.php')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          setBoxError(likedErrorEl, (data && data.error) ? data.error : 'Could not load liked songs.');
          renderLikedSongs([]);
          return;
        }
        renderLikedSongs(data.songs || []);
      })
      .catch(function () {
        setBoxError(likedErrorEl, 'Could not load liked songs right now.');
      });
  }

  if (playAllLikedBtn) {
    playAllLikedBtn.addEventListener('click', function () {
      playAll(likedSongs);
    });
  }

  // =========================================================================
  // 4. FOLLOWED ARTISTS TAB
  // =========================================================================
  function renderArtistAvatar(el, imageUrl, name) {
    el.textContent = '';
    el.style.backgroundImage = '';
    if (imageUrl) {
      var img = document.createElement('img');
      img.src = imageUrl;
      img.alt = name || 'Artist';
      img.className = 'ms-artist-img';
      img.loading = 'lazy';
      el.appendChild(img);
    } else {
      el.textContent = (name || '?').charAt(0).toUpperCase();
    }
  }

  function renderFollowedArtists(artists) {
    var list = Array.isArray(artists) ? artists : [];
    if (artistsTabCount) artistsTabCount.textContent = String(list.length);
    if (!followedArtistsGrid) return;
    followedArtistsGrid.textContent = '';

    if (list.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'text-center py-5 muted w-100';
      empty.style.gridColumn = '1 / -1';
      var p = document.createElement('p');
      p.className = 'mb-3';
      p.textContent = 'You are not following any artists yet.';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn-p btn-sm2';
      btn.innerHTML = '<i class="bi bi-plus-lg"></i>Follow Artist';
      btn.addEventListener('click', openFollowArtistModal);
      empty.appendChild(p);
      empty.appendChild(btn);
      followedArtistsGrid.appendChild(empty);
      return;
    }

    list.forEach(function (a) {
      var item = document.createElement('div');
      item.className = 'mm-artist-card';

      var clickArea = document.createElement('div');
      clickArea.className = 'mm-artist-click';
      clickArea.setAttribute('role', 'button');
      clickArea.setAttribute('tabindex', '0');

      var cover = document.createElement('div');
      cover.className = 'mm-artist-cover';
      renderArtistAvatar(cover, a.image_url || a.cover_url, a.artist);

      var name = document.createElement('div');
      name.className = 's-title text-truncate w-100';
      name.title = a.artist;
      name.textContent = a.artist;

      clickArea.appendChild(cover);
      clickArea.appendChild(name);
      clickArea.addEventListener('click', function () { openArtistDetail(a.artist, false); });
      clickArea.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          openArtistDetail(a.artist, false);
        }
      });

      var unfollowBtn = document.createElement('button');
      unfollowBtn.type = 'button';
      unfollowBtn.className = 'btn-s btn-sm2 mt-2';
      unfollowBtn.textContent = 'Unfollow';
      unfollowBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        unfollowArtist(a.artist);
      });

      item.appendChild(clickArea);
      item.appendChild(unfollowBtn);
      followedArtistsGrid.appendChild(item);
    });
  }

  function loadFollowedArtists() {
    setBoxError(artistsError, '');
    fetch('api/artists.php?action=list')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          setBoxError(artistsError, (data && data.error) ? data.error : 'Could not load followed artists.');
          renderFollowedArtists([]);
          return;
        }
        renderFollowedArtists(data.artists || []);
      })
      .catch(function () {
        setBoxError(artistsError, 'Could not load followed artists right now.');
      });
  }

  function followArtist(artistName, btn) {
    if (btn) btn.disabled = true;
    var body = new URLSearchParams({ action: 'follow', artist: artistName });
    fetch('api/artists.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          if (btn) btn.disabled = false;
          setBoxError(faError, (data && data.error) ? data.error : 'Could not follow artist.');
          return;
        }
        notify(data.message || ('Followed ' + artistName));
        if (btn) {
          btn.textContent = 'Following';
          btn.className = 'btn-s btn-sm2 flex-shrink-0';
          btn.disabled = true;
        }
        loadFollowedArtists();
      })
      .catch(function () {
        if (btn) btn.disabled = false;
        setBoxError(faError, 'Network error. Please try again.');
      });
  }

  function unfollowArtist(artistName) {
    var body = new URLSearchParams({ action: 'unfollow', artist: artistName });
    fetch('api/artists.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          setBoxError(artistsError, (data && data.error) ? data.error : 'Could not unfollow artist.');
          return;
        }
        notify(data.message || ('Unfollowed ' + artistName));
        if (activeArtist && activeArtist.toLowerCase() === artistName.toLowerCase()) {
          showArtistGridView();
        }
        loadFollowedArtists();
      })
      .catch(function () {
        setBoxError(artistsError, 'Network error. Please try again.');
      });
  }

  function showArtistGridView() {
    activeArtist = null;
    activeArtistSongs = [];
    if (artistDetailView) artistDetailView.classList.add('d-none');
    if (artistsGridView) artistsGridView.classList.remove('d-none');
  }

  function openArtistDetail(artistName, fromHistory) {
    setBoxError(artistsError, '');
    fetch('api/artists.php?action=songs&artist=' + encodeURIComponent(artistName))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          setBoxError(artistsError, (data && data.error) ? data.error : 'Could not load artist songs.');
          return;
        }
        activeArtist = data.artist || artistName;
        activeArtistSongs = Array.isArray(data.songs) ? data.songs : [];

        if (!fromHistory && window.history && window.history.pushState) {
          window.history.pushState({ mmView: 'artist', artist: activeArtist }, '', '#artist-' + encodeURIComponent(activeArtist));
        }

        if (artistsGridView) artistsGridView.classList.add('d-none');
        if (artistDetailView) artistDetailView.classList.remove('d-none');

        if (adCover) renderArtistAvatar(adCover, data.image_url || data.cover_url || '', activeArtist);
        if (adName) adName.textContent = activeArtist;
        if (adMeta) adMeta.textContent = activeArtistSongs.length + (activeArtistSongs.length === 1 ? ' song' : ' songs');
        if (adPlayAllBtn) adPlayAllBtn.classList.toggle('d-none', activeArtistSongs.length === 0);
        if (adShuffleBtn) adShuffleBtn.classList.toggle('d-none', activeArtistSongs.length === 0);

        if (adSongsList) {
          adSongsList.textContent = '';
          if (activeArtistSongs.length === 0) {
            var p = document.createElement('p');
            p.className = 'muted small py-4 mb-0';
            p.textContent = 'No songs found for this artist.';
            adSongsList.appendChild(p);
          } else {
            activeArtistSongs.forEach(function (song, idx) {
              adSongsList.appendChild(buildSongRow(song, idx, activeArtistSongs));
            });
          }
        }
      })
      .catch(function () {
        setBoxError(artistsError, 'Could not load artist songs.');
      });
  }

  if (backToArtistsBtn) {
    backToArtistsBtn.addEventListener('click', function () {
      if (window.history.state && window.history.state.mmView === 'artist') {
        window.history.back();
      } else {
        showArtistGridView();
      }
    });
  }
  if (adPlayAllBtn) {
    adPlayAllBtn.addEventListener('click', function () { playAll(activeArtistSongs); });
  }
  if (adShuffleBtn) {
    adShuffleBtn.addEventListener('click', function () { playShuffled(activeArtistSongs); });
  }
  if (adUnfollowBtn) {
    adUnfollowBtn.addEventListener('click', function () {
      if (activeArtist) unfollowArtist(activeArtist);
    });
  }

  // Follow Artist search modal
  function renderFollowArtistResults(artists) {
    if (!faResultsEl) return;
    faResultsEl.textContent = '';
    if (!Array.isArray(artists) || artists.length === 0) {
      var p = document.createElement('p');
      p.className = 'muted small text-center py-3 mb-0';
      p.textContent = 'No artists found.';
      faResultsEl.appendChild(p);
      return;
    }

    artists.forEach(function (a) {
      var row = document.createElement('div');
      row.className = 'd-flex align-items-center justify-content-between gap-3 py-2 border-bottom';
      row.style.borderColor = 'var(--line)';

      var left = document.createElement('div');
      left.className = 'd-flex align-items-center gap-3 min-w-0';

      var cov = document.createElement('span');
      cov.className = 'mm-artist-mini-cover flex-shrink-0';
      renderArtistAvatar(cov, a.image_url || a.cover_url, a.artist);

      var txt = document.createElement('div');
      txt.style.minWidth = '0';
      var nm = document.createElement('div');
      nm.className = 's-title text-truncate';
      nm.style.fontSize = '14px';
      nm.textContent = a.artist;
      var sub = document.createElement('div');
      sub.className = 's-sub';
      sub.textContent = a.song_count + (a.song_count === 1 ? ' song' : ' songs');
      txt.appendChild(nm);
      txt.appendChild(sub);
      left.appendChild(cov);
      left.appendChild(txt);

      var btn = document.createElement('button');
      btn.type = 'button';
      if (a.is_followed) {
        btn.className = 'btn-s btn-sm2 flex-shrink-0';
        btn.textContent = 'Following';
        btn.disabled = true;
      } else {
        btn.className = 'btn-p btn-sm2 flex-shrink-0';
        btn.textContent = 'Follow';
        btn.addEventListener('click', function () {
          followArtist(a.artist, btn);
        });
      }

      row.appendChild(left);
      row.appendChild(btn);
      faResultsEl.appendChild(row);
    });
  }

  function searchArtists(q) {
    setBoxError(faError, '');
    fetch('api/artists.php?action=search&q=' + encodeURIComponent(q || ''))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          setBoxError(faError, (data && data.error) ? data.error : 'Could not search artists.');
          renderFollowArtistResults([]);
          return;
        }
        renderFollowArtistResults(data.artists || []);
      })
      .catch(function () {
        setBoxError(faError, 'Could not search artists right now.');
      });
  }

  function openFollowArtistModal() {
    setBoxError(faError, '');
    if (faSearchInput) faSearchInput.value = '';
    if (faModal) faModal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');
    searchArtists('');
    if (faSearchInput) faSearchInput.focus();
  }

  function closeFollowArtistModal() {
    if (faModal) faModal.classList.add('d-none');
    document.body.classList.remove('ms-modal-open');
  }

  if (openFollowBtn) openFollowBtn.addEventListener('click', openFollowArtistModal);
  if (faClose) faClose.addEventListener('click', closeFollowArtistModal);
  if (faDone) faDone.addEventListener('click', closeFollowArtistModal);
  if (faModal) {
    faModal.addEventListener('click', function (e) {
      if (e.target === faModal) closeFollowArtistModal();
    });
  }
  if (faSearchInput) {
    faSearchInput.addEventListener('input', function () {
      var q = faSearchInput.value.trim();
      clearTimeout(faSearchTimer);
      faSearchTimer = setTimeout(function () { searchArtists(q); }, 200);
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      if (modal && !modal.classList.contains('d-none')) closeModal();
      if (faModal && !faModal.classList.contains('d-none')) closeFollowArtistModal();
    }
  });

  window.addEventListener('musicspot:likes-changed', function () {
    loadLikedSongs();
    syncAllLikeButtons();
  });
  window.addEventListener('musicspot:likes-loaded', syncAllLikeButtons);

  // Initial loads
  loadPlaylists();
  loadLikedSongs();
  loadFollowedArtists();
});
