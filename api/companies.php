<?php
require_once __DIR__ . '/../includes/config.php';

// ── Global safety net: always return JSON, never raw PHP errors ──
set_exception_handler(function (Throwable $e) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Server error: ' . $e->getMessage()]);
    exit;
});

$action = $_REQUEST['action'] ?? 'list';
// body() reads php://input as JSON; fall back to $_POST for form-encoded requests
$b = body() ?: $_POST;

// ── LIST all companies with stats ────────────────────────────
if ($action === 'list') {
    $search = trim($_GET['search'] ?? '');
    $status = trim($_GET['status'] ?? '');

    $where  = ['1=1'];
    $params = [];
    if ($search) { $where[] = 'c.name LIKE ?'; $params[] = "%$search%"; }
    if ($status) { $where[] = 'c.status = ?';  $params[] = $status; }
    $whereSQL = implode(' AND ', $where);

    $stmt = db()->prepare("
        SELECT
            c.*,
            COUNT(DISTINCT cta.test_id)  AS tests_assigned,
            COUNT(DISTINCT a.id)         AS total_attempts,
            ROUND(AVG(a.score), 1)       AS avg_score
        FROM companies c
        LEFT JOIN company_test_assignments cta ON cta.company_id = c.id
        LEFT JOIN attempts a ON a.company_id = c.id AND a.status = 'completed'
        WHERE $whereSQL
        GROUP BY c.id
        ORDER BY c.name ASC
    ");
    $stmt->execute($params);
    json_ok($stmt->fetchAll());
}

// ── GET single company + assigned tests + recent attempts ────
if ($action === 'get') {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) json_err('ID required');

    $stmt = db()->prepare("SELECT * FROM companies WHERE id = ?");
    $stmt->execute([$id]);
    $company = $stmt->fetch();
    if (!$company) json_err('Not found', 404);

    // Assigned tests
    $stmt = db()->prepare("
        SELECT t.id, t.title, t.status, t.pass_mark,
               cta.assigned_at,
               COUNT(DISTINCT a.id) AS attempt_count,
               ROUND(AVG(a.score), 1) AS avg_score
        FROM company_test_assignments cta
        JOIN tests t ON t.id = cta.test_id
        LEFT JOIN attempts a ON a.test_id = t.id AND a.company_id = ? AND a.status = 'completed'
        WHERE cta.company_id = ?
        GROUP BY t.id, cta.assigned_at
        ORDER BY t.title ASC
    ");
    $stmt->execute([$id, $id]);
    $company['assigned_tests'] = $stmt->fetchAll();

    // Recent attempts
    $stmt = db()->prepare("
        SELECT a.id, a.name, a.email, a.score, a.passed, a.started_at, a.completed_at,
               t.title AS test_title, t.pass_mark
        FROM attempts a
        JOIN tests t ON t.id = a.test_id
        WHERE a.company_id = ? AND a.status = 'completed'
        ORDER BY a.completed_at DESC
        LIMIT 50
    ");
    $stmt->execute([$id]);
    $company['recent_attempts'] = $stmt->fetchAll();

    json_ok($company);
}

// Helper: silently try an UPDATE field, ignore unknown-column errors
function safe_update($sql, $params) {
    try {
        db()->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        db()->prepare($sql)->execute($params);
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        // Only swallow unknown-column errors; re-throw everything else
        if (strpos($msg, '42S22') === false && strpos($msg, 'Unknown column') === false
            && strpos($msg, '1054') === false) {
            throw $e;
        }
    }
}

// ── CREATE company ────────────────────────────────────────────
if ($action === 'create') {
    $name  = trim($b['name'] ?? '');
    if (!$name) json_err('Company name required');

    $contact_name     = trim($b['contact_name']          ?? '');
    $contact_email    = trim($b['contact_email']         ?? '');
    $industry         = trim($b['industry']              ?? '');
    $notes            = trim($b['notes']                 ?? '');
    $quota_total      = (int)($b['quota_total']          ?? 0);
    $status           = in_array($b['status'] ?? '', ['active','inactive']) ? $b['status'] : 'active';
    $subscription_end = trim($b['subscription_end_date'] ?? '') ?: null;

    // Always INSERT with just the guaranteed core columns, then UPDATE the rest
    db()->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    db()->prepare("INSERT INTO companies (name, status) VALUES (?,?)")->execute([$name, $status]);
    $id = (int)db()->lastInsertId();

    safe_update("UPDATE companies SET contact_name=?        WHERE id=?", [$contact_name     ?: null, $id]);
    safe_update("UPDATE companies SET contact_email=?       WHERE id=?", [$contact_email    ?: null, $id]);
    safe_update("UPDATE companies SET industry=?            WHERE id=?", [$industry         ?: null, $id]);
    safe_update("UPDATE companies SET notes=?               WHERE id=?", [$notes            ?: null, $id]);
    safe_update("UPDATE companies SET quota_total=?         WHERE id=?", [$quota_total,              $id]);
    safe_update("UPDATE companies SET subscription_end_date=? WHERE id=?", [$subscription_end,       $id]);

    json_ok(['id' => $id]);
}

// ── UPDATE company ────────────────────────────────────────────
if ($action === 'update') {
    $id = (int)($b['id'] ?? 0);
    if (!$id) json_err('ID required');

    $name             = trim($b['name'] ?? '');
    if (!$name) json_err('Company name required');

    $contact_name     = trim($b['contact_name']          ?? '');
    $contact_email    = trim($b['contact_email']         ?? '');
    $industry         = trim($b['industry']              ?? '');
    $notes            = trim($b['notes']                 ?? '');
    $quota_total      = (int)($b['quota_total']          ?? 0);
    $status           = in_array($b['status'] ?? '', ['active','inactive']) ? $b['status'] : 'active';
    $subscription_end = trim($b['subscription_end_date'] ?? '') ?: null;

    db()->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    db()->prepare("UPDATE companies SET name=?, status=? WHERE id=?")->execute([$name, $status, $id]);

    safe_update("UPDATE companies SET contact_name=?          WHERE id=?", [$contact_name     ?: null, $id]);
    safe_update("UPDATE companies SET contact_email=?         WHERE id=?", [$contact_email    ?: null, $id]);
    safe_update("UPDATE companies SET industry=?              WHERE id=?", [$industry         ?: null, $id]);
    safe_update("UPDATE companies SET notes=?                 WHERE id=?", [$notes            ?: null, $id]);
    safe_update("UPDATE companies SET quota_total=?           WHERE id=?", [$quota_total,              $id]);
    safe_update("UPDATE companies SET subscription_end_date=? WHERE id=?", [$subscription_end,         $id]);

    json_ok();
}

// ── DELETE company ────────────────────────────────────────────
if ($action === 'delete') {
    $id = (int)($b['id'] ?? 0);
    if (!$id) json_err('ID required');

    db()->prepare("UPDATE attempts     SET company_id = NULL WHERE company_id = ?")->execute([$id]);
    db()->prepare("UPDATE users        SET company_id = NULL WHERE company_id = ?")->execute([$id]);
    db()->prepare("UPDATE share_tokens SET company_id = NULL WHERE company_id = ?")->execute([$id]);
    db()->prepare("DELETE FROM companies WHERE id = ?")->execute([$id]);

    json_ok();
}

// ── ASSIGN a test to a company ────────────────────────────────
if ($action === 'assign_test') {
    $company_id = (int)($b['company_id'] ?? 0);
    $test_id    = (int)($b['test_id']    ?? 0);
    if (!$company_id || !$test_id) json_err('company_id and test_id required');

    db()->prepare("
        INSERT IGNORE INTO company_test_assignments (company_id, test_id) VALUES (?, ?)
    ")->execute([$company_id, $test_id]);

    json_ok();
}

// ── UNASSIGN a test from a company ───────────────────────────
if ($action === 'unassign_test') {
    $company_id = (int)($b['company_id'] ?? 0);
    $test_id    = (int)($b['test_id']    ?? 0);
    if (!$company_id || !$test_id) json_err('company_id and test_id required');

    db()->prepare("
        DELETE FROM company_test_assignments WHERE company_id = ? AND test_id = ?
    ")->execute([$company_id, $test_id]);

    json_ok();
}

// ── RESET quota ───────────────────────────────────────────────
if ($action === 'reset_quota') {
    $id = (int)($b['id'] ?? 0);
    if (!$id) json_err('ID required');
    db()->prepare("UPDATE companies SET quota_used = 0 WHERE id = ?")->execute([$id]);
    json_ok();
}

json_err('Unknown action: ' . htmlspecialchars($action));
