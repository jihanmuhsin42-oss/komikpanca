<?php
/**
 * MineKomik - panel admin
 * Admin bisa menambah komik, menempelkan komik/foto (upload file, paste gambar
 * dari clipboard Ctrl+V, atau paste URL gambar), mengelola chapter.
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';

admin_session_start();
ensure_dirs();

$action = isset($_GET['action']) ? (string)$_GET['action'] : 'dashboard';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ------------------------------------------------------------- login/logout ----

if ($action === 'login') {
    if ($method === 'POST') {
        if (!csrf_verify($_POST['_csrf'] ?? null)) { admin_fail('Token keamanan kadaluarsa. Coba lagi.'); }
        $password = (string)($_POST['password'] ?? '');
        if (admin_check_password($password)) {
            session_regenerate_id(true);
            $_SESSION['mk_admin'] = true;
            header('Location: admin.php');
            exit;
        }
        usleep(300000);
        layout_head('Login Admin');
        render_admin_shell('login', function () {
            echo '<div class="mc-panel mc-login mc-center">';
            echo '<h1>Login Admin</h1>';
            echo '<p class="mc-error">Password salah. Coba lagi.</p>';
            echo login_form_html();
            echo '</div>';
        });
        exit;
    }
    layout_head('Login Admin');
    render_admin_shell('login', function () {
        echo '<div class="mc-panel mc-login mc-center">';
        echo '<h1>Login Admin</h1>';
        echo '<p class="mc-muted">Password default: <code>admin</code> - segera ganti di pengaturan.</p>';
        echo login_form_html();
        echo '</div>';
    });
    exit;
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
    }
    session_destroy();
    header('Location: admin.php?action=login');
    exit;
}

admin_require_login();

// ------------------------------------------------------------- CSRF check ----
if ($method === 'POST') {
    if (!csrf_verify($_POST['_csrf'] ?? null)) {
        admin_fail('Token keamanan (CSRF) tidak valid. Muat ulang halaman dan coba lagi.');
    }
}

// ------------------------------------------------------------ comic actions ----

if ($action === 'comic_save' && $method === 'POST') {
    $db   = load_db();
    $id   = (string)($_POST['id'] ?? '');
    $idx  = $id !== '' ? find_comic_index($db, $id) : -1;

    $title = trim((string)($_POST['title'] ?? ''));
    if ($title === '') { admin_fail('Judul komik wajib diisi.'); }

    $existingCover = '';
    if ($idx >= 0) { $existingCover = (string)($db['comics'][$idx]['cover'] ?? ''); }

    $cover = $existingCover;
    if (!empty($_FILES['cover_file']['name'])) {
        $res = store_uploaded_file($_FILES['cover_file']);
        if (!$res['ok']) { admin_fail('Cover: ' . ($res['error'] ?? 'gagal')); }
        $cover = $res['url'];
    } elseif (!empty($_POST['cover_pasted'])) {
        $url = clean_image_url((string)$_POST['cover_pasted']);
        if ($url !== '') { $cover = $url; }
    } elseif (isset($_POST['cover_url'])) {
        $url = clean_image_url((string)$_POST['cover_url']);
        if ($url !== '') { $cover = $url; }
    }

    $now = time();
    $record = [
        'id'          => $idx >= 0 ? (string)$db['comics'][$idx]['id'] : new_comic_id($db, $title),
        'title'       => $title,
        'author'      => trim((string)($_POST['author'] ?? '')),
        'description' => trim((string)($_POST['description'] ?? '')),
        'cover'       => $cover,
        'status'      => (($_POST['status'] ?? 'ongoing') === 'completed') ? 'completed' : 'ongoing',
        'created'     => $idx >= 0 ? (int)($db['comics'][$idx]['created'] ?? $now) : $now,
        'updated'     => $now,
        'chapters'    => $idx >= 0 ? ($db['comics'][$idx]['chapters'] ?? []) : [],
    ];

    if ($idx >= 0) { $db['comics'][$idx] = $record; }
    else           { $db['comics'][] = $record; }

    if (!save_db($db)) { admin_fail('Gagal menyimpan data. Cek permission folder data/.'); }
    header('Location: admin.php?action=comic&id=' . urlencode($record['id']) . '&saved=1');
    exit;
}

if ($action === 'comic_delete' && $method === 'POST') {
    $db  = load_db();
    $id  = (string)($_POST['id'] ?? '');
    $idx = find_comic_index($db, $id);
    if ($idx >= 0) { array_splice($db['comics'], $idx, 1); save_db($db); }
    header('Location: admin.php?deleted=1');
    exit;
}

// ---------------------------------------------------------- chapter actions ----

if ($action === 'chapter_save' && $method === 'POST') {
    $db    = load_db();
    $cid   = (string)($_POST['comic_id'] ?? '');
    $chid  = (string)($_POST['chapter_id'] ?? '');
    $idx   = find_comic_index($db, $cid);
    if ($idx < 0) { admin_fail('Komik tidak ditemukan.'); }

    $comic = $db['comics'][$idx];
    $chapters = $comic['chapters'] ?? [];

    $remove = array_map('strval', (array)($_POST['remove_pages'] ?? []));
    $pages  = [];
    foreach ((array)($_POST['pages_existing'] ?? []) as $p) {
        $p = (string)$p;
        if ($p === '' || in_array($p, $remove, true)) { continue; }
        $pages[] = $p;
    }

    foreach ((array)($_POST['pages_pasted'] ?? []) as $p) {
        $url = clean_image_url((string)$p);
        if ($url !== '') { $pages[] = $url; }
    }

    if (!empty($_FILES['page_files']['name']) && is_array($_FILES['page_files']['name'])) {
        $count = count($_FILES['page_files']['name']);
        for ($i = 0; $i < $count; $i++) {
            $name = (string)$_FILES['page_files']['name'][$i];
            if ($name === '') { continue; }
            $file = [
                'name'     => $name,
                'type'     => $_FILES['page_files']['type'][$i] ?? '',
                'tmp_name' => $_FILES['page_files']['tmp_name'][$i] ?? '',
                'error'    => $_FILES['page_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $_FILES['page_files']['size'][$i] ?? 0,
            ];
            $res = store_uploaded_file($file);
            if (!$res['ok']) { admin_fail('Gambar "' . $name . '": ' . ($res['error'] ?? 'gagal')); }
            $pages[] = $res['url'];
        }
    }

    $urlsRaw = (string)($_POST['pages_urls'] ?? '');
    foreach (preg_split('/\r\n|\r|\n/', $urlsRaw) ?: [] as $line) {
        $url = clean_image_url(trim($line));
        if ($url !== '') { $pages[] = $url; }
    }

    $pages = array_values(array_unique($pages));

    $numberRaw = trim((string)($_POST['number'] ?? ''));
    if ($numberRaw === '') {
        $max = 0;
        foreach ($chapters as $ch) { $max = max($max, (float)($ch['number'] ?? 0)); }
        $number = $max + 1;
    } else {
        $number = (float)$numberRaw;
        $number = ($number == floor($number)) ? (int)$number : $number;
    }

    $chapter = [
        'id'      => '',
        'number'  => $number,
        'title'   => trim((string)($_POST['title'] ?? '')),
        'pages'   => $pages,
        'created' => time(),
    ];

    if ($chid !== '') {
        $found = false;
        foreach ($chapters as $i => $ch) {
            if ((string)($ch['id'] ?? '') === $chid) {
                $chapter['id']      = $chid;
                $chapter['created'] = (int)($ch['created'] ?? time());
                $chapters[$i] = $chapter;
                $found = true;
                break;
            }
        }
        if (!$found) { admin_fail('Chapter tidak ditemukan.'); }
    } else {
        $probe = ['chapters' => $chapters];
        $chapter['id'] = new_chapter_id($probe);
        $chapters[] = $chapter;
    }

    usort($chapters, fn($a, $b) => ((float)($a['number'] ?? 0)) <=> ((float)($b['number'] ?? 0)));

    $db['comics'][$idx]['chapters'] = array_values($chapters);
    $db['comics'][$idx]['updated']  = time();
    if (!save_db($db)) { admin_fail('Gagal menyimpan chapter.'); }

    header('Location: admin.php?action=comic&id=' . urlencode($cid) . '&saved=1');
    exit;
}

if ($action === 'chapter_delete' && $method === 'POST') {
    $db   = load_db();
    $cid  = (string)($_POST['comic_id'] ?? '');
    $chid = (string)($_POST['chapter_id'] ?? '');
    $idx  = find_comic_index($db, $cid);
    if ($idx >= 0) {
        $chapters = $db['comics'][$idx]['chapters'] ?? [];
        $chapters = array_values(array_filter($chapters, fn($ch) => (string)($ch['id'] ?? '') !== $chid));
        $db['comics'][$idx]['chapters'] = $chapters;
        $db['comics'][$idx]['updated']  = time();
        save_db($db);
    }
    header('Location: admin.php?action=comic&id=' . urlencode($cid));
    exit;
}

// ---------------------------------------------------------- settings action ----

if ($action === 'password_save' && $method === 'POST') {
    $current = (string)($_POST['current'] ?? '');
    $new     = (string)($_POST['new'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');
    if (!admin_check_password($current)) { admin_fail('Password lama salah.'); }
    if (strlen($new) < 4) { admin_fail('Password baru minimal 4 karakter.'); }
    if ($new !== $confirm) { admin_fail('Konfirmasi password baru tidak cocok.'); }
    admin_set_password($new);
    header('Location: admin.php?action=settings&saved=1');
    exit;
}

// ------------------------------------------------------------------ render ----

$db = load_db();

if ($action === 'comic_new') {
    layout_head('Tambah Komik');
    render_admin_shell('dashboard', function () { render_comic_form(null); });
    exit;
}

if ($action === 'comic') {
    $id = (string)($_GET['id'] ?? '');
    $comic = find_comic($db, $id);
    if ($comic === null) { admin_fail('Komik tidak ditemukan.'); }
    layout_head('Kelola ' . (string)$comic['title']);
    render_admin_shell('dashboard', function () use ($comic) { render_comic_manage($comic); });
    exit;
}

if ($action === 'comic_edit') {
    $id = (string)($_GET['id'] ?? '');
    $comic = find_comic($db, $id);
    if ($comic === null) { admin_fail('Komik tidak ditemukan.'); }
    layout_head('Edit Komik');
    render_admin_shell('dashboard', function () use ($comic) { render_comic_form($comic); });
    exit;
}

if ($action === 'chapter_new') {
    $id = (string)($_GET['id'] ?? '');
    $comic = find_comic($db, $id);
    if ($comic === null) { admin_fail('Komik tidak ditemukan.'); }
    layout_head('Tambah Chapter');
    render_admin_shell('dashboard', function () use ($comic) { render_chapter_form($comic, null); });
    exit;
}

if ($action === 'chapter_edit') {
    $id   = (string)($_GET['id'] ?? '');
    $chid = (string)($_GET['ch'] ?? '');
    $comic = find_comic($db, $id);
    if ($comic === null) { admin_fail('Komik tidak ditemukan.'); }
    $chapter = null;
    foreach (($comic['chapters'] ?? []) as $ch) {
        if ((string)($ch['id'] ?? '') === $chid) { $chapter = $ch; break; }
    }
    if ($chapter === null) { admin_fail('Chapter tidak ditemukan.'); }
    layout_head('Edit Chapter');
    render_admin_shell('dashboard', function () use ($comic, $chapter) { render_chapter_form($comic, $chapter); });
    exit;
}

if ($action === 'settings') {
    layout_head('Pengaturan Admin');
    render_admin_shell('settings', function () { render_settings(); });
    exit;
}

layout_head('Dashboard Admin');
render_admin_shell('dashboard', function () use ($db) { render_dashboard($db); });

// =================================================================== views ----

function render_admin_shell(string $active, callable $content): void
{
    layout_header('admin');
    echo '<div class="mc-admin">';
    echo '<aside class="mc-admin-side mc-panel">';
    echo '<h2>Admin</h2>';
    echo '<nav class="mc-admin-nav">';
    echo '<a class="mc-btn mc-btn-stone ' . ($active === 'dashboard' ? 'active' : '') . '" href="admin.php">Dashboard</a>';
    echo '<a class="mc-btn mc-btn-green" href="admin.php?action=comic_new">+ Tambah Komik</a>';
    echo '<a class="mc-btn mc-btn-stone ' . ($active === 'settings' ? 'active' : '') . '" href="admin.php?action=settings">Pengaturan</a>';
    echo '<a class="mc-btn mc-btn-stone" href="index.php" target="_blank">Lihat Situs</a>';
    echo '<a class="mc-btn mc-btn-red" href="admin.php?action=logout">Logout</a>';
    echo '</nav></aside>';
    echo '<section class="mc-admin-main">';
    $content();
    echo '</section></div>';
    echo '<meta name="csrf" content="' . h(csrf_token()) . '" id="csrfMeta">';
    echo '<script src="assets/js/admin.js"></script>';
    layout_footer();
}

function login_form_html(): string
{
    $csrf = h(csrf_token());
    return <<<HTML
<form method="post" action="admin.php?action=login" class="mc-form">
  <input type="hidden" name="_csrf" value="{$csrf}">
  <label class="mc-label">Password
    <input type="password" name="password" class="mc-input" autofocus required autocomplete="current-password">
  </label>
  <button type="submit" class="mc-btn mc-btn-green mc-btn-block">Masuk</button>
</form>
HTML;
}

function render_dashboard(array $db): void
{
    echo '<h1>Dashboard Admin</h1>';
    if (isset($_GET['deleted'])) { echo '<p class="mc-ok">Komik dihapus.</p>'; }

    $comics = $db['comics'];
    usort($comics, fn($a, $b) => ((int)($b['updated'] ?? 0)) <=> ((int)($a['updated'] ?? 0)));

    echo '<div class="mc-panel mc-admin-help">';
    echo '<h2>Tempel komik sendiri</h2>';
    echo '<ol>';
    echo '<li><strong>Tambah Komik</strong>, isi judul. Cover bisa di-<em>upload</em>, <em>tempel (Ctrl+V)</em> gambar dari clipboard, atau <em>paste URL</em> gambar.</li>';
    echo '<li>Buka komik &rarr; <strong>Tambah Chapter</strong>. Halaman komik bisa di-upload banyak sekaligus, di-<em>tempel Ctrl+V</em> (screenshot/gambar), atau paste URL satu per baris.</li>';
    echo '<li>Tekan salah satu area <span class="mc-paste-hint">Tempel di sini (Ctrl+V)</span> lalu Ctrl+V gambar dari clipboard.</li>';
    echo '</ol></div>';

    echo '<h2 class="mc-section-title">Daftar Komik <span class="mc-count">' . count($comics) . '</span></h2>';
    if (empty($comics)) {
        echo '<div class="mc-panel mc-center"><p>Belum ada komik. <a class="mc-btn mc-btn-green" href="admin.php?action=comic_new">Tambah komik pertama</a></p></div>';
        return;
    }
    echo '<div class="mc-admin-list">';
    foreach ($comics as $c) {
        $id = h((string)$c['id']);
        $title = h((string)($c['title'] ?? ''));
        $cover = (string)($c['cover'] ?? '');
        $nCh = count($c['chapters'] ?? []);
        echo '<div class="mc-admin-row mc-panel">';
        echo '<span class="mc-admin-thumb">' . ($cover !== '' ? '<img src="' . h($cover) . '" alt="">' : '?') . '</span>';
        echo '<span class="mc-admin-info"><strong>' . $title . '</strong><br><span class="mc-muted">' . $nCh . ' chapter · ' . h((string)($c['status'] ?? '')) . '</span></span>';
        echo '<span class="mc-admin-actions">';
        echo '<a class="mc-btn" href="admin.php?action=comic&id=' . $id . '">Kelola</a>';
        echo '<a class="mc-btn mc-btn-stone" href="admin.php?action=comic_edit&id=' . $id . '">Edit</a>';
        echo '<a class="mc-btn mc-btn-stone" href="index.php?page=comic&id=' . $id . '" target="_blank">Lihat</a>';
        echo '<form method="post" action="admin.php?action=comic_delete" class="mc-inline" onsubmit="return confirm(\'Hapus komik ini beserta semua chapter?\');">';
        echo '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
        echo '<input type="hidden" name="id" value="' . $id . '">';
        echo '<button type="submit" class="mc-btn mc-btn-red">Hapus</button></form>';
        echo '</span></div>';
    }
    echo '</div>';
}

function render_comic_form(?array $c): void
{
    $isEdit = $c !== null;
    $id       = h((string)($c['id'] ?? ''));
    $title    = h((string)($c['title'] ?? ''));
    $author   = h((string)($c['author'] ?? ''));
    $desc     = h((string)($c['description'] ?? ''));
    $cover    = h((string)($c['cover'] ?? ''));
    $status   = (string)($c['status'] ?? 'ongoing');
    $csrf     = h(csrf_token());
    $action   = 'admin.php?action=comic_save';

    echo '<h1>' . ($isEdit ? 'Edit Komik' : 'Tambah Komik') . '</h1>';
    echo '<form method="post" action="' . $action . '" enctype="multipart/form-data" class="mc-form mc-panel">';
    echo '<input type="hidden" name="_csrf" value="' . $csrf . '">';
    echo '<input type="hidden" name="id" value="' . $id . '">';
    echo '<input type="hidden" name="cover_pasted" id="coverPasted" value="">';

    echo '<label class="mc-label">Judul komik *<input type="text" name="title" class="mc-input" value="' . $title . '" required maxlength="200"></label>';
    echo '<label class="mc-label">Penulis / author<input type="text" name="author" class="mc-input" value="' . $author . '" maxlength="120"></label>';
    echo '<label class="mc-label">Deskripsi<textarea name="description" class="mc-input" rows="4" maxlength="2000">' . $desc . '</textarea></label>';

    echo '<label class="mc-label">Status<select name="status" class="mc-input">';
    echo '<option value="ongoing"' . ($status === 'ongoing' ? ' selected' : '') . '>Ongoing</option>';
    echo '<option value="completed"' . ($status === 'completed' ? ' selected' : '') . '>Tamat</option>';
    echo '</select></label>';

    echo '<fieldset class="mc-fieldset"><legend>Cover komik (pilih salah satu)</legend>';
    if ($cover !== '') {
        echo '<div class="mc-current"><img src="' . $cover . '" alt="cover saat ini" class="mc-cover-preview"><span class="mc-muted">Cover saat ini. Isi salah satu di bawah untuk mengganti.</span></div>';
    }
    echo '<label class="mc-label">Upload file gambar<input type="file" name="cover_file" class="mc-input" accept="image/jpeg,image/png,image/gif,image/webp,image/bmp"></label>';
    echo '<label class="mc-label">Atau paste URL gambar<input type="url" name="cover_url" class="mc-input" value="" placeholder="https://contoh.com/gambar.jpg"></label>';
    echo '<div class="mc-paste-zone" data-target="coverPasted" tabindex="0">';
    echo '<span class="mc-paste-hint">Tempel di sini (Ctrl+V)</span> gambar dari clipboard, atau klik lalu Ctrl+V';
    echo '<div class="mc-paste-preview"></div></div>';
    echo '</fieldset>';

    echo '<button type="submit" class="mc-btn mc-btn-green mc-btn-block">' . ($isEdit ? 'Simpan Perubahan' : 'Buat Komik') . '</button>';
    echo '</form>';
}

function render_comic_manage(array $c): void
{
    $id = h((string)$c['id']);
    $title = h((string)($c['title'] ?? ''));
    $chapters = $c['chapters'] ?? [];
    usort($chapters, fn($a, $b) => ((float)($a['number'] ?? 0)) <=> ((float)($b['number'] ?? 0)));

    echo '<h1>' . $title . '</h1>';
    if (isset($_GET['saved'])) { echo '<p class="mc-ok">Tersimpan.</p>'; }
    echo '<p class="mc-actions">';
    echo '<a class="mc-btn mc-btn-stone" href="admin.php?action=comic_edit&id=' . $id . '">Edit info komik</a> ';
    echo '<a class="mc-btn mc-btn-stone" href="index.php?page=comic&id=' . $id . '" target="_blank">Lihat di situs</a>';
    echo '</p>';

    echo '<section class="mc-panel mc-chapter-add">';
    echo '<h2>+ Tambah Chapter</h2>';
    render_chapter_form($c, null, true);
    echo '</section>';

    echo '<section class="mc-panel"><h2>Chapter <span class="mc-count">' . count($chapters) . '</span></h2>';
    if (empty($chapters)) {
        echo '<p class="mc-muted">Belum ada chapter.</p>';
    } else {
        echo '<ul class="mc-chapter-list mc-admin-chapters">';
        foreach ($chapters as $ch) {
            $chid = h((string)$ch['id']);
            $num  = h((string)($ch['number'] ?? ''));
            $ct   = h((string)($ch['title'] ?? ''));
            $np   = count($ch['pages'] ?? []);
            echo '<li>';
            echo '<span class="mc-ch-num">Ch. ' . $num . '</span> <strong>' . ($ct !== '' ? $ct : 'Chapter ' . $num) . '</strong> <span class="mc-muted">' . $np . ' hal</span>';
            echo '<span class="mc-admin-actions">';
            echo '<a class="mc-btn mc-btn-stone" href="admin.php?action=chapter_edit&id=' . $id . '&ch=' . $chid . '">Edit</a>';
            echo '<a class="mc-btn mc-btn-stone" href="index.php?page=read&id=' . $id . '&ch=' . $chid . '" target="_blank">Lihat</a>';
            echo '<form method="post" action="admin.php?action=chapter_delete" class="mc-inline" onsubmit="return confirm(\'Hapus chapter ini?\');">';
            echo '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
            echo '<input type="hidden" name="comic_id" value="' . $id . '">';
            echo '<input type="hidden" name="chapter_id" value="' . $chid . '">';
            echo '<button type="submit" class="mc-btn mc-btn-red">Hapus</button></form>';
            echo '</span></li>';
        }
        echo '</ul>';
    }
    echo '</section>';
}

function render_chapter_form(array $comic, ?array $ch, bool $embedded = false): void
{
    $isEdit  = $ch !== null;
    $cid     = h((string)$comic['id']);
    $chid    = h((string)($ch['id'] ?? ''));
    $num     = h((string)($ch['number'] ?? ''));
    $title   = h((string)($ch['title'] ?? ''));
    $pages   = array_values((array)($ch['pages'] ?? []));
    $csrf    = h(csrf_token());

    if (!$embedded) { echo '<h1>' . ($isEdit ? 'Edit Chapter' : 'Tambah Chapter') . '</h1>'; }

    echo '<form method="post" action="admin.php?action=chapter_save" enctype="multipart/form-data" class="mc-form ' . ($embedded ? '' : 'mc-panel') . '" data-chapter-form>';
    echo '<input type="hidden" name="_csrf" value="' . $csrf . '">';
    echo '<input type="hidden" name="comic_id" value="' . $cid . '">';
    echo '<input type="hidden" name="chapter_id" value="' . $chid . '">';

    echo '<div class="mc-row">';
    echo '<label class="mc-label">Nomor chapter<input type="number" step="any" name="number" class="mc-input" value="' . $num . '" placeholder="auto"></label>';
    echo '<label class="mc-label">Judul chapter<input type="text" name="title" class="mc-input" value="' . $title . '" maxlength="200" placeholder="mis. Sssss... Creeper!"></label>';
    echo '</div>';

    if ($isEdit && !empty($pages)) {
        echo '<fieldset class="mc-fieldset"><legend>Halaman saat ini (' . count($pages) . ')</legend>';
        echo '<div class="mc-existing-pages">';
        foreach ($pages as $p) {
            $pu = h((string)$p);
            echo '<label class="mc-existing-page">';
            echo '<input type="hidden" name="pages_existing[]" value="' . $pu . '">';
            echo '<img src="' . $pu . '" alt="" loading="lazy">';
            echo '<span class="mc-existing-remove"><input type="checkbox" name="remove_pages[]" value="' . $pu . '"> hapus</span>';
            echo '</label>';
        }
        echo '</div></fieldset>';
    }

    echo '<fieldset class="mc-fieldset"><legend>' . ($isEdit ? 'Tambah halaman' : 'Halaman komik / foto') . ' (pilih satu atau lebih cara)</legend>';

    echo '<label class="mc-label">1. Upload file gambar (bisa pilih banyak)';
    echo '<input type="file" name="page_files[]" class="mc-input" accept="image/jpeg,image/png,image/gif,image/webp,image/bmp" multiple></label>';

    echo '<div class="mc-label">2. Tempel gambar dari clipboard';
    echo '<div class="mc-paste-zone mc-paste-multi" data-target="pages_pasted" data-multi="1" tabindex="0">';
    echo '<span class="mc-paste-hint">Tempel di sini (Ctrl+V)</span> screenshot/gambar. Bisa tempel berkali-kali.';
    echo '<div class="mc-paste-preview"></div></div></div>';
    echo '<input type="hidden" name="pages_pasted[]" value="" class="mc-pasted-template" disabled>';
    echo '<div class="mc-pasted-list" data-pasted-for="pages_pasted"></div>';

    echo '<label class="mc-label">3. Atau paste URL gambar (satu per baris)';
    echo '<textarea name="pages_urls" class="mc-input" rows="3" placeholder="https://contoh.com/page1.jpg&#10;https://contoh.com/page2.jpg"></textarea></label>';
    echo '</fieldset>';

    echo '<button type="submit" class="mc-btn mc-btn-green mc-btn-block">' . ($isEdit ? 'Simpan Chapter' : 'Tambah Chapter') . '</button>';
    echo '</form>';
}

function render_settings(): void
{
    $csrf = h(csrf_token());
    echo '<h1>Pengaturan Admin</h1>';
    if (isset($_GET['saved'])) { echo '<p class="mc-ok">Password diubah.</p>'; }
    echo '<div class="mc-panel mc-form">';
    echo '<h2>Ganti password admin</h2>';
    echo '<form method="post" action="admin.php?action=password_save">';
    echo '<input type="hidden" name="_csrf" value="' . $csrf . '">';
    echo '<label class="mc-label">Password lama<input type="password" name="current" class="mc-input" required autocomplete="current-password"></label>';
    echo '<label class="mc-label">Password baru (min. 4 karakter)<input type="password" name="new" class="mc-input" required minlength="4" autocomplete="new-password"></label>';
    echo '<label class="mc-label">Ulangi password baru<input type="password" name="confirm" class="mc-input" required minlength="4" autocomplete="new-password"></label>';
    echo '<button type="submit" class="mc-btn mc-btn-green">Simpan Password</button>';
    echo '</form></div>';

    echo '<div class="mc-panel">';
    echo '<h2>Lokasi data</h2>';
    echo '<ul class="mc-muted">';
    echo '<li>Komik &amp; chapter: <code>data/comics.json</code></li>';
    echo '<li>Gambar yang ditempel: <code>uploads/</code></li>';
    echo '</ul></div>';
}

// --------------------------------------------------------------- helpers ----

function admin_fail(string $message): void
{
    http_response_code(400);
    layout_head('Error');
    render_admin_shell('dashboard', function () use ($message) {
        echo '<div class="mc-panel mc-center"><h1>Terjadi kesalahan</h1><p class="mc-error">' . h($message) . '</p><a class="mc-btn" href="javascript:history.back()">Kembali</a></div>';
    });
    exit;
}
