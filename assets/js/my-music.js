// musicSpot My Music - Playlists Management + Dynamic Liked Songs
document.addEventListener('DOMContentLoaded', function () {
  // Tabs
  var tabs = document.querySelectorAll('.js-mm-tab');
  var tabPlaylists = document.getElementById('tab-playlists');
  var tabLiked = document.getElementById('tab-liked');
  var tabArtists = document.getElementById('tab-artists');

  // Playlist elements
  var playlistsTabCount = document.getElementById('playlists-tab-count');
  var playlistsHeadingCount = document.getElementById('playlists-heading-count');
  var playlistsError = document.getElementById('playlists-error');
  var playlistsGridView = document.getElementById('playlists-grid-view');
  var playlistsGrid = document.getElementById('playlists-grid');
  var openCreateBtn = document.getElementById('open-create-playlist');

  // Detail view elements
  var detailView = document.getElementById('playlist-detail-view');
  var backToPlaylistsBtn = document.getElementById('back-to-playlists');
  var pdCover = document.getElementById('pd-cover');
  var pdVisibility = document.getElementById('pd-visibility');
  var pdName = document.getElementById('pd-name');
  var pdMeta = document.getElementById('pd-meta');
  var pdPlayAllBtn = document.getElementById('pd-play-all');
  var pdEditBtn = document.getElementById('pd-edit');
  var pdDeleteBtn = document.getElementById('pd-delete');
  var pdSongsList = document.getElementById('pd-songs-list');

  // Modal elements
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
  var likedHeadingCount = document.getElementById('liked-heading-count');
  var likedListEl = document.getElementById('liked-songs-list');
  var likedErrorEl = document.getElementById('liked-songs-error');
  var playAllLikedBtn = document.getElementById('play-all-liked');

  // State
  var likedSongs = [];
  var activePlaylist = null; // Currently opened detail playlist
  var modalMode = 'create'; // 'create' or 'edit'
  var editingPlaylistId = null;
  var selectedSongs = [];
  var suggestedSongs = [];
  var displayedCandidates = [];
  var searchTimer = null;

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
    if (window.musicSpotPlayer) {
      if (Array.isArray(queueList)) {
        window.musicSpotPlayer.setSongs(queueList);
      }
      window.musicSpotPlayer.playSong(song);
    }
  }

  // Fill a cover collage container (1 cover, 2x2 collage, or fallback gradient)
  function renderCollage(container, covers) {
    if (!container) return;
    container.innerHTML = '';
    var list = Array.isArray(covers) ? covers.filter(Boolean) : [];
    if (list.length >= 4) {
      container.classList.remove('single');
      for (var i = 0; i < 4; i++) {
        var tile = document.createElement('span');
        tile.style.backgroundImage = 'url("' + list[i].replace(/"/g, '\\"') + '")';
        container.appendChild(tile);
      }
    } else if (list.length > 0) {
      container.classList.add('single');
      var single = document.createElement('span');
      single.style.backgroundImage = 'url("' + list[0].replace(/"/g, '\\"') + '")';
      container.appendChild(single);
    } else {
      container.classList.add('single');
      var emptyTile = document.createElement('span');
      emptyTile.style.display = 'flex';
      emptyTile.style.alignItems = 'center';
      emptyTile.style.justifyContent = 'center';
      emptyTile.style.background = 'linear-gradient(135deg, #2a313a, #1a1e24)';
      emptyTile.innerHTML = '<i class="bi bi-music-note-list muted" style="font-size: 32px"></i>';
      container.appendChild(emptyTile);
    }
  }

  function switchTab(target) {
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
      switchTab(tab.getAttribute('data-tab'));
    });
  });

  // =========================================================================
  // PLAYLISTS: GRID VIEW
  // =========================================================================
  function renderPlaylistsGrid(playlists) {
    var list = Array.isArray(playlists) ? playlists : [];
    if (playlistsTabCount) playlistsTabCount.textContent = String(list.length);
    if (playlistsHeadingCount) playlistsHeadingCount.textContent = String(list.length);
    if (!playlistsGrid) return;
    playlistsGrid.innerHTML = '';

    if (list.length === 0) {
      var col = document.createElement('div');
      col.className = 'col-12';
      col.innerHTML =
        '<div class="card-ms p-4 text-center muted">' +
        '<p class="mb-2">You have not created any playlists yet.</p>' +
        '<button type="button" class="btn-p btn-sm2" id="empty-create-pl">' +
        '<i class="bi bi-plus-lg"></i>Create Your First Playlist</button>' +
        '</div>';
      playlistsGrid.appendChild(col);
      var emptyBtn = document.getElementById('empty-create-pl');
      if (emptyBtn) {
        emptyBtn.addEventListener('click', openCreateModal);
      }
      return;
    }

    list.forEach(function (pl) {
      var col = document.createElement('div');
      col.className = 'col-12 col-sm-6 col-lg-3';

      var card = document.createElement('div');
      card.className = 'pl-card';
      card.setAttribute('role', 'button');
      card.setAttribute('tabindex', '0');

      var cover = document.createElement('div');
      cover.className = 'pl-collage mb-3';
      renderCollage(cover, pl.covers);

      var visRow = document.createElement('div');
      visRow.className = 'd-flex justify-content-between align-items-center mb-1';

      var vis = document.createElement('span');
      vis.className = pl.visibility === 'public' ? 'kicker c-sage' : 'kicker c-lav';
      vis.textContent = pl.visibility === 'public' ? 'PUBLIC' : 'PRIVATE';

      var date = document.createElement('span');
      date.className = 'mono muted';
      date.style.fontSize = '11px';
      date.textContent = pl.created_at || '';

      visRow.appendChild(vis);
      visRow.appendChild(date);

      var name = document.createElement('div');
      name.className = 's-title mb-1';
      name.textContent = pl.name;

      var meta = document.createElement('div');
      meta.className = 's-sub';
      meta.textContent =
        pl.song_count + (pl.song_count === 1 ? ' song' : ' songs') +
        ' \u2022 ' + (pl.total_duration_f || '0 min');

      card.appendChild(cover);
      card.appendChild(visRow);
      card.appendChild(name);
      card.appendChild(meta);

      card.addEventListener('click', function () {
        openPlaylistDetail(pl.id);
      });
      card.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          openPlaylistDetail(pl.id);
        }
      });

      col.appendChild(card);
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
  // PLAYLISTS: DETAIL VIEW
  // =========================================================================
  function showGridView() {
    activePlaylist = null;
    if (detailView) detailView.classList.add('d-none');
    if (playlistsGridView) playlistsGridView.classList.remove('d-none');
  }

  function renderPlaylistDetail(pl) {
    activePlaylist = pl;
    if (playlistsGridView) playlistsGridView.classList.add('d-none');
    if (detailView) detailView.classList.remove('d-none');

    renderCollage(pdCover, pl.covers);
    if (pdVisibility) {
      pdVisibility.textContent = pl.visibility === 'public' ? 'PUBLIC' : 'PRIVATE';
      pdVisibility.className = pl.visibility === 'public' ? 'kicker c-sage mb-1' : 'kicker c-lav mb-1';
    }
    if (pdName) pdName.textContent = pl.name;
    if (pdMeta) {
      pdMeta.textContent =
        pl.song_count + (pl.song_count === 1 ? ' song' : ' songs') +
        ' \u2022 ' + (pl.total_duration_f || '0 min') +
        (pl.created_at ? ' \u2022 Created ' + pl.created_at : '');
    }
    if (pdPlayAllBtn) pdPlayAllBtn.classList.toggle('d-none', !pl.songs || pl.songs.length === 0);
    if (pdEditBtn) pdEditBtn.classList.toggle('d-none', !pl.is_owner);
    if (pdDeleteBtn) pdDeleteBtn.classList.toggle('d-none', !pl.is_owner);

    if (!pdSongsList) return;
    pdSongsList.innerHTML = '';

    if (!pl.songs || pl.songs.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'card-ms p-4 text-center muted';
      empty.textContent = 'This playlist has no songs yet. Click Edit Details to add songs.';
      pdSongsList.appendChild(empty);
      return;
    }

    var current = window.musicSpotPlayer ? window.musicSpotPlayer.getCurrentSong() : null;

    pl.songs.forEach(function (song, index) {
      var row = document.createElement('div');
      row.className = 'srow js-song-row';
      row.setAttribute('data-song-id', String(song.id));
      if (current && Number(current.id) === Number(song.id)) {
        row.classList.add('active');
      }
      row.style.cursor = 'pointer';

      var main = document.createElement('div');
      main.className = 's-main';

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
      txt.className = 's-txt';

      var title = document.createElement('div');
      title.className = 's-title';
      title.textContent = song.title;

      var sub = document.createElement('div');
      sub.className = 's-sub';
      sub.textContent = song.artist;

      txt.appendChild(title);
      txt.appendChild(sub);
      main.appendChild(idx);
      main.appendChild(cover);
      main.appendChild(txt);

      var end = document.createElement('div');
      end.className = 's-end gap-2';

      var dur = document.createElement('span');
      dur.className = 'd-none d-sm-inline';
      dur.textContent = song.duration_f || '0:00';

      var playBtn = document.createElement('button');
      playBtn.type = 'button';
      playBtn.className = 'btn-p btn-sm2';
      playBtn.setAttribute('aria-label', 'Play ' + song.title);
      playBtn.innerHTML = '<i class="bi bi-play-fill"></i><span class="d-none d-sm-inline">Play</span>';
      playBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        playViaFooter(song, pl.songs);
      });

      end.appendChild(dur);
      end.appendChild(playBtn);
      if (window.musicSpotMenu && typeof window.musicSpotMenu.createButton === 'function') {
        end.appendChild(window.musicSpotMenu.createButton(song));
      }

      if (pl.is_owner) {
        var rmBtn = document.createElement('button');
        rmBtn.type = 'button';
        rmBtn.className = 'btn-s btn-sm2';
        rmBtn.title = 'Remove from playlist';
        rmBtn.setAttribute('aria-label', 'Remove ' + song.title + ' from playlist');
        rmBtn.innerHTML = '<i class="bi bi-x-lg"></i>';
        rmBtn.addEventListener('click', function (e) {
          e.stopPropagation();
          removeSongFromPlaylist(pl.id, song.id);
        });
        end.appendChild(rmBtn);
      }

      row.appendChild(main);
      row.appendChild(end);
      row.addEventListener('click', function () {
        playViaFooter(song, pl.songs);
      });
      pdSongsList.appendChild(row);
    });
  }

  function openPlaylistDetail(playlistId) {
    setBoxError(playlistsError, '');
    fetch('api/playlists.php?id=' + encodeURIComponent(playlistId))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok || !data.playlist) {
          setBoxError(playlistsError, (data && data.error) ? data.error : 'Could not open playlist.');
          return;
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
        openPlaylistDetail(playlistId);
        loadPlaylists();
      })
      .catch(function () {
        setBoxError(playlistsError, 'Could not remove song.');
      });
  }

  if (backToPlaylistsBtn) {
    backToPlaylistsBtn.addEventListener('click', function () {
      showGridView();
      loadPlaylists();
    });
  }

  if (pdPlayAllBtn) {
    pdPlayAllBtn.addEventListener('click', function () {
      if (activePlaylist && activePlaylist.songs && activePlaylist.songs.length > 0) {
        if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
          var ids = activePlaylist.songs.slice(0, 50).map(function (s) { return s.id; });
          window.musicSpotRoom.queueAdd(ids);
          return;
        }
        playViaFooter(activePlaylist.songs[0], activePlaylist.songs);
      }
    });
  }

  if (pdEditBtn) {
    pdEditBtn.addEventListener('click', function () {
      if (activePlaylist) {
        openEditModal(activePlaylist);
      }
    });
  }

  if (pdDeleteBtn) {
    pdDeleteBtn.addEventListener('click', function () {
      if (!activePlaylist) return;
      if (!window.confirm('Delete playlist "' + activePlaylist.name + '"? This cannot be undone.')) {
        return;
      }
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
          showGridView();
          loadPlaylists();
        })
        .catch(function () {
          setBoxError(playlistsError, 'Could not delete playlist.');
        });
    });
  }

  // =========================================================================
  // CREATE / EDIT PLAYLIST MODAL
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
    selectedListEl.innerHTML = '';

    if (selectedSongs.length === 0) {
      selectedListEl.innerHTML = '<p class="muted small text-center py-2 mb-0">No songs added yet. Pick songs below.</p>';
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
      t.style.lineHeight = '18px';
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
      rmBtn.addEventListener('click', function () {
        removeSongFromSelection(song.id);
      });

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
    searchResultsEl.innerHTML = '';

    if (displayedCandidates.length === 0) {
      searchResultsEl.innerHTML = '<p class="muted small text-center py-2 mb-0">No matching songs found.</p>';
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
      t.style.lineHeight = '18px';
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
        if (isSelected(song.id)) {
          removeSongFromSelection(song.id);
        } else {
          addSongToSelection(song);
        }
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
        if (searchResultsEl) {
          searchResultsEl.innerHTML = '<p class="muted small text-center py-2 mb-0">Could not load suggested songs.</p>';
        }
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
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal && !modal.classList.contains('d-none')) {
      closeModal();
    }
  });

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
          var t = (song.title || '').toLowerCase();
          var a = (song.artist || '').toLowerCase();
          return t.indexOf(q) !== -1 || a.indexOf(q) !== -1;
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
      if (modalMode === 'edit' && editingPlaylistId) {
        payload.playlist_id = editingPlaylistId;
      }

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
            openPlaylistDetail(editedId);
          }
        })
        .catch(function () {
          modalSave.disabled = false;
          setBoxError(modalError, 'Could not save playlist right now.');
        });
    });
  }

  // =========================================================================
  // LIKED SONGS TAB (preserved)
  // =========================================================================
  function updateLikedCounts(count) {
    if (likedTabCount) likedTabCount.textContent = String(count);
    if (likedHeadingCount) likedHeadingCount.textContent = String(count);
    if (playAllLikedBtn) {
      playAllLikedBtn.classList.toggle('d-none', count === 0);
    }
  }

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
    updateLikedCounts(likedSongs.length);
    if (!likedListEl) return;
    likedListEl.innerHTML = '';

    if (likedSongs.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'card-ms p-4 text-center muted';
      empty.innerHTML =
        '<p class="mb-2">You have not liked any songs yet.</p>' +
        '<a href="index.php" class="btn-p btn-sm2">Browse Songs</a>';
      likedListEl.appendChild(empty);
      return;
    }

    var current = window.musicSpotPlayer ? window.musicSpotPlayer.getCurrentSong() : null;

    likedSongs.forEach(function (song, index) {
      var row = document.createElement('div');
      row.className = 'srow js-song-row';
      row.setAttribute('data-song-id', String(song.id));
      if (current && Number(current.id) === Number(song.id)) {
        row.classList.add('active');
      }
      row.style.cursor = 'pointer';

      var main = document.createElement('div');
      main.className = 's-main';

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
      txt.className = 's-txt';

      var title = document.createElement('div');
      title.className = 's-title';
      title.textContent = song.title;

      var sub = document.createElement('div');
      sub.className = 's-sub';
      sub.textContent = song.artist;

      txt.appendChild(title);
      txt.appendChild(sub);
      main.appendChild(idx);
      main.appendChild(cover);
      main.appendChild(txt);

      var end = document.createElement('div');
      end.className = 's-end gap-2';

      var dur = document.createElement('span');
      dur.className = 'd-none d-sm-inline';
      dur.textContent = song.duration_f || '0:00';

      var playBtn = document.createElement('button');
      playBtn.type = 'button';
      playBtn.className = 'btn-p btn-sm2';
      playBtn.setAttribute('aria-label', 'Play ' + song.title);
      playBtn.innerHTML = '<i class="bi bi-play-fill"></i><span class="d-none d-sm-inline">Play</span>';
      playBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        playViaFooter(song, likedSongs);
      });

      // Eye icon button to hide or show this song from friends
      var eyeBtn = document.createElement('button');
      eyeBtn.type = 'button';
      eyeBtn.className = 'btn-s btn-sm2';
      function updateEyeUI(hidden) {
        song.is_hidden = Boolean(hidden);
        eyeBtn.title = hidden ? 'Show to friends' : 'Hide from friends';
        eyeBtn.setAttribute('aria-label', (hidden ? 'Show ' : 'Hide ') + song.title + (hidden ? ' to friends' : ' from friends'));
        eyeBtn.innerHTML = hidden
          ? '<i class="bi bi-eye-slash c-gold"></i>'
          : '<i class="bi bi-eye"></i>';
      }
      updateEyeUI(Boolean(song.is_hidden));
      eyeBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        eyeBtn.disabled = true;
        var body = new URLSearchParams({ action: 'toggle_song', song_id: String(song.id) });
        fetch('api/privacy.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        })
          .then(function (res) { return res.json(); })
          .then(function (data) {
            eyeBtn.disabled = false;
            if (!data || !data.ok) {
              setBoxError(likedErrorEl, (data && data.error) ? data.error : 'Could not update song privacy.');
              return;
            }
            updateEyeUI(data.is_hidden);
            notify(data.message || 'Song privacy updated.');
          })
          .catch(function () {
            eyeBtn.disabled = false;
            setBoxError(likedErrorEl, 'Network error. Please try again.');
          });
      });

      var unlikeBtn = document.createElement('button');
      unlikeBtn.type = 'button';
      unlikeBtn.className = 'btn-s btn-sm2';
      unlikeBtn.setAttribute('aria-label', 'Remove ' + song.title + ' from Liked Songs');
      unlikeBtn.title = 'Unlike';
      unlikeBtn.innerHTML = '<i class="bi bi-heart-fill heart-liked"></i>';
      unlikeBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        unlikeSong(song.id);
      });

      end.appendChild(dur);
      end.appendChild(playBtn);
      end.appendChild(eyeBtn);
      end.appendChild(unlikeBtn);
      row.appendChild(main);
      row.appendChild(end);
      if (window.musicSpotMenu && typeof window.musicSpotMenu.createButton === 'function') {
        end.appendChild(window.musicSpotMenu.createButton(song));
      }
      row.addEventListener('click', function () {
        playViaFooter(song, likedSongs);
      });
      likedListEl.appendChild(row);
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
      if (likedSongs.length > 0) {
        if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
          var ids = likedSongs.slice(0, 50).map(function (s) { return s.id; });
          window.musicSpotRoom.queueAdd(ids);
          return;
        }
        playViaFooter(likedSongs[0], likedSongs);
      }
    });
  }

  window.addEventListener('musicspot:likes-changed', loadLikedSongs);

  // Initial loads
  loadPlaylists();
  loadLikedSongs();
});
