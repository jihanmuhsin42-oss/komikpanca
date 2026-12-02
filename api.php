<?php
/**
 * MineKomik - AJAX endpoint
 * POST action=upload  (multipart 'image' atau raw blob + 'mime')
 *    -> simpan gambar ke uploads/, kembalikan {"ok":true,"url":"uploads/xxx"}
 * Keamanan: wajib login admin + CSRF token (header X-CSRF-Token atau field _csrf).
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_out(['ok' => false, 'error' => 'Method not allowed'], 405);
}

admin_session_start();
if (!admin_is_logged_in()) {
    json_out(['ok' => false, 'error' => 'Belum login admin'], 401);
}

$token = null;
if (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) { $token = (string)$_SERVER['HTTP_X_CSRF_TOKEN']; }
elseif (isset($_POST['_csrf']))          { $token = (string)$_POST['_csrf']; }
if (!csrf_verify($token)) {
    json_out(['ok' => false, 'error' => 'Token CSRF tidak valid'], 403);
}

$action = (string)($_POST['action'] ?? 'upload');
if ($action !== 'upload') {
    json_out(['ok' => false, 'error' => 'Aksi tidak dikenal'], 400);
}

if (!empty($_FILES['image']['name'])) {
    $res = store_uploaded_file($_FILES['image']);
    json_out($res, $res['ok'] ? 200 : 400);
}

$mime = (string)($_POST['mime'] ?? '');
if ($mime !== '') {
    $binary = file_get_contents('php://input');
    if ($binary === false || $binary === '') { json_out(['ok' => false, 'error' => 'Data kosong'], 400); }
    $res = store_image_blob($binary, $mime);
    json_out($res, $res['ok'] ? 200 : 400);
}

json_out(['ok' => false, 'error' => 'Tidak ada gambar yang dikirim'], 400);
