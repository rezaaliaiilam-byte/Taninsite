<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: 404.php
 * نقش: صفحه خطا 404 + جستجو + پیشنهاد مطالب
 * مسیر: C:/xampp/htdocs/neonava/404.php
 * ============================================================
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/auth.php';

// اگر این فایل مستقیم باز شد، 404 تنظیم شود
http_response_code(404);

// ------------------------------------------------------------
// حالت تعمیرات
// ------------------------------------------------------------
checkMaintenanceMode();

// ------------------------------------------------------------
// پیشنهاد مطالب
// ------------------------------------------------------------
$suggestedPosts = dbFetchAll("
    SELECT
        p.id, p.title, p.slug, p.image, p.excerpt, p.views, p.published_at, p.created_at,
        c.name AS category_name,
        c.slug AS category_slug,
        c.color AS category_color
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    WHERE p.status = 'published'
    ORDER BY p.views DESC, p.is_featured DESC, p.published_at DESC
    LIMIT 6
");

// ------------------------------------------------------------
// دسته‌ها
// ------------------------------------------------------------
$categories = dbFetchAll("
    SELECT id, name, slug, color
    FROM categories
    ORDER BY sort_order ASC, name ASC
    LIMIT 8
");

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle = 'صفحه پیدا نشد';
$pageDescription = 'آدرس مورد نظر یافت نشد. از جستجو یا لینک‌های پیشنهادی استفاده کنید.';
$pageKeywords = '404, صفحه پیدا نشد, خطا';
$pageType = 'website';
$pageUrl = url('404.php');

$pageImage = getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))
    ? uploadUrl(getSetting('site_og_image', ''))
    : url('static/img/og-default.jpg');

$breadcrumbItems = [
    ['title' => 'خطای 404', 'url' => '']
];

$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'WebPage',
    'name'     => '404',
    'description' => $pageDescription,
    'url'      => $pageUrl,
];

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-8">

    <!-- ==================================================== -->
    <!-- هدر خطا                                               -->
    <!-- ==================================================== -->
    <section class="mb-8">
        <div class="rounded-[30px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
            <div class="p-8 md:p-12 text-center relative">
                <div class="absolute inset-0 opacity-5 bg-gradient-to-br from-rose-500 to-orange-500"></div>

                <div class="relative z-10">
                    <div class="inline-flex items-center justify-center w-28 h-28 rounded-full bg-rose-100 dark:bg-rose-950/30 text-rose-600 dark:text-rose-400 mb-6">
                        <i class="bi bi-exclamation-octagon text-5xl"></i>
                    </div>

                    <div class="text-6xl md:text-8xl font-black text-slate-900 dark:text-white mb-4">
                        404
                    </div>

                    <h1 class="text-lg sm:text-2xl md:text-4xl font-black text-slate-900 dark:text-white mb-4">
                        صفحه مورد نظر پیدا نشد
                    </h1>

                    <p class="text-base md:text-lg text-slate-600 dark:text-slate-300 leading-9 max-w-3xl mx-auto mb-6">
                        ممکن است آدرس صفحه تغییر کرده باشد، حذف شده باشد یا شما مسیر نادرستی را وارد کرده باشید.
                    </p>

                    <div class="flex flex-wrap items-center justify-center gap-3">
                        <a href="<?= url() ?>"
                           class="inline-flex items-center gap-2 px-6 py-4 rounded-2xl bg-gradient-to-l from-sky-600 to-cyan-500 text-white font-black text-sm shadow hover:-translate-y-0.5 transition">
                            <i class="bi bi-house-door"></i>
                            بازگشت به صفحه اصلی
                        </a>

                        <a href="<?= url('archive.php') ?>"
                           class="inline-flex items-center gap-2 px-6 py-4 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-slate-700 dark:text-slate-300 font-black text-sm hover:border-sky-400 hover:text-sky-600 dark:hover:text-sky-400 transition">
                            <i class="bi bi-archive"></i>
                            مشاهده آرشیو
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================================================== -->
    <!-- جستجو                                                 -->
    <!-- ==================================================== -->
    <section class="mb-8">
        <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-2xl font-black">جستجو در سایت</h2>
                <span class="text-xs text-slate-400">شاید چیزی که می‌خواهید اینجاست</span>
            </div>

            <form method="GET" action="<?= url('search.php') ?>" class="relative">
                <input type="text"
                       name="q"
                       class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 pr-5 pl-14 py-4 text-sm md:text-base outline-none focus:ring-2 focus:ring-sky-500/30"
                       placeholder="عبارت موردنظر را جستجو کنید..."
                       autocomplete="off">
                <button type="submit"
                        class="absolute left-3 top-1/2 -translate-y-1/2 w-10 h-10 rounded-xl bg-sky-600 hover:bg-sky-700 text-white flex items-center justify-center transition">
                    <i class="bi bi-search"></i>
                </button>
            </form>
        </div>
    </section>

    <!-- ==================================================== -->
    <!-- دسته‌ها                                               -->
    <!-- ==================================================== -->
    <?php if (!empty($categories)): ?>
        <section class="mb-8">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg sm:text-2xl md:text-4xl font-black">دسته‌بندی‌ها</h2>
                <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <?php foreach ($categories as $cat): ?>
                    <a href="<?= url('category.php?slug=' . clean($cat['slug'])) ?>"
                       class="group flex items-center justify-between rounded-[22px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-4 py-4 shadow-sm hover:shadow-md transition">
                        <div class="flex items-center gap-3">
                            <span class="w-4 h-4 rounded-full" style="background-color: <?= clean($cat['color'] ?: '#0ea5e9') ?>"></span>
                            <span class="font-bold text-sm text-slate-700 dark:text-slate-200 group-hover:text-sky-600 dark:group-hover:text-sky-400 transition">
                                <?= clean($cat['name']) ?>
                            </span>
                        </div>
                        <i class="bi bi-arrow-left text-slate-400"></i>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- ==================================================== -->
    <!-- پیشنهاد مطالب                                         -->
    <!-- ==================================================== -->
    <section class="mb-8">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg sm:text-2xl md:text-4xl font-black">مطالب پیشنهادی</h2>
            <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
        </div>

        <?php if (!empty($suggestedPosts)): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                <?php foreach ($suggestedPosts as $post): ?>
                    <article class="rounded-[26px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md transition">
                        <a href="<?= url('single.php?slug=' . clean($post['slug'])) ?>" class="block">
                            <div class="relative h-56 overflow-hidden bg-slate-100 dark:bg-slate-800">
                                <img src="<?= postImage($post['image']) ?>"
                                     alt="<?= clean($post['title']) ?>"
                                     class="w-full h-full object-cover"
                                     loading="lazy">
                                <div class="absolute top-4 right-4">
                                    <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold text-white"
                                          style="background-color: <?= clean($post['category_color']) ?>">
                                        <?= clean($post['category_name']) ?>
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

                                <div class="text-xs text-slate-400 flex items-center gap-3">
                                    <span><?= jalaliDateShort($post['published_at'] ?: $post['created_at']) ?></span>
                                    <span><?= formatNumber((int)$post['views']) ?> بازدید</span>
                                </div>
                            </div>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                <?= renderEmptyState('مطلبی برای پیشنهاد وجود ندارد.') ?>
            </div>
        <?php endif; ?>
    </section>

</div>

<?php require_once __DIR__ . '/core/footer.php'; ?>