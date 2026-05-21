<?php
require_once __DIR__ . '/../includes/config.php';

$action = $_REQUEST['action'] ?? $_GET['action'] ?? 'list';


// ── LIST tests ────────────────────────────────────────────────
if ($action === 'list') {
    $tests = db()->query("
        SELECT t.*,
               COUNT(DISTINCT tq.question_id) AS question_count,
               COUNT(DISTINCT a.id)            AS attempt_count
        FROM tests t
        LEFT JOIN test_questions tq ON tq.test_id=t.id
        LEFT JOIN attempts       a  ON a.test_id=t.id
        GROUP BY t.id
        ORDER BY t.id DESC
    ")->fetchAll();
    json_ok($tests);
}

// ── GET single test with questions ───────────────────────────
if ($action === 'get') {
    $id = (int)param('id');
    if (!$id) json_err('ID required');

    $stmt = db()->prepare("SELECT * FROM tests WHERE id=?");
    $stmt->execute([$id]);
    $test = $stmt->fetch();
    if (!$test) json_err('Not found',404);

    // fetch questions for this test
    $qStmt = db()->prepare("
        SELECT q.*, c.name AS category_name, s.name AS subcategory_name,
               tq.sort_order
        FROM test_questions tq
        JOIN questions q ON q.id=tq.question_id
        LEFT JOIN categories    c ON c.id=q.category_id
        LEFT JOIN subcategories s ON s.id=q.subcategory_id
        WHERE tq.test_id=?
        ORDER BY tq.sort_order
    ");
    $qStmt->execute([$id]);
    $questions = $qStmt->fetchAll();

    $oStmt = db()->prepare("SELECT * FROM options WHERE question_id=? ORDER BY sort_order");
    foreach ($questions as &$q) {
        $oStmt->execute([$q['id']]); $q['options'] = $oStmt->fetchAll();
    }

    $test['questions'] = $questions;
    json_ok($test);
}

// ── SAVE test ─────────────────────────────────────────────────
if ($action === 'save') {
    $b = body();
    $title       = trim($b['title'] ?? '');
    $desc        = trim($b['description'] ?? '');
    $time_limit  = (int)($b['time_limit'] ?? 0);
    $pass_mark   = (int)($b['pass_mark'] ?? 70);
    $shuffle_q   = (int)($b['shuffle_q'] ?? 0);
    $shuffle_a   = (int)($b['shuffle_a'] ?? 1);
    $show_result = (int)($b['show_result'] ?? 1);
    $status      = $b['status'] ?? 'draft';
    $question_ids= $b['question_ids'] ?? [];

    if (!$title) json_err('Title required');

    $pdo = db();

    if (!empty($b['id'])) {
        $id = (int)$b['id'];
        $pdo->prepare("
            UPDATE tests SET title=?,description=?,time_limit=?,pass_mark=?,
            shuffle_q=?,shuffle_a=?,show_result=?,status=? WHERE id=?
        ")->execute([$title,$desc,$time_limit,$pass_mark,$shuffle_q,$shuffle_a,$show_result,$status,$id]);
        $pdo->prepare("DELETE FROM test_questions WHERE test_id=?")->execute([$id]);
    } else {
        $pdo->prepare("
            INSERT INTO tests (title,description,time_limit,pass_mark,shuffle_q,shuffle_a,show_result,status)
            VALUES (?,?,?,?,?,?,?,?)
        ")->execute([$title,$desc,$time_limit,$pass_mark,$shuffle_q,$shuffle_a,$show_result,$status]);
        $id = (int)$pdo->lastInsertId();
    }

    // Link questions
    $tqStmt = $pdo->prepare("INSERT INTO test_questions (test_id,question_id,sort_order) VALUES (?,?,?)");
    foreach ($question_ids as $i => $qid) {
        $tqStmt->execute([$id,(int)$qid,$i]);
    }

    json_ok(['id'=>$id]);
}

// ── DELETE test ───────────────────────────────────────────────
if ($action === 'delete') {
    $b = body();
    if (empty($b['id'])) json_err('ID required');
    db()->prepare("DELETE FROM tests WHERE id=?")->execute([(int)$b['id']]);
    json_ok();
}

// ── PUBLISH / TOGGLE status ───────────────────────────────────
if ($action === 'toggle_status') {
    $b  = body();
    $id = (int)($b['id'] ?? 0);
    if (!$id) json_err('ID required');
    $current = db()->prepare("SELECT status FROM tests WHERE id=?")->execute([$id])
        ? db()->query("SELECT status FROM tests WHERE id=$id")->fetchColumn()
        : null;
    // redo cleanly
    $s = db()->prepare("SELECT status FROM tests WHERE id=?");
    $s->execute([$id]); $current = $s->fetchColumn();
    $new = $current === 'active' ? 'draft' : 'active';
    db()->prepare("UPDATE tests SET status=? WHERE id=?")->execute([$new,$id]);
    json_ok(['status'=>$new]);
}

json_err('Unknown action');
