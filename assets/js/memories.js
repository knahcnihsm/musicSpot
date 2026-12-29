// musicSpot Music Memories - Connected Two-Panel Expanding Modal
// Stage 1: Song Card -> Centered Preview Popup (left panel)
// Stage 2: View Details -> Right panel expands smoothly from BEHIND left popup
// Show Panel -> Right-side drawer with ALL saved memories grouped by song
document.addEventListener('DOMContentLoaded', function () {
  var dataEl = document.getElementById('memories-data');
  var allMemories = [];
  if (dataEl) {
    try {
      allMemories = JSON.parse(dataEl.textContent) || [];
    } catch (e) {
      allMemories = [];
    }
  }

  var memoriesBySongId = {};
  allMemories.forEach(function (item) {
    memoriesBySongId[String(item.song_id)] = item;
  });

  // Two-panel expanding modal elements
  var modal = document.getElementById('memories-modal');
  var splitModal = document.getElementById('mem-split-modal');
  var modalCover = document.getElementById('mem-modal-cover');
  var modalCount = document.getElementById('mem-modal-count');
  var modalTitle = document.getElementById('mem-modal-title');
  var modalArtist = document.getElementById('mem-modal-artist');
  var modalIndicators = document.getElementById('mem-modal-indicators');
  var modalClose = document.getElementById('mem-modal-close');
  var modalDone = document.getElementById('mem-modal-done');
  var modalViewDetails = document.getElementById('mem-modal-view-details');

  var splitRight = document.getElementById('mem-split-right');
  var splitRightSub = document.getElementById('mem-split-right-sub');
  var splitRightBody = document.getElementById('mem-split-right-body');
  var splitSongLink = document.getElementById('mem-split-song-link');
  var splitCollapse = document.getElementById('mem-split-collapse');

  // Top-right Show Panel (All Memories) drawer elements
  var showPanelBtn = document.getElementById('mem-show-panel-btn');
  var drawerBackdrop = document.getElementById('memories-drawer-backdrop');
  var drawer = document.getElementById('memories-drawer');
  var drawerTitle = document.getElementById('mem-drawer-title');
  var drawerSubtitle = document.getElementById('mem-drawer-subtitle');
  var drawerBody = document.getElementById('mem-drawer-body');
  var drawerFoot = document.getElementById('mem-drawer-foot');
  var drawerAllBtn = document.getElementById('mem-drawer-all-btn');
  var drawerSongLink = document.getElementById('mem-drawer-song-link');
  var drawerClose = document.getElementById('mem-drawer-close');

  var selectedSongId = null;

  function pauseVideos(container) {
    if (!container) return;
    container.querySelectorAll('video').forEach(function (v) {
      try { v.pause(); } catch (e) {}
    });
  }

  function collapseRightPanel() {
    pauseVideos(splitRightBody);
    if (splitModal) splitModal.classList.remove('is-expanded');
    if (splitRight) splitRight.setAttribute('aria-hidden', 'true');
    if (modalViewDetails) {
      modalViewDetails.setAttribute('aria-expanded', 'false');
      modalViewDetails.innerHTML = 'View Details <i class="bi bi-arrow-right"></i>';
    }
  }

  function closeModal() {
    collapseRightPanel();
    if (!modal) return;
    modal.classList.add('d-none');
    if (!drawer || !drawer.classList.contains('open')) {
      document.body.classList.remove('ms-modal-open');
    }
  }

  function closeDrawer() {
    pauseVideos(drawerBody);
    if (drawerBackdrop) drawerBackdrop.classList.remove('open');
    if (drawer) drawer.classList.remove('open');
    if (!modal || modal.classList.contains('d-none')) {
      document.body.classList.remove('ms-modal-open');
    }
  }

  function openDrawerElement() {
    if (drawerBackdrop) drawerBackdrop.classList.add('open');
    if (drawer) drawer.classList.add('open');
    document.body.classList.add('ms-modal-open');
  }

  function renderIndicators(container, item) {
    if (!container) return;
    container.innerHTML = '';
    if (item.text_count > 0) {
      var t = document.createElement('span');
      t.className = 'tag muted';
      t.innerHTML = '<i class="bi bi-journal-text me-1"></i>' + item.text_count;
      container.appendChild(t);
    }
    if (item.photo_count > 0) {
      var p = document.createElement('span');
      p.className = 'tag c-sage';
      p.innerHTML = '<i class="bi bi-image me-1"></i>' + item.photo_count;
      container.appendChild(p);
    }
    if (item.video_count > 0) {
      var v = document.createElement('span');
      v.className = 'tag c-blue';
      v.innerHTML = '<i class="bi bi-camera-video me-1"></i>' + item.video_count;
      container.appendChild(v);
    }
  }

  function buildNoteCard(note) {
    var card = document.createElement('div');
    card.className = 'sd-note-card';

    var date = document.createElement('div');
    date.className = 'mono muted mb-2';
    date.style.fontSize = '11px';
    date.textContent = note.created_at_f || '';
    card.appendChild(date);

    if (note.note_text) {
      var text = document.createElement('p');
      text.className = 'mb-2';
      text.style.fontSize = '14px';
      text.style.lineHeight = '20px';
      text.style.whiteSpace = 'pre-wrap';
      text.style.wordBreak = 'break-word';
      text.textContent = note.note_text;
      card.appendChild(text);
    }

    if (Array.isArray(note.files) && note.files.length > 0) {
      var grid = document.createElement('div');
      grid.className = note.files.length === 1 ? 'note-media-grid single' : 'note-media-grid';

      note.files.forEach(function (f) {
        var wrap = document.createElement('div');
        wrap.className = 'note-preview-item';

        if (f.file_type === 'image') {
          var link = document.createElement('a');
          link.href = f.file_path;
          link.target = '_blank';
          link.rel = 'noopener noreferrer';
          var img = document.createElement('img');
          img.src = f.file_path;
          img.alt = f.file_name || 'Memory photo';
          img.style.height = note.files.length === 1 ? 'auto' : '150px';
          link.appendChild(img);
          wrap.appendChild(link);
        } else {
          var vid = document.createElement('video');
          vid.src = f.file_path;
          vid.controls = true;
          vid.preload = 'metadata';
          vid.style.height = note.files.length === 1 ? 'auto' : '150px';
          wrap.appendChild(vid);
        }

        grid.appendChild(wrap);
      });

      card.appendChild(grid);
    }

    return card;
  }

  // Stage 1: Open centered preview popup (collapsed, single left panel)
  function openPreviewModal(songId) {
    var item = memoriesBySongId[String(songId)];
    if (!item || !modal) return;
    selectedSongId = item.song_id;

    closeDrawer();
    collapseRightPanel();

    if (modalCover) {
      modalCover.innerHTML = '';
      var span = document.createElement('span');
      if (item.cover_url) {
        span.style.backgroundImage = 'url("' + item.cover_url.replace(/"/g, '\\"') + '")';
      } else {
        span.className = 'd-flex align-items-center justify-content-center';
        span.style.background = 'linear-gradient(135deg, #2a313a, #1a1e24)';
        span.innerHTML = '<i class="bi bi-music-note-beamed muted" style="font-size: 48px"></i>';
      }
      modalCover.appendChild(span);
    }
    if (modalCount) {
      modalCount.textContent = item.memory_count + (item.memory_count === 1 ? ' memory' : ' memories');
    }
    if (modalTitle) modalTitle.textContent = item.title;
    if (modalArtist) modalArtist.textContent = item.artist;
    renderIndicators(modalIndicators, item);

    // Pre-populate the hidden right panel so it expands smoothly with content ready
    if (splitRightSub) {
      splitRightSub.textContent =
        item.title + ' \u2022 ' + item.memory_count + (item.memory_count === 1 ? ' memory' : ' memories');
    }
    if (splitSongLink) {
      splitSongLink.href = 'song-details.php?id=' + encodeURIComponent(item.song_id);
    }
    if (splitRightBody) {
      splitRightBody.innerHTML = '';
      var notes = Array.isArray(item.notes) ? item.notes : [];
      if (notes.length === 0) {
        splitRightBody.innerHTML = '<p class="muted small text-center py-4 mb-0">No memories found for this song.</p>';
      } else {
        notes.forEach(function (note) {
          splitRightBody.appendChild(buildNoteCard(note));
        });
      }
    }

    modal.classList.remove('d-none');
    document.body.classList.add('ms-modal-open');
  }

  // Stage 2: Expand the right panel from BEHIND the existing left popup
  function expandRightPanel() {
    if (!splitModal || !selectedSongId) return;
    splitModal.classList.add('is-expanded');
    if (splitRight) splitRight.setAttribute('aria-hidden', 'false');
    if (modalViewDetails) {
      modalViewDetails.setAttribute('aria-expanded', 'true');
      modalViewDetails.innerHTML = 'Hide Details <i class="bi bi-arrow-left"></i>';
    }
  }

  // Top-right Show Panel button: All Saved Memories grouped by song
  function openAllMemoriesDrawer() {
    if (!drawerBody) return;
    closeModal();
    pauseVideos(drawerBody);

    if (drawerTitle) drawerTitle.textContent = 'All Saved Memories';
    if (drawerSubtitle) {
      drawerSubtitle.textContent = allMemories.length + (allMemories.length === 1 ? ' song' : ' songs');
    }
    if (drawerFoot) drawerFoot.classList.add('d-none');

    drawerBody.innerHTML = '';
    if (allMemories.length === 0) {
      drawerBody.innerHTML =
        '<div class="text-center py-4 muted">' +
        '<i class="bi bi-journal-music d-block mb-2" style="font-size: 28px"></i>' +
        '<p class="small mb-0">Your music memories will appear here.</p>' +
        '</div>';
    } else {
      allMemories.forEach(function (item) {
        var group = document.createElement('div');
        group.className = 'sd-note-card mb-3';
        group.style.cursor = 'pointer';
        group.setAttribute('role', 'button');
        group.setAttribute('tabindex', '0');

        var head = document.createElement('div');
        head.className = 'd-flex align-items-center gap-3 mb-2 pb-2 border-bottom';
        head.style.borderColor = 'var(--line)';

        var cover = document.createElement('span');
        cover.className = item.cover_url ? 'cv cv44' : 'cv cv44 a';
        if (item.cover_url) {
          cover.style.backgroundImage = 'url("' + item.cover_url.replace(/"/g, '\\"') + '")';
          cover.style.backgroundSize = 'cover';
          cover.style.backgroundPosition = 'center';
        }

        var meta = document.createElement('div');
        meta.style.minWidth = '0';
        meta.style.flex = '1';

        var t = document.createElement('div');
        t.className = 's-title text-truncate';
        t.style.fontSize = '15px';
        t.textContent = item.title;

        var s = document.createElement('div');
        s.className = 's-sub text-truncate';
        s.textContent = item.artist + ' \u2022 ' + item.memory_count + (item.memory_count === 1 ? ' memory' : ' memories');

        var chev = document.createElement('i');
        chev.className = 'bi bi-chevron-right muted flex-shrink-0';

        meta.appendChild(t);
        meta.appendChild(s);
        head.appendChild(cover);
        head.appendChild(meta);
        head.appendChild(chev);
        group.appendChild(head);

        (item.notes || []).forEach(function (note) {
          var sub = document.createElement('div');
          sub.className = 'mb-2';

          var d = document.createElement('div');
          d.className = 'mono muted mb-1';
          d.style.fontSize = '11px';
          d.textContent = note.created_at_f || '';
          sub.appendChild(d);

          if (note.note_text) {
            var p = document.createElement('div');
            p.className = 'small mb-1';
            p.style.whiteSpace = 'pre-wrap';
            p.style.wordBreak = 'break-word';
            p.textContent = note.note_text;
            sub.appendChild(p);
          }

          if (Array.isArray(note.files) && note.files.length > 0) {
            var grid = document.createElement('div');
            grid.className = 'note-media-grid mt-1';
            note.files.slice(0, 2).forEach(function (f) {
              var wrap = document.createElement('div');
              wrap.className = 'note-preview-item';
              if (f.file_type === 'image') {
                var img = document.createElement('img');
                img.src = f.file_path;
                img.alt = f.file_name || 'Memory photo';
                img.style.height = '80px';
                wrap.appendChild(img);
              } else {
                var vid = document.createElement('video');
                vid.src = f.file_path;
                vid.preload = 'metadata';
                vid.muted = true;
                vid.style.height = '80px';
                wrap.appendChild(vid);
              }
              grid.appendChild(wrap);
            });
            sub.appendChild(grid);
          }

          group.appendChild(sub);
        });

        group.addEventListener('click', function () {
          openPreviewModal(item.song_id);
          setTimeout(expandRightPanel, 40);
        });
        group.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            openPreviewModal(item.song_id);
            setTimeout(expandRightPanel, 40);
          }
        });

        drawerBody.appendChild(group);
      });
    }

    openDrawerElement();
  }

  // Event bindings
  document.querySelectorAll('.js-memory-card').forEach(function (card) {
    card.addEventListener('click', function () {
      openPreviewModal(card.getAttribute('data-song-id'));
    });
    card.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        openPreviewModal(card.getAttribute('data-song-id'));
      }
    });
  });

  if (modalViewDetails) {
    modalViewDetails.addEventListener('click', function () {
      if (splitModal && splitModal.classList.contains('is-expanded')) {
        collapseRightPanel();
      } else {
        expandRightPanel();
      }
    });
  }

  // Closing the right panel restores the single left preview popup
  if (splitCollapse) splitCollapse.addEventListener('click', collapseRightPanel);

  // Closing the original left popup closes the whole modal
  if (modalClose) modalClose.addEventListener('click', closeModal);
  if (modalDone) modalDone.addEventListener('click', closeModal);
  if (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target === modal) closeModal();
    });
  }

  if (showPanelBtn) showPanelBtn.addEventListener('click', openAllMemoriesDrawer);
  if (drawerAllBtn) drawerAllBtn.addEventListener('click', openAllMemoriesDrawer);
  if (drawerClose) drawerClose.addEventListener('click', closeDrawer);
  if (drawerBackdrop) drawerBackdrop.addEventListener('click', closeDrawer);

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      if (splitModal && splitModal.classList.contains('is-expanded')) {
        collapseRightPanel();
      } else if (modal && !modal.classList.contains('d-none')) {
        closeModal();
      } else if (drawer && drawer.classList.contains('open')) {
        closeDrawer();
      }
    }
  });
});
