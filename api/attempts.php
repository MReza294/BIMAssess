<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/helpers.php';

$action = $_REQUEST['action'] ?? 'list';
$b = body();

// ── Check if user can take a test (lockout check) ───────────
if ($action === 'check_eligibility') {
    $test_id = (int)($_GET['test_id'] ?? 0);
    $email   = trim($_GET['email'] ?? '');
    $user_id = !empty($_GET['user_id']) ? (int)$_GET['user_id'] : null;
    if (!$test_id) json_err('Test ID required');
    json_ok(can_take_test($test_id, $user_id, $email ?: null));
}

// ── Start an attempt (creates in_progress record) ───────────
if ($action === 'start') {
    $test_id  = (int)($b['test_id'] ?? 0);
    $token    = trim($b['token'] ?? '');
    $name     = trim($b['name']  ?? 'Anonymous');
    $email    = trim($b['email'] ?? '');

    if (!$test_id) json_err('Test ID required');

    $company_id = null;
    $share_token_id = null;
    $issue_cert = 1;

    // If using a share token, validate it
    if ($token) {
        $tk = validate_share_token($token);
        if (!$tk) json_err('Invalid or expired share link', 403);
        if ((int)$tk['test_id'] !== $test_id) json_err('Token test mismatch', 403);
        $company_id = $tk['company_id'] ? (int)$tk['company_id'] : null;
        $share_token_id = (int)$tk['id'];
        $issue_cert = (int)$tk['issue_certificate'];
    }

    // Create or find user
    $user_id = null;
    if ($email) {
        $user_id = find_or_create_user($email, $name ?: $email, $company_id);
    }

    // Check eligibility
    $elig = can_take_test($test_id, $user_id, $email ?: null);
    if (!$elig['allowed']) {
        json_err($elig['reason'] ?? 'Not allowed to take this test', 403);
    }

    // Create attempt
    db()->prepare("
        INSERT INTO attempts (test_id, user_id, company_id, share_token_id, name, email, status)
        VALUES (?,?,?,?,?,?, 'in_progress')
    ")->execute([$test_id, $user_id, $company_id, $share_token_id, $name, $email]);

    $attempt_id = (int)db()->lastInsertId();

    // Increment token use
    if ($share_token_id) bump_token_use($share_token_id);

    json_ok(['attempt_id' => $attempt_id, 'issue_certificate' => $issue_cert]);
}

// ── LIST attempts ────────────────────────────────────────────
if ($action === 'list') {
    $where  = ['a.status = "completed"'];
    $params = [];

    if ($tid = ($_GET['test_id'] ?? null))    { $where[] = 'a.test_id = ?';    $params[] = (int)$tid; }
    if ($cid = ($_GET['company_id'] ?? null)) { $where[] = 'a.company_id = ?'; $params[] = (int)$cid; }
    if ($uid = ($_GET['user_id'] ?? null))    { $where[] = 'a.user_id = ?';    $params[] = (int)$uid; }
    if ($em  = ($_GET['email'] ?? null))      { $where[] = 'a.email = ?';      $params[] = $em; }
    if ($q   = ($_GET['search'] ?? null))     { $where[] = '(a.name LIKE ? OR a.email LIKE ?)';
                                                 $params[] = "%$q%"; $params[] = "%$q%"; }

    $page  = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? 50);
    $offset = ($page - 1) * $limit;
    $whereSQL = implode(' AND ', $where);

    $cStmt = db()->prepare("SELECT COUNT(*) FROM attempts a WHERE $whereSQL");
    $cStmt->execute($params);
    $total = (int)$cStmt->fetchColumn();

    $stmt = db()->prepare("
        SELECT a.*, t.title AS test_title, t.pass_mark, c.name AS company_name
        FROM attempts a
        JOIN tests t ON t.id = a.test_id
        LEFT JOIN companies c ON c.id = a.company_id
        WHERE $whereSQL
        ORDER BY a.started_at DESC
        LIMIT $limit OFFSET $offset
    ");
    $stmt->execute($params);
    json_ok(['attempts' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => (int)ceil($total/$limit)]);
}

// ── GET detailed attempt (for per-question review report) ───
if ($action === 'get') {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) json_err('ID required');

    $stmt = db()->prepare("
        SELECT a.*, t.title AS test_title, t.pass_mark, t.time_limit,
               c.name AS company_name
        FROM attempts a
        JOIN tests t ON t.id = a.test_id
        LEFT JOIN companies c ON c.id = a.company_id
        WHERE a.id = ?
    ");
    $stmt->execute([$id]);
    $attempt = $stmt->fetch();
    if (!$attempt) json_err('Not found', 404);

    // Per-question detail with options + correctness
    $qStmt = db()->prepare("
        SELECT aa.*, q.text AS question_text, q.type AS question_type, q.explanation,
               cat.name AS category_name, sub.name AS subcategory_name
        FROM attempt_answers aa
        JOIN questions q ON q.id = aa.question_id
        LEFT JOIN categories cat ON cat.id = q.category_id
        LEFT JOIN subcategories sub ON sub.id = q.subcategory_id
        WHERE aa.attempt_id = ?
        ORDER BY aa.id
    ");
    $qStmt->execute([$id]);
    $questions = $qStmt->fetchAll();

    // Attach options for each question
    $oStmt = db()->prepare("SELECT * FROM options WHERE question_id = ? ORDER BY sort_order");
    foreach ($questions as &$q) {
        $oStmt->execute([$q['question_id']]);
        $q['options'] = $oStmt->fetchAll();
    }

    $attempt['questions'] = $questions;
    json_ok($attempt);
}

// ── SUBMIT attempt ───────────────────────────────────────────
if ($action === 'submit') {
    $attempt_id = (int)($b['attempt_id'] ?? 0);
    $test_id    = (int)($b['test_id'] ?? 0);
    $answers    = $b['answers']  ?? [];
    $duration   = (int)($b['duration'] ?? 0);
    $name       = trim($b['name']  ?? 'Anonymous');
    $email      = trim($b['email'] ?? '');

    if (!$test_id) json_err('test_id required');

    $pdo = db();

    // If no attempt_id (e.g. admin inline preview), create one on the fly
    if (!$attempt_id) {
        $user_id = null;
        if ($email) $user_id = find_or_create_user($email, $name ?: $email, null);
        $pdo->prepare("
            INSERT INTO attempts (test_id, user_id, name, email, status)
            VALUES (?,?,?,?, 'in_progress')
        ")->execute([$test_id, $user_id, $name, $email]);
        $attempt_id = (int)$pdo->lastInsertId();
    }

    // Verify attempt exists and is in progress
    $stmt = $pdo->prepare("SELECT * FROM attempts WHERE id = ?");
    $stmt->execute([$attempt_id]);
    $attempt = $stmt->fetch();
    if (!$attempt) json_err('Attempt not found', 404);

    // Fetch all questions for grading
    $qStmt = $pdo->prepare("
        SELECT q.*
        FROM test_questions tq
        JOIN questions q ON q.id = tq.question_id
        WHERE tq.test_id = ?
    ");
    $qStmt->execute([$test_id]);
    $questions = $qStmt->fetchAll();
    $qMap = [];
    foreach ($questions as $q) $qMap[$q['id']] = $q;

    $oStmt = $pdo->prepare("SELECT * FROM options WHERE question_id = ? ORDER BY sort_order");

    // Clear any existing answers for this attempt (if resubmit)
    $pdo->prepare("DELETE FROM attempt_answers WHERE attempt_id = ?")->execute([$attempt_id]);

    // Grade each answer
    $correct = 0;
    $aaStmt = $pdo->prepare("
        INSERT INTO attempt_answers (attempt_id, question_id, answer, is_correct, duration_seconds, skipped, flagged)
        VALUES (?,?,?,?,?,?,?)
    ");

    foreach ($answers as $ans) {
        $qid      = (int)($ans['question_id'] ?? 0);
        $userAns  = $ans['answer']  ?? null;
        $qDur     = (int)($ans['duration'] ?? 0);
        $skipped  = !empty($ans['skipped'])  ? 1 : 0;
        $flagged  = !empty($ans['flagged']) ? 1 : 0;
        if (!isset($qMap[$qid])) continue;

        $q = $qMap[$qid];
        $oStmt->execute([$qid]);
        $opts = $oStmt->fetchAll();

        $isCorrect = false;
        if ($skipped || $userAns === null || $userAns === '') {
            $isCorrect = false;
        } elseif ($q['type'] === 'short' || $q['type'] === 'filltext') {
            // Case-insensitive text match against stored correct answer
            foreach ($opts as $o) {
                if ($o['is_correct'] && strtolower(trim((string)$userAns)) === strtolower(trim($o['text']))) {
                    $isCorrect = true; break;
                }
            }
        } elseif ($q['type'] === 'fillnumber') {
            // Option text is stored as "min|max"
            $rangeOpt = !empty($opts) ? $opts[0]['text'] : '';
            $parts = explode('|', $rangeOpt);
            if (count($parts) === 2 && is_numeric(trim($parts[0])) && is_numeric(trim($parts[1]))) {
                $min = (float)trim($parts[0]);
                $max = (float)trim($parts[1]);
                $num = (float)trim((string)$userAns);
                $isCorrect = ($num >= $min && $num <= $max);
            }
        } elseif ($q['type'] === 'order') {
            // User submits comma-separated option IDs in their chosen order.
            // Correct order = options sorted by sort_order ASC (already in $opts).
            $correctOrder = array_map('intval', array_column($opts, 'id'));
            $userOrder    = array_filter(array_map('intval', explode(',', (string)$userAns)));
            $isCorrect = ($correctOrder === array_values($userOrder));
        } elseif ($q['type'] === 'multi') {
            $correctIds = array_map('intval', array_column(array_filter($opts, fn($o)=>$o['is_correct']), 'id'));
            sort($correctIds);
            $userIds = is_array($userAns)
                ? array_map('intval', $userAns)
                : array_filter(array_map('intval', explode(',', (string)$userAns)));
            $userIds = array_values($userIds);
            sort($userIds);
            $isCorrect = ($correctIds === $userIds);
        } else {
            // multiple / truefalse: single correct option ID
            $correctOpt = array_values(array_filter($opts, fn($o)=>$o['is_correct']));
            $isCorrect = !empty($correctOpt) && (int)$userAns === (int)$correctOpt[0]['id'];
        }

        if ($isCorrect) $correct++;
        $aaStmt->execute([
            $attempt_id, $qid,
            is_array($userAns) ? implode(',', $userAns) : (string)$userAns,
            (int)$isCorrect, $qDur, $skipped, $flagged,
        ]);
    }

    $total = count($questions);
    $score = $total > 0 ? (int)round(($correct/$total)*100) : 0;

    // Get test pass mark + cert settings
    $tStmt = $pdo->prepare("SELECT pass_mark, issue_certificate FROM tests WHERE id = ?");
    $tStmt->execute([$test_id]);
    $test = $tStmt->fetch();
    $passed = $score >= (int)$test['pass_mark'] ? 1 : 0;
    $cert_id = null;

    // Generate certificate ID if passed and test issues certificates
    if ($passed && !empty($test['issue_certificate'])) {
        $cert_id = generate_certificate_id();
    }

    // Mark attempt completed
    $pdo->prepare("
        UPDATE attempts
        SET status='completed', score=?, correct_count=?, total_questions=?,
            passed=?, certificate_id=?, duration_seconds=?, finished_at=NOW()
        WHERE id=?
    ")->execute([$score, $correct, $total, $passed, $cert_id, $duration, $attempt_id]);

    // Increment quota_used on the company if this attempt is linked to one
    if (!empty($attempt['company_id'])) {
        try {
            $pdo->prepare("UPDATE companies SET quota_used = quota_used + 1 WHERE id = ?")
                ->execute([$attempt['company_id']]);
        } catch (Exception $e) { /* quota column may not exist — silently skip */ }
    }

    json_ok([
        'attempt_id'     => $attempt_id,
        'score'          => $score,
        'correct'        => $correct,
        'total'          => $total,
        'passed'         => $passed,
        'certificate_id' => $cert_id,
    ]);
}

// ── CERTIFICATE lookup ────────────────────────────────────────
if ($action === 'certificate') {
    $cert = trim($_GET['cert_id'] ?? '');
    if (!$cert) json_err('cert_id required');

    $stmt = db()->prepare("
        SELECT a.*, t.title AS test_title, t.pass_mark,
               u.name AS user_name, u.email AS user_email,
               c.name AS company_name
        FROM attempts a
        JOIN tests t ON t.id = a.test_id
        LEFT JOIN users u ON u.id = a.user_id
        LEFT JOIN companies c ON c.id = a.company_id
        WHERE a.certificate_id = ? AND a.status = 'completed'
    ");
    $stmt->execute([$cert]);
    $row = $stmt->fetch();
    if (!$row) json_err('Certificate not found', 404);
    json_ok($row);
}

// ── DELETE attempt ────────────────────────────────────────────
if ($action === 'delete') {
    $b2 = body() ?: $_POST;
    $id = (int)($b2['id'] ?? $_GET['id'] ?? 0);
    if (!$id) json_err('ID required');
    db()->prepare("DELETE FROM attempt_answers WHERE attempt_id=?")->execute([$id]);
    db()->prepare("DELETE FROM attempts WHERE id=?")->execute([$id]);
    json_ok();
}

json_err('Unknown action');
