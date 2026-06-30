<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: category.php
 * نقش: نمایش خبرهای یک دسته + زیردسته‌ها + صفحه‌بندی + سایدبار
 * مسیر: C:/xampp/htdocs/neonava/category.php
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
// گرفتن slug دسته
// ------------------------------------------------------------
$slug = trim(getInput('slug'));

if ($slug === '') {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

// ------------------------------------------------------------
// دریافت دسته‌بندی
// ------------------------------------------------------------
$category = dbFetchOne("
    SELECT *
    FROM categories
    WHERE slug = ?
    LIMIT 1
", [$slug]);

if (!$category) {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

// ------------------------------------------------------------
// دریافت زیردسته‌ها
// ------------------------------------------------------------
$children = dbFetchAll("
    SELECT *
    FROM categories
    WHERE parent_id = ?
    ORDER BY sort_order ASC, name ASC
", [(int)$category['id']]);

// ------------------------------------------------------------
// تعیین دسته‌های مجاز
// ------------------------------------------------------------
$categoryIds = [(int)$category['id']];
if (!empty($children)) {
    foreach ($children as $child) {
        $categoryIds[] = (int)$child['id'];
    }
}

// ------------------------------------------------------------
// فیلتر تاریخ شمسی
// ------------------------------------------------------------
$filterYear  = getInt('year');
$filterMonth = getInt('month');
$currentYear = currentJalaliYear();

if ($filterYear < 0 || $filterYear > ($currentYear + 2)) $filterYear = 0;
if ($filterMonth < 1 || $filterMonth > 12) $filterMonth = 0;

// ساخت بازه میلادی
$dateWhere  = '';
$dateParams = [];
if ($filterYear > 0 && $filterMonth > 0) {
    [$sGy, $sGm, $sGd] = jalaliToGregorian($filterYear, $filterMonth, 1);
    $endDay = ($filterMonth <= 6) ? 31 : (($filterMonth <= 11) ? 30 : 29);
    [$eGy, $eGm, $eGd] = jalaliToGregorian($filterYear, $filterMonth, $endDay);
    $dateWhere = " AND COALESCE(p.published_at, p.created_at) BETWEEN ? AND ?";
    $dateParams = [
        sprintf('%04d-%02d-%02d 00:00:00', $sGy, $sGm, $sGd),
        sprintf('%04d-%02d-%02d 23:59:59', $eGy, $eGm, $eGd),
    ];
} elseif ($filterYear > 0) {
    [$sGy, $sGm, $sGd] = jalaliToGregorian($filterYear, 1, 1);
    [$eGy, $eGm, $eGd] = jalaliToGregorian($filterYear, 12, 29);
    $dateWhere = " AND COALESCE(p.published_at, p.created_at) BETWEEN ? AND ?";
    $dateParams = [
        sprintf('%04d-%02d-%02d 00:00:00', $sGy, $sGm, $sGd),
        sprintf('%04d-%02d-%02d 23:59:59', $eGy, $eGm, $eGd),
    ];
}

// ساخت archiveMap برای dropdown
$archiveRows = dbFetchAll("
    SELECT COALESCE(p.published_at, p.created_at) AS archive_date
    FROM posts p
    WHERE p.status = 'published'
      AND p.category_id IN (" . implode(',', array_fill(0, count($categoryIds), '?')) . ")
    ORDER BY archive_date DESC
", $categoryIds);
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

// ------------------------------------------------------------
// صفحه‌بندی
// ------------------------------------------------------------
$postsPerPage = (int)getSetting('posts_per_page', '9');
if ($postsPerPage <= 0) {
    $postsPerPage = 9;
}

$currentPage = max(1, getInt('page', 1));

$placeholders = implode(',', array_fill(0, count($categoryIds), '?'));

$totalItems = dbCount("
    SELECT COUNT(*)
    FROM posts p
    WHERE p.status = 'published'
      AND p.category_id IN ($placeholders)
      $dateWhere
", array_merge($categoryIds, $dateParams));

$pagination = getPagination($totalItems, $currentPage, $postsPerPage);

// ------------------------------------------------------------
// دریافت خبرها
// ------------------------------------------------------------
$posts = dbFetchAll("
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
      AND p.category_id IN ($placeholders)
      $dateWhere
    ORDER BY p.published_at DESC, p.created_at DESC, p.is_breaking DESC, p.is_featured DESC
    LIMIT ? OFFSET ?
", array_merge($categoryIds, $dateParams, [$pagination['per_page'], $pagination['offset']]));

// ------------------------------------------------------------
// خبر شاخص دسته
// ------------------------------------------------------------
$featuredPost = !empty($posts) ? $posts[0] : null;

// ------------------------------------------------------------
// پربازدیدهای دسته
// ------------------------------------------------------------
$popularInCategory = dbFetchAll("
    SELECT
        p.id, p.title, p.slug, p.views, p.published_at, p.created_at
    FROM posts p
    WHERE p.status = 'published'
      AND p.category_id IN ($placeholders)
    ORDER BY p.views DESC, p.published_at DESC
    LIMIT 5
", $categoryIds);

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle = !empty($category['meta_title'])
    ? $category['meta_title']
    : ('دسته ' . $category['name']);

$pageDescription = !empty($category['meta_description'])
    ? $category['meta_description']
    : (!empty($category['description'])
        ? $category['description']
        : 'آخرین خبرهای دسته ' . $category['name'] . ' در طنین غرب');

$pageKeywords = $category['name'] . ', اخبار ' . $category['name'];
$pageType = 'website';
$pageUrl  = categoryUrl($category['slug']);

if (!empty($category['cover_image']) && uploadedFileExists($category['cover_image'])) {
    $pageImage = uploadUrl($category['cover_image']);
} elseif (!empty($featuredPost['image']) && uploadedFileExists($featuredPost['image'])) {
    $pageImage = uploadUrl($featuredPost['image']);
} elseif (getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))) {
    $pageImage = uploadUrl(getSetting('site_og_image', ''));
} else {
    $pageImage = url('static/img/og-default.jpg');
}

$breadcrumbItems = [
    ['title' => $category['name'], 'url' => '']
];

$jsonLd = [
    '@context'    => 'https://schema.org',
    '@type'       => 'CollectionPage',
    'name'        => $pageTitle,
    'description' => strip_tags($pageDescription),
    'url'         => $pageUrl,
    'inLanguage'  => 'fa',
    'isPartOf'    => ['@type' => 'WebSite', 'name' => getSetting('site_name', 'طنین غرب'), 'url' => getSetting('site_url', BASE_URL)],
];

// [سئو] rel="prev" و rel="next" برای صفحه‌بندی
if ($pagination['has_prev']) {
    $paginationPrev = categoryUrl($category['slug']) . '?page=' . ($pagination['current_page'] - 1);
}
if ($pagination['has_next']) {
    $paginationNext = categoryUrl($category['slug']) . '?page=' . ($pagination['current_page'] + 1);
}

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-6">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">

        <!-- ================================================= -->
        <!-- ستون اصلی دسته                                    -->
        <!-- ================================================= -->
        <div class="xl:col-span-8">

            <!-- هدر دسته -->
            <section class="mb-6">
                <div class="rounded-[28px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
                    <div class="p-6 md:p-8 relative">
                        <div class="absolute inset-0 opacity-5"
                             style="background: linear-gradient(135deg, <?= clean($category['color'] ?: '#0ea5e9') ?> 0%, transparent 60%);"></div>

                        <div class="relative z-10">
                            <div class="flex flex-wrap items-center gap-3 mb-4">
                                <span class="inline-flex px-4 py-2 rounded-full text-sm font-black text-white"
                                      style="background-color: <?= clean($category['color'] ?: '#0ea5e9') ?>">
                                    <?= clean($category['name']) ?>
                                </span>

                                <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                                    <?= formatNumber($totalItems) ?> خبر
                                </span>

                                <?php if (!empty($children)): ?>
                                    <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                                        <?= toPersianDigits(count($children)) ?> زیردسته
                                    </span>
                                <?php endif; ?>
                            </div>

                            <h1 class="page-hero-title font-black leading-[1.7] text-slate-900 dark:text-white mb-4">
                                <?= clean($category['name']) ?>
                            </h1>

                            <?php if (!empty($category['description'])): ?>
                                <p class="text-base md:text-lg text-slate-600 dark:text-slate-300 leading-9 max-w-4xl">
                                    <?= clean($category['description']) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- زیردسته‌ها -->
            <?php if (!empty($children)): ?>
                <section class="mb-6">
                    <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 shadow-sm">
                        <div class="flex items-center justify-between mb-4">
                            <h2 class="text-xl md:text-2xl font-black">زیردسته‌ها</h2>
                            <span class="text-xs text-slate-400">مرور سریع موضوعات مرتبط</span>
                        </div>

                        <div class="flex flex-wrap gap-3">
                            <?php foreach ($children as $child): ?>
                                <a href="<?= categoryUrl($child['slug']) ?>"
                                   class="group inline-flex items-center gap-2 px-4 py-3 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:border-sky-400 hover:bg-sky-50 dark:hover:bg-sky-950/20 transition">
                                    <span class="w-3 h-3 rounded-full" style="background-color: <?= clean($child['color'] ?: '#0ea5e9') ?>"></span>
                                    <span class="font-bold text-sm text-slate-700 dark:text-slate-200 group-hover:text-sky-600 dark:group-hover:text-sky-400">
                                        <?= clean($child['name']) ?>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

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
                            <input type="hidden" name="slug" value="<?= clean($category['slug']) ?>">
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
                                    <a href="<?= categoryUrl($category['slug']) ?>" class="date-filter-clear w-full text-center">
                                        <i class="bi bi-x-lg"></i> حذف فیلتر
                                    </a>
                                </div>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </section>
            <?php endif; ?>

            <!-- خبر شاخص -->
            <?php if ($featuredPost): ?>
                <section class="mb-8">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-base sm:text-2xl md:text-3xl font-black">خبر شاخص این دسته</h2>
                        <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
                    </div>
                    <a href="<?= postUrl($featuredPost['slug']) ?>"
                       class="group block rounded-[28px] overflow-hidden border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-sm hover:shadow-lg transition-shadow duration-300">
                        <div class="flex flex-col md:flex-row">
                            <!-- عکس — نسبت ثابت، بدون crop -->
                            <div class="featured-hero-img-wrap md:w-[45%] flex-shrink-0 relative overflow-hidden bg-slate-100 dark:bg-slate-800">
                                <img src="<?= postImage($featuredPost['image']) ?>"
                                     alt="<?= clean($featuredPost['title']) ?>"
                                     class="w-full h-full object-cover object-top transition-transform duration-500 group-hover:scale-103"
                                     loading="eager"
                                     style="min-height:260px">
                                <div class="absolute top-4 right-4 flex flex-wrap gap-2">
                                    <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold text-white shadow"
                                          style="background-color:<?= clean($featuredPost['category_color']) ?>">
                                        <?= clean($featuredPost['category_name']) ?>
                                    </span>
                                    <?php if ((int)$featuredPost['is_featured'] === 1): ?>
                                        <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-amber-500 text-white shadow">ویژه</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <!-- متن -->
                            <div class="flex-1 p-5 md:p-8 flex flex-col justify-center">
                                <h3 class="text-base sm:text-xl md:text-3xl font-black leading-[1.65] sm:leading-[1.85] mb-3 text-slate-900 dark:text-white group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors">
                                    <?= clean($featuredPost['title']) ?>
                                </h3>
                                <p class="text-sm md:text-base text-slate-600 dark:text-slate-400 leading-8 line-clamp-3 mb-5">
                                    <?= clean($featuredPost['excerpt'] ?: generateExcerpt($featuredPost['content'], 200)) ?>
                                </p>
                                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-400">
                                    <span class="flex items-center gap-1"><i class="bi bi-person"></i><?= clean($featuredPost['author_name']) ?></span>
                                    <span class="flex items-center gap-1"><i class="bi bi-clock"></i><?= timeAgo($featuredPost['published_at'] ?: $featuredPost['created_at']) ?></span>
                                    <span class="flex items-center gap-1"><i class="bi bi-eye"></i><?= formatNumber((int)$featuredPost['views']) ?> بازدید</span>
                                </div>
                                <div class="mt-5">
                                    <span class="inline-flex items-center gap-2 text-sm font-bold text-sky-600 dark:text-sky-400 group-hover:gap-3 transition-all">
                                        مطالعه کامل <i class="bi bi-arrow-left"></i>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </a>
                </section>
            <?php endif; ?>

            <!-- لیست خبرها به صورت نواری -->
            <section class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg sm:text-2xl md:text-4xl font-black">خبرهای این دسته</h2>
                    <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
                </div>

                <?php if (!empty($posts)): ?>
                    <div class="space-y-4">
                        <?php foreach ($posts as $index => $postItem): ?>
                            <?php if ($featuredPost && $index === 0): continue; endif; ?>

                            <a href="<?= postUrl($postItem['slug']) ?>"
                               class="news-strip-card group flex items-stretch gap-0 rounded-[22px] overflow-hidden border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-200">
                                <div class="news-strip-thumb flex-shrink-0 relative overflow-hidden bg-slate-100 dark:bg-slate-800">
                                    <img src="<?= postImage($postItem['image']) ?>"
                                         alt="<?= clean($postItem['title']) ?>"
                                         class="w-full h-full object-cover object-top transition-transform duration-400 group-hover:scale-105"
                                         loading="lazy">
                                    <span class="absolute top-2 right-2 category-badge text-white text-[10px]"
                                          style="background-color:<?= clean($postItem['category_color']) ?>">
                                        <?= clean($postItem['category_name']) ?>
                                    </span>
                                    <?php if ((int)$postItem['is_featured'] === 1): ?>
                                        <span class="absolute top-2 left-2 inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white">ویژه</span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex flex-col justify-center flex-1 min-w-0 px-4 py-3 md:px-5 md:py-4">
                                    <h3 class="font-black text-sm md:text-base leading-[1.85] line-clamp-2 text-slate-900 dark:text-white group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors mb-2">
                                        <?= clean($postItem['title']) ?>
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-6 line-clamp-1 mb-2 hidden md:block">
                                        <?= clean($postItem['excerpt'] ?: generateExcerpt($postItem['content'], 100)) ?>
                                    </p>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-400">
                                        <span class="flex items-center gap-1"><i class="bi bi-person"></i><?= clean($postItem['author_name']) ?></span>
                                        <span class="flex items-center gap-1"><i class="bi bi-clock"></i><?= timeAgo($postItem['published_at'] ?: $postItem['created_at']) ?></span>
                                        <span class="flex items-center gap-1 hidden sm:flex"><i class="bi bi-eye"></i><?= formatNumber((int)$postItem['views']) ?></span>
                                    </div>
                                </div>
                                <div class="flex items-center px-4 text-slate-300 dark:text-slate-600 group-hover:text-sky-500 transition-colors flex-shrink-0">
                                    <i class="bi bi-arrow-left text-lg"></i>
                                </div>
                            </a>
                        <?php endforeach; ?>
                                            </div>
                                        </div>

                    </div>

                    <?php if ($pagination['total_pages'] > 1): ?>
                        <div class="mt-8">
                            <?= renderPagination(
                                $pagination,
                                url('category.php'),
                                array_filter(['slug' => $category['slug'], 'year' => $filterYear ?: null, 'month' => $filterMonth ?: null])
                            ) ?>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                        <?= renderEmptyState('در این دسته هنوز خبری برای نمایش وجود ندارد.') ?>
                    </div>
                <?php endif; ?>
            </section>

        </div>

        <!-- ================================================= -->
        <!-- سایدبار                                            -->
        <!-- ================================================= -->
        <aside class="xl:col-span-4 space-y-5">

            <!-- پربازدیدهای این دسته -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">پربازدیدهای این دسته</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($popularInCategory)): ?>
                        <?php foreach ($popularInCategory as $index => $p): ?>
                            <div class="sidebar-post-item">
                                <div class="w-8 flex-shrink-0 text-center text-lg font-black text-sky-600 dark:text-sky-400">
                                    <?= toPersianDigits($index + 1) ?>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h4 class="font-bold text-sm leading-7 line-clamp-2 mb-1">
                                        <a href="<?= postUrl($p['slug']) ?>" class="hover:text-sky-600 dark:hover:text-sky-400 transition">
                                            <?= clean($p['title']) ?>
                                        </a>
                                    </h4>
                                    <div class="text-[11px] text-slate-400 flex items-center gap-3">
                                        <span><?= formatNumber((int)$p['views']) ?> بازدید</span>
                                        <span><?= jalaliDateShort($p['published_at'] ?: $p['created_at']) ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?= renderEmptyState('موردی برای نمایش وجود ندارد.') ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- شبکه‌های اجتماعی -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">دنبال کنید</div>
                <div class="sidebar-widget-body">
                    <div class="flex flex-wrap gap-2">
                        <?php if (getSetting('social_telegram', '') !== ''): ?>
                            <a href="<?= clean(getSetting('social_telegram')) ?>" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-4 py-3 rounded-2xl bg-sky-100 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 font-bold text-sm hover:bg-sky-200 dark:hover:bg-sky-950/50 transition">
                                <i class="bi bi-telegram"></i>
                                تلگرام
                            </a>
                        <?php endif; ?>

                        <?php if (getSetting('social_eitaa', '') !== ''): ?>
                            <a href="<?= clean(getSetting('social_eitaa')) ?>" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-4 py-3 rounded-2xl bg-amber-100 dark:bg-amber-950/30 text-amber-700 dark:text-amber-300 font-bold text-sm hover:bg-amber-200 dark:hover:bg-amber-950/50 transition">
                                <svg class="w-5 h-5" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
  <rect width="100" height="100" rx="22" fill="#F97316"/>
  <path d="M22 30 Q50 18 78 30 L78 42 Q50 30 22 42 Z" fill="white"/>
  <path d="M22 46 L58 46 L58 58 L22 58 Z" fill="white"/>
  <path d="M22 62 Q50 50 78 62 L78 74 Q50 62 22 74 Z" fill="white"/>
</svg>
                                ایتا
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </aside>
    </div>
</div>

<?php require_once __DIR__ . '/core/footer.php'; ?>