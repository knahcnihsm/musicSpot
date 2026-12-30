// musicSpot Header Notifications Bell (polls every 10 seconds, uses textContent)
document.addEventListener('DOMContentLoaded', function () {
  var wrap = document.getElementById('header-bell-dd');
  var btn = document.getElementById('header-bell-btn');
  var badge = document.getElementById('header-bell-badge');
  var menu = document.getElementById('header-bell-menu');
  var listEl = document.getElementById('header-bell-list');
  var markAllBtn = document.getElementById('header-bell-mark-all');

  if (!wrap || !btn || !menu || !listEl) return;

  var POLL_MS = 10000;
  var latestItems = [];

  function showNotice(msg) {
    if (window.musicSpotPlayer && typeof window.musicSpotPlayer.showNotice === 'function') {
      window.musicSpotPlayer.showNotice(msg);
    } else {
      window.alert(msg);
    }
  }

  function updateBadge(count) {
    if (!badge) return;
    var n = Math.max(0, Number(count) || 0);
    if (n > 0) {
      badge.textContent = n > 99 ? '99+' : String(n);
      badge.classList.remove('d-none');
    } else {
      badge.textContent = '0';
      badge.classList.add('d-none');
    }
  }

  function closeMenu() {
    menu.classList.add('d-none');
    btn.setAttribute('aria-expanded', 'false');
  }

  function markOneRead(id) {
    var body = new URLSearchParams({ action: 'mark_read', id: String(id) });
    return fetch('api/notifications.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.ok) {
          updateBadge(data.unread_count);
        }
      })
      .catch(function () {});
  }

  function handleNotificationClick(item) {
    var markPromise = item.is_read ? Promise.resolve() : markOneRead(item.id);
    item.is_read = true;
    renderList(latestItems);
    closeMenu();

    markPromise.then(function () {
      if (item.type === 'friend_request') {
        window.location.href = 'friends.php?tab=requests';
      } else if (item.type === 'friend_accept') {
        window.location.href = 'friend-profile.php?id=' + encodeURIComponent(item.from_user_id);
      } else if (item.type === 'song_share') {
        if (item.song_id) {
          window.location.href = 'song-details.php?id=' + encodeURIComponent(item.song_id);
        }
      } else if (item.type === 'note_like') {
        window.location.href = 'friends.php';
      } else if (item.type === 'room_invite') {
        if (!item.room_active || !item.room_code) {
          showNotice('This room has ended');
          return;
        }
        // If already in another active room, ask before leaving it and joining the invited room
        if (window.musicSpotRoom && typeof window.musicSpotRoom.isActive === 'function' && window.musicSpotRoom.isActive()) {
          var cur = window.musicSpotRoom.getState();
          var curCode = cur && cur.room ? String(cur.room.code || '') : '';
          if (curCode && curCode !== item.room_code) {
            window.musicSpotRoom.joinRoom(item.room_code).then(function (data) {
              if (data && data.ok) {
                window.location.href = 'group-listening.php?code=' + encodeURIComponent(item.room_code);
              } else if (data && !data.cancelled && data.error) {
                showNotice(data.error);
              }
            });
            return;
          }
        }
        window.location.href = 'group-listening.php?code=' + encodeURIComponent(item.room_code);
      }
    });
  }

  function renderList(items) {
    listEl.textContent = '';
    if (!items || items.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'muted small text-center py-3 px-2';
      empty.textContent = 'No notifications yet.';
      listEl.appendChild(empty);
      return;
    }

    items.forEach(function (item) {
      var row = document.createElement('button');
      row.type = 'button';
      row.className = item.is_read ? 'notif-item' : 'notif-item is-unread';

      var avatar = window.musicSpotAvatar.create(
        item.avatar_url || '',
        item.from_name,
        item.from_username,
        'av l36 sage flex-shrink-0'
      );

      var body = document.createElement('div');
      body.className = 'notif-body';

      var text = document.createElement('div');
      text.className = 'notif-text';

      var strong = document.createElement('strong');
      strong.textContent = item.from_name + ' ';
      var msgSpan = document.createElement('span');
      msgSpan.textContent = item.message;

      text.appendChild(strong);
      text.appendChild(msgSpan);

      body.appendChild(text);

      // Show optional shared song message safely with textContent
      if (item.type === 'song_share' && item.note_message) {
        var noteEl = document.createElement('div');
        noteEl.className = 's-sub mt-1';
        noteEl.style.whiteSpace = 'normal';
        noteEl.style.wordBreak = 'break-word';
        noteEl.textContent = '\u201C' + item.note_message + '\u201D';
        body.appendChild(noteEl);
      }

      var time = document.createElement('div');
      time.className = 'notif-time';
      time.textContent = item.time_ago || '';

      body.appendChild(time);

      row.appendChild(avatar);
      row.appendChild(body);

      if (!item.is_read) {
        var dot = document.createElement('span');
        dot.className = 'notif-dot flex-shrink-0';
        row.appendChild(dot);
      }

      row.addEventListener('click', function () {
        handleNotificationClick(item);
      });

      listEl.appendChild(row);
    });
  }

  function fetchNotifications() {
    fetch('api/notifications.php?action=list')
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data || !data.ok) return;
        latestItems = Array.isArray(data.notifications) ? data.notifications : [];
        updateBadge(data.unread_count);
        renderList(latestItems);
      })
      .catch(function () {});
  }

  btn.addEventListener('click', function (e) {
    e.stopPropagation();
    // Close other header dropdowns if open
    ['header-mood', 'header-more', 'header-user'].forEach(function (prefix) {
      var m = document.getElementById(prefix + '-menu');
      var b = document.getElementById(prefix + '-btn');
      if (m && b) {
        m.classList.add('d-none');
        b.setAttribute('aria-expanded', 'false');
      }
    });

    var opening = menu.classList.contains('d-none');
    menu.classList.toggle('d-none', !opening);
    btn.setAttribute('aria-expanded', opening ? 'true' : 'false');
    if (opening) {
      fetchNotifications();
    }
  });

  if (markAllBtn) {
    markAllBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      var body = new URLSearchParams({ action: 'mark_all_read' });
      fetch('api/notifications.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (!data || !data.ok) return;
          latestItems.forEach(function (item) { item.is_read = true; });
          updateBadge(0);
          renderList(latestItems);
        })
        .catch(function () {});
    });
  }

  document.addEventListener('click', function (e) {
    if (!wrap.contains(e.target)) closeMenu();
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeMenu();
  });

  // Initial load + poll every 10 seconds
  fetchNotifications();
  setInterval(fetchNotifications, POLL_MS);
});
