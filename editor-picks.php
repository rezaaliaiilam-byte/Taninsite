<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: editor-picks.php
 * نقش: نمایش کامل پیشنهادهای سردبیر + سایدبار
 * دسترسی: domain.com/editor-picks
 * ============================================================
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/auth.php';

checkMaintenanceMode();

$siteName = getSetting('site_name', 'طنین غرب');

// ------------------------------------------------------------
// دریافت پیشنهادهای سردبیر
// ------------------------------------------------------------
$editorPicksSetting = trim((string)getSetting('editor_picks', ''));
$editorPicks = [];

if ($editorPicksSetting !== '') {
    $ids = array_filter(array_map('intval', explode(',', str_replace('،', ',', $editorPicksSetting))));
    $ids = array_values(array_unique($ids));

    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $editorPicks  = dbFetchAll("
            SELECT p.*,
                   c.name  AS category_name,
                   c.slug  AS category_slug,
                   c.color AS category_color,
                   u.full_name AS author_name,
                   u.id        AS author_id
            FROM posts p
            INNER JOIN categories c ON c.id = p.category_id
            INNER JOIN users u      ON u.id = p.author_id
            WHERE p.status = 'published'
              AND p.id IN ($placeholders)
            ORDER BY FIELD(p.id, " . implode(',', array_map('intval', $ids)) . ")
        ", $ids);
    }
}

// fallback: اگر هیچ انتخابی نشده، مطالب ویژه نمایش داده می‌شوند
if (empty($editorPicks)) {
    $editorPicks = dbFetchAll("
        SELECT p.*,
               c.name  AS category_name,
               c.slug  AS category_slug,
               c.color AS category_color,
               u.full_name AS author_name,
               u.id        AS author_id
        FROM posts p
        INNER JOIN categories c ON c.id = p.category_id
        INNER JOIN users u      ON u.id = p.author_id
        WHERE p.status = 'published'
          AND p.is_featured = 1
        ORDER BY p.published_at DESC
        LIMIT 12
    ");
}

$totalPicks = count($editorPicks);

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle       = 'پیشنهاد سردبیر';
$pageDescription = 'بهترین و مهم‌ترین خبرها از نگاه سردبیر ' . $siteName . ' — گزیده‌ای از برترین مطالب';
$pageKeywords    = 'پیشنهاد سردبیر, مطالب برگزیده, بهترین خبرها, ' . $siteName;
$pageType        = 'website';
$pageUrl         = pageUrl('editor-picks');
$pageImage       = getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))
    ? uploadUrl(getSetting('site_og_image', ''))
    : (!empty($editorPicks[0]['image']) && uploadedFileExists($editorPicks[0]['image'])
        ? uploadUrl($editorPicks[0]['image'])
        : url('static/img/og-default.jpg'));

$breadcrumbItems = [
    ['title' => 'پیشنهاد سردبیر', 'url' => '']
];

