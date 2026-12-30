// musicSpot Analytics Controller (Chart.js + vanilla fetch, no new libraries)
document.addEventListener('DOMContentLoaded', function () {
  var rangeButtons = document.querySelectorAll('.js-range-btn');
  var statusEl = document.getElementById('analytics-status');

  // Section 2: Stats
  var statTotalPlays = document.getElementById('stat-total-plays');
  var statListeningTime = document.getElementById('stat-listening-time');
  var statUniqueSongs = document.getElementById('stat-unique-songs');
  var statTopArtist = document.getElementById('stat-top-artist');
  var statTopArtistAvatar = document.getElementById('stat-top-artist-avatar');
  var statTopArtistNote = document.getElementById('stat-top-artist-note');

  // Section 3: 12-month plays chart (unaffected by Week/Month/Year)
  var chartCanvas = document.getElementById('listening-chart');
  var chartInstance = null;

  // Section 4: Top 5 song columns
  var mostListenedEl = document.getElementById('most-listened-list');
  var recentlyEl = document.getElementById('recently-played-list');
  var mostRepeatedEl = document.getElementById('most-repeated-list');

  // Section 5: 5 round artist cards in one row
  var artistsEl = document.getElementById('most-listened-artists');

  // Section 6: Fixed current & previous year lists (unaffected by Week/Month/Year)
  var yearCurHeading = document.getElementById('year-current-heading');
  var yearCurList = document.getElementById('year-current-list');
  var yearPrevHeading = document.getElementById('year-prev-heading');
  var yearPrevList = document.getElementById('year-prev-list');

  var filterReqId = 0;

  function setStatus(message) {
    if (!statusEl) return;
    if (!message) {
      statusEl.classList.add('d-none');
      statusEl.textContent = '';
    } else {
      statusEl.textContent = message;
      statusEl.classList.remove('d-none');
    }
  }

  function setEmpty(container, message) {
    if (!container) return;
    container.textContent = '';
    var p = document.createElement('p');
    p.className = 'muted small mb-0';
    p.textContent = message;
    container.appendChild(p);
  }

  // Clickable song row: plays in footer player, includes existing 3-dot menu
  function buildSongRow(song, index, list, options) {
    options = options || {};
    var row = document.createElement('div');
    row.className = 'an-song-row js-song-row';
    row.setAttribute('data-song-id', String(song.id));
    row.setAttribute('role', 'button');
    row.setAttribute('tabindex', '0');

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
    txt.className = 'an-song-txt';

    var title = document.createElement('div');
    title.className = 's-title text-truncate';
    title.title = song.title || '';
    title.textContent = song.title || '';

    var subParts = [song.artist || 'Unknown Artist'];
    if (options.showDayPeak && song.day_peak > 0) {
      subParts.push(song.day_peak + (song.day_peak === 1 ? ' play in a day' : ' plays in a day'));
    } else if (options.showPlays && song.play_count > 0) {
      subParts.push(song.play_count + (song.play_count === 1 ? ' play' : ' plays'));
    }
    if (options.showTime && song.last_played) {
      subParts.push(song.last_played);
    }

    var sub = document.createElement('div');
    sub.className = 's-sub text-truncate';
    sub.textContent = subParts.join(' \u2022 ');

    txt.appendChild(title);
    txt.appendChild(sub);

    var end = document.createElement('div');
    end.className = 'an-song-end';

    if (window.musicSpotMenu && typeof window.musicSpotMenu.createButton === 'function') {
      end.appendChild(window.musicSpotMenu.createButton(song));
    }

    row.appendChild(idx);
    row.appendChild(cover);
    row.appendChild(txt);
    row.appendChild(end);

    function playThis() {
      if (!window.musicSpotPlayer) return;
      if (typeof window.musicSpotPlayer.setSongs === 'function') {
        window.musicSpotPlayer.setSongs(list);
      }
      window.musicSpotPlayer.playSong(song);
    }

    row.addEventListener('click', function (e) {
      if (e.target.closest('button, a, .ms-more-btn, #ms-song-menu')) return;
      playThis();
    });
    row.addEventListener('keydown', function (e) {
      if (e.target.closest('button, a')) return;
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        playThis();
      }
    });

    return row;
  }

  function renderSongList(container, songs, emptyMsg, options) {
    if (!container) return;
    if (!Array.isArray(songs) || songs.length === 0) {
      setEmpty(container, emptyMsg);
      return;
    }
    container.textContent = '';
    songs.forEach(function (song, idx) {
      container.appendChild(buildSongRow(song, idx, songs, options));
    });
  }

  function fillArtistCircle(el, imageUrl, name) {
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

  function renderArtists(artists) {
    if (!artistsEl) return;
    if (!Array.isArray(artists) || artists.length === 0) {
      setEmpty(artistsEl, 'No artist listening data for this period yet.');
      return;
    }
    artistsEl.textContent = '';
    artists.forEach(function (a) {
      var card = document.createElement('div');
      card.className = 'an-artist-item';

      var imgWrap = document.createElement('span');
      var src = a.image_url || a.cover_url || '';
      imgWrap.className = src ? 'an-artist-cover' : 'an-artist-cover a';
      fillArtistCircle(imgWrap, src, a.artist || '');

      var name = document.createElement('div');
      name.className = 'an-artist-name text-truncate';
      name.title = a.artist || '';
      name.textContent = a.artist || '';

      var count = document.createElement('div');
      count.className = 'an-artist-plays mono muted';
      count.textContent = a.play_count + (a.play_count === 1 ? ' play' : ' plays');

      card.appendChild(imgWrap);
      card.appendChild(name);
      card.appendChild(count);
      artistsEl.appendChild(card);
    });
  }

  // Last 12 months plays bar chart (#A9C0B0 accent, hover tooltip)
  function renderChart(labels, values) {
    if (!chartCanvas || typeof Chart === 'undefined') return;
    if (chartInstance) {
      chartInstance.destroy();
    }

    var ctx = chartCanvas.getContext('2d');
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: labels,
        datasets: [{
          label: 'Plays',
          data: values,
          backgroundColor: 'rgba(169, 192, 176, 0.78)',
          hoverBackgroundColor: '#95B09E',
          borderRadius: 6,
          maxBarThickness: 32
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {
          mode: 'index',
          intersect: false
        },
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: 'rgba(18, 20, 23, 0.94)',
            borderColor: 'rgba(255, 255, 255, 0.12)',
            borderWidth: 1,
            titleColor: '#F2F4F7',
            bodyColor: '#A9C0B0',
            padding: 10,
            callbacks: {
              label: function (context) {
                var n = Number(context.parsed.y || 0);
                return n + (n === 1 ? ' play' : ' plays');
              }
            }
          }
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: { color: '#9AA3AF', font: { size: 11 } }
          },
          y: {
            beginAtZero: true,
            grid: { color: 'rgba(255, 255, 255, 0.06)' },
            ticks: {
              color: '#9AA3AF',
              font: { size: 11 },
              precision: 0
            }
          }
        }
      }
    });
  }

  function renderFilteredSections(data) {
    var s = data.stats || {};
    if (statTotalPlays) statTotalPlays.textContent = String(s.total_plays || 0);
    if (statListeningTime) statListeningTime.textContent = s.listening_time_f || '0 min';
    if (statUniqueSongs) statUniqueSongs.textContent = String(s.unique_songs || 0);

    if (statTopArtist && statTopArtistNote) {
      if (s.top_artist && s.top_artist.artist) {
        statTopArtist.textContent = s.top_artist.artist;
        statTopArtist.title = s.top_artist.artist;
        statTopArtistNote.textContent = 'Top Artist \u2022 ' + s.top_artist.play_count + (s.top_artist.play_count === 1 ? ' play' : ' plays');
        if (statTopArtistAvatar) {
          statTopArtistAvatar.classList.remove('d-none');
          fillArtistCircle(statTopArtistAvatar, s.top_artist.image_url || s.top_artist.cover_url || '', s.top_artist.artist);
        }
      } else {
        statTopArtist.textContent = 'None yet';
        statTopArtist.title = '';
        statTopArtistNote.textContent = 'Top Artist';
        if (statTopArtistAvatar) {
          statTopArtistAvatar.classList.add('d-none');
          statTopArtistAvatar.textContent = '';
        }
      }
    }

    renderSongList(mostListenedEl, data.most_listened, 'No songs played in this period yet.', { showPlays: true });
    renderSongList(recentlyEl, data.recently_played, 'No recently played songs in this period yet.', { showTime: true });
    renderSongList(mostRepeatedEl, data.most_repeated, 'No songs played in this period yet.', { showDayPeak: true });
    renderArtists(data.most_listened_artists);
  }

  function loadAnalytics(range, filterOnly) {
    var reqId = ++filterReqId;
    rangeButtons.forEach(function (btn) {
      btn.classList.toggle('on', btn.getAttribute('data-range') === range);
    });
    setStatus('');

    var url = 'api/analytics-data.php?range=' + encodeURIComponent(range);
    if (filterOnly) url += '&filter_only=1';

    fetch(url)
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (reqId !== filterReqId) return;
        if (!data || !data.ok) {
          setStatus('Could not load analytics data.');
          return;
        }
        if (!data.has_play_history) {
          setStatus('The play_history table is missing. Import database/play_history.sql in phpMyAdmin to track listening analytics.');
        }

        renderFilteredSections(data);

        // Chart and year lists load only on initial load (unaffected by Week/Month/Year)
        if (!filterOnly) {
          if (data.chart) {
            renderChart(data.chart.labels || [], data.chart.values || []);
          }
          if (yearCurHeading) yearCurHeading.textContent = 'Most Played ' + data.current_year;
          if (yearPrevHeading) yearPrevHeading.textContent = 'Previous Year ' + data.previous_year;
          renderSongList(yearCurList, data.year_current, 'No plays in ' + data.current_year, { showPlays: true });
          renderSongList(yearPrevList, data.year_previous, 'No plays in ' + data.previous_year, { showPlays: true });
        }
      })
      .catch(function () {
        if (reqId !== filterReqId) return;
        setStatus('Could not load analytics right now. Please try again.');
      });
  }

  rangeButtons.forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      var range = btn.getAttribute('data-range') || 'month';
      loadAnalytics(range, true);
    });
  });

  // Initial load: Month (loads chart + year lists once)
  loadAnalytics('month', false);
});
