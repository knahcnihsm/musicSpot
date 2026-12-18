/* MusicSpot – front-end behaviour (vanilla JS, no libraries). State is kept in localStorage. */
(function () {
  "use strict";
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (v) { return String(v).replace(/[&<>"']/g, function (c) { return "&#" + c.charCodeAt(0) + ";"; }); };
  var fmt = function (s) { return (s / 60 | 0) + ":" + ("0" + (s % 60)).slice(-2); };

  /* ---------- data: Tamil demo catalogue + moods ---------- */
  var SONGS = [
    ["Vaseegara", "Harris Jayaraj", 222, "Romantic"], ["Nenjukkul Peidhidum", "Harris Jayaraj", 248, "Sad"],
    ["Munbe Vaa", "A. R. Rahman", 199, "Romantic"], ["Enamo Aedho", "Yuvan Shankar Raja", 175, "Relaxed"],
    ["Oru Kal Oru Kannadi", "Yuvan Shankar Raja", 248, "Happy"], ["Why This Kolaveri Di", "Anirudh Ravichander", 258, "Happy"],
    ["Kannazhaga", "Anirudh Ravichander", 235, "Sad"], ["Vaathi Coming", "Anirudh Ravichander", 214, "Energetic"],
    ["Arabic Kuthu", "Anirudh Ravichander", 275, "Energetic"], ["Thalli Pogathey", "A. R. Rahman", 244, "Relaxed"],
    ["Uyire", "A. R. Rahman", 340, "Romantic"], ["New York Nagaram", "A. R. Rahman", 249, "Focus"],
    ["Mental Manadhil", "A. R. Rahman", 293, "Focus"]
  ].map(function (a, i) { return { id: i, t: a[0], a: a[1], d: a[2], m: a[3] }; });
  var MOODS = ["Happy", "Sad", "Romantic", "Energetic", "Relaxed", "Focus"];
  var byTitle = function (t) { t = (t || "").trim().toLowerCase(); return SONGS.filter(function (s) { return s.t.toLowerCase() === t; })[0]; };

  /* ---------- state (localStorage) ---------- */
  var K = "musicspot.v1", S = { cur: 0, pos: 84, play: false, vol: 75, liked: [], mood: "", shuf: false, rep: false, q: [], streak: { last: "", n: 14 }, mem: [], prof: [], pls: [] };
  try { Object.assign(S, JSON.parse(localStorage.getItem(K) || "{}")); } catch (e) {}
  S.play = false;
  var save = function () { try { localStorage.setItem(K, JSON.stringify(S)); } catch (e) {} };

  /* ---------- UI helpers: toast, modal, menu ---------- */
  var tt;
  function toast(msg) {
    var t = $(".ms-toast") || document.body.appendChild(Object.assign(document.createElement("div"), { className: "ms-toast" }));
    t.textContent = msg; t.style.display = "block"; clearTimeout(tt); tt = setTimeout(function () { t.style.display = "none"; }, 2200);
  }
  function modal(title, body, ok, fn) {
    var o = document.createElement("div"); o.className = "ms-ov";
    o.innerHTML = '<div class="ms-md card-ms"><h2>' + title + '</h2><div class="my-3">' + body + '</div><div class="d-flex gap-2 justify-content-end"><a href="#" class="btn-s ms-x">Cancel</a>' + (ok ? '<a href="#" class="btn-p ms-ok">' + ok + "</a>" : "") + "</div></div>";
    document.body.appendChild(o);
    $(".ms-x", o).onclick = function () { o.remove(); };
    if (ok) $(".ms-ok", o).onclick = function () { if (fn(o) !== false) o.remove(); };
  }
  function menu(anchor, html) {
    closeMenus(); var m = document.createElement("div"), r = anchor.getBoundingClientRect();
    m.className = "ms-menu"; m.innerHTML = html; m.style.top = r.bottom + scrollY + 6 + "px";
    m.style.left = Math.max(8, Math.min(r.left + scrollX, innerWidth - 230)) + "px"; document.body.appendChild(m); return m;
  }
  function closeMenus() { $$(".ms-menu").forEach(function (m) { m.remove(); }); }

  /* ---------- player ---------- */
  function render() {
    var s = SONGS[S.cur], pct = S.pos / s.d * 100, tm = $$(".pl-mid .mono");
    $$(".pl-song .t").forEach(function (e) { e.textContent = s.t; });
    $$(".pl-song .a").forEach(function (e) { e.textContent = s.a; });
    $$(".playbtn i").forEach(function (i) { i.className = "bi bi-" + (S.play ? "pause" : "play") + "-fill"; });
    if (tm[0]) { tm[0].textContent = fmt(S.pos); tm[1].textContent = fmt(s.d); }
    var b = $(".pl-mid .track>i"), mb = $(".pbar-m>i"), v = $(".pl-right .track>i"), h = $(".pl-left .bi-heart,.pl-left .bi-heart-fill");
    if (b) b.style.width = pct + "%"; if (mb) mb.style.width = pct + "%"; if (v) v.style.width = S.vol + "%";
    if (h) h.className = "bi bi-heart" + (S.liked.indexOf(s.id) > -1 ? "-fill c-rose" : "");
    var sh = $(".bi-shuffle"), rp = $(".bi-repeat");
    if (sh) sh.style.color = S.shuf ? "var(--sage)" : ""; if (rp) rp.style.color = S.rep ? "var(--sage)" : "";
  }
  function playSong(id, q, quiet) {
    if (q) S.q = q; S.cur = id; S.pos = 0; S.play = true; render(); save();
    if (!quiet) toast("Playing " + SONGS[id].t);
  }
  function go(d, quiet) {
    var q = S.q && S.q.length ? S.q : SONGS.map(function (s) { return s.id; }), i = q.indexOf(S.cur);
    playSong(S.shuf && d > 0 ? q[Math.random() * q.length | 0] : q[(i + d + q.length) % q.length], null, quiet);
  }
  function like(id) {
    var i = S.liked.indexOf(id); i > -1 ? S.liked.splice(i, 1) : S.liked.push(id);
    render(); save(); toast(i > -1 ? "Removed from Liked Songs" : "Added to Liked Songs");
  }
  setInterval(function () {
    if (!S.play) return; var s = SONGS[S.cur]; S.pos++;
    if (S.pos === 5) streak();
    if (S.pos >= s.d) { S.rep ? (S.pos = 0) : go(1, true); }
    render(); if (S.pos % 5 === 0) save();
  }, 1000);

  /* ---------- listening streak (counts a day once a song plays 5 s) ---------- */
  function streak() {
    var today = new Date().toDateString(), y = new Date(Date.now() - 864e5).toDateString();
    if (S.streak.last === today) return;
    S.streak.n = S.streak.last === y ? S.streak.n + 1 : (S.streak.last ? 1 : S.streak.n);
    S.streak.last = today; save(); showStreak();
  }
  function showStreak() {
    $$(".divider .mono.c-gold,.divider .h1").forEach(function (e) {
      if (/consecutive/i.test(e.textContent)) e.textContent = e.textContent.replace(/\d+/, S.streak.n);
    });
  }

  /* ---------- search ---------- */
  document.addEventListener("input", function (e) {
    var inp = e.target; if (!inp.matches('input[type="search"]')) return;
    var q = inp.value.trim().toLowerCase();
    if (document.title.indexOf("Dashboard") === 0) {
      closeMenus(); if (!q) return;
      var hits = SONGS.filter(function (s) { return (s.t + " " + s.a + " " + s.m).toLowerCase().indexOf(q) > -1; }).slice(0, 6);
      var m = menu(inp.parentNode, hits.length ? hits.map(function (s) { return '<a href="#" data-id="' + s.id + '"><span>' + esc(s.t) + '</span><span class="muted">' + esc(s.a) + "</span></a>"; }).join("") : '<span class="muted p-2 d-block">No songs found</span>');
      m.style.minWidth = inp.parentNode.offsetWidth + "px";
    } else {
      $$("main .srow,main .pl-item,main .line-row,main .rowcard,main .card-ms").forEach(function (r) {
        r.classList.toggle("ms-hide", !!q && r.textContent.toLowerCase().indexOf(q) < 0);
      });
    }
  });

  /* ---------- clicks (one delegated handler for every page) ---------- */
  document.addEventListener("click", function (e) {
    var t = e.target, a = t.closest("a"), c = function (s) { return t.closest(s); };
    if (a && a.getAttribute("href") === "#") e.preventDefault();
    if (!c(".ms-menu") && !c(".mood") && !c(".field")) closeMenus();

    var it = c(".ms-menu a[data-id]");
    if (it) { playSong(+it.dataset.id, null); closeMenus(); return; }
    var mi = c(".ms-menu a[data-mood]");
    if (mi) {
      var mood = mi.dataset.mood, q = SONGS.filter(function (s) { return s.m === mood; }).map(function (s) { return s.id; });
      S.mood = mood; $$(".mood span.d-none,.mood span.d-lg-none").forEach(function (s) { s.textContent = "Mood: " + mood; });
      closeMenus(); playSong(q[0], q, true); toast(mood + " mood – " + q.length + " songs queued"); return;
    }
    if (c(".mood")) {
      menu(c(".mood"), MOODS.map(function (m) { return '<a href="#" data-mood="' + m + '" class="' + (S.mood === m ? "on" : "") + '">' + m + "</a>"; }).join("")); return;
    }

    /* player controls */
    if (c(".playbtn")) { S.play = !S.play; render(); save(); return; }
    if (c(".bi-skip-end-fill")) { go(1); return; }
    if (c(".bi-skip-start-fill")) { if (S.pos > 3) { S.pos = 0; render(); } else go(-1); return; }
    if (c(".bi-shuffle")) { S.shuf = !S.shuf; render(); save(); toast("Shuffle " + (S.shuf ? "on" : "off")); return; }
    if (c(".bi-repeat")) { S.rep = !S.rep; render(); save(); toast("Repeat " + (S.rep ? "on" : "off")); return; }
    if (c(".pl-left .bi-heart,.pl-left .bi-heart-fill")) { like(S.cur); return; }
    var tr = c(".pl-mid .track"), vt = c(".pl-right .track");
    if (tr) { var r = tr.getBoundingClientRect(); S.pos = Math.round((e.clientX - r.left) / r.width * SONGS[S.cur].d); render(); save(); return; }
    if (vt) { var r2 = vt.getBoundingClientRect(); S.vol = Math.max(0, Math.min(100, Math.round((e.clientX - r2.left) / r2.width * 100))); render(); save(); return; }

    var b = c(".btn-p,.btn-s,.btn-sage,.btn-danger2"), tx = b ? b.textContent.trim() : "";
    if (c(".player") && b) {
      if (tx === "Queue") { var q2 = S.q.length ? S.q : SONGS.map(function (s) { return s.id; }), n = q2.indexOf(S.cur); toast("Up next: " + [1, 2, 3].map(function (k) { return SONGS[q2[(n + k) % q2.length]].t; }).join(", ")); }
      else if (tx === "Lyrics") location.href = "song-details.html";
      return;
    }

    /* tabs, segmented buttons and chips */
    var tab = c(".tabs-ms a,.seg a,.chips a");
    if (tab) { $$("a", tab.parentNode).forEach(function (x) { x.classList.toggle("on", x === tab); }); return; }

    /* song rows / cards */
    if (c(".bi-three-dots")) { toast("More options coming soon"); return; }
    var pc = c(".pcard"), pi = c(".pl-item"), row = c(".srow");
    if (pc && b) { var sp = byTitle($(".t", pc).textContent); if (sp) playSong(sp.id); return; }
    if (pi && b) {
      var nm = $(".s-title", pi).textContent, ids = SONGS.filter(function (s) { return nm.indexOf(s.a) > -1; }).map(function (s) { return s.id; });
      if (!ids.length) ids = SONGS.map(function (s) { return s.id; });
      playSong(ids[0], ids); return;
    }
    if (row && !a) { var sr = byTitle($(".s-title", row).textContent); if (sr) { $$(".srow.active").forEach(function (x) { x.classList.remove("active"); }); row.classList.add("active"); playSong(sr.id); } return; }

    if (!b) return;
    if (tx === "Following" || tx === "Follow") {
      var on = tx === "Following"; b.textContent = on ? "Follow" : "Following"; b.classList.toggle("btn-p", on); b.classList.toggle("btn-s", !on);
      toast(on ? "Unfollowed" : "Following"); return;
    }
    if (/^Play( All)?$/.test(tx)) { var ls = S.liked.length ? S.liked : SONGS.map(function (s) { return s.id; }); playSong(ls[0], ls); return; }
    if (tx === "Like") { var sd = byTitle($("main h1").textContent); like(sd ? sd.id : S.cur); return; }
    if (/Playlist$/.test(tx) && c("main") && document.title.indexOf("Song") === 0) { toast("Added to your playlist"); return; }
    if (/^Share/.test(tx)) { try { navigator.clipboard.writeText(location.href); } catch (er) {} toast("Link copied"); return; }
    if (tx === "Hide Panel" || tx === "Show Panel") {
      var hide = tx === "Hide Panel", pn = c(".col-4");
      $$(":scope > :not(:first-child)", pn).forEach(function (x) { x.classList.toggle("ms-hide", hide); });
      b.lastChild.textContent = hide ? "Show Panel" : "Hide Panel"; return;
    }
    if (tx === "Save Note" || tx === "Add Note") {
      var ta = $("textarea"); if (!ta) { toast("Write the note in the box below"); return; }
      if (!ta.value.trim()) { toast("Write a note first"); return; }
      var d = document.createElement("div"); d.className = "py-3 border-bottom";
      d.innerHTML = '<div class="mono c-lav">PERSONAL NOTE • Today</div><div class="s-sub">' + esc(ta.value) + "</div>";
      ta.parentNode.insertBefore(d, ta); ta.value = ""; toast("Note saved"); return;
    }
    if (/^Create New Memory/.test(tx)) {
      modal("New memory", '<input class="inp mb-2" id="mt" placeholder="Memory title"><select class="inp mb-2" id="ms">' + SONGS.map(function (s) { return "<option>" + esc(s.t) + "</option>"; }).join("") + '</select><textarea class="inp" id="mn" placeholder="Write your note..."></textarea>', "Save", function (o) {
        var ti = $("#mt", o).value.trim(); if (!ti) { toast("Add a title"); return false; }
        S.mem.push({ t: ti, s: $("#ms", o).value, n: $("#mn", o).value, d: new Date().toDateString() }); save(); addMem(S.mem[S.mem.length - 1]); toast("Memory saved");
      }); return;
    }
    if (tx === "Delete" && c("main")) {
      var card = b; while (card.parentNode && $$(".btn-s", card.parentNode).filter(function (x) { return x.textContent.trim() === "Delete"; }).length < 2 && card.parentNode !== document.body) card = card.parentNode;
      modal("Delete memory?", '<span class="muted">This cannot be undone.</span>', "Delete", function () { card.remove(); toast("Memory deleted"); }); return;
    }
    if (tx === "Create Playlist") {
      modal("New playlist", '<input class="inp" id="pn" placeholder="Playlist name">', "Create", function (o) {
        var n = $("#pn", o).value.trim(); if (!n) { toast("Enter a name"); return false; } S.pls.push(n); save(); toast("Playlist \"" + n + "\" created");
      }); return;
    }
    if (tx === "Set Private" || tx === "Make Public") { b.textContent = tx === "Set Private" ? "Make Public" : "Set Private"; toast("Playlist is now " + (tx === "Set Private" ? "private" : "public")); return; }
    if (/^Generate Comparison Report/.test(tx)) {
      var sc = (($("main").textContent.match(/(\d{2,3})%/) || [])[1]) || "85";
      modal("Comparison report", "<p>Compatibility score: <b>" + sc + "%</b></p><p class=\"muted\">Common songs, artists and genres are listed on this page.</p>"); return;
    }
    if (tx === "Save Profile") { S.prof = $$("main input:not([type=search]),main textarea").map(function (x) { return x.value; }); save(); toast("Profile saved"); return; }
    if (tx === "Logout") { modal("Log out?", '<span class="muted">Your saved data on this browser will be cleared.</span>', "Log out", function () { localStorage.removeItem(K); location.href = "index.html"; }); }
  });

  /* ---------- page setup ---------- */
  function addMem(m) {
    var last = $$(".btn-p").filter(function (x) { return x.textContent.trim() === "View Detail"; }).pop(); if (!last) return;
    var host = last.closest(".card-ms") || last.parentNode.parentNode, d = document.createElement("div");
    d.className = "card-ms p-3 mt-3"; d.innerHTML = '<div class="s-title">' + esc(m.t) + '</div><div class="s-sub mb-2">' + esc(m.d) + " • " + esc(m.s) + "</div><p class=\"muted\">" + esc(m.n) + '</p><a href="#" class="btn-s btn-sm2">Delete</a>';
    host.parentNode.insertBefore(d, host.nextSibling);
  }
  function init() {
    var file = location.pathname.split("/").pop() || "index.html";
    $$(".nav-ms a,.mobile-menu a").forEach(function (l) { l.classList.toggle("active", l.getAttribute("href") === file); });
    S.mem.forEach(addMem); showStreak();
    if (file === "profile.html" && S.prof.length) $$("main input:not([type=search]),main textarea").forEach(function (x, i) { if (S.prof[i] != null) x.value = S.prof[i]; });
    if (S.mood) $$(".mood span.d-none,.mood span.d-lg-none").forEach(function (s) { s.textContent = "Mood: " + S.mood; });
    render();
  }
  document.readyState === "loading" ? document.addEventListener("DOMContentLoaded", init) : init();
})();