$jsonLd = [
    '@context'    => 'https://schema.org',
    '@type'       => 'CollectionPage',
    'name'        => 'پیشنهاد سردبیر — ' . $siteName,
    'description' => $pageDescription,
    'url'         => $pageUrl,
    'inLanguage'  => 'fa',
    'isPartOf'    => ['@type' => 'WebSite', 'name' => $siteName, 'url' => getSetting('site_url', BASE_URL)],
];

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-6">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">

        <!-- ================================================= -->
        <!-- محتوای اصلی                                       -->
        <!-- ================================================= -->
        <div class="xl:col-span-8 order-2 xl:order-1">

            <!-- هدر صفحه -->
            <div class="relative overflow-hidden rounded-[var(--r-xl)] bg-gradient-to-l from-amber-400 via-orange-500 to-red-500 p-6 md:p-8 mb-8 shadow-lg shadow-orange-200/40 dark:shadow-orange-900/20">
                <!-- پس‌زمینه دکوراتیو -->
                <div class="absolute top-0 left-0 w-48 h-48 rounded-full bg-white/10 -translate-x-16 -translate-y-16 pointer-events-none"></div>
                <div class="absolute bottom-0 right-0 w-32 h-32 rounded-full bg-white/10 translate-x-10 translate-y-10 pointer-events-none"></div>

                <div class="relative flex items-start gap-4">
                    <div class="w-14 h-14 rounded-2xl bg-white/20 backdrop-blur flex items-center justify-center flex-shrink-0 shadow-inner">
                        <i class="bi bi-stars text-white text-2xl"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl md:text-3xl font-black text-white leading-tight mb-2">
                            پیشنهاد سردبیر
                        </h1>
                        <p class="text-white/80 text-sm leading-6">
                            بهترین و مهم‌ترین مطالب از نگاه سردبیر <?= clean($siteName) ?>
                        </p>
                        <div class="flex items-center gap-3 mt-3">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-white/20 text-white text-xs font-bold">
                                <i class="bi bi-collection"></i>
                                <?= toPersianDigits($totalPicks) ?> مطلب برگزیده
                            </span>
                            <a href="<?= url() ?>" class="inline-flex items-center gap-1 text-white/70 hover:text-white text-xs transition-colors">
                                <i class="bi bi-house"></i> بازگشت به خانه
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- لیست خبرها -->
            <?php if (!empty($editorPicks)): ?>

                <!-- کارت اول — ویژه و بزرگ -->
                <?php $featuredPost = $editorPicks[0]; ?>
                <article class="group relative bg-white dark:bg-slate-900 rounded-[var(--r-xl)] overflow-hidden border border-slate-200 dark:border-slate-800 shadow-[var(--shadow-sm)] hover:shadow-[var(--shadow-md)] transition-all duration-300 mb-6">
                    <a href="<?= postUrl($featuredPost['slug']) ?>"
                       class="block relative overflow-hidden aspect-[16/7] bg-slate-100 dark:bg-slate-800">
                        <img src="<?= postImage($featuredPost['image']) ?>"
                             alt="<?= clean($featuredPost['title']) ?>"
                             class="w-full h-full object-cover object-top group-hover:scale-105 transition-transform duration-700"
                             loading="eager">
                        <div class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/20 to-transparent"></div>
                        <div class="absolute top-4 right-4 flex flex-wrap gap-2">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-500 text-white text-xs font-extrabold shadow">
                                <i class="bi bi-stars"></i> انتخاب سردبیر
                            </span>
                            <span class="category-badge text-white text-xs px-3 py-1" style="background-color:<?= clean($featuredPost['category_color']) ?>">
                                <?= clean($featuredPost['category_name']) ?>
                            </span>
                        </div>
                        <div class="absolute bottom-0 right-0 left-0 p-5 md:p-6">
                            <h2 class="text-white font-black text-lg md:text-xl leading-7 line-clamp-2 mb-2 group-hover:text-amber-300 transition-colors">
                                <?= clean($featuredPost['title']) ?>
                            </h2>
                            <?php if (!empty($featuredPost['excerpt'])): ?>
                            <p class="text-white/75 text-sm leading-6 line-clamp-2 hidden md:block mb-3">
                                <?= clean(generateExcerpt($featuredPost['excerpt'] ?: $featuredPost['content'], 120)) ?>
                            </p>
                            <?php endif; ?>
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-white/60 text-xs">
                                <span class="flex items-center gap-1"><i class="bi bi-person"></i><?= clean($featuredPost['author_name']) ?></span>
                                <span class="flex items-center gap-1"><i class="bi bi-clock"></i><?= timeAgo($featuredPost['published_at'] ?: $featuredPost['created_at']) ?></span>
                                <span class="flex items-center gap-1"><i class="bi bi-eye"></i><?= formatNumber((int)$featuredPost['views']) ?> بازدید</span>
                            </div>
                        </div>
                    </a>
                </article>

                <!-- بقیه کارت‌ها -->
                <?php $restPicks = array_slice($editorPicks, 1); ?>
                <?php if (!empty($restPicks)): ?>
                <div class="space-y-4">
                    <?php foreach ($restPicks as $idx => $post): ?>
                        <a href="<?= postUrl($post['slug']) ?>"
                           class="news-strip-card group flex items-stretch gap-0 rounded-[var(--r-lg)] overflow-hidden border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-[var(--shadow-xs)] hover:shadow-[var(--shadow-md)] hover:-translate-y-0.5 transition-all duration-200">

                            <!-- شاخص ترتیب -->
                            <div class="hidden sm:flex items-center justify-center w-12 flex-shrink-0 bg-gradient-to-b from-amber-50 to-orange-50 dark:from-amber-950/30 dark:to-orange-950/20 border-l border-slate-100 dark:border-slate-800">
                                <span class="font-black text-lg text-amber-400"><?= toPersianDigits($idx + 2) ?></span>
                            </div>

                            <!-- تصویر -->
                            <div class="news-strip-thumb flex-shrink-0 relative overflow-hidden bg-slate-100 dark:bg-slate-800 w-32 md:w-44">
                                <img src="<?= postImage($post['image']) ?>"
                                     alt="<?= clean($post['title']) ?>"
                                     class="w-full h-full object-cover object-top transition-transform duration-400 group-hover:scale-105"
                                     loading="lazy">
                                <span class="absolute top-2 right-2 category-badge text-white text-[10px]"
                                      style="background-color:<?= clean($post['category_color']) ?>">
                                    <?= clean($post['category_name']) ?>
                                </span>
                            </div>

                            <!-- محتوا -->
                            <div class="flex flex-col justify-center flex-1 min-w-0 px-4 py-3 md:px-5 md:py-4">
                                <div class="flex items-center gap-2 mb-1.5">
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-500">
                                        <i class="bi bi-stars text-[9px]"></i> سردبیر
                                    </span>
                                </div>
                                <h3 class="font-black text-sm md:text-base leading-[1.85] line-clamp-2 text-slate-900 dark:text-white group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors mb-1.5">
                                    <?= clean($post['title']) ?>
                                </h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400 leading-6 line-clamp-1 mb-2 hidden md:block">
                                    <?= clean(generateExcerpt($post['excerpt'] ?: $post['content'], 100)) ?>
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
                <?php endif; ?>

            <?php else: ?>
                <div class="rounded-[var(--r-xl)] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-10 text-center">
                    <div class="w-16 h-16 rounded-2xl bg-amber-50 dark:bg-amber-950/30 flex items-center justify-center mx-auto mb-4">
                        <i class="bi bi-stars text-2xl text-amber-400"></i>
                    </div>
                    <h3 class="font-bold text-base mb-2">هنوز پیشنهادی ثبت نشده</h3>
                    <p class="text-sm text-slate-400">سردبیر هنوز مطلبی را به عنوان پیشنهاد انتخاب نکرده است.</p>
                    <a href="<?= url() ?>" class="inline-flex items-center gap-2 mt-4 text-sm text-sky-600 hover:text-sky-700 font-bold transition-colors">
                        <i class="bi bi-house"></i> بازگشت به صفحه اصلی
                    </a>
                </div>
            <?php endif; ?>

        </div>

        <!-- ================================================= -->
        <!-- سایدبار                                           -->
        <!-- ================================================= -->
        <aside class="xl:col-span-4 order-1 xl:order-2 space-y-5">

            <!-- معرفی سردبیر -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">
                    <i class="bi bi-person-badge ml-2 text-amber-500"></i>
                    درباره این بخش
                </div>
                <div class="sidebar-widget-body">
                    <div class="flex items-start gap-3 p-3 rounded-2xl bg-amber-50 dark:bg-amber-950/20 border border-amber-100 dark:border-amber-900/30">
                        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 flex items-center justify-center flex-shrink-0">
                            <i class="bi bi-stars text-white text-base"></i>
                        </div>
                        <div>
                            <div class="font-extrabold text-sm mb-1">پیشنهاد سردبیر</div>
                            <p class="text-xs text-slate-500 dark:text-slate-400 leading-5">
                                در این بخش مطالبی که سردبیر <?= clean($siteName) ?> آن‌ها را به خوانندگان توصیه می‌کند گردآوری شده‌اند.
                            </p>
                        </div>
                    </div>
                    <?php if ($totalPicks > 0): ?>
                    <div class="mt-3 flex items-center gap-2 text-sm">
                        <i class="bi bi-collection text-amber-500"></i>
                        <span class="font-bold"><?= toPersianDigits($totalPicks) ?></span>
                        <span class="text-slate-400">مطلب برگزیده</span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php require_once __DIR__ . '/sidebar.php'; ?>
        </aside>

    </div>
</div>

<?php require_once __DIR__ . '/core/footer.php'; ?>
