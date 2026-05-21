<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/helpers.php';

// Clear the JSON content-type from config.php
while (ob_get_level()) ob_end_clean();
header_remove('Content-Type');

$test_id    = (int)($_GET['test_id'] ?? 0);
$company_id = (int)($_GET['company_id'] ?? 0);
$search     = trim($_GET['search'] ?? '');

$where  = ["a.status = 'completed'"];
$params = [];
if ($test_id)    { $where[] = 'a.test_id = ?';    $params[] = $test_id; }
if ($company_id) { $where[] = 'a.company_id = ?'; $params[] = $company_id; }
if ($search)     { $where[] = '(a.name LIKE ? OR a.email LIKE ?)';
                    $params[] = "%$search%"; $params[] = "%$search%"; }
$whereSQL = implode(' AND ', $where);

$stmt = db()->prepare("
    SELECT a.*, t.title AS test_title, c.name AS company_name
    FROM attempts a
    JOIN tests t ON t.id = a.test_id
    LEFT JOIN companies c ON c.id = a.company_id
    WHERE $whereSQL
    ORDER BY a.started_at DESC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="testforge_reports_' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fputcsv($out, ['Name','Email','Test','Company','Date','Duration','Score','Result','Certificate ID']);
foreach ($rows as $r) {
    fputcsv($out, [
        $r['name'], $r['email'], $r['test_title'],
        $r['company_name'] ?: 'Individual',
        date('Y-m-d H:i', strtotime($r['started_at'])),
        format_duration((int)$r['duration']),
        $r['score'] . '%',
        $r['passed'] ? 'Pass' : 'Fail',
        $r['certificate_id'] ?: '',
    ]);
}
fclose($out);
