<?php
// ============================================================
//  upload.php — Image upload endpoint for question images
// ============================================================
require_once __DIR__ . '/../includes/config.php';

// Override content-type for multipart — config.php sets JSON, which is correct for our response
$allowed_mime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$max_bytes    = 5 * 1024 * 1024; // 5 MB

$file = $_FILES['file'] ?? null;

if (!$file)                               json_err('No file received');
if ($file['error'] !== UPLOAD_ERR_OK)     json_err('Upload error code: ' . $file['error']);
if ($file['size'] > $max_bytes)           json_err('File too large (max 5 MB)');

// Verify MIME via finfo (safer than trusting $_FILES['type'])
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime  = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if (!in_array($mime, $allowed_mime))      json_err('Only JPEG, PNG, GIF and WebP images are allowed');

$ext  = match($mime) {
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
    default      => 'jpg',
};

$filename = bin2hex(random_bytes(12)) . '.' . $ext;
$dir      = __DIR__ . '/../uploads/questions/';

if (!is_dir($dir)) {
    if (!mkdir($dir, 0755, true)) json_err('Could not create upload directory');
}

$dest = $dir . $filename;
if (!move_uploaded_file($file['tmp_name'], $dest)) json_err('Failed to save file');

// Return a root-relative URL so it works regardless of APP_URL config
$url = rtrim(APP_URL, '/') . '/uploads/questions/' . $filename;

json_ok(['url' => $url, 'filename' => $filename]);
