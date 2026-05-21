<?php
require_once __DIR__ . '/../includes/config.php';

$action = $_REQUEST['action'] ?? $_GET['action'] ?? 'list';


// ── LIST questions ────────────────────────────────────────────
if ($action === 'list') {
    $where  = ['1=1'];
    $params = [];

    if ($cat = param('category_id')) {
        $where[] = 'q.category_id = ?'; $params[] = (int)$cat;
    }
    if ($sub = param('subcategory_id')) {
        $where[] = 'q.subcategory_id = ?'; $params[] = (int)$sub;
    }
    if ($diff = param('difficulty')) {
        $where[] = 'q.difficulty = ?'; $params[] = $diff;
    }
    if ($type = param('type')) {
        $where[] = 'q.type = ?'; $params[] = $type;
    }
    if ($tag = param('tag_id')) {
        $where[] = 'EXISTS (SELECT 1 FROM question_tags qt WHERE qt.question_id=q.id AND qt.tag_id=?)';
        $params[] = (int)$tag;
    }
    if ($search = param('search')) {
        $where[] = 'q.text LIKE ?'; $params[] = '%'.$search.'%';
    }

    $page  = max(1, (int)param('page', 1));
    $limit = (int)param('limit', 50);
    $offset = ($page - 1) * $limit;

    $whereSQL = implode(' AND ', $where);

    // total count
    $cStmt = db()->prepare("SELECT COUNT(*) FROM questions q WHERE $whereSQL");
    $cStmt->execute($params);
    $total = (int)$cStmt->fetchColumn();

    // questions
    $sql = "
        SELECT q.*,
               c.name  AS category_name,  c.color AS category_color,
               s.name  AS subcategory_name
        FROM   questions q
        LEFT JOIN categories    c ON c.id = q.category_id
        LEFT JOIN subcategories s ON s.id = q.subcategory_id
        WHERE  $whereSQL
        ORDER  BY q.id DESC
        LIMIT  $limit OFFSET $offset
    ";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $questions = $stmt->fetchAll();

    // attach options + tags
    $oStmt = db()->prepare("SELECT * FROM options WHERE question_id=? ORDER BY sort_order");
    $tStmt = db()->prepare("
        SELECT t.* FROM tags t
        JOIN question_tags qt ON qt.tag_id=t.id
        WHERE qt.question_id=?
    ");
    foreach ($questions as &$q) {
        $oStmt->execute([$q['id']]); $q['options'] = $oStmt->fetchAll();
        $tStmt->execute([$q['id']]); $q['tags']    = $tStmt->fetchAll();
    }

    json_ok([
        'questions' => $questions,
        'total'     => $total,
        'page'      => $page,
        'pages'     => (int)ceil($total / $limit),
        'limit'     => $limit,
    ]);
}

// ── GET single question ───────────────────────────────────────
if ($action === 'get') {
    $id = (int)param('id');
    if (!$id) json_err('ID required');
    $stmt = db()->prepare("
        SELECT q.*, c.name AS category_name, s.name AS subcategory_name
        FROM questions q
        LEFT JOIN categories c ON c.id=q.category_id
        LEFT JOIN subcategories s ON s.id=q.subcategory_id
        WHERE q.id=?
    ");
    $stmt->execute([$id]);
    $q = $stmt->fetch();
    if (!$q) json_err('Not found', 404);

    $oStmt = db()->prepare("SELECT * FROM options WHERE question_id=? ORDER BY sort_order");
    $oStmt->execute([$id]); $q['options'] = $oStmt->fetchAll();

    $tStmt = db()->prepare("SELECT t.* FROM tags t JOIN question_tags qt ON qt.tag_id=t.id WHERE qt.question_id=?");
    $tStmt->execute([$id]); $q['tags'] = $tStmt->fetchAll();

    json_ok($q);
}

// ── SAVE (create / update) ────────────────────────────────────
if ($action === 'save') {
    $b = body();

    $text              = trim($b['text'] ?? '');
    $type              = $b['type']              ?? 'multiple';
    $category_id       = $b['category_id']       ?: null;
    $subcat_id         = $b['subcategory_id']     ?: null;
    $benchmark_domains = trim($b['benchmark_domains'] ?? '') ?: null;
    $difficulty        = $b['difficulty']        ?? 'medium';
    $points            = (int)($b['points']      ?? 1);
    $explanation       = trim($b['explanation']  ?? '');
    $image_url         = trim($b['image_url']    ?? '') ?: null;
    $options           = $b['options']           ?? [];
    $tag_ids           = $b['tag_ids']           ?? [];

    if (!$text) json_err('Question text required');

    $pdo = db();

    if (!empty($b['id'])) {
        // UPDATE
        $id = (int)$b['id'];
        $pdo->prepare("
            UPDATE questions SET text=?,type=?,category_id=?,subcategory_id=?,
            benchmark_domains=?,difficulty=?,points=?,explanation=?,image_url=? WHERE id=?
        ")->execute([$text,$type,$category_id,$subcat_id,$benchmark_domains,$difficulty,$points,$explanation,$image_url,$id]);
        // delete old options & tags
        $pdo->prepare("DELETE FROM options       WHERE question_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM question_tags WHERE question_id=?")->execute([$id]);
    } else {
        // INSERT
        $pdo->prepare("
            INSERT INTO questions (text,type,category_id,subcategory_id,benchmark_domains,difficulty,points,explanation,image_url)
            VALUES (?,?,?,?,?,?,?,?,?)
        ")->execute([$text,$type,$category_id,$subcat_id,$benchmark_domains,$difficulty,$points,$explanation,$image_url]);
        $id = (int)$pdo->lastInsertId();
    }

    // Insert options
    $oStmt = $pdo->prepare("INSERT INTO options (question_id,text,is_correct,sort_order) VALUES (?,?,?,?)");
    foreach ($options as $i => $opt) {
        $oStmt->execute([$id, $opt['text'], (int)($opt['is_correct']??0), $i]);
    }

    // Insert tags
    $qtStmt = $pdo->prepare("INSERT IGNORE INTO question_tags (question_id,tag_id) VALUES (?,?)");
    foreach ($tag_ids as $tid) { $qtStmt->execute([$id, (int)$tid]); }

    json_ok(['id' => $id]);
}

// ── DELETE ────────────────────────────────────────────────────
if ($action === 'delete') {
    $b = body();
    if (empty($b['id'])) json_err('ID required');
    db()->prepare("DELETE FROM questions WHERE id=?")->execute([(int)$b['id']]);
    json_ok();
}

// ── BULK IMPORT ───────────────────────────────────────────────
if ($action === 'bulk_import') {
    $b = body();
    $rows = $b['questions'] ?? [];
    if (!is_array($rows) || !count($rows)) json_err('No questions provided');

    $pdo = db();
    $inserted = 0;

    foreach ($rows as $row) {
        $text              = trim($row['text'] ?? '');
        if (!$text) continue;
        $type              = $row['type']              ?? 'multiple';
        $cat_id            = $row['category_id']       ?: null;
        $sub_id            = $row['subcategory_id']    ?: null;
        $benchmark_domains = trim($row['benchmark_domains'] ?? '') ?: null;
        $diff              = $row['difficulty']        ?? 'medium';
        $points            = (int)($row['points']      ?? 1);
        $explanation       = trim($row['explanation']  ?? '');
        $options           = $row['options']           ?? [];
        $tag_ids           = $row['tag_ids']           ?? [];

        $pdo->prepare("
            INSERT INTO questions (text,type,category_id,subcategory_id,benchmark_domains,difficulty,points,explanation)
            VALUES (?,?,?,?,?,?,?,?)
        ")->execute([$text,$type,$cat_id,$sub_id,$benchmark_domains,$diff,$points,$explanation]);
        $qid = (int)$pdo->lastInsertId();

        $oStmt  = $pdo->prepare("INSERT INTO options (question_id,text,is_correct,sort_order) VALUES (?,?,?,?)");
        $qtStmt = $pdo->prepare("INSERT IGNORE INTO question_tags (question_id,tag_id) VALUES (?,?)");

        foreach ($options as $i => $opt) {
            $oStmt->execute([$qid, $opt['text'], (int)($opt['is_correct']??0), $i]);
        }
        foreach ($tag_ids as $tid) { $qtStmt->execute([$qid,(int)$tid]); }

        $inserted++;
    }

    json_ok(['inserted' => $inserted]);
}

json_err('Unknown action');
