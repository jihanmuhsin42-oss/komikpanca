<?php
/**
 * MineKomik - shared library
 * Situs komik tema Minecraft. Penyimpanan data: file JSON + folder uploads.
 */

declare(strict_types=1);

// ---------------------------------------------------------------- config ----

const APP_NAME    = 'MineKomik';
const APP_TAGLINE = 'Website Komik Tema Minecraft';
const SITE_OWNER  = 'Panca Satya Nugraha'; // nama pemilik / pencipta website

// Batas ukuran upload (server tetap dibatasi oleh php.ini upload_max_filesize)
const MAX_UPLOAD_BYTES = 12 * 1024 * 1024; // 12 MB

const ALLOWED_IMAGE_MIME = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
    'image/bmp'  => 'bmp',
    // SVG sengaja TIDAK diizinkan untuk upload admin (risiko XSS).
];

const DATA_DIR    = __DIR__ . '/data';
const UPLOAD_DIR  = __DIR__ . '/uploads';
const DB_FILE     = DATA_DIR . '/comics.json';
const ADMIN_FILE  = DATA_DIR . '/admin.json';
const SAMPLE_DIR  = __DIR__ . '/assets/sample';

// ------------------------------------------------------------- utilities ----

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function slugify(string $s): string
{
    $s = trim(mb_strtolower($s));
    $s = strtr($s, [
        'ä'=>'a','ö'=>'o','ü'=>'u','ß'=>'ss','à'=>'a','á'=>'a','â'=>'a','ã'=>'a','å'=>'a',
        'è'=>'e','é'=>'e','ê'=>'e','ë'=>'e','ì'=>'i','í'=>'i','î'=>'i','ï'=>'i',
        'ò'=>'o','ó'=>'o','ô'=>'o','õ'=>'o','ø'=>'o','ù'=>'u','ú'=>'u','û'=>'u',
        'ñ'=>'n','ç'=>'c','ý'=>'y','ÿ'=>'y',
    ]);
    $s = preg_replace('/[^a-z0-9]+/u', '-', $s) ?? '';
    $s = trim($s, '-');
    return $s !== '' ? $s : 'komik';
}

function ensure_dirs(): void
{
    if (!is_dir(DATA_DIR))   { @mkdir(DATA_DIR, 0775, true); }
    if (!is_dir(UPLOAD_DIR)) { @mkdir(UPLOAD_DIR, 0775, true); }
    if (is_dir(UPLOAD_DIR) && !file_exists(UPLOAD_DIR . '/.htaccess')) {
        @file_put_contents(UPLOAD_DIR . '/.htaccess',
            "Options -Indexes\n<FilesMatch \"(?i)\\.(php|phtml|php[0-9]|phar|pht|svg|html?)$\">\nRequire all denied\n</FilesMatch>\n");
    }
    if (is_dir(DATA_DIR) && !file_exists(DATA_DIR . '/.htaccess')) {
        @file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\n");
    }
}

// ------------------------------------------------------------- data store ----

function load_db(): array
{
    ensure_dirs();
    if (!file_exists(DB_FILE)) {
        $db = seed_database();
        save_db($db);
        return $db;
    }
    $raw = @file_get_contents(DB_FILE);
    $db  = json_decode((string)$raw, true);
    if (!is_array($db) || !isset($db['comics']) || !is_array($db['comics'])) {
        return ['comics' => []];
    }
    return $db;
}

function save_db(array $db): bool
{
    ensure_dirs();
    $json = json_encode($db, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) { return false; }
    $tmp = DB_FILE . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) { return false; }
    return @rename($tmp, DB_FILE);
}

function find_comic(array $db, string $id): ?array
{
    foreach ($db['comics'] as $c) {
        if (($c['id'] ?? '') === $id) { return $c; }
    }
    return null;
}

function find_comic_index(array $db, string $id): int
{
    foreach ($db['comics'] as $i => $c) {
        if (($c['id'] ?? '') === $id) { return (int)$i; }
    }
    return -1;
}

function new_comic_id(array $db, string $title): string
{
    $base = slugify($title);
    $id   = $base;
    $n    = 2;
    while (find_comic($db, $id) !== null) {
        $id = $base . '-' . $n++;
    }
    return $id;
}

