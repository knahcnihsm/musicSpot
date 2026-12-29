<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Leaderboard';

require_once __DIR__ . '/includes/header.php';
?>
<main class="wrap">
      <div class="d-none d-lg-block">
        <div class="page-head">
          <div>
            <h1>Leaderboard</h1>
            <p>
              Consistent daily discovery streaks and balanced engagement scores
              (capped daily to support healthy listening).
            </p>
          </div>
          <div class="seg sm">
            <a href="#" class="on">This Week</a><a href="#">This Month</a
            ><a href="#">All Time</a>
          </div>
        </div>
        <h2
          class="pb-3 mb-4 border-bottom"
          style="border-color: var(--line) !important; font-size: 20px"
        >
          Friends Rankings
        </h2>
        <div class="row gx-5">
          <div class="col-6 pe-4">
            <div
              class="d-flex justify-content-around text-center pb-4 border-bottom"
              style="border-color: var(--line) !important"
            >
              <div>
                <span
                  class="tag c-gold"
                  style="
                    background: rgba(201, 168, 120, 0.25);
                    border-color: transparent;
                    color: #2a2112;
                    background: var(--gold);
                  "
                  >RANK #1</span
                >
                <div class="mt-1"><span class="av l52 gold">AJ</span></div>
                <div
                  class="s-title mt-2"
                  style="font: 600 15px/20px var(--head); overflow: visible"
                >
                  AKASH J
                </div>
                <div class="mono c-gold">21-day streak</div>
              </div>
              <div>
                <div class="mono muted mb-1">RANK #2</div>
                <span class="av l52">AB</span>
                <div
                  class="s-title mt-2"
                  style="font: 600 15px/20px var(--head); overflow: visible"
                >
                  ABDUL BASHITH M
                </div>
                <div class="mono muted">19-day streak</div>
              </div>
              <div>
                <div class="mono c-gold mb-1">RANK #3</div>
                <span class="av l52 lav">MG</span>
                <div
                  class="s-title mt-2"
                  style="font: 600 15px/20px var(--head); overflow: visible"
                >
                  MONISH G
                </div>
                <div class="mono muted">16-day streak</div>
              </div>
            </div>
            <div
              class="d-flex justify-content-between align-items-center mt-4 mb-2"
            >
              <h2>Complete Rankings</h2>
              <span class="mono c-sage">YOUR RANK: #4</span>
            </div>
            <table
              class="table table-borderless align-middle mb-0"
              style="--bs-table-bg: transparent; --bs-table-color: var(--tx)"
            >
              <thead>
                <tr
                  class="mono muted"
                  style="
                    border-bottom: 1px solid var(--line);
                    border-top: 1px solid var(--line);
                  "
                >
                  <th class="fw-normal">RANK</th>
                  <th class="fw-normal">USER</th>
                  <th class="fw-normal text-end">STREAK</th>
                </tr>
              </thead>
              <tbody style="font-size: 14px">
                <tr>
                  <td class="mono c-gold">#1</td>
                  <td><span>AKASH J</span></td>
                  <td class="text-end mono c-gold">21 days</td>
                </tr>
                <tr>
                  <td class="mono muted">#2</td>
                  <td><span>ABDUL BASHITH M</span></td>
                  <td class="text-end mono muted">19 days</td>
                </tr>
                <tr>
                  <td class="mono c-gold">#3</td>
                  <td><span>MONISH G</span></td>
                  <td class="text-end mono c-gold">16 days</td>
                </tr>
                <tr style="background: var(--s2)">
                  <td class="mono muted">#4</td>
                  <td>
                    <b class="s-title" style="font-size: 16px"
                      >@mohankumar (You)</b
                    >
                  </td>
                  <td class="text-end mono muted">14 days</td>
                </tr>
                <tr>
                  <td class="mono muted">#5</td>
                  <td><span>KOWSICK</span></td>
                  <td class="text-end mono muted">11 days</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div
            class="col-6 border-start ps-4"
            style="border-color: var(--line) !important"
          >
            <h2 class="mb-4">Listening Streaks</h2>
            <div class="d-flex justify-content-between align-items-center">
              <span class="mono c-gold" style="letter-spacing: 0.5px"
                >YOUR STREAK</span
              ><i class="bi bi-fire c-gold" style="font-size: 20px"></i>
            </div>
            <div class="h1 my-2" style="font-size: 24px; line-height: 32px">
              14 Days
            </div>
            <div class="track h8 mb-2">
              <i class="gold" style="width: 70%"></i>
            </div>
            <div
              class="s-sub pb-3 border-bottom"
              style="border-color: var(--line) !important"
            >
              15 mins/day minimum • Healthy cap active
            </div>
            <div
              class="s-title pt-3"
              style="font-size: 16px; overflow: visible"
            >
              Friends’ Streaks
            </div>
            <div
              class="d-flex justify-content-between align-items-center py-3 border-bottom"
              style="border-color: var(--line) !important"
            >
              <span>AKASH J</span
              ><span class="mono c-gold"
                ><i class="bi bi-fire me-1"></i>21 days</span
              >
            </div>
            <div
              class="d-flex justify-content-between align-items-center py-3 border-bottom"
              style="border-color: var(--line) !important"
            >
              <span>ABDUL BASHITH M</span
              ><span class="mono c-gold"
                ><i class="bi bi-fire me-1"></i>19 days</span
              >
            </div>
            <div
              class="d-flex justify-content-between align-items-center py-3 border-bottom"
              style="border-color: var(--line) !important"
            >
              <span>MONISH G</span
              ><span class="mono c-gold"
                ><i class="bi bi-fire me-1"></i>16 days</span
              >
            </div>
            <div
              class="d-flex justify-content-between align-items-center py-3 border-bottom"
              style="border-color: var(--line) !important"
            >
              <span>KOWSICK</span><span class="mono muted">11 days</span>
            </div>
            <div
              class="d-flex justify-content-between align-items-center py-3 border-bottom"
              style="border-color: var(--line) !important"
            >
              <span>NETHAJI V</span><span class="mono muted">9 days</span>
            </div>
            <div
              class="d-flex justify-content-between align-items-center py-3 border-bottom"
              style="border-color: var(--line) !important"
            >
              <span>PRABAGARAN A</span><span class="mono muted">6 days</span>
            </div>
          </div>
        </div>
      </div>
      <div class="d-lg-none">
        <div
          class="page-head"
          style="
            display: block;
            padding-top: 16px;
            padding-bottom: 12px;
            margin-bottom: 16px;
          "
        >
          <h1>Leaderboard</h1>
          <p>
            Compare listening rankings and daily streaks across friends and all
            users.
          </p>
        </div>
        <div class="d-flex gap-2 mb-2">
          <a
            href="#"
            class="btn-sage btn-p flex-fill"
            style="background: var(--sage)"
            >Overall Rankings</a
          ><a href="#" class="btn-s flex-fill">Friends Rankings</a>
        </div>
        <div class="seg sm sec">
          <a href="#" class="on">Weekly</a><a href="#">Monthly</a
          ><a href="#">Yearly</a>
        </div>
        <div
          class="sec pb-3 border-bottom"
          style="border-color: var(--line) !important"
        >
          <h2 class="sec-t">Top Three Users</h2>
          <div
            class="d-flex justify-content-around text-center align-items-end"
          >
            <div>
              <div class="mono muted">#2</div>
              <span class="av l52">AB</span>
              <div class="mt-1" style="font: 600 15px/20px var(--head)">
                ABDUL BASHITH M
              </div>
              <div class="mono muted">2,140 pts</div>
            </div>
            <div>
              <div class="mono c-gold">#1</div>
              <span class="av l52 gold">AJ</span>
              <div class="mt-1" style="font: 600 15px/20px var(--head)">
                AKASH J
              </div>
              <div class="mono c-gold">2,480 pts</div>
            </div>
            <div>
              <div class="mono c-gold">#3</div>
              <span class="av l52 lav">MG</span>
              <div class="mt-1" style="font: 600 15px/20px var(--head)">
                MONISH G
              </div>
              <div class="mono c-gold">1,980 pts</div>
            </div>
          </div>
        </div>
        <div
          class="sec pb-2 border-bottom"
          style="border-color: var(--line) !important"
        >
          <h2 class="sec-t">Complete Ranking List</h2>
          <div
            class="d-flex align-items-center gap-3 py-2 border-bottom"
            style="border-color: var(--line) !important"
          >
            <span class="mono c-gold" style="width: 20px">01</span
            ><span class="av l40 gold">AJ</span
            ><span class="flex-grow-1" style="font: 600 16px/20px var(--head)"
              >AKASH J</span
            ><span class="mono muted">2,480 pts</span>
          </div>
          <div
            class="d-flex align-items-center gap-3 py-2 border-bottom"
            style="border-color: var(--line) !important"
          >
            <span class="mono muted" style="width: 20px">02</span
            ><span class="av l40">AB</span
            ><span class="flex-grow-1" style="font: 600 16px/20px var(--head)"
              >ABDUL BASHITH M</span
            ><span class="mono muted">2,140 pts</span>
          </div>
          <div
            class="d-flex align-items-center gap-3 py-2 border-bottom"
            style="border-color: var(--line) !important"
          >
            <span class="mono c-gold" style="width: 20px">03</span
            ><span class="av l40 lav">MG</span
            ><span class="flex-grow-1" style="font: 600 16px/20px var(--head)"
              >MONISH G</span
            ><span class="mono muted">1,980 pts</span>
          </div>
          <div
            class="d-flex align-items-center gap-3 py-2 rounded-3 px-2"
            style="
              background: var(--s2);
              border-left: 3px solid var(--line);
              margin-left: 0;
            "
          >
            <span class="mono muted" style="width: 20px">04</span
            ><span
              class="flex-grow-1 s-title"
              style="font: 600 16px/20px var(--head); margin-left: 36px"
              >@mohankumar (You)</span
            ><span class="mono c-sage">1,840 pts</span>
          </div>
        </div>
        <h2 class="sec-t">Music Listening Streaks</h2>
        <div class="d-flex gap-2 mb-3">
          <a
            href="#"
            class="btn-p btn-sage flex-fill"
            style="background: var(--sage); font-size: 12px; line-height: 16px"
            >Complete Streak Ranking List</a
          ><a
            href="#"
            class="btn-s flex-fill"
            style="font-size: 12px; line-height: 16px"
            >Friend Streak Ranking List</a
          >
        </div>
        <div
          class="d-flex align-items-center gap-3 py-2 rounded-3 px-2"
          style="background: var(--s2); border-left: 3px solid var(--gold)"
        >
          <span
            class="d-inline-flex align-items-center justify-content-center rounded-circle"
            style="
              width: 32px;
              height: 32px;
              background: var(--gold);
              color: var(--bg);
            "
            ><i class="bi bi-fire"></i
          ></span>
          <div class="flex-grow-1">
            <div style="font: 600 16px/20px var(--head)">@mohankumar (You)</div>
            <div class="s-sub">15 mins daily goal met</div>
          </div>
          <span class="mono c-gold">14 days</span>
        </div>
        <div
          class="d-flex align-items-center gap-3 py-2 border-bottom"
          style="border-color: var(--line) !important"
        >
          <span
            class="d-inline-flex align-items-center justify-content-center rounded-circle"
            style="width: 32px; height: 32px; color: var(--gold)"
            ><i class="bi bi-fire"></i
          ></span>
          <div class="flex-grow-1">
            <div style="font: 600 16px/20px var(--head)">ABDUL BASHITH M</div>
            <div class="s-sub">Active streak</div>
          </div>
          <span class="mono c-gold">19 days</span>
        </div>
        <div
          class="d-flex align-items-center gap-3 py-2 border-bottom"
          style="border-color: var(--line) !important"
        >
          <span
            class="d-inline-flex align-items-center justify-content-center rounded-circle"
            style="width: 32px; height: 32px; color: var(--gold)"
            ><i class="bi bi-fire"></i
          ></span>
          <div class="flex-grow-1">
            <div style="font: 600 16px/20px var(--head)">MONISH G</div>
            <div class="s-sub">Active streak</div>
          </div>
          <span class="mono c-gold">11 days</span>
        </div>
      </div>
    </main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
