<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/helpers.php';

$attempt_id = (int)($_GET['attempt_id'] ?? 0);
$embed      = !empty($_GET['embed']);

$attempt  = null;
$errorMsg = null;

if (!$attempt_id) {
    $errorMsg = 'No attempt ID provided.';
} else {
    $stmt = db()->prepare("
        SELECT a.*, t.title AS test_title, t.pass_mark, t.time_limit,
               c.name AS company_name
        FROM attempts a
        JOIN tests t ON t.id = a.test_id
        LEFT JOIN companies c ON c.id = a.company_id
        WHERE a.id = ?
    ");
    $stmt->execute([$attempt_id]);
    $attempt = $stmt->fetch();
    if (!$attempt) $errorMsg = 'Result not found. The link may be invalid.';
    elseif ($attempt['status'] !== 'completed') $errorMsg = 'This test has not been completed yet.';
}

// Fetch per-question detail if we have a valid attempt
$questions = [];
if ($attempt && !$errorMsg) {
    $qStmt = db()->prepare("
        SELECT aa.answer, aa.is_correct, aa.skipped, aa.flagged, aa.duration_seconds,
               q.id AS question_id, q.text AS question_text, q.type AS question_type,
               q.explanation, q.image_url,
               cat.name AS category_name, sub.name AS subcategory_name
        FROM attempt_answers aa
        JOIN questions q ON q.id = aa.question_id
        LEFT JOIN categories cat ON cat.id = q.category_id
        LEFT JOIN subcategories sub ON sub.id = q.subcategory_id
        WHERE aa.attempt_id = ?
        ORDER BY aa.id
    ");
    $qStmt->execute([$attempt_id]);
    $questions = $qStmt->fetchAll();

    $oStmt = db()->prepare("SELECT * FROM options WHERE question_id = ? ORDER BY sort_order");
    foreach ($questions as &$q) {
        $oStmt->execute([$q['question_id']]);
        $q['options'] = $oStmt->fetchAll();
    }
    unset($q);
}

while (ob_get_level()) ob_end_clean();
header_remove('Content-Type');
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Test Result<?= $attempt ? ' — ' . htmlspecialchars($attempt['test_title']) : '' ?> — BIMAssess</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=Inter:wght@400;500&display=swap" rel="stylesheet">
<style>
:root{
  --bg:#f9f9f9;--surface:#ffffff;--ink:#1a1c1c;--ink-mid:#444748;
  --ink-faint:#747878;--ink-ghost:#c4c7c7;--rule:#e2e2e2;
  --white:#fff;--border:#e2e2e2;--muted:#747878;
  --green:#2e7d5a;--green-light:#edf5f0;
  --red:#c0392b;--red-light:#fdf0ee;--slate:#444748;
  --amber:#b07d3c;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Inter',sans-serif;background:#fff;color:var(--ink);min-height:100vh;font-size:15px;line-height:1.55;-webkit-font-smoothing:antialiased}
<?php if ($embed): ?>
body{background:#fff;background-image:none}
.header{display:none !important}
<?php endif; ?>

.header{background:var(--surface);border-bottom:1px solid var(--rule);padding:0 28px;height:64px;display:flex;align-items:center;gap:16px}
.logo{font-family:'Space Grotesk',sans-serif;font-size:14px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--ink)}
.btn-back-admin{font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--ink-faint);text-decoration:none;border:1px solid var(--rule);padding:5px 12px;display:inline-flex;align-items:center;gap:6px;transition:border-color .15s,color .15s}
.btn-back-admin:hover{color:var(--ink);border-color:var(--ink)}

.page{max-width:860px;margin:0 auto;padding:28px 20px}

/* HERO SCORE */
.result-hero{background:var(--ink);color:#fff;padding:36px;text-align:center;margin-bottom:0;position:relative;overflow:hidden}
.result-hero::before{content:'';position:absolute;inset:0;background-image:linear-gradient(to right,rgba(255,255,255,.04) 1px,transparent 1px),linear-gradient(to bottom,rgba(255,255,255,.04) 1px,transparent 1px);background-size:40px 40px;pointer-events:none}
.result-hero.pass{border-bottom:3px solid var(--green)}
.result-hero.fail{border-bottom:3px solid var(--red)}
.result-badge{display:inline-block;padding:4px 16px;font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;margin-bottom:16px;position:relative}
.result-badge.pass{background:var(--green);color:#fff}
.result-badge.fail{background:var(--red);color:#fff}
.result-score{font-family:'Space Grotesk',sans-serif;font-size:72px;font-weight:500;letter-spacing:-.04em;line-height:1;margin-bottom:4px;position:relative}
.result-score.pass{color:#fff}
.result-score.fail{color:#fff}
.result-score-sub{font-family:'Space Grotesk',sans-serif;font-size:12px;font-weight:500;letter-spacing:.06em;opacity:.55;margin-bottom:20px;position:relative;text-transform:uppercase}
.result-test-title{font-family:'Space Grotesk',sans-serif;font-size:20px;font-weight:500;letter-spacing:-.01em;color:#fff;margin-bottom:4px;position:relative}
.result-taker{font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:500;letter-spacing:.06em;text-transform:uppercase;color:rgba(255,255,255,.45);margin-bottom:20px;position:relative}
.result-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:0;margin-top:20px;border-top:1px solid rgba(255,255,255,.12);position:relative}
.stat-card{padding:16px 10px;text-align:center;border-right:1px solid rgba(255,255,255,.1)}
.stat-card:last-child{border-right:none}
.stat-val{font-family:'Space Grotesk',sans-serif;font-size:1.5rem;font-weight:500;letter-spacing:-.02em;color:#fff;margin-bottom:2px}
.stat-lbl{font-family:'Space Grotesk',sans-serif;font-size:9px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.4)}

/* CERTIFICATE */
.cert-box{background:var(--surface);border:2px solid var(--ink);padding:18px 22px;margin-bottom:24px;display:flex;align-items:center;gap:14px;margin-top:24px;position:relative}
.cert-box::before{content:'CERTIFICATE';position:absolute;top:-1px;left:-1px;background:var(--ink);color:#fff;font-family:'Space Grotesk',sans-serif;font-size:9px;font-weight:600;letter-spacing:.1em;padding:3px 8px;transform:translateY(-100%)}
.cert-icon{font-size:28px;opacity:.7}
.cert-text h3{font-family:'Space Grotesk',sans-serif;font-size:16px;font-weight:600;letter-spacing:-.01em;color:var(--ink);margin-bottom:2px}
.cert-text p{font-family:'Space Grotesk',sans-serif;font-size:11px;letter-spacing:.04em;color:var(--ink-faint)}
.cert-id{font-family:'Space Grotesk',sans-serif;font-size:13px;font-weight:600;letter-spacing:.08em;color:var(--ink);background:var(--bg);border:1px solid var(--rule);padding:3px 10px;display:inline-block;margin-top:4px}

/* REVIEW SECTION */
.section-title{font-family:'Space Grotesk',sans-serif;font-size:13px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;color:var(--ink-ghost);margin-bottom:16px;padding-bottom:10px;border-bottom:1px solid var(--ink)}

.q-card{background:var(--surface);border:1px solid var(--rule);margin-bottom:8px;overflow:hidden}
.q-card-header{display:flex;align-items:flex-start;gap:12px;padding:16px 18px;border-bottom:1px solid var(--rule)}
.q-card.correct .q-card-header{border-left:3px solid var(--green)}
.q-card.incorrect .q-card-header{border-left:3px solid var(--red)}
.q-card.skipped .q-card-header{border-left:3px solid var(--ink-ghost)}
.q-num-badge{width:30px;height:30px;display:flex;align-items:center;justify-content:center;font-family:'Space Grotesk',sans-serif;font-size:12px;font-weight:700;flex-shrink:0;color:#fff}
.q-card.correct  .q-num-badge{background:var(--green)}
.q-card.incorrect .q-num-badge{background:var(--red)}
.q-card.skipped  .q-num-badge{background:var(--ink-ghost)}
.q-card-meta{flex:1;min-width:0}
.q-card-text{font-size:14px;font-weight:500;color:var(--ink);margin-bottom:3px;line-height:1.45}
.q-card-cat{font-family:'Space Grotesk',sans-serif;font-size:10px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--ink-ghost)}
.q-result-icon{font-size:18px;flex-shrink:0}

.q-card-body{padding:14px 18px}

.answer-row{display:flex;gap:10px;margin-bottom:6px;font-size:13.5px;align-items:flex-start}
.answer-label{font-family:'Space Grotesk',sans-serif;font-size:10px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;min-width:100px;color:var(--ink-ghost);flex-shrink:0;padding-top:2px}
.answer-val{color:var(--ink)}
.answer-val.correct-ans{color:var(--green);font-weight:600}
.answer-val.wrong-ans{color:var(--red);text-decoration:line-through}

.opt-list{display:flex;flex-direction:column;gap:4px;margin-bottom:10px}
.opt-item{display:flex;align-items:center;gap:8px;padding:7px 12px;font-size:13.5px;border:1px solid transparent}
.opt-item.correct{background:var(--green-light);border-color:#a8d8c9;color:var(--green);font-weight:500}
.opt-item.user-wrong{background:var(--red-light);border-color:#f0c4be;color:var(--red)}
.opt-item.neutral{background:var(--bg);color:var(--ink-faint);border-color:var(--rule)}
.opt-item.user-correct{background:var(--green-light);border-color:#a8d8c9;color:var(--green);font-weight:600}
.opt-badge{font-family:'Space Grotesk',sans-serif;font-size:10px;font-weight:600;letter-spacing:.06em;padding:2px 8px;flex-shrink:0}
.badge-correct{background:var(--green);color:#fff}
.badge-wrong{background:var(--red);color:#fff}
.badge-your{background:var(--ink);color:#fff}

.explanation{background:var(--bg);border-left:3px solid var(--ink);padding:10px 14px;font-size:13px;color:var(--ink);line-height:1.6;margin-top:8px}
.explanation strong{display:block;font-family:'Space Grotesk',sans-serif;font-size:10px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-ghost);margin-bottom:4px}

.q-image{margin-bottom:12px}
.q-image img{max-width:100%;max-height:220px;border:1px solid var(--rule)}

.error-card{background:var(--surface);border:1px solid var(--red);padding:40px;text-align:center;max-width:540px;margin:60px auto}
.error-title{font-family:'Space Grotesk',sans-serif;font-size:20px;font-weight:500;color:var(--red);margin-bottom:8px}
.error-msg{font-size:14px;color:var(--ink-faint);line-height:1.7}

.btn-back{display:inline-block;margin-top:20px;padding:10px 24px;background:var(--ink);color:#fff;border:none;font-family:'Space Grotesk',sans-serif;font-size:11px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;text-decoration:none;cursor:pointer}
.btn-back:hover{background:var(--ink-mid)}

@media(max-width:640px){
  .result-stats{grid-template-columns:repeat(2,1fr)}
  .result-score{font-size:56px}
}
</style>
</head>
<body>

<?php if (!$embed): ?>
<header class="header">
  <div class="logo">BIMAssess</div>
  <a href="javascript:void(0)" class="btn-back-admin" onclick="window.opener ? window.close() : (document.referrer ? history.back() : (window.location.href='index.html'))">&#8592; Back to Admin</a>
</header>
<?php endif; ?>

<div class="page">

<?php if ($errorMsg): ?>
  <div class="error-card">
    <div class="error-title">⚠ Error loading result</div>
    <div class="error-msg"><?= htmlspecialchars($errorMsg) ?></div>
    <a href="javascript:history.back()" class="btn-back">Go Back</a>
  </div>

<?php else:
  $passed    = (int)$attempt['passed'];
  $score     = (int)$attempt['score'];
  $correct   = (int)$attempt['correct_count'];
  $total     = (int)$attempt['total_questions'];
  $pass_mark = (int)$attempt['pass_mark'];
  $duration  = (int)$attempt['duration_seconds'];
  $cert_id   = $attempt['certificate_id'];

  $passClass = $passed ? 'pass' : 'fail';
  $passLabel = $passed ? 'Passed' : 'Failed';
  $passIcon  = $passed ? '✓' : '✗';

  $skipped_count = count(array_filter($questions, fn($q) => (int)$q['skipped']));
  $flagged_count = count(array_filter($questions, fn($q) => (int)$q['flagged']));
?>

<!-- SCORE HERO -->
<div class="result-hero <?= $passClass ?>">
  <div class="result-badge <?= $passClass ?>"><?= $passIcon ?> <?= $passLabel ?></div>
  <div class="result-score <?= $passClass ?>"><?= $score ?>%</div>
  <div class="result-score-sub"><?= $correct ?> correct out of <?= $total ?> question<?= $total !== 1 ? 's' : '' ?> &nbsp;·&nbsp; Pass mark: <?= $pass_mark ?>%</div>
  <div class="result-test-title"><?= htmlspecialchars($attempt['test_title']) ?></div>
  <div class="result-taker">
    <?= htmlspecialchars($attempt['name'] ?: 'Anonymous') ?>
    <?php if ($attempt['email']): ?>
      &nbsp;·&nbsp; <?= htmlspecialchars($attempt['email']) ?>
    <?php endif; ?>
    <?php if ($attempt['company_name']): ?>
      &nbsp;·&nbsp; <?= htmlspecialchars($attempt['company_name']) ?>
    <?php endif; ?>
  </div>

  <div class="result-stats">
    <div class="stat-card">
      <div class="stat-val"><?= $correct ?></div>
      <div class="stat-lbl">Correct</div>
    </div>
    <div class="stat-card">
      <div class="stat-val"><?= $total - $correct - $skipped_count ?></div>
      <div class="stat-lbl">Incorrect</div>
    </div>
    <div class="stat-card">
      <div class="stat-val"><?= $skipped_count ?></div>
      <div class="stat-lbl">Skipped</div>
    </div>
    <div class="stat-card">
      <div class="stat-val"><?= $duration > 0 ? htmlspecialchars(format_duration($duration)) : '—' ?></div>
      <div class="stat-lbl">Time Taken</div>
    </div>
  </div>
</div>

<?php if ($cert_id): ?>
<div class="cert-box">
  <div class="cert-icon">🏅</div>
  <div class="cert-text">
    <h3>Certificate of Achievement</h3>
    <p>A certificate has been issued for this result. Certificate ID:</p>
    <div class="cert-id"><?= htmlspecialchars($cert_id) ?></div>
  </div>
</div>
<?php endif; ?>

<!-- PER-QUESTION REVIEW -->
<?php if (!empty($questions)): ?>
<div class="section-title">Question Review</div>

<?php foreach ($questions as $qi => $qa):
  $isCorrect = (int)$qa['is_correct'];
  $isSkipped = (int)$qa['skipped'];
  $cardClass = $isSkipped ? 'skipped' : ($isCorrect ? 'correct' : 'incorrect');
  $icon      = $isSkipped ? '—' : ($isCorrect ? '✓' : '✗');
  $type      = $qa['question_type'];
  $opts      = $qa['options'] ?? [];
  $userAns   = $qa['answer'];
?>
<div class="q-card <?= $cardClass ?>">
  <div class="q-card-header">
    <div class="q-num-badge"><?= $qi + 1 ?></div>
    <div class="q-card-meta">
      <?php if (!empty($qa['image_url'])): ?>
        <div class="q-image"><img src="<?= htmlspecialchars($qa['image_url']) ?>" alt="Question image"></div>
      <?php endif; ?>
      <div class="q-card-text"><?= htmlspecialchars($qa['question_text']) ?></div>
      <?php if ($qa['category_name']): ?>
        <div class="q-card-cat"><?= htmlspecialchars($qa['category_name']) ?><?= $qa['subcategory_name'] ? ' › ' . htmlspecialchars($qa['subcategory_name']) : '' ?></div>
      <?php endif; ?>
    </div>
    <div class="q-result-icon"><?= $icon ?></div>
  </div>

  <div class="q-card-body">
  <?php if ($isSkipped): ?>
    <div class="answer-row">
      <span class="answer-label">Status:</span>
      <span class="answer-val" style="color:var(--slate)">Skipped</span>
    </div>

  <?php elseif ($type === 'multiple' || $type === 'truefalse'): ?>
    <?php
      $userOptId  = (int)$userAns;
      $correctOpt = null;
      foreach ($opts as $o) { if ((int)$o['is_correct']) { $correctOpt = $o; break; } }
    ?>
    <div class="opt-list">
      <?php foreach ($opts as $o):
        $isOptCorrect = (int)$o['is_correct'];
        $isUserPick   = (int)$o['id'] === $userOptId;
        if ($isOptCorrect && $isUserPick)       $cls = 'user-correct';
        elseif ($isOptCorrect)                  $cls = 'correct';
        elseif ($isUserPick && !$isOptCorrect)  $cls = 'user-wrong';
        else                                    $cls = 'neutral';
      ?>
        <div class="opt-item <?= $cls ?>">
          <?php if ($isUserPick && $isOptCorrect): ?><span class="opt-badge badge-correct">✓ Your answer</span>
          <?php elseif ($isUserPick && !$isOptCorrect): ?><span class="opt-badge badge-wrong">✗ Your answer</span>
          <?php elseif ($isOptCorrect): ?><span class="opt-badge badge-correct">Correct</span>
          <?php endif; ?>
          <?= htmlspecialchars($o['text']) ?>
        </div>
      <?php endforeach; ?>
    </div>

  <?php elseif ($type === 'multi'): ?>
    <?php
      $correctIds = array_map('intval', array_column(array_filter($opts, fn($o)=>$o['is_correct']), 'id'));
      $userIds    = array_filter(array_map('intval', explode(',', (string)$userAns)));
    ?>
    <div class="opt-list">
      <?php foreach ($opts as $o):
        $isOptCorrect = (int)$o['is_correct'];
        $isUserPick   = in_array((int)$o['id'], $userIds);
        if ($isOptCorrect && $isUserPick)       $cls = 'user-correct';
        elseif ($isOptCorrect)                  $cls = 'correct';
        elseif ($isUserPick && !$isOptCorrect)  $cls = 'user-wrong';
        else                                    $cls = 'neutral';
      ?>
        <div class="opt-item <?= $cls ?>">
          <?php if ($isUserPick && $isOptCorrect): ?><span class="opt-badge badge-correct">✓ Selected</span>
          <?php elseif ($isUserPick && !$isOptCorrect): ?><span class="opt-badge badge-wrong">✗ Selected</span>
          <?php elseif ($isOptCorrect): ?><span class="opt-badge badge-correct">Required</span>
          <?php endif; ?>
          <?= htmlspecialchars($o['text']) ?>
        </div>
      <?php endforeach; ?>
    </div>

  <?php elseif ($type === 'order'): ?>
    <?php
      $userIds   = array_filter(array_map('intval', explode(',', (string)$userAns)));
      $optMap    = array_column($opts, null, 'id');
      $correctOrder = array_map('intval', array_column($opts, 'id')); // already sorted by sort_order
    ?>
    <div class="answer-row">
      <span class="answer-label">Your order:</span>
      <span class="answer-val <?= $isCorrect ? 'correct-ans' : 'wrong-ans' ?>">
        <?= implode(' → ', array_map(fn($id) => htmlspecialchars($optMap[$id]['text'] ?? "?($id)"), $userIds)) ?>
      </span>
    </div>
    <?php if (!$isCorrect): ?>
    <div class="answer-row">
      <span class="answer-label">Correct order:</span>
      <span class="answer-val correct-ans">
        <?= implode(' → ', array_map(fn($id) => htmlspecialchars($optMap[$id]['text'] ?? "?($id)"), $correctOrder)) ?>
      </span>
    </div>
    <?php endif; ?>

  <?php elseif ($type === 'short' || $type === 'filltext'): ?>
    <?php
      $correctText = '';
      foreach ($opts as $o) { if ((int)$o['is_correct']) { $correctText = $o['text']; break; } }
    ?>
    <div class="answer-row">
      <span class="answer-label">Your answer:</span>
      <span class="answer-val <?= $isCorrect ? 'correct-ans' : 'wrong-ans' ?>"><?= htmlspecialchars((string)$userAns) ?: '<em>blank</em>' ?></span>
    </div>
    <?php if (!$isCorrect): ?>
    <div class="answer-row">
      <span class="answer-label">Correct answer:</span>
      <span class="answer-val correct-ans"><?= htmlspecialchars($correctText) ?></span>
    </div>
    <?php endif; ?>

  <?php elseif ($type === 'fillnumber'): ?>
    <?php
      $rangeText = !empty($opts) ? $opts[0]['text'] : '';
      $parts = explode('|', $rangeText);
    ?>
    <div class="answer-row">
      <span class="answer-label">Your answer:</span>
      <span class="answer-val <?= $isCorrect ? 'correct-ans' : 'wrong-ans' ?>"><?= htmlspecialchars((string)$userAns) ?: '<em>blank</em>' ?></span>
    </div>
    <div class="answer-row">
      <span class="answer-label">Accepted range:</span>
      <span class="answer-val correct-ans">
        <?= count($parts) === 2 ? htmlspecialchars(trim($parts[0])) . ' – ' . htmlspecialchars(trim($parts[1])) : htmlspecialchars($rangeText) ?>
      </span>
    </div>
  <?php endif; ?>

  <?php if (!empty($qa['explanation'])): ?>
    <div class="explanation">
      <strong>Explanation</strong>
      <?= htmlspecialchars($qa['explanation']) ?>
    </div>
  <?php endif; ?>
  </div><!-- /q-card-body -->
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php endif; ?>
</div><!-- /page -->
</body>
</html>
