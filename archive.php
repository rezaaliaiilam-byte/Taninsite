<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: archive.php
 * نقش: آرشیو صفحه‌بندی‌شده خبرها + فیلتر سال و ماه + سایدبار
 * مسیر: C:/xampp/htdocs/neonava/archive.php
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
// فیلترها
// ------------------------------------------------------------
$year  = getInt('year');
$month = getInt('month');
$page  = max(1, getInt('page', 1));

// اعتبارسنجی سال و ماه
$currentYear = currentJalaliYear();
if ($year < 0 || $year > ($currentYear + 2)) {
    $year = 0;
}

if ($month < 1 || $month > 12) {
    $month = 0;
}

// ------------------------------------------------------------
// تبدیل فیلتر شمسی به بازه میلادی
// ------------------------------------------------------------
$whereParts = ["p.status = 'published'"];
$params = [];

$filterTitle = 'آرشیو خبرها';
$filterDescription = 'مرور آرشیو کامل خبرهای منتشرشده';

if ($year > 0 && $month > 0) {
    // آرشیو ماه خاص
    [$startGy, $startGm, $startGd] = jalaliToGregorian($year, $month, 1);

    $endYear  = $year;
    $endMonth = $month;
    $endDay   = ($month <= 6) ? 31 : (($month <= 11) ? 30 : 29);

    [$endGy, $endGm, $endGd] = jalaliToGregorian($endYear, $endMonth, $endDay);

    $startDate = sprintf('%04d-%02d-%02d 00:00:00', $startGy, $startGm, $startGd);
    $endDate   = sprintf('%04d-%02d-%02d 23:59:59', $endGy, $endGm, $endGd);

    $whereParts[] = "COALESCE(p.published_at, p.created_at) BETWEEN ? AND ?";
    $params[] = $startDate;
    $params[] = $endDate;

    $filterTitle = 'آرشیو ' . jalaliMonthName($month) . ' ' . toPersianDigits($year);
    $filterDescription = 'مرور خبرهای منتشرشده در ' . jalaliMonthName($month) . ' ' . toPersianDigits($year);
} elseif ($year > 0) {
    // آرشیو کل سال
    [$startGy, $startGm, $startGd] = jalaliToGregorian($year, 1, 1);
    [$endGy, $endGm, $endGd]       = jalaliToGregorian($year, 12, 29);

    $startDate = sprintf('%04d-%02d-%02d 00:00:00', $startGy, $startGm, $startGd);
    $endDate   = sprintf('%04d-%02d-%02d 23:59:59', $endGy, $endGm, $endGd);

    $whereParts[] = "COALESCE(p.published_at, p.created_at) BETWEEN ? AND ?";
    $params[] = $startDate;
    $params[] = $endDate;

    $filterTitle = 'آرشیو سال ' . toPersianDigits($year);
    $filterDescription = 'مرور خبرهای منتشرشده در سال ' . toPersianDigits($year);
}

$whereSql = 'WHERE ' . implode(' AND ', $whereParts);

// ------------------------------------------------------------
// صفحه‌بندی
// ------------------------------------------------------------
$postsPerPage = (int)getSetting('posts_per_page', '9');
if ($postsPerPage <= 0) {
    $postsPerPage = 9;
}

$totalItems = dbCount("
    SELECT COUNT(*)
    FROM posts p
    {$whereSql}
", $params);

$pagination = getPagination($totalItems, $page, $postsPerPage);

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
    {$whereSql}
    ORDER BY COALESCE(p.published_at, p.created_at) DESC
    LIMIT ? OFFSET ?
", array_merge($params, [$pagination['per_page'], $pagination['offset']]));

// ------------------------------------------------------------
// ساخت لیست آرشیو ماه‌ها و سال‌ها
// ------------------------------------------------------------
$archiveRows = dbFetchAll("
    SELECT 
        COALESCE(p.published_at, p.created_at) AS archive_date
    FROM posts p
    WHERE p.status = 'published'
    ORDER BY archive_date DESC
");

$archiveMap = [];
foreach ($archiveRows as $row) {
    $ts = strtotime($row['archive_date']);
    if ($ts === false) continue;

    [$jy, $jm] = gregorianToJalali(
        (int)date('Y', $ts),
        (int)date('m', $ts),
        (int)date('d', $ts)
    );

    if (!isset($archiveMap[$jy])) {
        $archiveMap[$jy] = [];
    }

    if (!in_array($jm, $archiveMap[$jy], true)) {
        $archiveMap[$jy][] = $jm;
    }
}

// مرتب‌سازی نزولی سال و ماه
krsort($archiveMap);
foreach ($archiveMap as $y => $months) {
    rsort($archiveMap[$y]);
}

// ------------------------------------------------------------
// پربازدیدهای آرشیو
// ------------------------------------------------------------
$popularArchivePosts = dbFetchAll("
    SELECT id, title, slug, views, published_at, created_at
    FROM posts
    WHERE status = 'published'
    ORDER BY views DESC, COALESCE(published_at, created_at) DESC
    LIMIT 5
");

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle       = $filterTitle;
$pageDescription = $filterDescription;
$pageKeywords    = 'آرشیو خبرها, آرشیو اخبار, خبرهای قدیمی, روزنامه, خبر';
$pageType        = 'website';
$pageUrl         = url('archive' . (($year || $month) ? '?' . http_build_query(array_filter([
    'year'  => $year ?: null,
    'month' => $month ?: null
])) : ''));

$pageImage = getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))
    ? uploadUrl(getSetting('site_og_image', ''))
    : url('static/img/og-default.jpg');

$breadcrumbItems = [
    ['title' => 'آرشیو خبرها', 'url' => '']
];

$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'CollectionPage',
    'name'     => $pageTitle,
    'description' => $pageDescription,
    'url'      => $pageUrl,
];