function new_chapter_id(array $comic): string
{
    $n = count($comic['chapters'] ?? []) + 1;
    $existing = array_column($comic['chapters'] ?? [], 'id');
    $id = (string)$n;
    while (in_array($id, $existing, true)) { $id = (string)(++$n); }
    return $id;
}

// --------------------------------------------------------------- uploads ----

function store_image_blob(string $binary, string $mime): array
{
    $mime = strtolower(trim($mime));
    if (!isset(ALLOWED_IMAGE_MIME[$mime])) {
        return ['ok' => false, 'error' => 'Tipe gambar tidak didukung (' . $mime . '). Pakai JPG, PNG, GIF, WEBP, atau BMP.'];
    }
    if ($binary === '') {
        return ['ok' => false, 'error' => 'Data gambar kosong.'];
    }
    if (strlen($binary) > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'Ukuran gambar melebihi batas 12 MB.'];
    }
    if (@getimagesizefromstring($binary) === false) {
        return ['ok' => false, 'error' => 'Berkas bukan gambar yang valid.'];
    }
    $ext = ALLOWED_IMAGE_MIME[$mime];
    $name = date('Ymd-His') . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    ensure_dirs();
    $path = UPLOAD_DIR . '/' . $name;
    if (@file_put_contents($path, $binary) === false) {
        return ['ok' => false, 'error' => 'Gagal menyimpan gambar di server.'];
    }
    return ['ok' => true, 'url' => 'uploads/' . $name];
}

function store_uploaded_file(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Tidak ada berkas.'];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload gagal (kode ' . (int)$file['error'] . '). Cek batas ukuran php.ini.'];
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Berkas upload tidak valid.'];
    }
    if ((int)($file['size'] ?? 0) > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'Ukuran gambar melebihi batas 12 MB.'];
    }
    $mime = 'application/octet-stream';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $detected = finfo_file($fi, $tmp);
            if (is_string($detected) && $detected !== '') { $mime = $detected; }
            finfo_close($fi);
        }
    } elseif (function_exists('mime_content_type')) {
        $mime = (string)mime_content_type($tmp);
    }
    $binary = @file_get_contents($tmp);
    if ($binary === false) { return ['ok' => false, 'error' => 'Gagal membaca berkas.']; }
    return store_image_blob($binary, $mime);
}

