<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: index.php
 * نقش: صفحه اصلی پرتال خبری / مجله‌ای
 * مسیر: C:/xampp/htdocs/neonava/index.php
 * ============================================================
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/auth.php';

// ------------------------------------------------------------
// بررسی حالت تعمیرات
// ------------------------------------------------------------
checkMaintenanceMode();

// ------------------------------------------------------------
// تنظیمات صفحه
// ------------------------------------------------------------
$_siteName       = getSetting('site_name', 'طنین غرب');
$pageTitle       = $_siteName; // صفحه اصلی بدون پسوند تکراری
$pageDescription = getSetting('site_description', 'آخرین اخبار روز در طنین غرب');
$pageKeywords    = getSetting('site_keywords', 'اخبار, خبر, سیاسی, اقتصادی, اجتماعی, فرهنگی, ورزشی, ایلام, طنین غرب');
$pageType        = 'website';
$pageUrl         = url();

// ------------------------------------------------------------
// تعداد پست در هر بخش
// ------------------------------------------------------------
$postsPerPage = (int) getSetting('posts_per_page', '9');
if ($postsPerPage <= 0) {
    $postsPerPage = 9;
}

// ------------------------------------------------------------
// خبرهای اصلی هیرو
// ------------------------------------------------------------
$heroPosts = dbFetchAll("
    SELECT p.*, 
           c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
           u.full_name AS author_name, u.id AS author_id
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    INNER JOIN users u ON u.id = p.author_id
    WHERE p.status = 'published'
    ORDER BY p.published_at DESC, p.created_at DESC, p.is_breaking DESC, p.is_featured DESC
    LIMIT 4
");

// ------------------------------------------------------------
// پربازدیدترین‌ها
// ------------------------------------------------------------
$popularPosts = dbFetchAll("
    SELECT p.*, 
           c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
           u.full_name AS author_name, u.id AS author_id
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    INNER JOIN users u ON u.id = p.author_id
    WHERE p.status = 'published'
    ORDER BY p.views DESC, p.published_at DESC
    LIMIT 6
");

// ------------------------------------------------------------
// پیشنهاد سردبیر
// ------------------------------------------------------------
$editorPicks = [];
$editorPicksSetting = trim((string)getSetting('editor_picks', ''));

if ($editorPicksSetting !== '') {
    $ids = array_filter(array_map('intval', explode(',', str_replace('،', ',', $editorPicksSetting))));
    $ids = array_values(array_unique($ids));

    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $editorPicks = dbFetchAll("
            SELECT p.*, 
                   c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
                   u.full_name AS author_name, u.id AS author_id
            FROM posts p
            INNER JOIN categories c ON c.id = p.category_id
            INNER JOIN users u ON u.id = p.author_id
            WHERE p.status = 'published' AND p.id IN ($placeholders)
            ORDER BY FIELD(p.id, " . implode(',', array_map('intval', $ids)) . ")
        ", $ids);
    }
}

if (empty($editorPicks)) {
    $editorPicks = dbFetchAll("
        SELECT p.*, 
               c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
               u.full_name AS author_name, u.id AS author_id
        FROM posts p
        INNER JOIN categories c ON c.id = p.category_id
        INNER JOIN users u ON u.id = p.author_id
        WHERE p.status = 'published' AND p.is_featured = 1
        ORDER BY p.published_at DESC
        LIMIT 2
    ");
}

// ------------------------------------------------------------
// تازه‌ترین‌ها
// ------------------------------------------------------------
$latestPosts = dbFetchAll("
    SELECT p.*, 
           c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
           u.full_name AS author_name, u.id AS author_id
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    INNER JOIN users u ON u.id = p.author_id
    WHERE p.status = 'published'
    ORDER BY p.published_at DESC, p.created_at DESC
    LIMIT 6
");

// ------------------------------------------------------------
// سایر خبرها — با pagination
// ------------------------------------------------------------
$currentPage   = max(1, getInt('page', 1));
$totalMorePosts = dbCount("
    SELECT COUNT(*)
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    WHERE p.status = 'published'
");
$pagination = getPagination($totalMorePosts, $currentPage, $postsPerPage);

$morePosts = dbFetchAll("
    SELECT p.*,
           c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
           u.full_name AS author_name, u.id AS author_id
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    INNER JOIN users u ON u.id = p.author_id
    WHERE p.status = 'published'
    ORDER BY p.published_at DESC, p.created_at DESC
    LIMIT ? OFFSET ?
", [$pagination['per_page'], $pagination['offset']]);

// ------------------------------------------------------------
// دسته‌بندی‌های اصلی
// ------------------------------------------------------------
$homeCategories = dbFetchAll("
    SELECT *
    FROM categories
    WHERE parent_id IS NULL OR parent_id = 0
    ORDER BY sort_order ASC, name ASC
    LIMIT 6
");

// [سئو] rel="prev" و rel="next" برای صفحه‌بندی
if ($pagination['has_prev']) {
    $paginationPrev = url() . '?page=' . ($pagination['current_page'] - 1);
}
if ($pagination['has_next']) {
    $paginationNext = url() . '?page=' . ($pagination['current_page'] + 1);
}

require_once __DIR__ . '/core/header.php';
?>

<!-- ======================================================== -->
<!-- صفحه اصلی — بازطراحی مدرن ۲۰۲۵                         -->
<!-- ======================================================== -->
<div class="container mx-auto px-4 py-5 md:py-6">

    <!-- ==================================================== -->
    <!-- هیرو — کارت اصلی + کارت‌های کناری + پربازدید        -->
    <!-- ==================================================== -->
    <section class="grid grid-cols-1 xl:grid-cols-12 gap-5 mb-8">

        <!-- ── ستون چپ: کارت‌های کناری هیرو ──────────────── -->
        <div class="xl:col-span-3 order-2 xl:order-1 flex flex-col gap-4">
            <?php $sideHeroPosts = array_slice($heroPosts, 1, 3); ?>
            <?php if (!empty($sideHeroPosts)): ?>
                <?php foreach ($sideHeroPosts as $post): ?>
                    <a href="<?= postUrl($post['slug']) ?>" class="hero-side-card group">
                        <div class="hero-side-thumb">
                            <img src="<?= postImage($post['image']) ?>"
                                 alt="<?= clean($post['title']) ?>"
                                 loading="lazy">
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="mb-1.5">
                                <span class="category-badge text-white text-[10px]"
                                      style="background-color:<?= clean($post['category_color']) ?>">
                                    <?= clean($post['category_name']) ?>
                                </span>
                            </div>
                            <h3 class="font-extrabold text-sm leading-7 line-clamp-2 text-slate-900 dark:text-white group-hover:text-sky-600 dark:group-hover:text-sky-400 transition mb-1.5">
                                <?= clean($post['title']) ?>
                            </h3>
                            <div class="text-[11px] text-slate-400 flex items-center gap-2">
                                <i class="bi bi-clock"></i>
                                <span><?= timeAgo($post['published_at'] ?: $post['created_at']) ?></span>
                                <span class="w-1 h-1 rounded-full bg-slate-300 dark:bg-slate-600"></span>
                                <i class="bi bi-eye"></i>
                                <span><?= formatNumber((int)$post['views']) ?></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- ── کارت اصلی هیرو ─────────────────────────────── -->
        <div class="xl:col-span-6 order-1 xl:order-2">
            <?php if (!empty($heroPosts)): ?>
                <?php $mainHero = $heroPosts[0]; ?>
                <article class="hero-main-wrap h-full">
                    <a href="<?= postUrl($mainHero['slug']) ?>" class="block h-full">
                        <div class="relative h-[340px] md:h-[460px] xl:h-full min-h-[360px] overflow-hidden bg-slate-200 dark:bg-slate-800">
                            <img src="<?= postImage($mainHero['image']) ?>"
                                 alt="<?= clean($mainHero['title']) ?>"
                                 class="w-full h-full object-cover object-top hero-img-zoom"
                                 loading="eager">
                            <!-- لایه گرادیانت تیره -->
                            <div class="hero-overlay"></div>

                            <!-- محتوای پایین هیرو -->
                            <div class="hero-content">
                                <!-- متا -->
                                <div class="hero-meta">
                                    <span class="flex items-center gap-1.5">
                                        <i class="bi bi-person-fill text-xs"></i>
                                        <?= clean($mainHero['author_name']) ?>
                                    </span>
                                    <span class="flex items-center gap-1.5">
                                        <i class="bi bi-clock text-xs"></i>
                                        <?= timeAgo($mainHero['published_at'] ?: $mainHero['created_at']) ?>
                                    </span>
                                    <span class="flex items-center gap-1.5">
                                        <i class="bi bi-eye text-xs"></i>
                                        <?= formatNumber((int)$mainHero['views']) ?> بازدید
                                    </span>
                                </div>

                                <!-- تیتر — حداکثر ۲ خط -->
                                <h2 class="hero-title line-clamp-2">
                                    <?= clean($mainHero['title']) ?>
                                </h2>

                                <!-- خلاصه — حداکثر ۲ خط -->
                                <p class="hero-excerpt">
                                    <?= clean($mainHero['excerpt'] ?: generateExcerpt($mainHero['content'], 160)) ?>
                                </p>

                                <!-- دکمه CTA -->
                                <span class="hero-cta">
                                    مشاهده خبر
                                    <span class="hero-cta-icon">
                                        <i class="bi bi-arrow-left"></i>
                                    </span>
                                </span>
                            </div>
                        </div>
                    </a>
                </article>
            <?php else: ?>
                <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-10 flex items-center justify-center min-h-[360px]">
                    <?= renderEmptyState('برای نمایش در هیرو هنوز خبری منتشر نشده است.') ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- ── پربازدیدترین‌ها ────────────────────────────── -->
        <aside class="xl:col-span-3 order-3">
            <div class="popular-widget h-full">
                <!-- هدر گرادیانت -->
                <div class="popular-widget-header">
                    <div class="flex items-center gap-2 text-white">
                        <i class="bi bi-fire text-rose-300 text-lg"></i>
                        <span class="font-black text-base">پربازدیدترین‌ها</span>
                    </div>
                    <span class="text-[11px] text-white/60 flex items-center gap-1">
                        <i class="bi bi-bar-chart-line"></i>
                        این هفته
                    </span>
                </div>

                <?php if (!empty($popularPosts)): ?>
                    <div>
                        <?php foreach ($popularPosts as $index => $post): ?>
                            <article class="popular-item">
                                <!-- شماره رتبه -->
                                <?php
                                $rankClass = match($index) {
                                    0 => 'rank-1',
                                    1 => 'rank-2',
                                    2 => 'rank-3',
                                    default => 'rank-other'
                                };
                                ?>
                                <div class="popular-rank <?= $rankClass ?>">
                                    <?= toPersianDigits($index + 1) ?>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h4 class="font-bold text-sm leading-7 line-clamp-2 mb-1.5">
                                        <a href="<?= postUrl($post['slug']) ?>"
                                           class="hover:text-sky-600 dark:hover:text-sky-400 transition text-slate-900 dark:text-white">
                                            <?= clean($post['title']) ?>
                                        </a>
                                    </h4>
                                    <div class="flex items-center gap-3 text-[11px] text-slate-400">
                                        <span class="flex items-center gap-1">
                                            <span class="w-2 h-2 rounded-full flex-shrink-0"
                                                  style="background-color:<?= clean($post['category_color'] ?: '#0ea5e9') ?>"></span>
                                            <?= clean($post['category_name']) ?>
                                        </span>
                                        <span class="flex items-center gap-1">
                                            <i class="bi bi-eye"></i>
                                            <?= formatNumber((int)$post['views']) ?>
                                        </span>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="p-6"><?= renderEmptyState('موردی برای پربازدیدترین‌ها وجود ندارد.') ?></div>
                <?php endif; ?>
            </div>
        </aside>
    </section>

    <!-- ==================================================== -->
    <!-- دسته‌بندی‌های سریع                                   -->
    <!-- ==================================================== -->
    <?php if (!empty($homeCategories)): ?>
    <section class="mb-7">
        <div class="flex flex-wrap gap-2">
            <?php foreach ($homeCategories as $hCat): ?>
                <a href="<?= categoryUrl($hCat['slug']) ?>"
                   class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-sm font-semibold border transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md"
                   style="border-color: <?= clean($hCat['color'] ?: '#0ea5e9') ?>; color: <?= clean($hCat['color'] ?: '#0ea5e9') ?>; background: <?= clean($hCat['color'] ?: '#0ea5e9') ?>18;">
                    <?php if (!empty($hCat['color'])): ?>
                        <span class="w-2 h-2 rounded-full flex-shrink-0" style="background-color: <?= clean($hCat['color']) ?>"></span>
                    <?php endif; ?>
                    <?= clean($hCat['name']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- ==================================================== -->
    <!-- تازه‌ترین اخبار — ردیف افقی زیر هیرو               -->
    <!-- ==================================================== -->
    <?php if (!empty($latestPosts)): ?>
    <section class="mb-8">
        <div class="section-header">
            <div class="flex items-center gap-3 flex-1">
                <div class="flex items-center gap-2">
                    <div class="w-7 h-7 rounded-lg bg-gradient-to-br from-sky-500 to-blue-600 flex items-center justify-center flex-shrink-0">
                        <i class="bi bi-clock-history text-white text-xs"></i>
                    </div>
                    <h2 class="section-title">تازه‌ترین اخبار</h2>
                </div>
                <div class="section-divider"></div>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <?php foreach (array_slice($latestPosts, 0, 6) as $post): ?>
                <article class="group">
                    <a href="<?= postUrl($post['slug']) ?>"
                       class="block overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800 aspect-[4/3] mb-2">
                        <img src="<?= postImage($post['image']) ?>"
                             alt="<?= clean($post['title']) ?>"
                             class="w-full h-full object-cover object-top group-hover:scale-105 transition-transform duration-500"
                             loading="lazy">
                    </a>
                    <span class="category-badge text-white text-[10px] mb-1 inline-block"
                          style="background-color:<?= clean($post['category_color']) ?>">
                        <?= clean($post['category_name']) ?>
                    </span>
                    <h4 class="font-bold text-xs leading-6 line-clamp-2 text-slate-800 dark:text-slate-200 group-hover:text-sky-600 dark:group-hover:text-sky-400 transition">
                        <a href="<?= postUrl($post['slug']) ?>"><?= clean($post['title']) ?></a>
                    </h4>
                    <p class="text-[10px] text-slate-400 mt-1 flex items-center gap-1">
                        <i class="bi bi-clock"></i>
                        <?= timeAgo($post['published_at'] ?: $post['created_at']) ?>
                    </p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- ==================================================== -->
    <!-- پیشنهاد سردبیر                                       -->
    <!-- ==================================================== -->
    <?php if (!empty($editorPicks)): ?>
    <section class="mb-8">
        <div class="section-header">
            <div class="flex items-center gap-3 flex-1">
                <div class="flex items-center gap-2">
                    <div class="w-7 h-7 rounded-lg bg-gradient-to-br from-amber-400 to-orange-500 flex items-center justify-center flex-shrink-0">
                        <i class="bi bi-stars text-white text-xs"></i>
                    </div>
                    <h2 class="section-title">پیشنهاد سردبیر</h2>
                </div>
                <div class="section-divider"></div>
            </div>
            <a href="<?= pageUrl('editor-picks') ?>"
               class="flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-bold text-sky-600 dark:text-sky-400 hover:text-sky-700 dark:hover:text-sky-300 transition-colors px-3 py-1.5 rounded-xl border border-sky-200 dark:border-sky-800 hover:bg-sky-50 dark:hover:bg-sky-950/30">
                <span>همه پیشنهادها</span>
                <i class="bi bi-arrow-left text-sm"></i>
            </a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <?php foreach (array_slice($editorPicks, 0, 6) as $idx => $post): ?>
                <article class="group relative bg-white dark:bg-slate-900 rounded-[var(--r-lg)] border border-slate-200 dark:border-slate-800 overflow-hidden shadow-[var(--shadow-sm)] hover:shadow-[var(--shadow-md)] hover:-translate-y-1 transition-all duration-300 <?= $idx === 0 ? 'md:col-span-2 xl:col-span-1' : '' ?>">

                    <!-- تصویر کارت -->
                    <a href="<?= postUrl($post['slug']) ?>"
                       class="block relative overflow-hidden bg-slate-100 dark:bg-slate-800 <?= $idx === 0 ? 'aspect-[16/9]' : 'aspect-video' ?>">
                        <img src="<?= postImage($post['image']) ?>"
                             alt="<?= clean($post['title']) ?>"
                             class="w-full h-full object-cover object-top group-hover:scale-105 transition-transform duration-500"
                             loading="<?= $idx === 0 ? 'eager' : 'lazy' ?>">
                        <?php if ($idx === 0): ?>
                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/10 to-transparent"></div>
                        <div class="absolute top-3 right-3 flex gap-2">
                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-amber-500 text-white text-[10px] font-bold">
                                <i class="bi bi-stars"></i> پیشنهاد سردبیر
                            </span>
                            <span class="category-badge text-white text-[10px]" style="background-color:<?= clean($post['category_color']) ?>">
                                <?= clean($post['category_name']) ?>
                            </span>
                        </div>
                        <?php endif; ?>
                    </a>

                    <div class="p-4">
                        <div class="flex items-center gap-2 mb-2">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-amber-600 dark:text-amber-400 text-[10px] font-bold">
                                <i class="bi bi-stars text-[9px]"></i> سردبیر
                            </span>
                            <span class="category-badge text-white text-[10px]" style="background-color:<?= clean($post['category_color']) ?>">
                                <?= clean($post['category_name']) ?>
                            </span>
                        </div>

                        <h3 class="font-extrabold text-sm leading-7 line-clamp-2 mb-2 text-slate-900 dark:text-white group-hover:text-sky-600 dark:group-hover:text-sky-400 transition">
                            <a href="<?= postUrl($post['slug']) ?>">
                                <?= clean($post['title']) ?>
                            </a>
                        </h3>

                        <?php if (!empty($post['excerpt']) || !empty($post['content'])): ?>
                        <p class="text-xs text-slate-500 dark:text-slate-400 leading-6 line-clamp-2 mb-3 hidden md:block">
                            <?= clean(generateExcerpt($post['excerpt'] ?: $post['content'], 90)) ?>
                        </p>
                        <?php endif; ?>

                        <div class="flex items-center justify-between text-[11px] text-slate-400">
                            <div class="flex items-center gap-3">
                                <span class="flex items-center gap-1"><i class="bi bi-person"></i><?= clean($post['author_name']) ?></span>
                                <span class="flex items-center gap-1"><i class="bi bi-clock"></i><?= timeAgo($post['published_at'] ?: $post['created_at']) ?></span>
                            </div>
                            <span class="flex items-center gap-1"><i class="bi bi-eye"></i><?= formatNumber((int)$post['views']) ?></span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if (count($editorPicks) > 6): ?>
        <div class="mt-5 text-center">
            <a href="<?= pageUrl('editor-picks') ?>"
               class="inline-flex items-center gap-2 px-6 py-2.5 rounded-2xl bg-gradient-to-l from-amber-400 to-orange-500 text-white font-bold text-sm hover:opacity-90 hover:-translate-y-0.5 transition-all shadow-md shadow-amber-200 dark:shadow-amber-900/30">
                <i class="bi bi-stars"></i>
                مشاهده همه پیشنهادهای سردبیر
                <i class="bi bi-arrow-left"></i>
            </a>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- ==================================================== -->
    <!-- آخرین اخبار — گرید صفحه‌بندی‌شده                   -->
    <!-- ==================================================== -->
    <?php if (!empty($morePosts)): ?>
    <section class="mb-8">
        <div class="section-header">
            <h2 class="section-title">آخرین اخبار</h2>
            <div class="section-divider"></div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
            <?php foreach ($morePosts as $post): ?>
                <article class="news-card group">
                    <a href="<?= postUrl($post['slug']) ?>"
                       class="block overflow-hidden rounded-t-[var(--r-md)] bg-slate-100 dark:bg-slate-800 aspect-video">
                        <img src="<?= postImage($post['image']) ?>"
                             alt="<?= clean($post['title']) ?>"
                             class="w-full h-full object-cover object-top group-hover:scale-105 transition-transform duration-500"
                             loading="lazy">
                    </a>
                    <div class="p-4">
                        <div class="flex items-center gap-2 mb-2">
                            <span class="category-badge text-white text-[10px]"
                                  style="background-color:<?= clean($post['category_color']) ?>">
                                <?= clean($post['category_name']) ?>
                            </span>
                            <span class="text-[11px] text-slate-400">
                                <?= timeAgo($post['published_at'] ?: $post['created_at']) ?>
                            </span>
                        </div>
                        <h3 class="font-extrabold text-sm leading-7 line-clamp-2 mb-2 text-slate-900 dark:text-white group-hover:text-sky-600 dark:group-hover:text-sky-400 transition">
                            <a href="<?= postUrl($post['slug']) ?>">
                                <?= clean($post['title']) ?>
                            </a>
                        </h3>
                        <div class="flex items-center gap-3 text-[11px] text-slate-400">
                            <span class="flex items-center gap-1"><i class="bi bi-person"></i><?= clean($post['author_name']) ?></span>
                            <span class="flex items-center gap-1"><i class="bi bi-eye"></i><?= formatNumber((int)$post['views']) ?></span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($pagination['total_pages'] > 1): ?>
            <div class="mt-6">
                <?= renderPagination($pagination, url(), ['page' => null]) ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

</div><!-- /container -->

<?php require_once __DIR__ . '/core/footer.php'; ?>
