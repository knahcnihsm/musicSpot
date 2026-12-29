// Shared JS helper for rendering a user's profile photo or initials safely
window.musicSpotAvatar = (function () {
  function getInitials(fullName, username) {
    var source = String(fullName || username || '?').trim();
    if (source === '') {
      return '?';
    }
    var parts = source.split(/\s+/);
    if (parts.length >= 2) {
      return (parts[0].charAt(0) + parts[1].charAt(0)).toUpperCase();
    }
    return source.slice(0, 2).toUpperCase();
  }

  // Fill an existing avatar element with an <img> or initials (no innerHTML)
  function fill(el, avatarUrl, fullName, username) {
    if (!el) return;
    el.textContent = '';

    if (avatarUrl && typeof avatarUrl === 'string' && avatarUrl.trim() !== '') {
      var img = document.createElement('img');
      img.src = avatarUrl;
      img.alt = String(fullName || username || 'User');
      img.className = 'av-img';
      el.appendChild(img);
    } else {
      el.textContent = getInitials(fullName, username);
    }
  }

  // Create a new avatar <span> with the given classes
  function create(avatarUrl, fullName, username, className) {
    var span = document.createElement('span');
    span.className = className || 'av';
    fill(span, avatarUrl, fullName, username);
    return span;
  }

  return {
    getInitials: getInitials,
    fill: fill,
    create: create
  };
})();
