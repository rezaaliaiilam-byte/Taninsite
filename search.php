<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: search.php
 * نقش: جستجوی عادی + جستجوی زنده AJAX + هایلایت عبارت
 * مسیر: C:/xampp/htdocs/neonava/search.php
 * ============================================================
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/auth.php';

// ------------------------------------------------------------
// حالت تعمیرات
// ------------------------------------------------------------
checkMaintenanceMode();

// ------------------------------------------------------------
// گرفتن عبارت جستجو
// ------------------------------------------------------------
$q = trim(getInput('q'));
$ajax = getInt('ajax');

// ------------------------------------------------------------
// helper هایلایت عبارت جستجو
// ------------------------------------------------------------
/**
 * هایلایت کردن عبارت جستجو در متن
 *
 * @param string $text
 * @param string $query
 * @return string
 */
function highlightQuery(string $text, string $query): string
{
    if ($query === '') {
        return clean($text);
    }

    $safeText = clean($text);
    $safeQuery = preg_quote(clean($query), '/');

    return preg_replace(
        '/(' . $safeQuery . ')/iu',
        '<mark class="highlight-query">$1</mark>',
        $safeText
    );
}

/**
 * ساخت query جستجو
 *
 * @param string $query
 * @param int $limit
 * @param int $offset
 * @return array
 */
function searchPostsQuery(string $query, int $limit = 10, int $offset = 0): array
{
    $query = trim($query);

    if ($query === '') {
        return [];
    }

    $like = '%' . $query . '%';

    return dbFetchAll("
        SELECT
            p.*,
            c.name AS category_name,
            c.slug AS category_slug,
            c.color AS category_color,
            u.full_name AS author_name,
            u.id AS author_id
        FROM posts p
        INNER JOIN categories c ON c.id = p.category_id
        INNER JOIN users u ON u.id = p.author_id
        WHERE p.status = 'published'
          AND (
                p.title LIKE ?
             OR p.excerpt LIKE ?
             OR p.content LIKE ?
          )
        ORDER BY
            CASE
                WHEN p.title LIKE ? THEN 1
                WHEN p.excerpt LIKE ? THEN 2
                ELSE 3
            END,
            p.published_at DESC,
            p.created_at DESC
        LIMIT ? OFFSET ?
    ", [
        $like, $like, $like,
        $like, $like,
        $limit, $offset
    ]);
}

