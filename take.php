<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/helpers.php';

// This page can be loaded 3 ways:
//   1. take.php?token=XYZ           — via share token (company or individual link)
//   2. take.php?test_id=1           — direct access (requires name/email)
//   3. take.php?token=XYZ&embed=1   — embedded in iframe (no header/footer chrome)

$embed    = !empty($_GET['embed']);
$token    = $_GET['token']   ?? '';
$test_id  = (int)($_GET['test_id'] ?? 0);

// Resolve test via token or direct
$test = null;
$tokenRow = null;
$errorMsg = null;

if ($token) {
    $tokenRow = validate_share_token($token);
    if (!$tokenRow) {
        $errorMsg = 'This link is invalid, expired, or has reached its usage limit.';
    } else {
        $test_id = (int)$tokenRow['test_id'];
    }
}

if (!$errorMsg && $test_id) {
    $stmt = db()->prepare("SELECT * FROM tests WHERE id = ?");
    $stmt->execute([$test_id]);
    $test = $stmt->fetch();
    if (!$test) $errorMsg = 'Test not found.';
    elseif ($test['status'] !== 'active' && !$tokenRow) $errorMsg = 'This test is not currently available.';
}

if (!$errorMsg && !$test) $errorMsg = 'No test specified.';

// Output buffering off — this is an HTML page, not JSON
while (ob_get_level()) ob_end_clean();
header_remove('Content-Type');
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($test['title'] ?? 'Test') ?> — BIMAssess</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=Inter:wght@400;500&display=swap" rel="stylesheet">
<style>
:root{
  --bg:#f9f9f9;--surface:#ffffff;--ink:#1a1c1c;--ink-mid:#444748;
  --ink-faint:#747878;--ink-ghost:#c4c7c7;--rule:#e2e2e2;
  /* aliases */
  --white:#fff;--border:#e2e2e2;--muted:#747878;
  --accent:#1a1c1c;--accent-light:#f5f5f5;--accent-dark:#000;
  --gold:#747878;--gold-light:#f5f5f5;
  --green:#2e7d5a;--green-light:#edf5f0;
  --red:#c0392b;--red-light:#fdf0ee;--slate:#444748;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Inter',sans-serif;background:#fff;color:var(--ink);min-height:100vh;font-size:15px;line-height:1.55;-webkit-font-smoothing:antialiased}
<?php if ($embed): ?>
body{background:#fff;background-image:none}
.header{display:none !important}
<?php endif; ?>

/* HEADER */
.header{background:var(--surface);border-bottom:1px solid var(--rule);padding:0 28px;height:64px;display:flex;align-items:center;justify-content:space-between}
.logo{font-family:'Space Grotesk',sans-serif;font-size:14px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--ink)}
.logo span{display:none}
.header-right{font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--ink-faint)}
.header-right strong{color:var(--ink)}

/* LAYOUT */
.main{max-width:1200px;margin:0 auto;padding:24px;display:grid;grid-template-columns:1fr 240px;gap:24px;align-items:start}
.main.start-screen{grid-template-columns:1fr;max-width:600px}

