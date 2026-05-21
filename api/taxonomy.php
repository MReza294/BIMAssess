<?php
require_once __DIR__ . '/../includes/config.php';

$action = $_REQUEST['action'] ?? $_GET['action'] ?? 'list';
$b      = body(); // parsed JSON body (or empty array)

// ── GET Categories (with subcategories) ──────────────────────
if ($action === 'categories') {
    $cats = db()->query("SELECT * FROM categories ORDER BY name")->fetchAll();
    $stmt = db()->prepare("SELECT * FROM subcategories WHERE category_id = ? ORDER BY name");
    foreach ($cats as &$c) {
        $stmt->execute([$c['id']]);
        $c['subcategories'] = $stmt->fetchAll();
    }
    json_ok($cats);
}

// ── GET Tags ─────────────────────────────────────────────────
if ($action === 'tags') {
    json_ok(db()->query("SELECT * FROM tags ORDER BY name")->fetchAll());
}

// ── SAVE Category (create or update) ─────────────────────────
if ($action === 'save_category') {
    $name  = trim($b['name'] ?? '');
    $color = $b['color'] ?? '#2563eb';
    $id    = !empty($b['id']) ? (int)$b['id'] : null;

    if (!$name) json_err('Name is required');

    if ($id) {
        db()->prepare("UPDATE categories SET name = ?, color = ? WHERE id = ?")
             ->execute([$name, $color, $id]);
        json_ok(['id' => $id]);
    } else {
        $stmt = db()->prepare("INSERT INTO categories (name, color) VALUES (?, ?)");
        $stmt->execute([$name, $color]);
        json_ok(['id' => (int)db()->lastInsertId()]);
    }
}

// ── DELETE Category ───────────────────────────────────────────
if ($action === 'delete_category') {
    $id = (int)($b['id'] ?? 0);
    if (!$id) json_err('ID required');
    db()->prepare("DELETE FROM categories WHERE id = ?")->execute([$id]);
    json_ok();
}

// ── SAVE Subcategory (create or update) ──────────────────────
if ($action === 'save_subcategory') {
    $name   = trim($b['name'] ?? '');
    $cat_id = (int)($b['category_id'] ?? 0);
    $id     = !empty($b['id']) ? (int)$b['id'] : null;

    if (!$name)   json_err('Name is required');
    if (!$cat_id) json_err('Category is required');

    if ($id) {
        db()->prepare("UPDATE subcategories SET name = ?, category_id = ? WHERE id = ?")
             ->execute([$name, $cat_id, $id]);
        json_ok(['id' => $id]);
    } else {
        $stmt = db()->prepare("INSERT INTO subcategories (category_id, name) VALUES (?, ?)");
        $stmt->execute([$cat_id, $name]);
        json_ok(['id' => (int)db()->lastInsertId()]);
    }
}

// ── SAVE Tag ─────────────────────────────────────────────────
if ($action === 'save_tag') {
    $name = strtolower(trim($b['name'] ?? ''));
    if (!$name) json_err('Name is required');

    db()->prepare("INSERT IGNORE INTO tags (name) VALUES (?)")->execute([$name]);

    $stmt = db()->prepare("SELECT * FROM tags WHERE name = ?");
    $stmt->execute([$name]);
    $tag = $stmt->fetch();

    if (!$tag) json_err('Could not create tag');
    json_ok($tag);
}

// ── DELETE Tag ────────────────────────────────────────────────
if ($action === 'delete_tag') {
    $id = (int)($b['id'] ?? 0);
    if (!$id) json_err('ID required');
    db()->prepare("DELETE FROM tags WHERE id = ?")->execute([$id]);
    json_ok();
}

json_err('Unknown action: ' . htmlspecialchars($action));
