<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Listen Together';
$activePage = 'friends.php';

require_once __DIR__ . '/includes/header.php';
?>
<style>
      .gl {
        max-width: 960px;
        padding-block: 24px 120px;
      }
      .gl .box {
        border: 1px solid var(--line, #2a2f3a);
        border-radius: 12px;
        padding: 20px;
        height: 100%;
      }
      .gl li {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 10px 0;
        border-bottom: 1px solid var(--line, #2a2f3a);
      }
      .gl .disc {
        width: 120px;
        height: 120px;
        border-radius: 50%;
        margin: 8px auto 16px;
        background: repeating-radial-gradient(#111 0 3px, #2b2b2b 4px 5px);
        border: 18px solid #5b8def;
      }
    </style>
    <main class="wrap gl">
      <a href="friends.php" class="text-decoration-none"
        ><i class="bi bi-arrow-left"></i> Friends</a
      >
      <h1 class="mt-2">Listen Together</h1>
      <section class="box mt-3">
        <h2 class="h5">Yaar kooda kekkanum?</h2>
        <div class="d-flex flex-wrap gap-2 my-3">
          <input type="checkbox" class="btn-check" id="f0" checked /><label
            class="btn btn-outline-light"
            for="f0"
            >@moni</label
          ><input type="checkbox" class="btn-check" id="f1" checked /><label
            class="btn btn-outline-light"
            for="f1"
            >@arun</label
          ><input type="checkbox" class="btn-check" id="f2" /><label
            class="btn btn-outline-light"
            for="f2"
            >@kavin</label
          ><input type="checkbox" class="btn-check" id="f3" /><label
            class="btn btn-outline-light"
            for="f3"
            >@divya</label
          >
        </div>
        <a href="#room" class="btn btn-primary">Start room</a>
      </section>
      <section id="room" class="mt-4">
        <div
          class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3"
        >
          <span>Room: you, @moni, @arun</span>
          <span
            ><button type="button" class="btn btn-outline-light btn-sm">
              Copy invite link
            </button>
            <a href="#done" class="btn btn-outline-danger btn-sm"
              >End session</a
            ></span
          >
        </div>
        <div class="row g-3">
          <div class="col-md-5">
            <div class="box text-center">
              <div class="disc"></div>
              <h2 class="h5">Vaseegara</h2>
              <p class="small text-secondary">Added by @mohankumar</p>
              <div class="progress mb-3" style="height: 4px">
                <div class="progress-bar" style="width: 40%"></div>
              </div>
              <button type="button" class="btn btn-primary">Pause</button>
              <button type="button" class="btn btn-outline-light">Skip</button>
            </div>
          </div>
          <div class="col-md-7">
            <div class="box">
              <h2 class="h5">Queue</h2>
              <div class="input-group my-3">
                <input
                  class="form-control"
                  placeholder="Song name"
                  aria-label="Song name"
                /><button type="button" class="btn btn-primary">
                  Add to queue
                </button>
              </div>
              <ul class="list-unstyled mb-0">
                <li>
                  <span
                    >Munbe Vaa
                    <small class="text-secondary">@moni</small></span
                  ><button
                    type="button"
                    class="btn btn-sm btn-outline-light"
                    aria-label="Upvote Munbe Vaa"
                  >
                    &#9650; 2
                  </button>
                </li>
                <li>
                  <span
                    >Nenjukkul Peidhidum
                    <small class="text-secondary">@arun</small></span
                  ><button
                    type="button"
                    class="btn btn-sm btn-outline-light"
                    aria-label="Upvote Nenjukkul Peidhidum"
                  >
                    &#9650; 1
                  </button>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </section>
      <section id="done" class="box mt-4">
        <h2 class="h5">Innaiku ketta songs</h2>
        <ul class="list-unstyled">
          <li>Vaseegara</li>
          <li>Munbe Vaa</li>
        </ul>
        <a href="#" class="btn btn-primary">Start a new room</a>
      </section>
    </main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