// ------------------------------------------------------------
// جستجوی AJAX
// ------------------------------------------------------------
if ($ajax === 1) {
    header('Content-Type: application/json; charset=utf-8');

    if ($q === '' || mb_strlen($q, 'UTF-8') < 2) {
        echo json_encode([
            'results' => []
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $results = searchPostsQuery($q, 6, 0);

    $payload = [];
    foreach ($results as $item) {
        $payload[] = [
            'id'    => (int)$item['id'],
            'title' => clean($item['title']),
            'url'   => postUrl($item['slug']),
            'image' => !empty($item['image']) ? postImage($item['image']) : '',
            'date'  => jalaliDateShort($item['published_at'] ?: $item['created_at']),
        ];
    }

    echo json_encode([
        'results' => $payload
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ------------------------------------------------------------
// صفحه‌بندی جستجوی عادی
// ------------------------------------------------------------
$currentPage = max(1, getInt('page', 1));
$postsPerPage = (int)getSetting('posts_per_page', '9');
if ($postsPerPage <= 0) {
    $postsPerPage = 9;
}

// فیلتر تاریخ
$filterYear  = getInt('year');
$filterMonth = getInt('month');
$currentYear = currentJalaliYear();
if ($filterYear < 0 || $filterYear > ($currentYear + 2)) $filterYear = 0;
if ($filterMonth < 1 || $filterMonth > 12) $filterMonth = 0;

$dateWhere  = '';
$dateParams = [];
if ($filterYear > 0 && $filterMonth > 0) {
    [$sGy, $sGm, $sGd] = jalaliToGregorian($filterYear, $filterMonth, 1);
    $endDay = ($filterMonth <= 6) ? 31 : (($filterMonth <= 11) ? 30 : 29);
    [$eGy, $eGm, $eGd] = jalaliToGregorian($filterYear, $filterMonth, $endDay);
    $dateWhere = " AND COALESCE(p.published_at, p.created_at) BETWEEN ? AND ?";
    $dateParams = [sprintf('%04d-%02d-%02d 00:00:00',$sGy,$sGm,$sGd), sprintf('%04d-%02d-%02d 23:59:59',$eGy,$eGm,$eGd)];
} elseif ($filterYear > 0) {
    [$sGy, $sGm, $sGd] = jalaliToGregorian($filterYear, 1, 1);
    [$eGy, $eGm, $eGd] = jalaliToGregorian($filterYear, 12, 29);
    $dateWhere = " AND COALESCE(p.published_at, p.created_at) BETWEEN ? AND ?";
    $dateParams = [sprintf('%04d-%02d-%02d 00:00:00',$sGy,$sGm,$sGd), sprintf('%04d-%02d-%02d 23:59:59',$eGy,$eGm,$eGd)];
}

// archiveMap برای dropdown
$archiveRows = dbFetchAll("SELECT COALESCE(published_at, created_at) AS archive_date FROM posts WHERE status='published' ORDER BY archive_date DESC");
$archiveMap = [];
foreach ($archiveRows as $row) {
    $ts = strtotime($row['archive_date']);
    if ($ts === false) continue;
    [$jy, $jm] = gregorianToJalali((int)date('Y',$ts),(int)date('m',$ts),(int)date('d',$ts));
    if (!isset($archiveMap[$jy])) $archiveMap[$jy] = [];
    if (!in_array($jm, $archiveMap[$jy], true)) $archiveMap[$jy][] = $jm;
}
krsort($archiveMap);
foreach ($archiveMap as $y => $months) rsort($archiveMap[$y]);

$totalItems = 0;
$results = [];

if ($q !== '') {
    $like = '%' . $q . '%';

    $totalItems = dbCount("
        SELECT COUNT(*)
        FROM posts p
        WHERE p.status = 'published'
          AND (
                p.title LIKE ?
             OR p.excerpt LIKE ?
             OR p.content LIKE ?
          )
          $dateWhere
    ", array_merge([$like, $like, $like], $dateParams));

    $pagination = getPagination($totalItems, $currentPage, $postsPerPage);

    // جستجو با فیلتر تاریخ
    $like2 = '%' . $q . '%';
    $results = dbFetchAll("
        SELECT
            p.*,
            c.name AS category_name,
            c.slug AS category_slug,
            c.color AS category_color,
            u.full_name AS author_name,
            u.id AS author_id
        FROM posts p
        INNER JOIN categories c ON c.id = p.category_id
        INNER JOIN users u ON u.id = p.author_id
        WHERE p.status = 'published'
          AND (
                p.title LIKE ?
             OR p.excerpt LIKE ?
             OR p.content LIKE ?
          )
          $dateWhere
        ORDER BY
            CASE
                WHEN p.title LIKE ? THEN 1
                WHEN p.excerpt LIKE ? THEN 2
                ELSE 3
            END,
            p.published_at DESC,
            p.created_at DESC
        LIMIT ? OFFSET ?
    ", array_merge([$like2, $like2, $like2], $dateParams, [$like2, $like2, $pagination['per_page'], $pagination['offset']]));
} else {
    $pagination = getPagination(0, 1, $postsPerPage);
}

// ------------------------------------------------------------
// ترندهای پیشنهادی برای جستجو
// ------------------------------------------------------------
$popularTags = dbFetchAll("
    SELECT
        t.id, t.name, t.slug,
        COUNT(pt.post_id) AS post_count
    FROM tags t
    LEFT JOIN post_tags pt ON pt.tag_id = t.id
    GROUP BY t.id
    HAVING post_count > 0
    ORDER BY post_count DESC, t.name ASC
    LIMIT 12
");

// ------------------------------------------------------------
// سایدبار: آخرین خبرها
// ------------------------------------------------------------
$latestPosts = dbFetchAll("
    SELECT
        p.id, p.title, p.slug, p.image, p.views, p.published_at, p.created_at
    FROM posts p
    WHERE p.status = 'published'
    ORDER BY p.published_at DESC, p.created_at DESC
    LIMIT 6
");

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle = $q !== '' ? ('نتایج جستجو برای: ' . $q) : 'جستجو';
$pageDescription = $q !== ''
    ? ('نتایج جستجو برای عبارت ' . $q . ' در طنین غرب')
    : 'جستجو در اخبار و مطالب سایت طنین غرب';

$pageKeywords = $q !== '' ? ('جستجو, ' . $q . ', اخبار') : 'جستجو, اخبار';
$pageType = 'website';
$pageUrl = pageUrl('search') . ($q !== '' ? '?q=' . urlencode($q) : ''); // [سئو] URL تمیز

$pageImage = getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))
    ? uploadUrl(getSetting('site_og_image', ''))
    : url('static/img/og-default.jpg');

$breadcrumbItems = [
    ['title' => 'جستجو', 'url' => '']
];

$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'SearchResultsPage',
    'name'     => $pageTitle,
    'description' => $pageDescription,
    'url'      => $pageUrl,
];

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-6">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">

        <!-- ================================================= -->
        <!-- ستون اصلی جستجو                                   -->
        <!-- ================================================= -->
        <div class="xl:col-span-8">

            <!-- هدر جستجو -->
            <section class="mb-6">
                <div class="rounded-[28px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
                    <div class="p-6 md:p-8 relative">
                        <div class="absolute inset-0 opacity-5 bg-gradient-to-br from-sky-500 to-cyan-500"></div>

                        <div class="relative z-10">
                            <div class="flex flex-wrap items-center gap-3 mb-4">
                                <span class="inline-flex px-4 py-2 rounded-full text-sm font-black bg-sky-600 text-white">
                                    <i class="bi bi-search ml-2"></i>
                                    جستجو
                                </span>

                                <?php if ($q !== ''): ?>
                                    <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                                        <?= formatNumber($totalItems) ?> نتیجه
                                    </span>
                                <?php endif; ?>
                            </div>

                            <h1 class="page-hero-title font-black leading-[1.7] text-slate-900 dark:text-white mb-4">
                                <?= $q !== '' ? 'نتایج جستجو برای: ' . clean($q) : 'جستجو در اخبار' ?>
                            </h1>

                            <p class="text-base md:text-lg text-slate-600 dark:text-slate-300 leading-9 max-w-4xl">
                                <?= $q !== '' ? 'نتایج مرتبط با عبارت جستجوی شما در میان خبرها و مطالب سایت' : 'برای یافتن سریع خبر یا موضوع موردنظر خود جستجو کنید.' ?>
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- فرم جستجو -->
            <section class="mb-6">
                <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 shadow-sm">
                    <form method="GET" action="" class="space-y-4">
                        <div class="relative">
                            <input type="text"
                                   name="q"
                                   value="<?= clean($q) ?>"
                                   class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 pr-5 pl-14 py-4 text-sm md:text-base outline-none focus:ring-2 focus:ring-sky-500/30"
                                   placeholder="عبارت موردنظر را وارد کنید..."
                                   autocomplete="off">
                            <button type="submit"
                                    class="absolute left-3 top-1/2 -translate-y-1/2 w-10 h-10 rounded-xl bg-sky-600 hover:bg-sky-700 text-white flex items-center justify-center transition">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>

                        <?php if (!empty($popularTags)): ?>
                            <div>
                                <div class="text-xs font-bold text-slate-500 dark:text-slate-400 mb-2">جستجوهای پیشنهادی</div>
                                <div class="flex flex-wrap gap-2">
                                    <?php foreach ($popularTags as $tag): ?>
                                        <a href="<?= url('search?q=' . urlencode($tag['name'])) ?>"
                                           class="inline-flex px-3 py-2 rounded-full border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300 hover:border-sky-400 hover:text-sky-600 dark:hover:text-sky-400 transition">
                                            #<?= clean($tag['name']) ?>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </section>

            <!-- فیلتر تاریخ جستجو -->
            <?php if ($q !== '' && !empty($archiveMap)): ?>
                <section class="mb-6">
                    <div class="date-filter-box">
                        <div class="date-filter-title">
                            <i class="bi bi-calendar3"></i>
                            محدود کردن نتایج به بازه زمانی
                            <?php if ($filterYear > 0): ?>
                                <span class="date-filter-active-badge" style="margin-right:auto">
                                    <i class="bi bi-check-circle-fill"></i>
                                    <?= $filterMonth > 0 ? clean(jalaliMonthName($filterMonth)).' '.toPersianDigits($filterYear) : 'سال '.toPersianDigits($filterYear) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <form method="GET" action="">
                            <input type="hidden" name="q" value="<?= clean($q) ?>">
                            <div class="date-filter-grid">
                                <div>
                                    <select name="year" class="date-filter-select">
                                        <option value="">همه سال‌ها</option>
                                        <?php foreach (array_keys($archiveMap) as $y): ?>
                                            <option value="<?= (int)$y ?>" <?= $filterYear === (int)$y ? 'selected' : '' ?>><?= toPersianDigits($y) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <select name="month" class="date-filter-select">
                                        <option value="">همه ماه‌ها</option>
                                        <?php for ($m = 1; $m <= 12; $m++): ?>
                                            <option value="<?= $m ?>" <?= $filterMonth === $m ? 'selected' : '' ?>><?= clean(jalaliMonthName($m)) ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div>
                                    <button type="submit" class="date-filter-btn w-full">
                                        <i class="bi bi-funnel"></i> اعمال
                                    </button>
                                </div>
                                <?php if ($filterYear > 0): ?>
                                <div>
                                    <a href="<?= url('search?q=' . urlencode($q)) ?>" class="date-filter-clear w-full text-center">
                                        <i class="bi bi-x-lg"></i> حذف فیلتر
                                    </a>
                                </div>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </section>
            <?php endif; ?>

            <!-- نتایج -->
            <section class="mb-8">
                <?php if ($q === ''): ?>
                    <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                        <?= renderEmptyState('عبارت جستجو را وارد کنید تا نتایج نمایش داده شوند.') ?>
                    </div>

                <?php elseif (!empty($results)): ?>
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-lg sm:text-2xl md:text-4xl font-black">نتایج جستجو</h2>
                        <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
                    </div>

                    <div class="space-y-5">
                        <?php foreach ($results as $post): ?>
                            <article class="grid grid-cols-1 md:grid-cols-12 gap-4 rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 shadow-sm hover:shadow-md transition">
                                <div class="md:col-span-8 order-2 md:order-1">
                                    <div class="mb-3 flex flex-wrap gap-2">
                                        <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold text-white"
                                              style="background-color: <?= clean($post['category_color']) ?>">
                                            <?= clean($post['category_name']) ?>
                                        </span>
                                    </div>

                                    <h3 class="text-base sm:text-xl md:text-3xl font-black leading-[1.65] sm:leading-[1.8] mb-3">
                                        <a href="<?= postUrl($post['slug']) ?>" class="hover:text-sky-600 dark:hover:text-sky-400 transition">
                                            <?= highlightQuery($post['title'], $q) ?>
                                        </a>
                                    </h3>

                                    <p class="text-sm text-slate-600 dark:text-slate-400 leading-8 mb-4">
                                        <?= highlightQuery($post['excerpt'] ?: generateExcerpt($post['content'], 150), $q) ?>
                                    </p>

                                    <div class="flex flex-wrap gap-2 text-[11px] text-slate-400">
                                        <span class="px-3 py-1 rounded-full border border-slate-200 dark:border-slate-700"><?= clean($post['author_name']) ?></span>
                                        <span class="px-3 py-1 rounded-full border border-slate-200 dark:border-slate-700"><?= jalaliDateShort($post['published_at'] ?: $post['created_at']) ?></span>
                                        <span class="px-3 py-1 rounded-full border border-slate-200 dark:border-slate-700"><?= formatNumber((int)$post['views']) ?> بازدید</span>
                                    </div>
                                </div>

                                <div class="md:col-span-4 order-1 md:order-2">
                                    <a href="<?= postUrl($post['slug']) ?>"
                                       class="block rounded-2xl overflow-hidden bg-slate-100 dark:bg-slate-800" style="aspect-ratio:16/9">
                                        <img src="<?= postImage($post['image']) ?>"
                                             alt="<?= clean($post['title']) ?>"
                                             class="w-full h-full object-cover object-top"
                                             loading="lazy">
                                    </a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($pagination['total_pages'] > 1): ?>
                        <div class="mt-8">
                            <?= renderPagination(
                                $pagination,
                                url('search'),
                                array_filter(['q' => $q, 'year' => $filterYear ?: null, 'month' => $filterMonth ?: null])
                            ) ?>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                        <?= renderEmptyState('هیچ نتیجه‌ای برای جستجوی شما پیدا نشد.') ?>
                    </div>
                <?php endif; ?>
            </section>

        </div>

        <!-- ================================================= -->
        <!-- سایدبار جستجو                                      -->
        <!-- ================================================= -->
        <aside class="xl:col-span-4 space-y-5">

            <!-- عبارت جستجو -->
            <?php if ($q !== ''): ?>
                <div class="sidebar-widget">
                    <div class="sidebar-widget-header">عبارت جستجو</div>
                    <div class="sidebar-widget-body">
                        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 px-4 py-4 bg-slate-50 dark:bg-slate-800">
                            <div class="flex items-center gap-3">
                                <span class="w-10 h-10 rounded-2xl bg-sky-600 text-white flex items-center justify-center">
                                    <i class="bi bi-search"></i>
                                </span>
                                <div>
                                    <div class="font-black text-base text-slate-900 dark:text-white">
                                        <?= clean($q) ?>
                                    </div>
                                    <div class="text-xs text-slate-400 mt-1">
                                        <?= formatNumber($totalItems) ?> نتیجه یافت شد
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- برچسب‌های پیشنهادی -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">جستجوهای پیشنهادی</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($popularTags)): ?>
                        <?php foreach ($popularTags as $tag): ?>
                            <a href="<?= url('search?q=' . urlencode($tag['name'])) ?>" class="sidebar-tag">
                                #<?= clean($tag['name']) ?>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?= renderEmptyState('موردی برای پیشنهاد وجود ندارد.') ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- آخرین خبرها -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">آخرین خبرها</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($latestPosts)): ?>
                        <?php foreach ($latestPosts as $lp): ?>
                            <div class="sidebar-post-item">
                                <a href="<?= postUrl($lp['slug']) ?>"
                                   class="w-20 h-16 rounded-xl overflow-hidden bg-slate-100 dark:bg-slate-800 flex-shrink-0">
                                    <img src="<?= postImage($lp['image']) ?>"
                                         alt="<?= clean($lp['title']) ?>"
                                         class="w-full h-full object-cover object-top"
                                         loading="lazy">
                                </a>
                                <div class="min-w-0 flex-1">
                                    <h4 class="font-bold text-sm leading-7 line-clamp-2 mb-1">
                                        <a href="<?= postUrl($lp['slug']) ?>" class="hover:text-sky-600 dark:hover:text-sky-400 transition">
                                            <?= clean($lp['title']) ?>
                                        </a>
                                    </h4>
                                    <div class="text-[11px] text-slate-400">
                                        <?= jalaliDateShort($lp['published_at'] ?: $lp['created_at']) ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?= renderEmptyState('آخرین خبرها در دسترس نیست.') ?>
                    <?php endif; ?>
                </div>
            </div>

        </aside>
    </div>
</div>

<?php require_once __DIR__ . '/core/footer.php'; ?>