/* RIGHT SIDEBAR (navigator) */
.side{background:#fff;color:var(--ink);padding:22px;position:sticky;top:24px;border:1px solid var(--rule)}
.side-lbl{font-family:'Space Grotesk',sans-serif;font-size:9px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:var(--ink-faint);margin-bottom:4px}
.side-test-title{font-family:'Space Grotesk',sans-serif;font-size:15px;font-weight:600;letter-spacing:-.01em;margin-bottom:14px;color:var(--ink);line-height:1.3}
.side-divider{border:none;border-top:1px solid var(--rule);margin:10px 0 14px}
.side-stat{display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;font-size:12.5px}
.side-stat-label{font-family:'Space Grotesk',sans-serif;font-size:10px;letter-spacing:.06em;text-transform:uppercase;color:var(--ink-faint)}
.side-stat-value{font-family:'Space Grotesk',sans-serif;font-weight:600;font-size:13px;letter-spacing:.04em;color:var(--ink)}
.side-stat-value.warn{color:#b07d3c}
.side-stat-value.danger{color:var(--red)}

.nav-title{font-family:'Space Grotesk',sans-serif;font-size:10px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;margin:16px 0 10px;color:var(--ink-faint)}
.qgrid{display:grid;grid-template-columns:repeat(5,1fr);gap:5px;margin-bottom:16px}
.qbtn{width:100%;aspect-ratio:1;border:1px solid var(--rule);font-family:'Space Grotesk',sans-serif;font-size:12px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .1s;background:#fff;color:var(--ink-faint)}
.qbtn:hover{background:var(--ink);color:#fff;border-color:var(--ink)}
.qbtn.current{background:var(--ink);color:#fff;border-color:var(--ink)}
.qbtn.answered{background:var(--ink-ghost);color:var(--ink);border-color:var(--ink-ghost)}
.qbtn.skipped{background:#fff;color:var(--ink-ghost);border-color:var(--rule)}
.qbtn.not-answered{background:#fff;color:var(--ink-ghost);border-color:var(--rule)}

.key-title{font-family:'Space Grotesk',sans-serif;font-size:9px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;margin:14px 0 8px;color:var(--ink-faint)}
.key-item{display:flex;align-items:center;gap:9px;font-family:'Space Grotesk',sans-serif;font-size:11px;letter-spacing:.04em;margin-bottom:5px;color:var(--ink-mid)}
.key-swatch{width:18px;height:18px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700}
.key-swatch.current{background:var(--ink);color:#fff}
.key-swatch.answered{background:var(--ink-ghost)}
.key-swatch.skipped{border:1px solid var(--rule)}
.key-swatch.not-answered{border:1px solid var(--rule);background:#fff}

/* MAIN CONTENT */
.content{min-width:0}
.q-header{display:flex;align-items:flex-start;gap:14px;margin-bottom:16px}
.q-num{background:var(--ink);color:#fff;width:44px;height:44px;display:flex;align-items:center;justify-content:center;font-family:'Space Grotesk',sans-serif;font-size:18px;font-weight:700;flex-shrink:0;letter-spacing:-.01em}
.q-title{font-family:'Space Grotesk',sans-serif;font-size:22px;font-weight:500;letter-spacing:-.01em;color:var(--ink);line-height:1.2;padding-top:6px}
.q-category{font-family:'Space Grotesk',sans-serif;font-size:10px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-ghost);margin-top:4px}

.q-body{font-size:15px;line-height:1.65;color:var(--ink);margin-bottom:20px}
.q-body p{margin-bottom:10px}
.q-prompt{font-weight:500;color:var(--ink);margin-top:16px;margin-bottom:10px}

.answer-box{background:var(--ink);padding:18px 20px;margin-bottom:18px}
.answer-box-label{font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;color:rgba(255,255,255,.6);margin-bottom:10px}
.answer-input{width:100%;border:none;padding:11px 14px;font-family:'Inter',sans-serif;font-size:15px;outline:none;background:#fff}

.mcq-list{display:flex;flex-direction:column;gap:8px;margin-bottom:18px}
.mcq-opt{display:flex;align-items:center;gap:12px;padding:12px 16px;background:var(--surface);border:1px solid var(--rule);cursor:pointer;transition:all .1s;font-size:14.5px;font-weight:500}
.mcq-opt:hover{border-color:var(--ink);background:var(--bg)}
.mcq-opt.selected{border-color:var(--ink);background:var(--bg)}
.mcq-letter{width:28px;height:28px;background:var(--bg);display:flex;align-items:center;justify-content:center;font-family:'Space Grotesk',sans-serif;font-size:12px;font-weight:700;flex-shrink:0;border:1px solid var(--rule)}
.mcq-opt.selected .mcq-letter{background:var(--ink);color:#fff;border-color:var(--ink)}

/* ACTION BAR */
.action-bar{display:flex;gap:0;margin-bottom:18px}
.btn-skip{flex:1;background:#fff;color:var(--ink);border:1px solid var(--rule);padding:12px;font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;cursor:pointer;transition:all .1s}
.btn-skip:hover{background:var(--bg)}
.btn-submit{flex:2;background:var(--ink);color:#fff;border:none;border-left:none;padding:12px;font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;cursor:pointer;transition:background .1s}
.btn-submit:hover{background:var(--ink-mid)}
.btn-submit:disabled{background:var(--ink-ghost);cursor:not-allowed}

/* START SCREEN */
.start-card{background:var(--surface);border:1px solid var(--rule);padding:40px;text-align:center}
.start-title{font-family:'Space Grotesk',sans-serif;font-size:26px;font-weight:500;letter-spacing:-.02em;color:var(--ink);margin-bottom:8px}
.start-desc{font-size:14px;color:var(--ink-faint);margin-bottom:24px;line-height:1.7}
.start-facts{display:grid;grid-template-columns:repeat(3,1fr);gap:0;margin:24px 0;border:1px solid var(--rule)}
.fact-card{padding:18px 14px;text-align:center;border-right:1px solid var(--rule)}
.fact-card:last-child{border-right:none}
.fact-value{font-family:'Space Grotesk',sans-serif;font-size:1.75rem;font-weight:500;letter-spacing:-.02em;color:var(--ink);margin-bottom:4px}
.fact-label{font-family:'Space Grotesk',sans-serif;font-size:10px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;color:var(--ink-ghost)}
.start-form{text-align:left;margin-top:24px}
.form-g{margin-bottom:14px}
.form-l{display:block;font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-mid);margin-bottom:6px}
.form-i{width:100%;border:1px solid var(--rule);padding:10px 12px;font-family:'Inter',sans-serif;font-size:14px;outline:none;background:#fff;transition:border-color .1s}
.form-i:focus{border-color:var(--ink)}
.btn-start{width:100%;background:var(--ink);color:#fff;border:none;padding:13px;font-family:'Space Grotesk',sans-serif;font-size:12px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;cursor:pointer;margin-top:14px;transition:background .1s}
.btn-start:hover{background:var(--ink-mid)}

.error-card{background:var(--surface);border:1px solid var(--red);padding:40px;text-align:center}
.error-title{font-family:'Space Grotesk',sans-serif;font-size:20px;font-weight:500;color:var(--red);margin-bottom:8px}
.error-msg{font-size:14px;color:var(--ink-faint);line-height:1.7}

.lockout-box{background:var(--red-light);border:1px solid var(--red);padding:16px;margin-bottom:20px;color:var(--red);font-size:13.5px;font-weight:500;text-align:left}
.lockout-box strong{display:block;margin-bottom:4px;font-family:'Space Grotesk',sans-serif;font-size:12px;letter-spacing:.06em;text-transform:uppercase}

@media(max-width:820px){
  .main{grid-template-columns:1fr}
  .main .content{order:1}
  .main .side{order:2;position:static}
}

/* QUESTION IMAGE */
.q-image{margin-bottom:18px}
.q-image img{max-width:100%;max-height:320px;border:1px solid var(--rule)}

/* FILL TEXT / FILL NUMBER */
.fill-box{background:var(--surface);border:1px solid var(--rule);padding:20px;margin-bottom:18px}
.fill-box label{display:block;font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-ghost);margin-bottom:8px}
.fill-input{width:100%;border:1px solid var(--rule);padding:12px 14px;font-family:'Inter',sans-serif;font-size:16px;outline:none;background:var(--bg)}
.fill-input:focus{border-color:var(--ink);background:#fff}
.fill-hint{font-family:'Space Grotesk',sans-serif;font-size:11px;color:var(--ink-ghost);margin-top:6px;letter-spacing:.04em}

/* ORDER / DRAG */
.order-instruction{font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.06em;color:var(--ink-faint);margin-bottom:10px;padding:10px 14px;background:var(--bg);border:1px solid var(--rule)}
.order-list{display:flex;flex-direction:column;gap:6px;margin-bottom:18px}
.order-item{display:flex;align-items:center;gap:12px;padding:12px 16px;background:var(--surface);border:1px solid var(--rule);cursor:grab;transition:all .1s;font-size:14.5px;font-weight:500;user-select:none}
.order-item:hover{border-color:var(--ink)}
.order-item.dragging{opacity:.35;cursor:grabbing}
.order-item.drag-over{border-color:var(--ink);background:var(--bg);outline:2px solid var(--ink)}
.order-handle{color:var(--ink-ghost);font-size:16px;flex-shrink:0}
.order-pos{width:26px;height:26px;background:var(--bg);display:flex;align-items:center;justify-content:center;font-family:'Space Grotesk',sans-serif;font-size:12px;font-weight:700;flex-shrink:0;border:1px solid var(--rule);color:var(--ink-faint)}

/* MULTI-SELECT */
.mcq-check{width:22px;height:22px;border:2px solid var(--rule);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:13px;transition:all .1s}
.mcq-opt.selected .mcq-check{background:var(--ink);border-color:var(--ink);color:#fff}
.multi-hint{font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--ink-ghost);margin-bottom:8px}
</style>
</head>
<body>

<?php if (!$embed): ?>
<header class="header">
  <div class="logo">BIMAssess</div>
  <div class="header-right">
    <?php if ($tokenRow && $tokenRow['company_name']): ?>
      Sponsored by <strong><?= htmlspecialchars($tokenRow['company_name']) ?></strong>
    <?php endif; ?>
  </div>
</header>
<?php endif; ?>

<?php if ($errorMsg): ?>
  <div class="main start-screen">
    <div class="error-card">
      <div class="error-title">⚠ Unable to start test</div>
      <div class="error-msg"><?= htmlspecialchars($errorMsg) ?></div>
    </div>
  </div>
<?php else: ?>

<!-- START SCREEN -->
<div class="main start-screen" id="start-screen">
  <div class="start-card">
    <div class="start-title"><?= htmlspecialchars($test['title']) ?></div>
    <?php if (!empty($test['description'])): ?>
      <div class="start-desc"><?= htmlspecialchars($test['description']) ?></div>
    <?php endif; ?>

    <div class="start-facts">
      <div class="fact-card">
        <div class="fact-value" id="fact-questions">—</div>
        <div class="fact-label">Questions</div>
      </div>
      <div class="fact-card">
        <div class="fact-value"><?= $test['time_limit'] ? htmlspecialchars($test['time_limit']) . ' min' : 'No limit' ?></div>
        <div class="fact-label">Time Limit</div>
      </div>
      <div class="fact-card">
        <div class="fact-value"><?= (int)$test['pass_mark'] ?>%</div>
        <div class="fact-label">Pass Mark</div>
      </div>
    </div>

    <div id="lockout-info"></div>

    <div class="start-form">
      <div class="form-g">
        <label class="form-l">Your Full Name *</label>
        <input class="form-i" id="start-name" placeholder="Enter your name" value="<?= htmlspecialchars($tokenRow['issued_to_name'] ?? '') ?>">
      </div>
      <div class="form-g">
        <label class="form-l">Your Email *</label>
        <input class="form-i" id="start-email" type="email" placeholder="your@email.com" value="<?= htmlspecialchars($tokenRow['issued_to_email'] ?? '') ?>">
      </div>
      <button class="btn-start" id="btn-begin">Begin Test →</button>
    </div>
  </div>
</div>

<!-- TEST-TAKING UI (hidden until started) -->
<div class="main" id="test-screen" style="display:none">
  <main class="content" id="content"></main>

  <aside class="side">
    <div class="side-lbl">You are taking:</div>
    <div class="side-test-title" id="side-title"><?= htmlspecialchars($test['title']) ?></div>
    <hr class="side-divider">

    <div class="side-stat">
      <span class="side-stat-label">Time elapsed</span>
      <span class="side-stat-value" id="time-elapsed">00:00</span>
    </div>
    <?php if ((int)$test['time_limit'] > 0): ?>
    <div class="side-stat">
      <span class="side-stat-label">Time remaining</span>
      <span class="side-stat-value" id="time-remaining">—</span>
    </div>
    <?php endif; ?>

    <div class="nav-title">Question Navigator</div>
    <div class="qgrid" id="qgrid"></div>

    <div class="key-title">Key</div>
    <div class="key-item"><span class="key-swatch current">●</span>Current</div>
    <div class="key-item"><span class="key-swatch answered">●</span>Answered</div>
    <div class="key-item"><span class="key-swatch not-answered">●</span>Not answered</div>
    <div class="key-item"><span class="key-swatch skipped">●</span>Skipped</div>
  </aside>
</div>

<?php endif; ?>

<script>
// ══════════════════════════════════════════════════════════════
//  STATE + CONFIG
// ══════════════════════════════════════════════════════════════
const API_BASE = './api';
const TEST_ID  = <?= (int)($test['id'] ?? 0) ?>;
const TOKEN    = <?= json_encode($token) ?>;
const TIME_LIMIT_MIN = <?= (int)($test['time_limit'] ?? 0) ?>;
const PASS_MARK = <?= (int)($test['pass_mark'] ?? 70) ?>;

let state = {
  attemptId: null,
  questions: [],
  current: 0,
  answers: {},
  skipped: {},
  flagged: {},
  durations: {},
  startTime: null,
  questionStart: null,
  elapsed: 0,
  secondsLeft: TIME_LIMIT_MIN ? TIME_LIMIT_MIN * 60 : null,
  timerInterval: null,
  finished: false,
};

// ══════════════════════════════════════════════════════════════
//  API HELPER
// ══════════════════════════════════════════════════════════════
async function api(endpoint, action, params={}, body=null) {
  const url = new URL(`${API_BASE}/${endpoint}.php`, location.href);
  url.searchParams.set('action', action);
  Object.entries(params).forEach(([k,v])=>{ if(v!==''&&v!=null) url.searchParams.set(k,v); });
  let opts = {};
  if (body) {
    const enc = Object.entries(body).map(([k,v]) => {
      const val = (v !== null && typeof v === 'object') ? JSON.stringify(v) : (v ?? '');
      return encodeURIComponent(k) + '=' + encodeURIComponent(val);
    }).join('&');
    opts = {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: enc};
  }
  const res = await fetch(url, opts);
  const data = await res.json();
  if (!data.ok) throw new Error(data.error || 'API error');
  return data.data;
}

// ══════════════════════════════════════════════════════════════
//  START SCREEN
// ══════════════════════════════════════════════════════════════
<?php if (!$errorMsg): ?>
async function loadPreview() {
  try {
    const t = await api('tests','get',{id: TEST_ID});
    document.getElementById('fact-questions').textContent = (t.questions||[]).length;

    const preEmail = document.getElementById('start-email').value.trim();
    if (preEmail) {
      const elig = await api('attempts','check_eligibility', {test_id: TEST_ID, email: preEmail});
      if (!elig.allowed) {
        const el = document.getElementById('lockout-info');
        let msg = `<strong>You cannot take this test right now.</strong>${elig.reason}`;
        if (elig.hours_remaining) msg += `<br>You can try again in <strong>${elig.hours_remaining} hour${elig.hours_remaining!==1?'s':''}</strong>.`;
        el.innerHTML = `<div class="lockout-box">${msg}</div>`;
        document.getElementById('btn-begin').disabled = true;
        document.getElementById('btn-begin').style.opacity = '.5';
      }
    }
  } catch (e) { console.error(e); }
}
loadPreview();

document.getElementById('btn-begin').addEventListener('click', async () => {
  const name  = document.getElementById('start-name').value.trim();
  const email = document.getElementById('start-email').value.trim();
  if (!name || !email) { alert('Please enter your name and email'); return; }

  try {
    const elig = await api('attempts','check_eligibility', {test_id: TEST_ID, email});
    if (!elig.allowed) {
      alert(elig.reason + (elig.hours_remaining ? `\nTry again in ${elig.hours_remaining} hour(s).` : ''));
      return;
    }

    const r = await api('attempts','start',{},{test_id: TEST_ID, token: TOKEN, name, email});
    state.attemptId = r.attempt_id;

    const t = await api('tests','get',{id: TEST_ID});
    state.questions = t.questions || [];
    if (!state.questions.length) { alert('This test has no questions.'); return; }

    if (t.shuffle_q) state.questions = [...state.questions].sort(()=>Math.random()-.5);
    if (t.shuffle_a) {
      state.questions = state.questions.map(q => ({...q, options: [...q.options].sort(()=>Math.random()-.5)}));
    }

    state.startTime = Date.now();
    state.questionStart = Date.now();
    state.timerInterval = setInterval(tickTimer, 1000);

    document.getElementById('start-screen').style.display = 'none';
    document.getElementById('test-screen').style.display  = 'grid';
    renderNav();
    renderQuestion();

  } catch (e) {
    alert('Could not start test: ' + e.message);
  }
});
<?php endif; ?>

// ══════════════════════════════════════════════════════════════
//  TIMER
// ══════════════════════════════════════════════════════════════
function tickTimer() {
  if (state.finished) { clearInterval(state.timerInterval); return; }
  state.elapsed = Math.floor((Date.now() - state.startTime) / 1000);
  const em = Math.floor(state.elapsed / 60), es = state.elapsed % 60;
  const eEl = document.getElementById('time-elapsed');
  if (eEl) eEl.textContent = pad2(em) + ':' + pad2(es);

  if (state.secondsLeft !== null) {
    state.secondsLeft--;
    const rEl = document.getElementById('time-remaining');
    if (rEl) {
      if (state.secondsLeft > 60) {
        // Show only minutes (e.g. "5m")
        const rm = Math.ceil(state.secondsLeft / 60);
        rEl.textContent = rm + 'm';
        rEl.className = 'side-stat-value' + (state.secondsLeft < 300 ? ' warn' : '');
      } else {
        // Last 60 seconds — show seconds countdown
        rEl.textContent = '0:' + pad2(state.secondsLeft);
        rEl.className = 'side-stat-value danger';
      }
    }
    if (state.secondsLeft <= 0) { clearInterval(state.timerInterval); submitTest(); }
  }
}
function pad2(n){ return String(n).padStart(2,'0'); }

// ══════════════════════════════════════════════════════════════
//  NAV GRID
// ══════════════════════════════════════════════════════════════
function renderNav() {
  const grid = document.getElementById('qgrid');
  grid.innerHTML = state.questions.map((q,i) => {
    const status = getQStatus(i);
    return `<button class="qbtn ${status}" onclick="goToQ(${i})">${i+1}</button>`;
  }).join('');
}

function getQStatus(i) {
  if (i === state.current) return 'current';
  const q = state.questions[i];
  if (state.flagged[q.id]) return 'flagged';
  if (state.skipped[q.id]) return 'skipped';
  const ans = state.answers[q.id];
  if (ans !== undefined && ans !== null && ans !== '' && !(Array.isArray(ans) && ans.length === 0)) return 'answered';
  return 'not-answered';
}

function goToQ(i) {
  trackDuration();
  state.current = i;
  state.questionStart = Date.now();
  renderNav();
  renderQuestion();
}

function trackDuration() {
  if (!state.questionStart || !state.questions[state.current]) return;
  const qid = state.questions[state.current].id;
  const spent = Math.round((Date.now() - state.questionStart) / 1000);
  state.durations[qid] = (state.durations[qid] || 0) + spent;
}

// ══════════════════════════════════════════════════════════════
//  QUESTION RENDER
// ══════════════════════════════════════════════════════════════
function renderQuestion() {
  const q = state.questions[state.current];
  if (!q) return;
  const L = ['A','B','C','D','E','F'];
  const selected = state.answers[q.id];
  const isFlagged = !!state.flagged[q.id];

  // Image (optional)
  const imageHTML = q.image_url
    ? `<div class="q-image"><img src="${escapeHtml(q.image_url)}" alt="Question image"></div>`
    : '';

  let body = '';

  if (q.type === 'short' || q.type === 'filltext') {
    body = `
      <div class="fill-box">
        <label>Your answer</label>
        <input class="fill-input" id="fill-input" type="text" placeholder="Type your answer here…"
          value="${escapeHtml(selected || '')}"
          oninput="state.answers[${q.id}]=this.value; delete state.skipped[${q.id}]; renderNav();">
      </div>`;

  } else if (q.type === 'fillnumber') {
    body = `
      <div class="fill-box">
        <label>Enter a number</label>
        <input class="fill-input" id="fill-input" type="number" step="any" placeholder="Type a number…"
          value="${escapeHtml(String(selected ?? ''))}"
          oninput="state.answers[${q.id}]=this.value; delete state.skipped[${q.id}]; renderNav();">
        <div class="fill-hint">Enter a numeric value as your answer.</div>
      </div>`;

  } else if (q.type === 'multi') {
    const sel = Array.isArray(selected) ? selected : [];
    body = `
      <div class="multi-hint">Select all that apply:</div>
      <div class="mcq-list">
        ${(q.options||[]).map((o,i) => `
          <div class="mcq-opt ${sel.includes(o.id) ? 'selected' : ''}" onclick="toggleMulti(${q.id}, ${o.id})">
            <div class="mcq-check">${sel.includes(o.id) ? '✓' : ''}</div>
            <div>${escapeHtml(o.text)}</div>
          </div>`).join('')}
      </div>`;

  } else if (q.type === 'order') {
    if (!Array.isArray(state.answers[q.id])) {
      const sorted = [...(q.options||[])].sort((a,b) => a.sort_order - b.sort_order);
      state.answers[q.id] = sorted.map(o => o.id);
    }
    const ids = state.answers[q.id];
    const optMap = Object.fromEntries((q.options||[]).map(o => [o.id, o]));
    body = `
      <div class="order-instruction">☰ Drag items into the correct order — top item is first.</div>
      <div class="order-list" id="order-list">
        ${ids.map((id, i) => `
          <div class="order-item" draggable="true" data-idx="${i}"
            ondragstart="orderDragStart(event,${i})"
            ondragover="orderDragOver(event)"
            ondragleave="orderDragLeave(event)"
            ondrop="orderDrop(event,${q.id},${i})">
            <span class="order-handle">☰</span>
            <span class="order-pos">${i+1}</span>
            <span style="flex:1">${escapeHtml(optMap[id]?.text || '')}</span>
          </div>`).join('')}
      </div>`;

  } else {
    // multiple / truefalse — single select
    body = `
      <div class="mcq-list">
        ${(q.options||[]).map((o,i) => `
          <div class="mcq-opt ${selected == o.id ? 'selected' : ''}" onclick="selectOpt(${q.id}, ${o.id})">
            <div class="mcq-letter">${L[i]}</div>
            <div>${escapeHtml(o.text)}</div>
          </div>`).join('')}
      </div>`;
  }

  const isLast = state.current === state.questions.length - 1;

  document.getElementById('content').innerHTML = `
    <div class="q-header">
      <div class="q-num">${state.current + 1}</div>
      <div>
        <div class="q-title">${escapeHtml(q.category_name || 'Question')}</div>
        ${q.subcategory_name ? `<div class="q-category">${escapeHtml(q.subcategory_name)}</div>` : ''}
      </div>
    </div>

    <div class="q-body">
      ${imageHTML}
      <p>${escapeHtml(q.text)}</p>
    </div>

    ${body}

    <div class="action-bar">
      <button class="btn-skip" onclick="skipQuestion()">Skip question</button>
      <button class="btn-submit" onclick="nextQuestion()">
        ${isLast ? '✓ Submit Test' : 'Submit your answer →'}
      </button>
    </div>
  `;
}

function selectOpt(qid, optId) {
  state.answers[qid] = optId;
  delete state.skipped[qid];
  renderQuestion();
  renderNav();
}

function toggleMulti(qid, optId) {
  let sel = Array.isArray(state.answers[qid]) ? [...state.answers[qid]] : [];
  const idx = sel.indexOf(optId);
  if (idx > -1) sel.splice(idx, 1); else sel.push(optId);
  state.answers[qid] = sel;
  delete state.skipped[qid];
  renderQuestion();
  renderNav();
}

// ── Drag-and-drop for order questions ────────────────────────
let _dragIdx = null;
function orderDragStart(e, i) {
  _dragIdx = i;
  e.dataTransfer.effectAllowed = 'move';
  e.currentTarget.classList.add('dragging');
}
function orderDragOver(e) {
  e.preventDefault();
  e.dataTransfer.dropEffect = 'move';
  e.currentTarget.classList.add('drag-over');
}
function orderDragLeave(e) {
  e.currentTarget.classList.remove('drag-over');
}
function orderDrop(e, qid, toIdx) {
  e.preventDefault();
  e.currentTarget.classList.remove('drag-over');
  if (_dragIdx === null || _dragIdx === toIdx) { _dragIdx = null; return; }
  const ids = [...state.answers[qid]];
  const moved = ids.splice(_dragIdx, 1)[0];
  ids.splice(toIdx, 0, moved);
  state.answers[qid] = ids;
  delete state.skipped[qid];
  _dragIdx = null;
  renderQuestion();
  renderNav();
}

function toggleFlag(qid) {
  if (state.flagged[qid]) delete state.flagged[qid]; else state.flagged[qid] = true;
  renderQuestion();
  renderNav();
}

function skipQuestion() {
  const q = state.questions[state.current];
  state.skipped[q.id] = true;
  delete state.answers[q.id];
  trackDuration();
  if (state.current < state.questions.length - 1) {
    state.current++;
    state.questionStart = Date.now();
    renderQuestion(); renderNav();
  } else {
    if (confirm('This is the last question. Submit the test now?')) submitTest();
  }
}

function nextQuestion() {
  trackDuration();
  if (state.current < state.questions.length - 1) {
    state.current++;
    state.questionStart = Date.now();
    renderQuestion(); renderNav();
  } else {
    const unanswered = state.questions.filter(q => {
      const ans = state.answers[q.id];
      return ans === undefined || ans === null || ans === '' || (Array.isArray(ans) && ans.length === 0);
    }).length;
    const msg = unanswered > 0
      ? `You have ${unanswered} unanswered question(s). Submit anyway?`
      : 'Submit your test now?';
    if (confirm(msg)) submitTest();
  }
}

// ══════════════════════════════════════════════════════════════
//  SUBMIT
// ══════════════════════════════════════════════════════════════
async function submitTest() {
  if (state.finished) return;
  state.finished = true;
  clearInterval(state.timerInterval);
  trackDuration();

  const answers = state.questions.map(q => {
    let ans = state.answers[q.id] ?? '';
    if (Array.isArray(ans)) ans = ans.join(','); // order / multi
    return {
      question_id: q.id,
      answer: ans,
      duration: state.durations[q.id] || 0,
      skipped: state.skipped[q.id] ? 1 : 0,
      flagged: state.flagged[q.id] ? 1 : 0,
    };
  });

  try {
    const r = await api('attempts','submit',{},{
      attempt_id: state.attemptId,
      test_id: TEST_ID,
      answers,
      duration: state.elapsed,
    });

    location.href = `./report.php?attempt_id=${r.attempt_id}`;
  } catch (e) {
    alert('Error submitting: ' + e.message);
    state.finished = false;
  }
}

function escapeHtml(s) {
  const d = document.createElement('div'); d.textContent = String(s ?? ''); return d.innerHTML;
}
</script>
</body>
</html>
