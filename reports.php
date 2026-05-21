<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/helpers.php';

$test_id    = (int)($_GET['test_id'] ?? 0);
$company_id = (int)($_GET['company_id'] ?? 0);
$search     = trim($_GET['search'] ?? '');

// Build query
$where  = ["a.status = 'completed'"];
$params = [];
if ($test_id)    { $where[] = 'a.test_id = ?';    $params[] = $test_id; }
if ($company_id) { $where[] = 'a.company_id = ?'; $params[] = $company_id; }
if ($search)     { $where[] = '(a.name LIKE ? OR a.email LIKE ?)';
                    $params[] = "%$search%"; $params[] = "%$search%"; }
$whereSQL = implode(' AND ', $where);

$stmt = db()->prepare("
    SELECT a.*, t.title AS test_title, t.pass_mark, c.name AS company_name
    FROM attempts a
    JOIN tests t ON t.id = a.test_id
    LEFT JOIN companies c ON c.id = a.company_id
    WHERE $whereSQL
    ORDER BY a.started_at DESC
    LIMIT 500
");
$stmt->execute($params);
$attempts = $stmt->fetchAll();

$tests = db()->query("SELECT id, title FROM tests ORDER BY title")->fetchAll();
$companies = db()->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();

// Summary stats for header
$totalAttempts = count($attempts);
$passedCount   = count(array_filter($attempts, fn($a) => $a['passed']));
$avgScore      = $totalAttempts ? round(array_sum(array_column($attempts, 'score')) / $totalAttempts, 1) : 0;

while (ob_get_level()) ob_end_clean();
header_remove('Content-Type');
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports — TestForge</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@400;500;600&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#1a2236;--muted:#7a8190;--border:#dddfe5;
  --surface:#eeeff1;--white:#fff;
  --accent:#4878b8;--accent-light:#eef2f9;
  --gold:#b5924c;--gold-light:#f8f3ea;
  --green:#2e8b6e;--green-light:#e8f5f0;
  --red:#c0392b;--red-light:#fdf0ee;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'DM Sans',sans-serif;background:var(--surface);color:var(--ink);font-size:14px;line-height:1.55;min-height:100vh}

.header{background:#fff;border-bottom:1px solid var(--border);padding:12px 28px;display:flex;align-items:center;justify-content:space-between}
.logo{font-family:'DM Serif Display',serif;font-size:20px;color:var(--ink)}
.logo span{color:var(--accent);font-style:italic}
.nav-right{display:flex;gap:4px}
.nav-btn{padding:7px 14px;border-radius:6px;font-size:13px;font-weight:500;cursor:pointer;border:none;background:none;color:var(--muted);text-decoration:none;font-family:'DM Sans',sans-serif}
.nav-btn:hover,.nav-btn.active{background:var(--accent-light);color:var(--accent)}

.main{max-width:1100px;margin:0 auto;padding:26px 24px}

.page-header{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:22px;flex-wrap:wrap;gap:12px}
.page-title{font-family:'DM Serif Display',serif;font-size:26px;letter-spacing:-.5px}
.page-sub{font-size:12.5px;color:var(--muted);margin-top:3px}

.summary-row{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:22px}
.sc{background:#fff;border:1px solid var(--border);border-top:3px solid var(--accent);border-radius:8px;padding:16px 18px}
.sc-label{font-size:10px;font-weight:700;color:var(--gold);letter-spacing:.08em;text-transform:uppercase;margin-bottom:5px}
.sc-value{font-family:'DM Serif Display',serif;font-size:26px;letter-spacing:-1px}

.filters{background:#fff;border:1px solid var(--border);border-radius:8px;padding:12px 16px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:18px}
.filters form{display:flex;gap:10px;flex-wrap:wrap;align-items:center;flex:1}
.filter-label{font-size:11.5px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
select,input[type=text]{border:1.5px solid var(--border);border-radius:6px;padding:6px 10px;font-family:'DM Sans',sans-serif;font-size:13px;outline:none;background:#fff}
select:focus,input[type=text]:focus{border-color:var(--accent)}
.btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:6px;font-size:12.5px;font-weight:600;cursor:pointer;border:none;font-family:'DM Sans',sans-serif;text-decoration:none}
.btn-primary{background:var(--accent);color:#fff}
.btn-primary:hover{background:#3a62a0}
.btn-outline{background:#fff;border:1.5px solid var(--border);color:var(--ink)}

.table-card{background:#fff;border:1px solid var(--border);border-radius:8px;overflow:hidden}
table{width:100%;border-collapse:collapse}
thead th{text-align:left;font-size:10.5px;font-weight:700;color:var(--gold);letter-spacing:.08em;text-transform:uppercase;padding:11px 16px;background:var(--surface);border-bottom:1px solid var(--border);white-space:nowrap}
tbody tr{border-bottom:1px solid var(--border);transition:background .1s}
tbody tr:last-child{border-bottom:none}
tbody tr:hover{background:var(--accent-light)}
td{padding:11px 16px;font-size:13px;vertical-align:middle}

.name-link{color:var(--ink);font-weight:600;text-decoration:none;cursor:pointer}
.name-link:hover{color:var(--accent);text-decoration:underline}
.email-sub{font-size:11.5px;color:var(--muted);font-weight:400}

.badge{display:inline-flex;align-items:center;padding:2px 9px;border-radius:20px;font-size:11.5px;font-weight:600}
.bg{background:var(--green-light);color:var(--green)}
.br{background:var(--red-light);color:var(--red)}
.bb{background:var(--accent-light);color:var(--accent)}
.bgr{background:var(--surface);color:var(--muted)}

.score-wrap{display:flex;align-items:center;gap:9px}
.score-bar{height:5px;width:80px;border-radius:3px;background:var(--border);overflow:hidden}
.score-bar-fill{height:100%;background:var(--green)}
.score-bar-fill.low{background:var(--red)}
.score-bar-fill.mid{background:var(--gold)}

.empty{text-align:center;padding:50px 20px;color:var(--muted)}
.empty-icon{font-size:36px;margin-bottom:10px;filter:grayscale(1);opacity:.4}

@media(max-width:720px){
  .summary-row{grid-template-columns:repeat(2,1fr)}
}
</style>
</head>
<body>

<header class="header">
  <div class="logo">Test<span>Forge</span></div>
  <div class="nav-right">
    <a class="nav-btn" href="./">Dashboard</a>
    <a class="nav-btn active" href="./reports.php">Reports</a>
  </div>
</header>

<div class="main">

  <div class="page-header">
    <div>
      <div class="page-title">Test Reports</div>
      <div class="page-sub">
        <?= $totalAttempts ?> attempt<?= $totalAttempts !== 1 ? 's' : '' ?>
        <?php if ($test_id): ?>
          &nbsp;for <strong>"<?= htmlspecialchars(db()->query("SELECT title FROM tests WHERE id=$test_id")->fetchColumn() ?: '') ?>"</strong>
        <?php endif; ?>
      </div>
    </div>
    <div style="display:flex;gap:8px">
      <a href="./reports_export.php?<?= http_build_query($_GET) ?>" class="btn btn-outline">⬇ Export CSV</a>
    </div>
  </div>

  <!-- Summary cards -->
  <div class="summary-row">
    <div class="sc">
      <div class="sc-label">Total Attempts</div>
      <div class="sc-value"><?= $totalAttempts ?></div>
    </div>
    <div class="sc">
      <div class="sc-label">Passed</div>
      <div class="sc-value"><?= $passedCount ?></div>
    </div>
    <div class="sc">
      <div class="sc-label">Pass Rate</div>
      <div class="sc-value"><?= $totalAttempts ? round($passedCount / $totalAttempts * 100) : 0 ?>%</div>
    </div>
    <div class="sc">
      <div class="sc-label">Average Score</div>
      <div class="sc-value"><?= $avgScore ?>%</div>
    </div>
  </div>

  <!-- Filters -->
  <div class="filters">
    <form method="get">
      <span class="filter-label">Filter:</span>
      <select name="test_id" onchange="this.form.submit()">
        <option value="">All Tests</option>
        <?php foreach ($tests as $t): ?>
          <option value="<?= $t['id'] ?>" <?= $test_id == $t['id'] ? 'selected' : '' ?>><?= htmlspecialchars($t['title']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="company_id" onchange="this.form.submit()">
        <option value="">All Companies</option>
        <?php foreach ($companies as $c): ?>
          <option value="<?= $c['id'] ?>" <?= $company_id == $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="search" placeholder="Search name or email…" value="<?= htmlspecialchars($search) ?>">
      <button class="btn btn-primary">Apply</button>
      <?php if ($test_id || $company_id || $search): ?>
        <a href="./reports.php" class="btn btn-outline">Clear</a>
      <?php endif; ?>
    </form>
  </div>

  <!-- Reports table -->
  <div class="table-card">
    <?php if (!$attempts): ?>
      <div class="empty">
        <div class="empty-icon">📋</div>
        <div style="font-size:18px;color:var(--ink);font-family:'DM Serif Display',serif;margin-bottom:6px">No results yet</div>
        <p>No attempts match your filter.</p>
      </div>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th>Candidate</th>
            <th>Test</th>
            <th>Company</th>
            <th>Date</th>
            <th>Duration</th>
            <th>Score</th>
            <th>Result</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($attempts as $a):
            $sc = (int)$a['score'];
            $fillCls = $sc < 60 ? 'low' : ($sc < 80 ? 'mid' : '');
          ?>
          <tr>
            <td>
              <a class="name-link" href="./report.php?attempt_id=<?= $a['id'] ?>"><?= htmlspecialchars($a['name']) ?></a>
              <div class="email-sub"><?= htmlspecialchars($a['email']) ?></div>
            </td>
            <td><?= htmlspecialchars($a['test_title']) ?></td>
            <td>
              <?php if ($a['company_name']): ?>
                <span class="badge bb"><?= htmlspecialchars($a['company_name']) ?></span>
              <?php else: ?>
                <span class="badge bgr">Individual</span>
              <?php endif; ?>
            </td>
            <td style="color:var(--muted);font-size:12.5px"><?= date('d M Y', strtotime($a['started_at'])) ?></td>
            <td style="font-family:'JetBrains Mono',monospace;color:var(--muted);font-size:12.5px"><?= format_duration((int)$a['duration']) ?></td>
            <td>
              <div class="score-wrap">
                <div class="score-bar"><div class="score-bar-fill <?= $fillCls ?>" style="width:<?= $sc ?>%"></div></div>
                <strong><?= $sc ?>%</strong>
              </div>
            </td>
            <td>
              <span class="badge <?= $a['passed'] ? 'bg' : 'br' ?>">
                <?= $a['passed'] ? '✓ Pass' : '✗ Fail' ?>
              </span>
            </td>
            <td>
              <a href="./report.php?attempt_id=<?= $a['id'] ?>" class="btn btn-outline" style="padding:4px 10px;font-size:12px">View →</a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

</body>
</html>
