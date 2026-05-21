<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/helpers.php';

$action = $_REQUEST['action'] ?? $_GET['action'] ?? 'check_lockout';
$b      = body();

// ── REGISTER / UPSERT USER ─────────────────────────────────────
// POST /api/users.php?action=register
// Body: { "email": "...", "name": "..." }
// Creates the user if they don't exist; updates name if they do.
// Returns { ok: true, data: { user_id: N, created: bool } }
if ($action === 'register') {
    $email = strtolower(trim($b['email'] ?? ''));
    $name  = trim($b['name'] ?? '');

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_err('A valid email is required');
    }

    $stmt = db()->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $existing_id = $stmt->fetchColumn();

    if ($existing_id) {
        if ($name) {
            db()->prepare("UPDATE users SET name = ? WHERE id = ?")
                ->execute([$name, $existing_id]);
        }
        json_ok(['user_id' => (int)$existing_id, 'created' => false]);
    }

    db()->prepare("INSERT INTO users (email, name) VALUES (?, ?)")
        ->execute([$email, $name ?: $email]);

    json_ok(['user_id' => (int)db()->lastInsertId(), 'created' => true]);
}

// ── CHECK LOCKOUT ─────────────────────────────────────────────
// GET /api/users.php?action=check_lockout&email=X&test_id=Y
if ($action === 'check_lockout') {
    $email   = trim($_GET['email']   ?? $b['email']   ?? '');
    $test_id = (int)($_GET['test_id'] ?? $b['test_id'] ?? 0);

    if (!$email || !$test_id) json_err('email and test_id required');

    $stmt = db()->prepare("
        SELECT l.*, a.score, t.pass_mark, t.resit_lockout
        FROM resit_lockouts l
        JOIN tests t ON t.id = l.test_id
        LEFT JOIN attempts a ON a.id = l.attempt_id
        WHERE l.email = ? AND l.test_id = ?
        LIMIT 1
    ");
    $stmt->execute([$email, $test_id]);
    $row = $stmt->fetch();

    if (!$row) {
        json_ok(['locked' => false]);
    }

    $locked_until = strtotime($row['locked_until']);
    $now          = time();

    if ($locked_until <= $now) {
        // Lockout has expired — remove it
        db()->prepare("DELETE FROM resit_lockouts WHERE email = ? AND test_id = ?")
            ->execute([$email, $test_id]);
        json_ok(['locked' => false]);
    }

    $remaining_secs = $locked_until - $now;
    $hours          = floor($remaining_secs / 3600);
    $mins           = floor(($remaining_secs % 3600) / 60);

    if ($hours >= 24) {
        $days = floor($hours / 24);
        $h    = $hours % 24;
        $msg  = "Locked for {$days}d {$h}h {$mins}m";
    } else {
        $msg = "Locked for {$hours}h {$mins}m";
    }

    json_ok([
        'locked'       => true,
        'locked_until' => $locked_until,
        'message'      => $msg,
        'last_score'   => $row['score'] ?? null,
        'pass_mark'    => $row['pass_mark'],
        'lockout_type' => $row['resit_lockout'],
    ]);
}

// ── CREATE LOCKOUT ────────────────────────────────────────────
// Called automatically by attempts.php on failed submission
if ($action === 'create_lockout') {
    $email      = trim($b['email']      ?? '');
    $test_id    = (int)($b['test_id']   ?? 0);
    $attempt_id = (int)($b['attempt_id'] ?? 0);
    $lockout    = $b['lockout_type']    ?? 'none';

    if (!$email || !$test_id || !$attempt_id || $lockout === 'none') {
        json_ok(['created' => false, 'reason' => 'lockout not required']);
    }

    $until = match($lockout) {
        '48hours' => date('Y-m-d H:i:s', strtotime('+48 hours')),
        '1week'   => date('Y-m-d H:i:s', strtotime('+1 week')),
        default   => null,
    };

    if (!$until) json_ok(['created' => false]);

    db()->prepare("
        INSERT INTO resit_lockouts (email, test_id, attempt_id, locked_until)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
          attempt_id   = VALUES(attempt_id),
          locked_until = VALUES(locked_until),
          created_at   = NOW()
    ")->execute([$email, $test_id, $attempt_id, $until]);

    json_ok(['created' => true, 'locked_until' => $until]);
}

// ── DELETE LOCKOUT (admin) ────────────────────────────────────
if ($action === 'delete_lockout') {
    $email   = trim($b['email']   ?? '');
    $test_id = (int)($b['test_id'] ?? 0);
    if (!$email || !$test_id) json_err('email and test_id required');
    db()->prepare("DELETE FROM resit_lockouts WHERE email = ? AND test_id = ?")
        ->execute([$email, $test_id]);
    json_ok();
}

// ── LIST LOCKOUTS (admin) ─────────────────────────────────────
if ($action === 'list') {
    $rows = db()->query("
        SELECT l.*, t.title AS test_title
        FROM resit_lockouts l
        JOIN tests t ON t.id = l.test_id
        ORDER BY l.created_at DESC
    ")->fetchAll();
    json_ok($rows);
}

json_err('Unknown action: ' . htmlspecialchars($action));
