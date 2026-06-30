<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: author.php
 * نقش: پروفایل نویسنده + لیست مقاله‌ها / خبرهای نویسنده
 * مسیر: C:/xampp/htdocs/neonava/author.php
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
// گرفتن ID نویسنده
// ------------------------------------------------------------
$authorId = getInt('id');

if ($authorId <= 0) {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

// ------------------------------------------------------------
// دریافت اطلاعات نویسنده
// ------------------------------------------------------------
$author = dbFetchOne("
    SELECT *
    FROM users
    WHERE id = ?
      AND is_active = 1
    LIMIT 1
", [$authorId]);

if (!$author) {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

// ------------------------------------------------------------
// آمار نویسنده
// ------------------------------------------------------------
$authorStats = [
    'posts_count' => dbCount("SELECT COUNT(*) FROM posts WHERE author_id = ? AND status = 'published'", [$authorId]),
    'views_sum'   => (int)dbFetchColumn("SELECT COALESCE(SUM(views),0) FROM posts WHERE author_id = ? AND status = 'published'", [$authorId]),
    'featured'    => dbCount("SELECT COUNT(*) FROM posts WHERE author_id = ? AND status = 'published' AND is_featured = 1", [$authorId]),
];

// ------------------------------------------------------------
// صفحه‌بندی پست‌های نویسنده
// ------------------------------------------------------------
$postsPerPage = (int)getSetting('posts_per_page', '9');
if ($postsPerPage <= 0) {
    $postsPerPage = 9;
}

$currentPage = max(1, getInt('page', 1));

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

// archiveMap برای این نویسنده
$archiveRows = dbFetchAll("
    SELECT COALESCE(published_at, created_at) AS archive_date
    FROM posts WHERE author_id = ? AND status='published' ORDER BY archive_date DESC
", [$authorId]);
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
    FROM posts p
    WHERE p.author_id = ?
      AND p.status = 'published'
      $dateWhere
", array_merge([$authorId], $dateParams));

$pagination = getPagination($totalItems, $currentPage, $postsPerPage);

// ------------------------------------------------------------
// دریافت خبرهای نویسنده
// ------------------------------------------------------------
$posts = dbFetchAll("
    SELECT
        p.*,
        c.name AS category_name,
        c.slug AS category_slug,
        c.color AS category_color
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    WHERE p.author_id = ?
      AND p.status = 'published'
      $dateWhere
    ORDER BY p.published_at DESC, p.created_at DESC
    LIMIT ? OFFSET ?
", array_merge([$authorId], $dateParams, [$pagination['per_page'], $pagination['offset']]));

// ------------------------------------------------------------
// پست شاخص نویسنده
// ------------------------------------------------------------
$featuredPost = dbFetchOne("
    SELECT
        p.*,
        c.name AS category_name,
        c.slug AS category_slug,
        c.color AS category_color
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    WHERE p.author_id = ?
      AND p.status = 'published'
    ORDER BY p.published_at DESC, p.created_at DESC, p.is_featured DESC
    LIMIT 1
", [$authorId]);

// ------------------------------------------------------------
// نویسندگان دیگر برای سایدبار
// ------------------------------------------------------------
$otherAuthors = dbFetchAll("
    SELECT
        u.id, u.full_name, u.username, u.avatar,
        (SELECT COUNT(*) FROM posts p WHERE p.author_id = u.id AND p.status = 'published') AS post_count
    FROM users u
    WHERE u.is_active = 1
      AND u.id != ?
    ORDER BY post_count DESC, u.created_at DESC
    LIMIT 6
", [$authorId]);

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle = 'نویسنده: ' . $author['full_name'];
$pageDescription = !empty($author['bio'])
    ? $author['bio']
    : ('مشاهده خبرها و مطالب منتشرشده توسط ' . $author['full_name'] . ' در طنین غرب');

$pageKeywords = $author['full_name'] . ', نویسنده, خبرنگار, اخبار';
$pageType = 'profile';
$pageUrl  = authorUrl((int)$author['id']);

$pageImage = !empty($author['avatar']) && uploadedFileExists($author['avatar'])
    ? uploadUrl($author['avatar'])
    : (
        !empty($featuredPost['image']) && uploadedFileExists($featuredPost['image'])
            ? uploadUrl($featuredPost['image'])
            : (
                getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))
                    ? uploadUrl(getSetting('site_og_image', ''))
                    : url('static/img/og-default.jpg')
            )
    );

$breadcrumbItems = [
    ['title' => 'نویسندگان', 'url' => pageUrl('authors')],
    ['title' => $author['full_name'], 'url' => '']
];

$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'ProfilePage',
    'name'     => $pageTitle,
    'description' => $pageDescription,
    'url'      => $pageUrl,
];

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-6">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">

        <!-- ================================================= -->
        <!-- ستون اصلی پروفایل                                  -->
        <!-- ================================================= -->
        <div class="xl:col-span-8">

            <!-- هدر پروفایل -->
            <section class="mb-6">
                <div class="rounded-[30px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
                    <div class="p-6 md:p-8 relative">
                        <div class="absolute inset-0 opacity-5 bg-gradient-to-br from-sky-500 to-cyan-500"></div>

                        <div class="relative z-10 flex flex-col md:flex-row gap-6 items-start">
                            <div class="flex-shrink-0">
                                <?= renderAvatar($author, 110, 'ring-4 ring-sky-100 dark:ring-sky-950/30') ?>
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-3 mb-3">
                                    <span class="inline-flex px-4 py-2 rounded-full text-sm font-black bg-sky-600 text-white">
                                        <?= clean(roleName($author['role'])) ?>
                                    </span>
                                    <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                                        <?= formatNumber($authorStats['posts_count']) ?> خبر منتشرشده
                                    </span>
                                </div>

                                <h1 class="text-xl sm:text-3xl md:text-5xl font-black leading-[1.6] sm:leading-[1.8] text-slate-900 dark:text-white mb-3">
                                    <?= clean($author['full_name']) ?>
                                </h1>

                                <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">
                                    @<?= clean($author['username']) ?>
                                    <?php if (!empty($author['email'])): ?>
                                        <span class="mx-2">|</span>
                                        <a href="mailto:<?= clean($author['email']) ?>" class="hover:text-sky-600 dark:hover:text-sky-400 transition">
                                            <?= clean($author['email']) ?>
                                        </a>
                                    <?php endif; ?>
                                </p>

                                <?php if (!empty($author['bio'])): ?>
                                    <div class="rounded-2xl border border-sky-100 dark:border-sky-900/40 bg-sky-50/80 dark:bg-sky-950/10 p-5 mb-4">
                                        <div class="text-xs font-black text-sky-700 dark:text-sky-400 mb-2">درباره نویسنده</div>
                                        <p class="text-sm md:text-base text-slate-700 dark:text-slate-200 leading-8">
                                            <?= clean($author['bio']) ?>
                                        </p>
                                    </div>
                                <?php endif; ?>

                                <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                                    <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                                        <div class="text-[11px] text-slate-400 mb-1">تعداد خبر</div>
                                        <div class="font-black text-xl text-slate-800 dark:text-slate-100">
                                            <?= formatNumber($authorStats['posts_count']) ?>
                                        </div>
                                    </div>

                                    <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                                        <div class="text-[11px] text-slate-400 mb-1">مجموع بازدید</div>
                                        <div class="font-black text-xl text-slate-800 dark:text-slate-100">
                                            <?= formatNumber($authorStats['views_sum']) ?>
                                        </div>
                                    </div>

                                    <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                                        <div class="text-[11px] text-slate-400 mb-1">خبر ویژه</div>
                                        <div class="font-black text-xl text-slate-800 dark:text-slate-100">
                                            <?= formatNumber($authorStats['featured']) ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- پست شاخص نویسنده -->
            <?php if ($featuredPost): ?>
                <section class="mb-8">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-lg sm:text-2xl md:text-4xl font-black">آخرین/شاخص‌ترین مطلب</h2>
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
                                    <?php if ((int)$featuredPost['is_featured'] === 1): ?>
                                        <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-amber-500 text-white">
                                            ویژه
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <div class="absolute bottom-0 right-0 left-0 p-5 md:p-6 text-white">
                                    <h3 class="text-lg sm:text-2xl md:text-4xl font-black leading-[1.6] sm:leading-[1.8] mb-3">
                                        <?= clean($featuredPost['title']) ?>
                                    </h3>
                                    <p class="text-sm md:text-base text-white/85 leading-8 line-clamp-2 md:line-clamp-3 mb-4">
                                        <?= clean($featuredPost['excerpt'] ?: generateExcerpt($featuredPost['content'], 180)) ?>
                                    </p>
                                    <div class="flex flex-wrap items-center gap-4 text-xs md:text-sm text-white/80">
                                        <span><i class="bi bi-clock ml-1"></i><?= timeAgo($featuredPost['published_at'] ?: $featuredPost['created_at']) ?></span>
                                        <span><i class="bi bi-eye ml-1"></i><?= formatNumber((int)$featuredPost['views']) ?> بازدید</span>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </article>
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
                            <input type="hidden" name="id" value="<?= (int)$authorId ?>">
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
                                    <a href="<?= authorUrl((int)$authorId) ?>" class="date-filter-clear w-full text-center">
                                        <i class="bi bi-x-lg"></i> حذف فیلتر
                                    </a>
                                </div>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </section>
            <?php endif; ?>

            <!-- لیست مطالب نویسنده -->
            <section class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg sm:text-2xl md:text-4xl font-black">مطالب نویسنده</h2>
                    <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
                </div>

                <?php if (!empty($posts)): ?>
                    <div class="space-y-4">
                        <?php foreach ($posts as $index => $post): ?>
                            <?php if ($featuredPost && (int)$featuredPost['id'] === (int)$post['id']): continue; endif; ?>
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
                                </div>
                                <div class="flex flex-col justify-center flex-1 min-w-0 px-4 py-3 md:px-5 md:py-4">
                                    <h3 class="font-black text-sm md:text-base leading-[1.85] line-clamp-2 text-slate-900 dark:text-white group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors mb-2">
                                        <?= clean($post['title']) ?>
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-6 line-clamp-1 mb-2 hidden md:block">
                                        <?= clean($post['excerpt'] ?: generateExcerpt($post['content'], 100)) ?>
                                    </p>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-400">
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
                                url('author.php'),
                                array_filter(['id' => $author['id'], 'year' => $filterYear ?: null, 'month' => $filterMonth ?: null])
                            ) ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                        <?= renderEmptyState('این نویسنده هنوز مطلب منتشرشده‌ای ندارد.') ?>
                    </div>
                <?php endif; ?>
            </section>

        </div>

        <!-- ================================================= -->
        <!-- سایدبار                                            -->
        <!-- ================================================= -->
        <aside class="xl:col-span-4 space-y-5">

            <!-- کارت سریع نویسنده -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">اطلاعات سریع</div>
                <div class="sidebar-widget-body">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-3">
                            <span class="text-sm text-slate-500 dark:text-slate-400">نام کاربری</span>
                            <span class="font-bold text-sm"><?= clean($author['username']) ?></span>
                        </div>
                        <div class="flex items-center justify-between rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-3">
                            <span class="text-sm text-slate-500 dark:text-slate-400">نقش</span>
                            <span class="font-bold text-sm"><?= clean(roleName($author['role'])) ?></span>
                        </div>
                        <div class="flex items-center justify-between rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-3">
                            <span class="text-sm text-slate-500 dark:text-slate-400">عضویت</span>
                            <span class="font-bold text-sm"><?= jalaliDateShort($author['created_at']) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- نویسندگان دیگر -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">سایر نویسندگان</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($otherAuthors)): ?>
                        <?php foreach ($otherAuthors as $oa): ?>
                            <div class="sidebar-post-item items-center">
                                <div class="flex-shrink-0">
                                    <?= renderAvatar($oa, 46) ?>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h4 class="font-bold text-sm leading-7 line-clamp-1 mb-1">
                                        <a href="<?= authorUrl((int)$oa['id']) ?>" class="hover:text-sky-600 dark:hover:text-sky-400 transition">
                                            <?= clean($oa['full_name']) ?>
                                        </a>
                                    </h4>
                                    <div class="text-[11px] text-slate-400">
                                        <?= formatNumber((int)$oa['post_count']) ?> خبر
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?= renderEmptyState('نویسنده دیگری برای نمایش وجود ندارد.') ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- لینک صفحه همه نویسندگان -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">مرور کامل</div>
                <div class="sidebar-widget-body">
                    <a href="<?= pageUrl('authors') ?>"
                       class="inline-flex items-center justify-center w-full gap-2 px-5 py-4 rounded-2xl bg-gradient-to-l from-sky-600 to-cyan-500 text-white font-bold text-sm shadow hover:-translate-y-0.5 transition">
                        <i class="bi bi-people"></i>
                        مشاهده همه نویسندگان
                    </a>
                </div>
            </div>

        </aside>
    </div>
</div>

<?php require_once __DIR__ . '/core/footer.php'; ?>