// [سئو] rel="prev" و rel="next" برای صفحه‌بندی آرشیو
$_archiveBase = url('archive') . (($year || $month) ? '?' . http_build_query(array_filter(['year'=>$year?:null,'month'=>$month?:null])) . '&' : '?');
if ($pagination['has_prev']) {
    $paginationPrev = $_archiveBase . 'page=' . ($pagination['current_page'] - 1);
}
if ($pagination['has_next']) {
    $paginationNext = $_archiveBase . 'page=' . ($pagination['current_page'] + 1);
}

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-6">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">

        <!-- ================================================= -->
        <!-- ستون اصلی آرشیو                                    -->
        <!-- ================================================= -->
        <div class="xl:col-span-8">

            <!-- هدر آرشیو -->
            <section class="mb-6">
                <div class="rounded-[28px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
                    <div class="p-6 md:p-8 relative">
                        <div class="absolute inset-0 opacity-5 bg-gradient-to-br from-sky-500 to-cyan-500"></div>

                        <div class="relative z-10">
                            <div class="flex flex-wrap items-center gap-3 mb-4">
                                <span class="inline-flex px-4 py-2 rounded-full text-sm font-black bg-sky-600 text-white">
                                    آرشیو
                                </span>
                                <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                                    <?= formatNumber($totalItems) ?> خبر
                                </span>
                            </div>

                            <h1 class="page-hero-title font-black leading-[1.7] text-slate-900 dark:text-white mb-4">
                                <?= clean($filterTitle) ?>
                            </h1>

                            <p class="text-base md:text-lg text-slate-600 dark:text-slate-300 leading-9 max-w-4xl">
                                <?= clean($filterDescription) ?>
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- فیلتر سال و ماه -->
            <section class="mb-6">
                <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 shadow-sm">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-xl md:text-2xl font-black">فیلتر آرشیو</h2>
                        <span class="text-xs text-slate-400">مرور خبرها بر اساس سال و ماه</span>
                    </div>

                    <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-4 gap-3">
                        <!-- سال -->
                        <div>
                            <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">سال</label>
                            <select name="year"
                                    class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-sky-500/30">
                                <option value="">همه سال‌ها</option>
                                <?php foreach (array_keys($archiveMap) as $y): ?>
                                    <option value="<?= (int)$y ?>" <?= $year === (int)$y ? 'selected' : '' ?>>
                                        <?= toPersianDigits($y) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- ماه -->
                        <div>
                            <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">ماه</label>
                            <select name="month"
                                    class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-sky-500/30">
                                <option value="">همه ماه‌ها</option>
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?= $m ?>" <?= $month === $m ? 'selected' : '' ?>>
                                        <?= clean(jalaliMonthName($m)) ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <!-- دکمه اعمال -->
                        <div class="flex items-end">
                            <button type="submit"
                                    class="w-full rounded-2xl bg-gradient-to-l from-sky-600 to-cyan-500 text-white font-bold text-sm px-5 py-3 shadow hover:-translate-y-0.5 transition">
                                <i class="bi bi-funnel ml-1"></i>
                                اعمال فیلتر
                            </button>
                        </div>

                        <!-- پاک کردن -->
                        <div class="flex items-end">
                            <a href="<?= pageUrl('archive') ?>"
                               class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-slate-700 dark:text-slate-300 font-bold text-sm px-5 py-3 text-center hover:border-sky-400 hover:text-sky-600 dark:hover:text-sky-400 transition">
                                <i class="bi bi-x-lg ml-1"></i>
                                پاک‌کردن
                            </a>
                        </div>
                    </form>
                </div>
            </section>

            <!-- لیست خبرها -->
            <section class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg sm:text-2xl md:text-4xl font-black">خبرهای آرشیو</h2>
                    <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
                </div>

                <?php if (!empty($posts)): ?>
                    <div class="space-y-4">
                        <?php foreach ($posts as $post): ?>
                            <a href="<?= postUrl($post['slug']) ?>"
                               class="news-strip-card group flex items-stretch gap-0 rounded-[22px] overflow-hidden border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-200">
                                <div class="news-strip-thumb flex-shrink-0 relative overflow-hidden bg-slate-100 dark:bg-slate-800">
                                    <img src="<?= postImage($post['image']) ?>"
                                         alt="<?= clean($post['title']) ?>"
                                         class="w-full h-full object-cover object-top transition-transform duration-400 group-hover:scale-105"
                                         loading="lazy">
                                    <span class="absolute top-2 right-2 category-badge text-white text-[10px]"
                                          style="background-color:<?= clean($post['category_color']) ?>">
                                        <?= clean($post['category_name']) ?>
                                    </span>
                                    <?php if ((int)$post['is_featured'] === 1): ?>
                                        <span class="absolute top-2 left-2 inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white">ویژه</span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex flex-col justify-center flex-1 min-w-0 px-4 py-3 md:px-5 md:py-4">
                                    <h3 class="font-black text-sm md:text-base leading-[1.85] line-clamp-2 text-slate-900 dark:text-white group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors mb-2">
                                        <?= clean($post['title']) ?>
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-6 line-clamp-1 mb-2 hidden md:block">
                                        <?= clean($post['excerpt'] ?: generateExcerpt($post['content'], 100)) ?>
                                    </p>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-400">
                                        <span class="flex items-center gap-1"><i class="bi bi-person"></i><?= clean($post['author_name']) ?></span>
                                        <span class="flex items-center gap-1"><i class="bi bi-clock"></i><?= timeAgo($post['published_at'] ?: $post['created_at']) ?></span>
                                        <span class="flex items-center gap-1 hidden sm:flex"><i class="bi bi-eye"></i><?= formatNumber((int)$post['views']) ?></span>
                                    </div>
                                </div>
                                <div class="flex items-center px-4 text-slate-300 dark:text-slate-600 group-hover:text-sky-500 transition-colors flex-shrink-0">
                                    <i class="bi bi-arrow-left text-lg"></i>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($pagination['total_pages'] > 1): ?>
                        <div class="mt-8">
                            <?= renderPagination(
                                $pagination,
                                pageUrl('archive'),
                                array_filter([
                                    'year'  => $year ?: null,
                                    'month' => $month ?: null,
                                ])
                            ) ?>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                        <?= renderEmptyState('در بازه زمانی انتخاب‌شده خبری برای نمایش وجود ندارد.') ?>
                    </div>
                <?php endif; ?>
            </section>

        </div>

        <!-- ================================================= -->
        <!-- سایدبار آرشیو                                       -->
        <!-- ================================================= -->
        <aside class="xl:col-span-4 space-y-5">

            <!-- لیست آرشیو -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">آرشیو ماهانه</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($archiveMap)): ?>
                        <div class="space-y-4">
                            <?php foreach ($archiveMap as $archiveYear => $months): ?>
                                <div>
                                    <div class="font-black text-sm text-slate-900 dark:text-white mb-2">
                                        <?= toPersianDigits($archiveYear) ?>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <?php foreach ($months as $m): ?>
                                            <a href="<?= url('archive?' . http_build_query(['year' => $archiveYear, 'month' => $m])) ?>"
                                               class="inline-flex px-3 py-2 rounded-full border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300 hover:border-sky-400 hover:text-sky-600 dark:hover:text-sky-400 transition">
                                                <?= clean(jalaliMonthName($m)) ?>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <?= renderEmptyState('آرشیوی برای نمایش وجود ندارد.') ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- پربازدیدهای آرشیو -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">پربازدیدترین‌ها</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($popularArchivePosts)): ?>
                        <?php foreach ($popularArchivePosts as $index => $p): ?>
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

                        <?php if (getSetting('social_instagram', '') !== ''): ?>
                            <a href="<?= clean(getSetting('social_instagram')) ?>" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-4 py-3 rounded-2xl bg-pink-100 dark:bg-pink-950/30 text-pink-700 dark:text-pink-300 font-bold text-sm hover:bg-pink-200 dark:hover:bg-pink-950/50 transition">
                                <i class="bi bi-instagram"></i>
                                اینستاگرام
                            </a>
                        <?php endif; ?>

                        <?php if (getSetting('social_aparat', '') !== ''): ?>
                            <a href="<?= clean(getSetting('social_aparat')) ?>" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-4 py-3 rounded-2xl bg-rose-100 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 font-bold text-sm hover:bg-rose-200 dark:hover:bg-rose-950/50 transition">
                                <i class="bi bi-play-circle"></i>
                                آپارات
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </aside>
    </div>
</div>

<?php require_once __DIR__ . '/core/footer.php'; ?>