function clean_image_url(string $url): string
{
    $url = trim($url);
    if ($url === '') { return ''; }
    if (preg_match('#^(uploads|assets)/[A-Za-z0-9._/\-]+$#', $url)) { return $url; }
    $parts = parse_url($url);
    if ($parts === false || !isset($parts['scheme'])) { return ''; }
    $scheme = strtolower($parts['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') { return ''; }
    return $url;
}

// ----------------------------------------------------------------- admin ----

function admin_session_start(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('minekomik_admin');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function admin_password_hash(): string
{
    ensure_dirs();
    if (file_exists(ADMIN_FILE)) {
        $j = json_decode((string)@file_get_contents(ADMIN_FILE), true);
        if (is_array($j) && !empty($j['password_hash'])) { return (string)$j['password_hash']; }
    }
    $hash = password_hash('admin', PASSWORD_DEFAULT);
    @file_put_contents(ADMIN_FILE, json_encode(['password_hash' => $hash], JSON_PRETTY_PRINT));
    return $hash;
}

function admin_set_password(string $new): void
{
    ensure_dirs();
    @file_put_contents(ADMIN_FILE, json_encode(['password_hash' => password_hash($new, PASSWORD_DEFAULT)], JSON_PRETTY_PRINT));
}

function admin_check_password(string $password): bool
{
    return password_verify($password, admin_password_hash());
}

function admin_is_logged_in(): bool
{
    admin_session_start();
    return !empty($_SESSION['mk_admin']);
}

function admin_require_login(): void
{
    if (!admin_is_logged_in()) {
        header('Location: admin.php?action=login');
        exit;
    }
}

function csrf_token(): string
{
    admin_session_start();
    if (empty($_SESSION['mk_csrf'])) {
        $_SESSION['mk_csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['mk_csrf'];
}

function csrf_verify(?string $token): bool
{
    admin_session_start();
    $known = $_SESSION['mk_csrf'] ?? '';
    return is_string($known) && $known !== '' && is_string($token) && hash_equals($known, $token);
}

// -------------------------------------------------------------- template ----

function layout_head(string $title): void
{
    $t = h($title);
    $app = h(APP_NAME);
    echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$t} - {$app}</title>
<meta name="description" content="Website komik tema Minecraft. Admin bisa menempelkan komik dan foto sendiri.">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect width='16' height='16' fill='%2378B84B'/%3E%3Crect x='3' y='3' width='4' height='4' fill='%235B422A'/%3E%3Crect x='9' y='9' width='4' height='4' fill='%235B422A'/%3E%3C/svg%3E">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
HTML;
}

function layout_header(string $active = 'home'): void
{
    $app = h(APP_NAME);
    $tag = h(APP_TAGLINE);
    $homeCls = $active === 'home' ? 'active' : '';
    $adminCls = $active === 'admin' ? 'active' : '';
    $owner = h(SITE_OWNER);
    echo <<<HTML
<header class="mc-header">
  <div class="mc-header-inner">
    <a class="mc-logo" href="index.php">
      <span class="mc-block mc-block-grass" aria-hidden="true"></span>
      <span class="mc-logo-text">{$app}</span>
    </a>
    <span class="mc-tagline">{$tag}</span>
    <span class="mc-motto" title="Pemilik &amp; pencipta website">oleh {$owner}</span>
    <nav class="mc-nav">
      <a class="mc-btn {$homeCls}" href="index.php">Beranda</a>
      <a class="mc-btn mc-btn-stone {$adminCls}" href="admin.php">Admin</a>
    </nav>
  </div>
</header>
<main class="mc-main">
HTML;
}

function layout_footer(): void
{
    $app = h(APP_NAME);
    $year = date('Y');
    $owner = h(SITE_OWNER);
    echo <<<HTML
</main>
<footer class="mc-footer">
  <svg class="mc-creeper" viewBox="0 0 8 8" width="32" height="32" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
    <rect width="8" height="8" fill="#0DA70B"/>
    <g fill="#000000">
      <rect x="1" y="1" width="2" height="2"/><rect x="5" y="1" width="2" height="2"/>
      <rect x="1" y="2" width="2" height="2"/><rect x="5" y="2" width="2" height="2"/>
      <rect x="3" y="4" width="2" height="1"/>
      <rect x="2" y="5" width="4" height="1"/>
      <rect x="2" y="6" width="4" height="1"/>
      <rect x="2" y="7" width="1" height="1"/><rect x="5" y="7" width="1" height="1"/>
    </g>
  </svg>
  <p>&copy; {$year} {$app}. Tema Minecraft - tidak berafiliasi dengan Mojang/Microsoft.</p>
  <p class="mc-footer-small">Komik &amp; foto ditempelkan oleh admin. Dibuat dengan PHP + CSS pixel.</p>
  <p class="mc-motto-footer">Dibuat &amp; dikelola oleh {$owner}</p>
</footer>
</body>
</html>
HTML;
}

// ----------------------------------------------------------------- seed ----

function seed_database(): array
{
    $p1 = 'assets/sample/page1.svg';
    $p2 = 'assets/sample/page2.svg';
    $p3 = 'assets/sample/page3.svg';
    $now = time();
    return [
        'comics' => [[
            'id'          => 'petualangan-steve-creeper',
            'title'       => 'Petualangan Steve & Creeper',
            'author'      => SITE_OWNER,
            'description' => 'Komik contoh tema Minecraft. Kamu bisa hapus ini dan menempelkan komik/foto sendiri lewat halaman Admin.',
            'cover'       => $p1,
            'status'      => 'ongoing',
            'created'     => $now,
            'updated'     => $now,
            'chapters'    => [[
                'id'      => '1',
                'number'  => 1,
                'title'   => 'Sssss... Creeper!',
                'pages'   => [$p1, $p2, $p3],
                'created' => $now,
            ]],
        ]],
    ];
}
