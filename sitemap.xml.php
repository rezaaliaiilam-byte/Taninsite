<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: sitemap.xml.php
 * نقش: تولید داینامیک sitemap.xml — [سئو] URL تمیز + lastmod
 * دسترسی: domain.com/sitemap.xml  (از طریق htaccess روت می‌شود)
 * ============================================================
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/auth.php';

header('Content-Type: application/xml; charset=utf-8');
header('X-Robots-Tag: noindex');

// کش ساده — اگر فایل کش وجود داشت و کمتر از ۶ ساعت پیش ساخته شده بود
$cacheFile = __DIR__ . '/logs/sitemap_cache.xml';
$cacheTime = 6 * 3600; // 6 ساعت

if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTime) {
    readfile($cacheFile);
    exit;
}

$baseUrl = rtrim(BASE_URL, '/');

ob_start();

echo '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

// ─── صفحات ثابت ──────────────────────────────────────────
// [سئو] URL تمیز بدون .php
$staticPages = [
    ['url' => $baseUrl . '/',             'priority' => '1.0', 'freq' => 'daily',   'mod' => date('Y-m-d')],
    ['url' => $baseUrl . '/archive',      'priority' => '0.8', 'freq' => 'daily',   'mod' => date('Y-m-d')],
    ['url' => $baseUrl . '/authors',      'priority' => '0.6', 'freq' => 'weekly',  'mod' => date('Y-m-d')],
    ['url' => $baseUrl . '/editor-picks', 'priority' => '0.6', 'freq' => 'weekly',  'mod' => date('Y-m-d')],
    ['url' => $baseUrl . '/about',        'priority' => '0.5', 'freq' => 'monthly', 'mod' => date('Y-m-d')],
    ['url' => $baseUrl . '/contact',      'priority' => '0.5', 'freq' => 'monthly', 'mod' => date('Y-m-d')],
];

foreach ($staticPages as $page) {
    echo "  <url>\n";
    echo "    <loc>" . htmlspecialchars($page['url']) . "</loc>\n";
    echo "    <lastmod>" . $page['mod'] . "</lastmod>\n";
    echo "    <changefreq>" . $page['freq'] . "</changefreq>\n";
    echo "    <priority>" . $page['priority'] . "</priority>\n";
    echo "  </url>\n";
}

// ─── دسته‌بندی‌ها ─────────────────────────────────────────
// [سئو] URL تمیز: /category/{slug}
$categories = dbFetchAll("SELECT slug FROM categories ORDER BY sort_order ASC, name ASC");
foreach ($categories as $cat) {
    echo "  <url>\n";
    echo "    <loc>" . htmlspecialchars($baseUrl . '/category/' . $cat['slug']) . "</loc>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.7</priority>\n";
    echo "  </url>\n";
}

// ─── برچسب‌ها ─────────────────────────────────────────────
// [سئو] URL تمیز: /tag/{slug}
$tags = dbFetchAll("SELECT slug FROM tags ORDER BY name ASC");
foreach ($tags as $tag) {
    echo "  <url>\n";
    echo "    <loc>" . htmlspecialchars($baseUrl . '/tag/' . $tag['slug']) . "</loc>\n";
    echo "    <changefreq>weekly</changefreq>\n";
    echo "    <priority>0.5</priority>\n";
    echo "  </url>\n";
}

// ─── نویسندگان ───────────────────────────────────────────
// [سئو] URL تمیز: /writer/{id}
$authors = dbFetchAll("SELECT id FROM users WHERE is_active = 1 ORDER BY id ASC");
foreach ($authors as $author) {
    echo "  <url>\n";
    echo "    <loc>" . htmlspecialchars($baseUrl . '/writer/' . (int)$author['id']) . "</loc>\n";
    echo "    <changefreq>weekly</changefreq>\n";
    echo "    <priority>0.5</priority>\n";
    echo "  </url>\n";
}

// ─── مقالات/اخبار ────────────────────────────────────────
// [سئو] URL تمیز: /news/{slug} + lastmod از updated_at یا published_at
$posts = dbFetchAll("
    SELECT slug,
           COALESCE(updated_at, published_at, created_at) AS last_mod,
           published_at
    FROM posts
    WHERE status = 'published'
    ORDER BY published_at DESC, created_at DESC
");

foreach ($posts as $post) {
    $lastmod = !empty($post['last_mod'])
        ? date('Y-m-d', strtotime($post['last_mod']))
        : date('Y-m-d');

    echo "  <url>\n";
    echo "    <loc>" . htmlspecialchars($baseUrl . '/news/' . $post['slug']) . "</loc>\n";
    echo "    <lastmod>" . $lastmod . "</lastmod>\n";
    echo "    <changefreq>weekly</changefreq>\n";
    echo "    <priority>0.8</priority>\n";
    echo "  </url>\n";
}

echo '</urlset>' . PHP_EOL;

$xmlContent = ob_get_clean();

// ذخیره در فایل کش
$cacheDir = dirname($cacheFile);
if (is_writable($cacheDir)) {
    file_put_contents($cacheFile, $xmlContent, LOCK_EX);
}

echo $xmlContent;
