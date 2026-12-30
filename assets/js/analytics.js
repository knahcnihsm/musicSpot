// musicSpot Dynamic Analytics Controller (Chart.js + Fetch API)
document.addEventListener('DOMContentLoaded', function () {
  var rangeButtons = document.querySelectorAll('.js-range-btn');
  var statusEl = document.getElementById('analytics-status');

  var statMinutes = document.getElementById('stat-minutes');
  var statGrowth = document.getElementById('stat-growth');
  var statUnique = document.getElementById('stat-unique');
  var statPlays = document.getElementById('stat-plays');
  var statRepeat = document.getElementById('stat-repeat');
  var statTopSong = document.getElementById('stat-top-song');
  var statTopSongNote = document.getElementById('stat-top-song-note');

  var chartTitle = document.getElementById('chart-title');
  var chartSubtitle = document.getElementById('chart-subtitle');
  var chartAvg = document.getElementById('chart-avg');
  var chartCanvas = document.getElementById('listening-chart');
  var chartInstance = null;

  var genresCount = document.getElementById('genres-count');
  var genresContainer = document.getElementById('genres-container');

  var mostListenedEl = document.getElementById('most-listened-list');
  var mostLikedEl = document.getElementById('most-liked-list');
  var mostRepeatedEl = document.getElementById('most-repeated-list');
  var artistsEl = document.getElementById('most-listened-artists');
  var recentlyEl = document.getElementById('recently-played-list');
  var prevYearsEl = document.getElementById('prev-years-list');
  var topYearHeading = document.getElementById('top-year-heading');
  var topYearEl = document.getElementById('top-year-list');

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
    container.innerHTML = '';
    var p = document.createElement('p');
    p.className = 'muted small mb-0';
    p.textContent = message;
    container.appendChild(p);
  }

  // Create a song row matching the existing MusicSpot .srow design
  function buildSongRow(song, index, options) {
    options = options || {};
    var row = document.createElement('div');
    row.className = index === 0 && options.highlightFirst ? 'srow active' : 'srow';

    var main = document.createElement('div');
    main.className = 's-main';

    var idx = document.createElement('span');
    idx.className = 's-idx';
    idx.textContent = options.prefixText ? options.prefixText : String(index + 1);

    var cover = document.createElement('span');
    cover.className = song.cover_url ? 'cv cv44' : 'cv cv44 ' + (options.fallback || 'a');
    if (song.cover_url) {
      cover.style.backgroundImage = 'url("' + song.cover_url.replace(/"/g, '\\"') + '")';
      cover.style.backgroundSize = 'cover';
      cover.style.backgroundPosition = 'center';
    }

    var txt = document.createElement('div');
    txt.className = 's-txt';

    var title = document.createElement('div');
    title.className = 's-title';
    title.title = song.title;
    title.textContent = song.title;

    var subParts = [song.artist];
    if (options.showPlays && song.play_count > 0) {
      subParts.push(song.play_count + (song.play_count === 1 ? ' play' : ' plays'));
    }
    if (options.showTime && song.last_played) {
      subParts.push(song.last_played);
    }
    if (options.showYear && song.year) {
      subParts.push(song.year + ' Top #1');
    }

    var sub = document.createElement('div');
    sub.className = 's-sub';
    sub.textContent = subParts.join(' \u2022 ');

    txt.appendChild(title);
    txt.appendChild(sub);
    main.appendChild(idx);
    main.appendChild(cover);
    main.appendChild(txt);

    var end = document.createElement('div');
    end.className = 's-end';
    end.textContent = song.duration_f || '0:00';

    row.appendChild(main);
    row.appendChild(end);
    return row;
  }

  function renderSongList(container, songs, emptyMsg, options) {
    if (!container) return;
    if (!songs || songs.length === 0) {
      setEmpty(container, emptyMsg);
      return;
    }
    container.innerHTML = '';
    songs.forEach(function (song, index) {
      container.appendChild(buildSongRow(song, index, options));
    });
  }

  function renderGenres(genres, hasGenreColumn) {
    if (!genresContainer) return;
    if (!hasGenreColumn) {
      if (genresCount) genresCount.textContent = 'Unavailable';
      setEmpty(genresContainer, 'Genre metadata is not stored in the songs table yet.');
      return;
    }
    if (!genres || genres.length === 0) {
      if (genresCount) genresCount.textContent = '0 Genres';
      setEmpty(genresContainer, 'No genre listening data for this period yet.');
      return;
    }
    if (genresCount) {
      genresCount.textContent = genres.length + (genres.length === 1 ? ' Genre' : ' Genres');
    }
    var colors = ['', 'blue', 'blue', 'blue', 'gold'];
    var textColors = ['c-sage', 'c-blue', 'c-blue', 'c-blue', 'c-gold'];

    genresContainer.innerHTML = '';
    genres.forEach(function (g, i) {
      var wrap = document.createElement('div');
      wrap.className = 'genre';

      var row1 = document.createElement('div');
      row1.className = 'row1';

      var name = document.createElement('span');
      name.title = g.name;
      name.textContent = g.name;

      var pct = document.createElement('b');
      pct.className = textColors[i] || 'c-blue';
      pct.textContent = g.pct + '%';

      row1.appendChild(name);
      row1.appendChild(pct);

      var track = document.createElement('div');
      track.className = 'track h8';

      var fill = document.createElement('i');
      if (colors[i]) fill.className = colors[i];
      fill.style.width = g.pct + '%';

      track.appendChild(fill);
      wrap.appendChild(row1);
      wrap.appendChild(track);
      genresContainer.appendChild(wrap);
    });
  }

  function renderArtists(artists) {
    if (!artistsEl) return;
    if (!artists || artists.length === 0) {
      setEmpty(artistsEl, 'No artist listening data for this period yet.');
      return;
    }
    artistsEl.innerHTML = '';
    artists.forEach(function (a, i) {
      var row = document.createElement('div');
      row.className = 'line-row';

      var name = document.createElement('span');
      name.className = 's-title text-truncate';
      name.title = a.artist;
      name.textContent = (i + 1) + '. ' + a.artist;

      var meta = document.createElement('span');
      meta.className = 'mono c-blue';
      meta.textContent = a.play_count + (a.play_count === 1 ? ' play' : ' plays');

      row.appendChild(name);
      row.appendChild(meta);
      artistsEl.appendChild(row);
    });
  }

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
          label: 'Listening Minutes',
          data: values,
          backgroundColor: 'rgba(169, 192, 176, 0.75)',
          hoverBackgroundColor: '#95B09E',
          borderRadius: 6,
          maxBarThickness: 28
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: '#1A1D22',
            borderColor: '#2E333B',
            borderWidth: 1,
            titleColor: '#F2F4F7',
            bodyColor: '#A9C0B0',
            callbacks: {
              label: function (context) {
                return context.parsed.y + ' min';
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
            grid: { color: 'rgba(46, 51, 59, 0.7)' },
            ticks: { color: '#9AA3AF', font: { size: 11 } }
          }
        }
      }
    });
  }

  function renderAnalytics(data) {
    if (!data || !data.ok) {
      setStatus('Could not load analytics data.');
      return;
    }

    if (!data.has_play_history) {
      setStatus('The play_history table is missing. Import database/play_history.sql in phpMyAdmin to track listening analytics.');
    } else {
      setStatus('');
    }

    var s = data.stats;
    if (statMinutes) statMinutes.textContent = s.total_minutes + ' min';
    if (statGrowth) {
      if (s.growth_pct === null) {
        statGrowth.textContent = 'No prior period data';
        statGrowth.className = 'n muted';
      } else {
        var sign = s.growth_pct >= 0 ? '+' : '';
        statGrowth.textContent = sign + s.growth_pct + '% vs last period';
        statGrowth.className = s.growth_pct >= 0 ? 'n c-sage' : 'n c-rose';
      }
    }

    if (statUnique) statUnique.textContent = String(s.unique_tracks);
    if (statPlays) statPlays.textContent = s.total_plays + (s.total_plays === 1 ? ' total play' : ' total plays');
    if (statRepeat) statRepeat.textContent = s.repeat_rate + '%';

    if (statTopSong && statTopSongNote) {
      if (s.most_played_song) {
        var topNote = s.most_played_song.artist + ' \u2022 ' + s.most_played_song.play_count + (s.most_played_song.play_count === 1 ? ' play' : ' plays');
        statTopSong.textContent = s.most_played_song.title;
        statTopSong.title = s.most_played_song.title;
        statTopSongNote.textContent = topNote;
        statTopSongNote.title = topNote;
      } else {
        statTopSong.textContent = 'None yet';
        statTopSong.title = '';
        statTopSongNote.textContent = 'Play a song to start tracking';
        statTopSongNote.title = '';
      }
    }

    if (chartTitle) chartTitle.textContent = data.chart_title;
    if (chartSubtitle) chartSubtitle.textContent = data.chart_subtitle;
    if (chartAvg) chartAvg.textContent = 'Avg ' + s.avg_min_per_day + ' min/day';
    renderChart(data.chart.labels || [], data.chart.values || []);

    renderGenres(data.genres, data.has_genre_column);
    renderSongList(mostListenedEl, data.most_listened, 'No songs played in this period yet.', {
      highlightFirst: true, showPlays: true, fallback: 'a'
    });
    renderSongList(
      mostLikedEl,
      data.most_liked,
      data.has_likes_table ? 'No liked songs yet.' : 'Liked songs tracking is not set up yet.',
      { fallback: 'c' }
    );
    renderSongList(mostRepeatedEl, data.most_repeated, 'No repeated songs in this period yet.', {
      showPlays: true, fallback: 'b'
    });
    renderSongList(recentlyEl, data.recently_played, 'No recently played songs in this period yet.', {
      showTime: true, fallback: 'd'
    });
    renderArtists(data.most_listened_artists);
    renderSongList(prevYearsEl, data.previous_years_favorites, 'No listening history from previous years yet.', {
      showYear: true, showPlays: true, fallback: 'c'
    });
    if (topYearHeading) {
      topYearHeading.textContent = 'Most Played Songs of the Year (' + data.current_year + ')';
    }
    renderSongList(topYearEl, data.top_songs_of_year, 'No songs played yet in ' + data.current_year + '.', {
      highlightFirst: true, showPlays: true, fallback: 'a'
    });
  }

  function loadAnalytics(range) {
    rangeButtons.forEach(function (btn) {
      btn.classList.toggle('on', btn.getAttribute('data-range') === range);
    });
    setStatus('');
    if (statGrowth) statGrowth.textContent = 'Loading\u2026';

    fetch('api/analytics-data.php?range=' + encodeURIComponent(range))
      .then(function (res) { return res.json(); })
      .then(renderAnalytics)
      .catch(function () {
        setStatus('Could not load analytics right now. Please try again.');
      });
  }

  rangeButtons.forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      var range = btn.getAttribute('data-range') || 'monthly';
      loadAnalytics(range);
    });
  });

  // Initial load: Monthly
  loadAnalytics('monthly');
});
