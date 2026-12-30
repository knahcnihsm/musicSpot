// musicSpot Song Details - Related Content Notes, Attachments & Panel Toggle
document.addEventListener('DOMContentLoaded', function () {
  var dataEl = document.getElementById('song-details-data');
  var song = null;
  if (dataEl) {
    try {
      song = JSON.parse(dataEl.textContent);
    } catch (e) {
      song = null;
    }
  }
  if (!song || !song.id) return;

  var ALLOWED_IMAGES = ['jpg', 'jpeg', 'png', 'webp'];
  var ALLOWED_VIDEOS = ['mp4', 'webm', 'mov'];
  var MAX_IMAGE_SIZE = 10 * 1024 * 1024;
  var MAX_VIDEO_SIZE = 50 * 1024 * 1024;

  // Panel hide/show elements
  var mainCol = document.getElementById('sd-main-col');
  var panelCol = document.getElementById('sd-related-panel');
  var hidePanelBtn = document.getElementById('sd-hide-panel-btn');
  var showPanelBtn = document.getElementById('sd-show-panel-btn');

  // Notes containers (desktop & mobile)
  var notesContainers = document.querySelectorAll('.js-sd-notes-list');

  // Drawer elements
  var drawerBackdrop = document.getElementById('note-drawer-backdrop');
  var drawer = document.getElementById('note-drawer');
  var drawerTitle = document.getElementById('note-drawer-title');
  var drawerClose = document.getElementById('note-drawer-close');
  var drawerCancel = document.getElementById('note-drawer-cancel');
  var drawerSave = document.getElementById('note-drawer-save');
  var drawerError = document.getElementById('note-drawer-error');
  var noteTextarea = document.getElementById('note-text-input');
  var addFilesBtn = document.getElementById('note-add-files-btn');
  var fileInput = document.getElementById('note-files-input');
  var previewsEl = document.getElementById('note-files-preview');

  var mode = 'create'; // 'create' | 'edit'
  var editingNoteId = null;
  var existingFiles = []; // files already saved on the note being edited
  var removedFileIds = []; // ids of existing files removed during edit
  var pendingFiles = []; // File objects selected in this session (not yet uploaded)

  function notify(msg) {
    if (window.musicSpotPlayer && typeof window.musicSpotPlayer.showNotice === 'function') {
      window.musicSpotPlayer.showNotice(msg);
    }
  }

  function setError(msg) {
    if (!drawerError) return;
    if (!msg) {
      drawerError.textContent = '';
      drawerError.classList.add('d-none');
    } else {
      drawerError.textContent = msg;
      drawerError.classList.remove('d-none');
    }
  }

  // --- Hide / Show Related Content Panel ---
  function setPanelVisible(visible) {
    if (!mainCol || !panelCol) return;
    if (visible) {
      panelCol.classList.remove('d-none');
      mainCol.classList.remove('col-12', 'pe-0', 'border-end-0');
      mainCol.classList.add('col-8', 'pe-4', 'border-end');
      if (showPanelBtn) showPanelBtn.classList.add('d-none');
    } else {
      panelCol.classList.add('d-none');
      mainCol.classList.remove('col-8', 'pe-4', 'border-end');
      mainCol.classList.add('col-12', 'pe-0', 'border-end-0');
      if (showPanelBtn) showPanelBtn.classList.remove('d-none');
    }
  }

  if (hidePanelBtn) {
    hidePanelBtn.addEventListener('click', function (e) {
      e.preventDefault();
      setPanelVisible(false);
    });
  }
  if (showPanelBtn) {
    showPanelBtn.addEventListener('click', function (e) {
      e.preventDefault();
      setPanelVisible(true);
    });
  }

  // --- Drawer Open / Close ---
  function resetDrawerState() {
    mode = 'create';
    editingNoteId = null;
    existingFiles = [];
    removedFileIds = [];
    pendingFiles = [];
    if (noteTextarea) noteTextarea.value = '';
    if (fileInput) fileInput.value = '';
    setError('');
    renderPreviews();
  }

  function openCreateDrawer() {
    resetDrawerState();
    if (drawerTitle) drawerTitle.textContent = 'Add Note';
    if (drawerBackdrop) drawerBackdrop.classList.add('open');
    if (drawer) drawer.classList.add('open');
    document.body.classList.add('ms-modal-open');
    if (noteTextarea) setTimeout(function () { noteTextarea.focus(); }, 150);
  }

  function openEditDrawer(note) {
    resetDrawerState();
    mode = 'edit';
    editingNoteId = note.id;
    existingFiles = Array.isArray(note.files) ? note.files.slice() : [];
    if (drawerTitle) drawerTitle.textContent = 'Edit Note';
    if (noteTextarea) noteTextarea.value = note.note_text || '';
    renderPreviews();
    if (drawerBackdrop) drawerBackdrop.classList.add('open');
    if (drawer) drawer.classList.add('open');
    document.body.classList.add('ms-modal-open');
    if (noteTextarea) setTimeout(function () { noteTextarea.focus(); }, 150);
  }

  function closeDrawer() {
    if (drawerBackdrop) drawerBackdrop.classList.remove('open');
    if (drawer) drawer.classList.remove('open');
    document.body.classList.remove('ms-modal-open');
    resetDrawerState();
  }

  document.querySelectorAll('.js-open-add-note').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      openCreateDrawer();
    });
  });

  if (drawerClose) drawerClose.addEventListener('click', closeDrawer);
  if (drawerCancel) drawerCancel.addEventListener('click', closeDrawer);
  if (drawerBackdrop) drawerBackdrop.addEventListener('click', closeDrawer);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && drawer && drawer.classList.contains('open')) {
      closeDrawer();
    }
  });

  // --- File Picker & Client-Side Previews ---
  if (addFilesBtn && fileInput) {
    addFilesBtn.addEventListener('click', function () {
      fileInput.click();
    });
  }

  function renderPreviews() {
    if (!previewsEl) return;
    previewsEl.innerHTML = '';

    var total = existingFiles.length + pendingFiles.length;
    if (total === 0) return;

    var grid = document.createElement('div');
    grid.className = 'note-preview-grid mt-2';

    // Existing saved files (when editing)
    existingFiles.forEach(function (f) {
      var item = document.createElement('div');
      item.className = 'note-preview-item';

      if (f.file_type === 'image') {
        var img = document.createElement('img');
        img.src = f.file_path;
        img.alt = f.file_name || 'Attached image';
        item.appendChild(img);
      } else {
        var vid = document.createElement('video');
        vid.src = f.file_path;
        vid.controls = true;
        vid.preload = 'metadata';
        item.appendChild(vid);
      }

      var rm = document.createElement('button');
      rm.type = 'button';
      rm.className = 'note-preview-remove';
      rm.title = 'Remove file';
      rm.setAttribute('aria-label', 'Remove ' + (f.file_name || 'file'));
      rm.innerHTML = '<i class="bi bi-x-lg"></i>';
      rm.addEventListener('click', function () {
        removedFileIds.push(Number(f.id));
        existingFiles = existingFiles.filter(function (x) { return Number(x.id) !== Number(f.id); });
        renderPreviews();
      });
      item.appendChild(rm);
      grid.appendChild(item);
    });

    // Newly selected files (before upload)
    pendingFiles.forEach(function (file, idx) {
      var ext = (file.name.split('.').pop() || '').toLowerCase();
      var isImage = ALLOWED_IMAGES.indexOf(ext) !== -1;

      var item = document.createElement('div');
      item.className = 'note-preview-item';

      var objectUrl = URL.createObjectURL(file);
      if (isImage) {
        var img = document.createElement('img');
        img.src = objectUrl;
        img.alt = file.name;
        img.onload = function () { URL.revokeObjectURL(objectUrl); };
        item.appendChild(img);
      } else {
        var vid = document.createElement('video');
        vid.src = objectUrl;
        vid.controls = true;
        vid.preload = 'metadata';
        item.appendChild(vid);
      }

      var label = document.createElement('div');
      label.className = 'small muted px-2 py-1 text-truncate';
      label.textContent = file.name;
      item.appendChild(label);

      var rm = document.createElement('button');
      rm.type = 'button';
      rm.className = 'note-preview-remove';
      rm.title = 'Remove file';
      rm.setAttribute('aria-label', 'Remove ' + file.name);
      rm.innerHTML = '<i class="bi bi-x-lg"></i>';
      rm.addEventListener('click', function () {
        pendingFiles.splice(idx, 1);
        renderPreviews();
      });
      item.appendChild(rm);
      grid.appendChild(item);
    });

    previewsEl.appendChild(grid);
  }

  if (fileInput) {
    fileInput.addEventListener('change', function () {
      setError('');
      var files = Array.from(fileInput.files || []);
      for (var i = 0; i < files.length; i++) {
        var file = files[i];
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        var isImage = ALLOWED_IMAGES.indexOf(ext) !== -1;
        var isVideo = ALLOWED_VIDEOS.indexOf(ext) !== -1;

        if (!isImage && !isVideo) {
          setError('Unsupported file type: ' + file.name + '. Allowed: JPG, JPEG, PNG, WEBP, MP4, WEBM, MOV.');
          continue;
        }
        if (isImage && file.size > MAX_IMAGE_SIZE) {
          setError('Image too large (max 10 MB): ' + file.name);
          continue;
        }
        if (isVideo && file.size > MAX_VIDEO_SIZE) {
          setError('Video too large (max 50 MB): ' + file.name);
          continue;
        }
        pendingFiles.push(file);
      }
      fileInput.value = '';
      renderPreviews();
    });
  }

  // --- Save Note (Create / Update) ---
  if (drawerSave) {
    drawerSave.addEventListener('click', function () {
      var text = noteTextarea ? noteTextarea.value.trim() : '';
      var totalFiles = existingFiles.length + pendingFiles.length;
      setError('');

      if (text === '' && totalFiles === 0) {
        setError('Please write a note or attach at least one file.');
        return;
      }

      var formData = new FormData();
      formData.append('action', mode === 'edit' ? 'update' : 'create');
      if (mode === 'edit' && editingNoteId) {
        formData.append('note_id', String(editingNoteId));
        removedFileIds.forEach(function (id) {
          formData.append('remove_file_ids[]', String(id));
        });
      } else {
        formData.append('song_id', String(song.id));
      }
      formData.append('note_text', text);
      pendingFiles.forEach(function (file) {
        formData.append('files[]', file);
      });

      drawerSave.disabled = true;
      fetch('api/notes.php', {
        method: 'POST',
        body: formData
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          drawerSave.disabled = false;
          if (!data || !data.ok) {
            setError((data && data.error) ? data.error : 'Could not save note.');
            return;
          }
          var msg = data.message || (mode === 'edit' ? 'Note updated!' : 'Note saved!');
          closeDrawer();
          notify(msg);
          loadNotes();
        })
        .catch(function () {
          drawerSave.disabled = false;
          setError('Could not save note right now. Please try again.');
        });
    });
  }

  // --- Delete Note ---
  function deleteNote(noteId) {
    if (!window.confirm('Delete this note and its attached files?')) return;
    var body = new URLSearchParams({ action: 'delete', note_id: String(noteId) });
    fetch('api/notes.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          notify((data && data.error) ? data.error : 'Could not delete note.');
          return;
        }
        notify('Note deleted.');
        loadNotes();
      })
      .catch(function () {
        notify('Could not delete note.');
      });
  }

  // --- Render Saved Notes Cards ---
  function buildNoteCard(note) {
    var card = document.createElement('div');
    card.className = 'sd-note-card';

    var header = document.createElement('div');
    header.className = 'd-flex justify-content-between align-items-center mb-2 gap-2';

    var date = document.createElement('span');
    date.className = 'mono muted';
    date.style.fontSize = '11px';
    date.textContent = note.created_at_f || '';

    var actions = document.createElement('div');
    actions.className = 'd-flex gap-2';

    var editBtn = document.createElement('button');
    editBtn.type = 'button';
    editBtn.className = 'btn btn-sm p-0 border-0 bg-transparent lbl muted';
    editBtn.textContent = 'Edit';
    editBtn.addEventListener('click', function () {
      openEditDrawer(note);
    });

    var delBtn = document.createElement('button');
    delBtn.type = 'button';
    delBtn.className = 'btn btn-sm p-0 border-0 bg-transparent lbl c-rose';
    delBtn.textContent = 'Delete';
    delBtn.addEventListener('click', function () {
      deleteNote(note.id);
    });

    actions.appendChild(editBtn);
    actions.appendChild(delBtn);
    header.appendChild(date);
    header.appendChild(actions);
    card.appendChild(header);

    if (note.note_text) {
      var p = document.createElement('p');
      p.className = 'mb-2';
      p.style.fontSize = '13px';
      p.style.lineHeight = '19px';
      p.style.whiteSpace = 'pre-wrap';
      p.style.wordBreak = 'break-word';
      p.textContent = note.note_text;
      card.appendChild(p);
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
          img.alt = f.file_name || 'Note image';
          link.appendChild(img);
          wrap.appendChild(link);
        } else {
          var vid = document.createElement('video');
          vid.src = f.file_path;
          vid.controls = true;
          vid.preload = 'metadata';
          wrap.appendChild(vid);
        }

        grid.appendChild(wrap);
      });

      card.appendChild(grid);
    }

    return card;
  }

  function renderNotes(notes, errorMsg) {
    notesContainers.forEach(function (container) {
      container.innerHTML = '';
      if (errorMsg) {
        var err = document.createElement('div');
        err.className = 'alert alert-warning py-2 px-3 small mb-0';
        err.textContent = errorMsg;
        container.appendChild(err);
        return;
      }
      if (!notes || notes.length === 0) {
        var empty = document.createElement('p');
        empty.className = 'muted small mb-0 py-2';
        empty.textContent = 'No notes yet for this song. Click Add Note to save one.';
        container.appendChild(empty);
        return;
      }
      notes.forEach(function (n) {
        container.appendChild(buildNoteCard(n));
      });
    });
  }

  function loadNotes() {
    fetch('api/notes.php?song_id=' + encodeURIComponent(song.id))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          renderNotes([], (data && data.error) ? data.error : 'Could not load notes.');
          return;
        }
        renderNotes(data.notes || [], '');
      })
      .catch(function () {
        renderNotes([], 'Could not load notes right now.');
      });
  }

  // Reload notes whenever the Now Playing page switches to another song without reloading
  window.addEventListener('musicspot:song-details-changed', function (e) {
    var nextSong = e && e.detail ? e.detail.song : null;
    if (!nextSong || !nextSong.id || Number(nextSong.id) === Number(song.id)) return;
    song = nextSong;
    if (drawer && drawer.classList.contains('open')) {
      closeDrawer();
    }
    loadNotes();
  });

  loadNotes();
});
