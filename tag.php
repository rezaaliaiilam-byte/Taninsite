<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: tag.php
 * نقش: نمایش خبرهای مرتبط با یک برچسب + صفحه‌بندی + سایدبار
 * مسیر: C:/xampp/htdocs/neonava/tag.php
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
// گرفتن slug برچسب
// ------------------------------------------------------------
$slug = trim(getInput('slug'));

if ($slug === '') {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

// ------------------------------------------------------------
// دریافت برچسب
// ------------------------------------------------------------
$tag = dbFetchOne("
    SELECT *
    FROM tags
    WHERE slug = ?
    LIMIT 1
", [$slug]);

if (!$tag) {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

// ------------------------------------------------------------
// تعداد کل پست‌های این برچسب
// ------------------------------------------------------------
// ------------------------------------------------------------
// فیلتر تاریخ شمسی
// ------------------------------------------------------------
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

// archiveMap برای این تگ
$archiveRows = dbFetchAll("
    SELECT COALESCE(p.published_at, p.created_at) AS archive_date
    FROM post_tags pt INNER JOIN posts p ON p.id = pt.post_id
    WHERE pt.tag_id = ? AND p.status = 'published'
    ORDER BY archive_date DESC
", [(int)$tag['id']]);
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

$totalItems = dbCount("
    SELECT COUNT(*)
    FROM post_tags pt
    INNER JOIN posts p ON p.id = pt.post_id
    WHERE pt.tag_id = ?
      AND p.status = 'published'
      $dateWhere
", array_merge([(int)$tag['id']], $dateParams));

// ------------------------------------------------------------
// صفحه‌بندی
// ------------------------------------------------------------
$postsPerPage = (int)getSetting('posts_per_page', '9');
if ($postsPerPage <= 0) {
    $postsPerPage = 9;
}

$currentPage = max(1, getInt('page', 1));
$pagination = getPagination($totalItems, $currentPage, $postsPerPage);

// ------------------------------------------------------------
// دریافت خبرهای این برچسب
// ------------------------------------------------------------
$posts = dbFetchAll("
    SELECT
        p.*,
        c.name AS category_name,
        c.slug AS category_slug,
        c.color AS category_color,
        u.full_name AS author_name,
        u.id AS author_id
    FROM post_tags pt
    INNER JOIN posts p ON p.id = pt.post_id
    INNER JOIN categories c ON c.id = p.category_id
    INNER JOIN users u ON u.id = p.author_id
    WHERE pt.tag_id = ?
      AND p.status = 'published'
      $dateWhere
    ORDER BY p.published_at DESC, p.created_at DESC, p.is_breaking DESC, p.is_featured DESC
    LIMIT ? OFFSET ?
", array_merge([(int)$tag['id']], $dateParams, [$pagination['per_page'], $pagination['offset']]));

// ------------------------------------------------------------
// پست شاخص این برچسب
// ------------------------------------------------------------
$featuredPost = !empty($posts) ? $posts[0] : null;

// ------------------------------------------------------------
// برچسب‌های پرکاربرد برای سایدبار
// ------------------------------------------------------------
$popularTags = dbFetchAll("
    SELECT
        t.id,
        t.name,
        t.slug,
        COUNT(pt.post_id) AS post_count
    FROM tags t
    LEFT JOIN post_tags pt ON pt.tag_id = t.id
    LEFT JOIN posts p ON p.id = pt.post_id AND p.status = 'published'
    GROUP BY t.id
    ORDER BY post_count DESC, t.name ASC
    LIMIT 20
");

// ------------------------------------------------------------
// آخرین خبرهای مرتبط با این برچسب
// ------------------------------------------------------------
$sidebarPosts = dbFetchAll("
    SELECT
        p.id, p.title, p.slug, p.image, p.views, p.published_at, p.created_at
    FROM post_tags pt
    INNER JOIN posts p ON p.id = pt.post_id
    WHERE pt.tag_id = ?
      AND p.status = 'published'
    ORDER BY p.published_at DESC, p.created_at DESC
    LIMIT 6
", [(int)$tag['id']]);

// ------------------------------------------------------------
// آخرین خبرهای عمومی
// ------------------------------------------------------------
$latestPosts = dbFetchAll("
    SELECT id, title, slug, image, views, published_at, created_at
    FROM posts
    WHERE status = 'published'
    ORDER BY published_at DESC, created_at DESC
    LIMIT 5
");

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle = 'برچسب: ' . $tag['name'];
$pageDescription = 'آخرین خبرهای مرتبط با برچسب ' . $tag['name'] . ' در طنین غرب.';
$pageKeywords = $tag['name'] . ', اخبار, برچسب, خبر';
$pageType = 'website';
$pageUrl = tagUrl($tag['slug']);

if ($featuredPost && !empty($featuredPost['image']) && uploadedFileExists($featuredPost['image'])) {
    $pageImage = uploadUrl($featuredPost['image']);
} elseif (getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))) {
    $pageImage = uploadUrl(getSetting('site_og_image', ''));
} else {
    $pageImage = url('static/img/og-default.jpg');
}

$breadcrumbItems = [
    ['title' => 'برچسب‌ها', 'url' => ''],
    ['title' => $tag['name'], 'url' => '']
];

$jsonLd = [
    '@context'    => 'https://schema.org',
    '@type'       => 'CollectionPage',
    'name'        => $pageTitle,
    'description' => $pageDescription,
    'url'         => $pageUrl,
    'inLanguage'  => 'fa',
    'isPartOf'    => ['@type' => 'WebSite', 'name' => getSetting('site_name', 'طنین غرب'), 'url' => getSetting('site_url', BASE_URL)],
];

// [سئو] rel="prev" و rel="next" برای صفحه‌بندی
if ($pagination['has_prev']) {
    $paginationPrev = tagUrl($tag['slug']) . '?page=' . ($pagination['current_page'] - 1);
}
if ($pagination['has_next']) {
    $paginationNext = tagUrl($tag['slug']) . '?page=' . ($pagination['current_page'] + 1);
}

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-6">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">

        <!-- ================================================= -->
        <!-- ستون اصلی                                          -->
        <!-- ================================================= -->
        <div class="xl:col-span-8">

            <!-- هدر برچسب -->
            <section class="mb-6">
                <div class="rounded-[28px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
                    <div class="p-6 md:p-8 relative">
                        <div class="absolute inset-0 opacity-5 bg-gradient-to-br from-sky-500 to-cyan-500"></div>

                        <div class="relative z-10">
                            <div class="flex flex-wrap items-center gap-3 mb-4">
                                <span class="inline-flex px-4 py-2 rounded-full text-sm font-black bg-sky-600 text-white">
                                    #<?= clean($tag['name']) ?>
                                </span>

                                <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                                    <?= formatNumber($totalItems) ?> خبر
                                </span>
                            </div>

                            <h1 class="page-hero-title font-black leading-[1.7] text-slate-900 dark:text-white mb-4">
                                برچسب: <?= clean($tag['name']) ?>
                            </h1>

                            <p class="text-base md:text-lg text-slate-600 dark:text-slate-300 leading-9 max-w-4xl">
                                آخرین خبرها و گزارش‌های مرتبط با این برچسب را در این صفحه مشاهده می‌کنید.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- فیلتر تاریخ -->
            <?php if (!empty($archiveMap)): ?>
                <section class="mb-6">
                    <div class="date-filter-box">
                        <div class="date-filter-title">
                            <i class="bi bi-calendar3"></i>
                            فیلتر بر اساس تاریخ
                            <?php if ($filterYear > 0): ?>
                                <span class="date-filter-active-badge" style="margin-right:auto">
                                    <i class="bi bi-check-circle-fill"></i>
                                    <?= $filterMonth > 0 ? clean(jalaliMonthName($filterMonth)).' '.toPersianDigits($filterYear) : 'سال '.toPersianDigits($filterYear) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <form method="GET" action="">
                            <input type="hidden" name="slug" value="<?= clean($tag['slug']) ?>">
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
                                    <a href="<?= tagUrl($tag['slug']) ?>" class="date-filter-clear w-full text-center">
                                        <i class="bi bi-x-lg"></i> حذف فیلتر
                                    </a>
                                </div>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </section>
            <?php endif; ?>

            <!-- پست شاخص -->
            <?php if ($featuredPost): ?>
                <section class="mb-8">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-base sm:text-2xl md:text-4xl font-black">خبر شاخص این برچسب</h2>
                        <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
                    </div>

                    <article class="rounded-[30px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
                        <a href="<?= postUrl($featuredPost['slug']) ?>" class="block">
                            <div class="relative h-[320px] md:h-[430px] overflow-hidden">
                                <img src="<?= postImage($featuredPost['image']) ?>"
                                     alt="<?= clean($featuredPost['title']) ?>"
                                     class="w-full h-full object-cover object-top"
                                     loading="eager">
                                <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/20 to-transparent"></div>

                                <div class="absolute top-4 right-4 flex flex-wrap gap-2">
                                    <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold text-white"
                                          style="background-color: <?= clean($featuredPost['category_color']) ?>">
                                        <?= clean($featuredPost['category_name']) ?>
                                    </span>

                                    <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-sky-600 text-white">
                                        #<?= clean($tag['name']) ?>
                                    </span>
                                </div>

                                <div class="absolute bottom-0 right-0 left-0 p-5 md:p-6 text-white">
                                    <h3 class="text-base sm:text-xl md:text-4xl font-black leading-[1.65] sm:leading-[1.8] mb-3">
                                        <?= clean($featuredPost['title']) ?>
                                    </h3>
                                    <p class="text-sm md:text-base text-white/85 leading-8 line-clamp-2 md:line-clamp-3 mb-4">
                                        <?= clean($featuredPost['excerpt'] ?: generateExcerpt($featuredPost['content'], 180)) ?>
                                    </p>
                                    <div class="flex flex-wrap items-center gap-4 text-xs md:text-sm text-white/80">
                                        <span><i class="bi bi-person ml-1"></i><?= clean($featuredPost['author_name']) ?></span>
                                        <span><i class="bi bi-clock ml-1"></i><?= timeAgo($featuredPost['published_at'] ?: $featuredPost['created_at']) ?></span>
                                        <span><i class="bi bi-eye ml-1"></i><?= formatNumber((int)$featuredPost['views']) ?> بازدید</span>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </article>
                </section>
            <?php endif; ?>

            <!-- لیست خبرها -->
            <section class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg sm:text-2xl md:text-4xl font-black">خبرهای این برچسب</h2>
                    <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
                </div>

                <?php if (!empty($posts)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <?php foreach ($posts as $index => $post): ?>
                            <?php if ($featuredPost && $index === 0): continue; endif; ?>
                            <article class="rounded-[26px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md transition">
                                <a href="<?= postUrl($post['slug']) ?>" class="block">
                                    <div class="news-card-thumb relative">
                                        <img src="<?= postImage($post['image']) ?>"
                                             alt="<?= clean($post['title']) ?>"
                                             class="w-full h-full object-cover object-top"
                                             loading="lazy">
                                        <div class="absolute top-4 right-4 flex flex-wrap gap-2">
                                            <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold text-white"
                                                  style="background-color: <?= clean($post['category_color']) ?>">
                                                <?= clean($post['category_name']) ?>
                                            </span>
                                            <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold bg-sky-600 text-white">
                                                #<?= clean($tag['name']) ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="p-4">
                                        <h3 class="font-black text-xl leading-[1.9] line-clamp-2 mb-3">
                                            <?= clean($post['title']) ?>
                                        </h3>

                                        <p class="text-sm text-slate-600 dark:text-slate-400 leading-8 line-clamp-2 mb-4">
                                            <?= clean($post['excerpt'] ?: generateExcerpt($post['content'], 110)) ?>
                                        </p>

                                        <div class="flex flex-wrap gap-2 text-[11px] text-slate-400">
                                            <span class="px-3 py-1 rounded-full border border-slate-200 dark:border-slate-700"><?= clean($post['author_name']) ?></span>
                                            <span class="px-3 py-1 rounded-full border border-slate-200 dark:border-slate-700"><?= jalaliDateShort($post['published_at'] ?: $post['created_at']) ?></span>
                                            <span class="px-3 py-1 rounded-full border border-slate-200 dark:border-slate-700"><?= formatNumber((int)$post['views']) ?> بازدید</span>
                                        </div>
                                    </div>
                                </a>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($pagination['total_pages'] > 1): ?>
                        <div class="mt-8">
                            <?= renderPagination(
                                $pagination,
                                url('tag.php'),
                                array_filter(['slug' => $tag['slug'], 'year' => $filterYear ?: null, 'month' => $filterMonth ?: null])
                            ) ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                        <?= renderEmptyState('در این برچسب هنوز خبری برای نمایش وجود ندارد.') ?>
                    </div>
                <?php endif; ?>
            </section>

        </div>

        <!-- ================================================= -->
        <!-- سایدبار                                            -->
        <!-- ================================================= -->
        <aside class="xl:col-span-4 space-y-5">

            <!-- باکس برچسب فعلی -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">برچسب فعلی</div>
                <div class="sidebar-widget-body">
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-700 px-4 py-4 bg-slate-50 dark:bg-slate-800">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span class="w-10 h-10 rounded-2xl bg-sky-600 text-white flex items-center justify-center">
                                    <i class="bi bi-tag-fill"></i>
                                </span>
                                <div>
                                    <div class="font-black text-base text-slate-900 dark:text-white">
                                        #<?= clean($tag['name']) ?>
                                    </div>
                                    <div class="text-xs text-slate-400 mt-1">
                                        <?= formatNumber($totalItems) ?> خبر مرتبط
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- مطالب بیشتر از این برچسب -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">مطالب بیشتر با این برچسب</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($sidebarPosts)): ?>
                        <?php foreach ($sidebarPosts as $sp): ?>
                            <div class="sidebar-post-item">
                                <a href="<?= postUrl($sp['slug']) ?>"
                                   class="w-20 h-16 rounded-xl overflow-hidden bg-slate-100 dark:bg-slate-800 flex-shrink-0">
                                    <img src="<?= postImage($sp['image']) ?>"
                                         alt="<?= clean($sp['title']) ?>"
                                         class="w-full h-full object-cover object-top"
                                         loading="lazy">
                                </a>
                                <div class="min-w-0 flex-1">
                                    <h4 class="font-bold text-sm leading-7 line-clamp-2 mb-1">
                                        <a href="<?= postUrl($sp['slug']) ?>" class="hover:text-sky-600 dark:hover:text-sky-400 transition">
                                            <?= clean($sp['title']) ?>
                                        </a>
                                    </h4>
                                    <div class="text-[11px] text-slate-400 flex items-center gap-3">
                                        <span><?= timeAgo($sp['published_at'] ?: $sp['created_at']) ?></span>
                                        <span><?= formatNumber((int)$sp['views']) ?> بازدید</span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?= renderEmptyState('موردی برای این برچسب وجود ندارد.') ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- برچسب‌های پرکاربرد -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">برچسب‌های پرکاربرد</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($popularTags)): ?>
                        <?php foreach ($popularTags as $pt): ?>
                            <?php if ((int)$pt['post_count'] <= 0) continue; ?>
                            <a href="<?= tagUrl($pt['slug']) ?>" class="sidebar-tag">
                                #<?= clean($pt['name']) ?>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?= renderEmptyState('برچسب پرکاربردی یافت نشد.') ?>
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