<?php
/**
 * MineKomik - halaman publik (reader komik)
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';

$page = isset($_GET['page']) ? (string)$_GET['page'] : 'home';

// ------------------------------------------------------------ comic detail ----
if ($page === 'comic') {
    $id = isset($_GET['id']) ? (string)$_GET['id'] : '';
    $db = load_db();
    $comic = find_comic($db, $id);
    if ($comic === null) {
        http_response_code(404);
        layout_head('Komik tidak ditemukan');
        layout_header();
        echo '<div class="mc-panel mc-center"><h1>Komik tidak ditemukan</h1><p>Mungkin sudah dihapus.</p><a class="mc-btn" href="index.php">Kembali ke beranda</a></div>';
        layout_footer();
        exit;
    }
    render_comic($comic);
    exit;
}

// --------------------------------------------------------------- read chapter ----
if ($page === 'read') {
    $id  = isset($_GET['id']) ? (string)$_GET['id'] : '';
    $chn = isset($_GET['ch']) ? (string)$_GET['ch'] : '';
    $db  = load_db();
    $comic = find_comic($db, $id);
    $chapters = $comic['chapters'] ?? [];
    $chapterIndex = -1;
    if ($comic !== null) {
        foreach ($chapters as $i => $ch) {
            if ((string)($ch['id'] ?? '') === $chn) { $chapterIndex = (int)$i; break; }
        }
    }
    if ($comic === null || $chapterIndex < 0) {
        http_response_code(404);
        layout_head('Chapter tidak ditemukan');
        layout_header();
        echo '<div class="mc-panel mc-center"><h1>Chapter tidak ditemukan</h1><a class="mc-btn" href="index.php">Kembali ke beranda</a></div>';
        layout_footer();
        exit;
    }
    render_reader($comic, $chapters, $chapterIndex);
    exit;
}

// ------------------------------------------------------------------ home ----
render_home(load_db());

// ============================================================== renderers ----

function render_home(array $db): void
{
    $comics = $db['comics'];
    usort($comics, fn($a, $b) => ((int)($b['updated'] ?? 0)) <=> ((int)($a['updated'] ?? 0)));

    layout_head('Beranda');
    layout_header('home');

    echo '<section class="mc-hero mc-panel">';
    echo '<div class="mc-hero-blocks" aria-hidden="true"></div>';
    echo '<h1>' . h(APP_NAME) . '</h1>';
    echo '<p>' . h(APP_TAGLINE) . ' - koleksi komik &amp; foto tema Minecraft. Admin bisa menempelkan komiknya sendiri.</p>';
    echo '<a class="mc-btn mc-btn-green" href="admin.php">+ Tambah Komik (Admin)</a>';
    echo '</section>';

    // Pemilik / pencipta website
    echo '<section class="mc-motto-banner mc-panel">';
    echo '<span class="mc-motto-star" aria-hidden="true">★</span>';
    echo '<div><strong>' . h(SITE_OWNER) . '</strong>';
    echo '<p>Pemilik &amp; pencipta <em>' . h(APP_NAME) . '</em>. Website ini punya <em>' . h(SITE_OWNER) . '</em>.</p></div>';
    echo '</section>';

    if (empty($comics)) {
        echo '<div class="mc-panel mc-center"><h2>Belum ada komik</h2><p>Masuk ke <a href="admin.php">halaman Admin</a> untuk menempelkan komik atau foto pertama.</p></div>';
        layout_footer();
        return;
    }

    echo '<section class="mc-section">';
    echo '<h2 class="mc-section-title">Semua Komik <span class="mc-count">' . count($comics) . '</span></h2>';
    echo '<div class="mc-grid">';
    foreach ($comics as $c) {
        render_comic_card($c);
    }
    echo '</div></section>';

    layout_footer();
}

function render_comic_card(array $c): void
{
    $id     = h((string)($c['id'] ?? ''));
    $title  = h((string)($c['title'] ?? 'Tanpa judul'));
    $author = h((string)($c['author'] ?? ''));
    $cover  = (string)($c['cover'] ?? '');
    $nCh    = count($c['chapters'] ?? []);
    $status = (($c['status'] ?? 'ongoing') === 'completed') ? 'Tamat' : 'Ongoing';
    $statusCls = (($c['status'] ?? 'ongoing') === 'completed') ? 'mc-tag-green' : 'mc-tag-gold';
    $desc   = h(mb_substr((string)($c['description'] ?? ''), 0, 120));

    echo '<a class="mc-card" href="index.php?page=comic&id=' . $id . '">';
    echo '  <span class="mc-card-cover">';
    if ($cover !== '') {
        echo '<img src="' . h($cover) . '" alt="Cover ' . $title . '" loading="lazy">';
    } else {
        echo '<span class="mc-no-cover">?</span>';
    }
    echo '    <span class="mc-tag ' . $statusCls . '">' . $status . '</span>';
    echo '  </span>';
    echo '  <span class="mc-card-body">';
    echo '    <span class="mc-card-title">' . $title . '</span>';
    if ($author !== '') { echo '<span class="mc-card-author">oleh ' . $author . '</span>'; }
    echo '    <span class="mc-card-meta">' . $nCh . ' chapter</span>';
    if ($desc !== '')   { echo '<span class="mc-card-desc">' . $desc . '</span>'; }
    echo '  </span>';
    echo '</a>';
}

function render_comic(array $c): void
{
    $id     = h((string)$c['id']);
    $title  = h((string)($c['title'] ?? 'Tanpa judul'));
    $author = h((string)($c['author'] ?? ''));
    $desc   = nl2br(h((string)($c['description'] ?? '')));
    $cover  = (string)($c['cover'] ?? '');
    $chapters = $c['chapters'] ?? [];
    usort($chapters, fn($a, $b) => ((float)($a['number'] ?? 0)) <=> ((float)($b['number'] ?? 0)));
    $status = (($c['status'] ?? 'ongoing') === 'completed') ? 'Tamat' : 'Ongoing';

    layout_head((string)($c['title'] ?? 'Komik'));
    layout_header();

    echo '<article class="mc-comic">';
    echo '<a class="mc-btn mc-btn-stone mc-back" href="index.php">&larr; Beranda</a>';
    echo '<div class="mc-comic-head mc-panel">';
    if ($cover !== '') { echo '<img class="mc-comic-cover" src="' . h($cover) . '" alt="Cover ' . $title . '">'; }
    echo '<div class="mc-comic-info">';
    echo '<h1>' . $title . '</h1>';
    echo '<p class="mc-meta-line"><span class="mc-tag mc-tag-gold">' . $status . '</span> ';
    if ($author !== '') { echo 'oleh <strong>' . $author . '</strong> · '; }
    echo count($chapters) . ' chapter</p>';
    if ($desc !== '') { echo '<p class="mc-desc">' . $desc . '</p>'; }
    echo '</div></div>';

    echo '<section class="mc-panel mc-chapters">';
    echo '<h2>Daftar Chapter</h2>';
    if (empty($chapters)) {
        echo '<p class="mc-muted">Belum ada chapter. Admin bisa menambahkan chapter di <a href="admin.php?action=comic&id=' . $id . '">halaman Admin</a>.</p>';
    } else {
        echo '<ul class="mc-chapter-list">';
        foreach ($chapters as $ch) {
            $chid  = h((string)($ch['id'] ?? ''));
            $num   = h((string)($ch['number'] ?? ''));
            $ctitle = h((string)($ch['title'] ?? ''));
            $npages = count($ch['pages'] ?? []);
            echo '<li><a class="mc-chapter-row" href="index.php?page=read&id=' . $id . '&ch=' . $chid . '">';
            echo '<span class="mc-ch-num">Ch. ' . $num . '</span>';
            echo '<span class="mc-ch-title">' . ($ctitle !== '' ? $ctitle : 'Chapter ' . $num) . '</span>';
            echo '<span class="mc-ch-pages">' . $npages . ' hal</span>';
            echo '<span class="mc-ch-go">&rsaquo;</span>';
            echo '</a></li>';
        }
        echo '</ul>';
    }
    echo '</section></article>';

    layout_footer();
}

function render_reader(array $c, array $chapters, int $index): void
{
    usort($chapters, fn($a, $b) => ((float)($a['number'] ?? 0)) <=> ((float)($b['number'] ?? 0)));
    $chn = isset($_GET['ch']) ? (string)$_GET['ch'] : '';
    $index = 0;
    foreach ($chapters as $i => $ch) {
        if ((string)($ch['id'] ?? '') === $chn) { $index = (int)$i; break; }
    }

    $id    = h((string)$c['id']);
    $title = h((string)($c['title'] ?? 'Komik'));
    $ch    = $chapters[$index];
    $num   = h((string)($ch['number'] ?? ($index + 1)));
    $ctitle = h((string)($ch['title'] ?? ''));
    $pages = array_values(array_filter((array)($ch['pages'] ?? []), fn($p) => is_string($p) && $p !== ''));

    $prev = $index > 0 ? $chapters[$index - 1] : null;
    $next = $index < count($chapters) - 1 ? $chapters[$index + 1] : null;

    $pageTitle = (string)($c['title'] ?? 'Komik') . ' - Chapter ' . (string)($ch['number'] ?? ($index + 1));
    layout_head($pageTitle);
    layout_header();

    echo '<article class="mc-reader">';
    echo '<div class="mc-reader-bar mc-panel">';
    echo '<a class="mc-btn mc-btn-stone" href="index.php?page=comic&id=' . $id . '">&larr; ' . $title . '</a>';
    echo '<span class="mc-reader-title">Chapter ' . $num . ($ctitle !== '' ? ' · ' . $ctitle : '') . '</span>';
    echo '<span class="mc-reader-count">' . count($pages) . ' halaman</span>';
    echo '</div>';

    render_chapter_nav($id, $prev, $next);

    echo '<div class="mc-pages">';
    if (empty($pages)) {
        echo '<div class="mc-panel mc-center"><p>Chapter ini belum punya halaman/gambar. Admin bisa menambahkan di halaman Admin.</p></div>';
    } else {
        $n = 0;
        foreach ($pages as $p) {
            $n++;
            echo '<figure class="mc-page">';
            echo '<img src="' . h($p) . '" alt="Halaman ' . $n . '" loading="lazy">';
            echo '<figcaption>' . $n . ' / ' . count($pages) . '</figcaption>';
            echo '</figure>';
        }
    }
    echo '</div>';

    render_chapter_nav($id, $prev, $next);

    echo '</article>';
    layout_footer();
}

function render_chapter_nav(string $id, ?array $prev, ?array $next): void
{
    echo '<nav class="mc-chapternav">';
    if ($prev !== null) {
        echo '<a class="mc-btn mc-btn-stone" href="index.php?page=read&id=' . $id . '&ch=' . h((string)$prev['id']) . '">&larr; Chapter ' . h((string)($prev['number'] ?? '')) . '</a>';
    } else {
        echo '<span class="mc-btn mc-btn-stone mc-disabled">&larr; -</span>';
    }
    echo '<a class="mc-btn" href="index.php?page=comic&id=' . $id . '">Daftar Chapter</a>';
    if ($next !== null) {
        echo '<a class="mc-btn mc-btn-green" href="index.php?page=read&id=' . $id . '&ch=' . h((string)$next['id']) . '">Chapter ' . h((string)($next['number'] ?? '')) . ' &rarr;</a>';
    } else {
        echo '<span class="mc-btn mc-btn-green mc-disabled">- &rarr;</span>';
    }
    echo '</nav>';
}
