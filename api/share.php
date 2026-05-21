<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/helpers.php';

// Always return JSON, never raw PHP errors
set_exception_handler(function (Throwable $e) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Server error: ' . $e->getMessage()]);
    exit;
});

db()->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$action = $_REQUEST['action'] ?? 'list';
$b = body() ?: $_POST;

// ── Create a share token ────────────────────────────────────
if ($action === 'create') {
    $test_id    = (int)($b['test_id'] ?? 0);
    $company_id   = !empty($b['company_id']) ? (int)$b['company_id'] : null;
    $email        = trim($b['issued_to_email'] ?? '');
    $label        = trim($b['label'] ?? $b['issued_to_name'] ?? '');
    $max_uses     = (int)($b['max_uses'] ?? 0);
    $expires_days = (int)($b['expires_in'] ?? $b['expires_days'] ?? 0);
    $issue_cert   = (int)($b['issue_certificate'] ?? 1);

    if (!$test_id) json_err('Test ID required');

    // Validate test exists
    $stmt = db()->prepare("SELECT id FROM tests WHERE id = ?");
    $stmt->execute([$test_id]);
    if (!$stmt->fetchColumn()) json_err('Test not found', 404);

    $token = generate_token(32);
    $expires = $expires_days > 0 ? date('Y-m-d H:i:s', strtotime("+{$expires_days} days")) : null;

    db()->prepare("
        INSERT INTO share_tokens (token, test_id, company_id, issued_to_email, label, max_uses, expires_at, issue_certificate)
        VALUES (?,?,?,?,?,?,?,?)
    ")->execute([$token, $test_id, $company_id, $email ?: null, $label ?: null, $max_uses, $expires, $issue_cert]);

    $id = (int)db()->lastInsertId();

    // Build shareable URL (relative to app root)
    $base = rtrim(APP_URL, '/');
    json_ok([
        'id'    => $id,
        'token' => $token,
        'url'   => "$base/take.php?token=$token",
        'embed' => "$base/take.php?token=$token&embed=1",
        'iframe_code' => '<iframe src="' . $base . '/take.php?token=' . $token . '&embed=1" width="100%" height="700" style="border:none"></iframe>',
        'expires_at' => $expires,
    ]);
}

// ── List all share tokens (optionally filtered) ─────────────
if ($action === 'list') {
    $test_id    = !empty($_GET['test_id'])    ? (int)$_GET['test_id']    : null;
    $company_id = !empty($_GET['company_id']) ? (int)$_GET['company_id'] : null;

    $where  = ['1=1'];
    $params = [];
    if ($test_id)    { $where[] = 'st.test_id = ?';    $params[] = $test_id;    }
    if ($company_id) { $where[] = 'st.company_id = ?'; $params[] = $company_id; }
    $whereSQL = implode(' AND ', $where);

    $stmt = db()->prepare("
        SELECT st.*, t.title AS test_title, c.name AS company_name
        FROM share_tokens st
        JOIN tests t ON t.id = st.test_id
        LEFT JOIN companies c ON c.id = st.company_id
        WHERE $whereSQL
        ORDER BY st.created_at DESC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $base = rtrim(APP_URL, '/');
    foreach ($rows as &$r) {
        $r['url']   = "$base/take.php?token={$r['token']}";
        $r['embed'] = "$base/take.php?token={$r['token']}&embed=1";
    }
    json_ok($rows);
}

// ── Delete a share token ────────────────────────────────────
if ($action === 'delete') {
    $id = (int)($b['id'] ?? 0);
    if (!$id) json_err('ID required');
    db()->prepare("DELETE FROM share_tokens WHERE id = ?")->execute([$id]);
    json_ok();
}

json_err('Unknown action: ' . htmlspecialchars($action));