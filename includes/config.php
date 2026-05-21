<?php
// ============================================================
//  config.php — credentials are loaded from .env (never commit .env)
// ============================================================

// ── Load .env ────────────────────────────────────────────────
$_envFile = __DIR__ . '/../.env';
if (file_exists($_envFile)) {
    foreach (file($_envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $_line) {
        if ($_line[0] === '#' || strpos($_line, '=') === false) continue;
        [$_k, $_v] = array_map('trim', explode('=', $_line, 2));
        if (!empty($_k)) putenv("$_k=$_v");
    }
    unset($_envFile, $_line, $_k, $_v);
} else {
    unset($_envFile);
}

// ── Database ─────────────────────────────────────────────────
define('DB_HOST',    getenv('DB_HOST')    ?: 'localhost');
define('DB_NAME',    getenv('DB_NAME')    ?: '');
define('DB_USER',    getenv('DB_USER')    ?: '');
define('DB_PASS',    getenv('DB_PASS')    ?: '');
define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');

define('APP_NAME', getenv('APP_NAME') ?: 'BIMAssess');
define('APP_URL',  getenv('APP_URL')  ?: 'https://yourdomain.com');

// ── CORS & content type ──────────────────────────────────────
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ── PDO connection ───────────────────────────────────────────
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}

// ── Helpers ──────────────────────────────────────────────────
function json_ok($data = []) {
    echo json_encode(['ok' => true, 'data' => $data]);
    exit;
}

function json_err($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

/**
 * Read POST body.
 * Tries $_POST first (form-encoded), then php://input (JSON).
 * Any value that looks like a JSON array/object is auto-decoded.
 */
function body(): array {
    static $parsed = null;
    if ($parsed !== null) return $parsed;

    if (!empty($_POST)) {
        $parsed = [];
        foreach ($_POST as $k => $v) {
            if (is_string($v) && strlen($v) > 1 && ($v[0] === '[' || $v[0] === '{')) {
                $dec = json_decode($v, true);
                $parsed[$k] = ($dec !== null) ? $dec : $v;
            } else {
                $parsed[$k] = $v;
            }
        }
        return $parsed;
    }

    $raw = file_get_contents('php://input');
    if ($raw && trim($raw) !== '') {
        $dec = json_decode($raw, true);
        if (is_array($dec)) { $parsed = $dec; return $parsed; }
    }

    $parsed = [];
    return $parsed;
}

function param(string $key, $default = null) {
    return $_GET[$key] ?? $default;
}
