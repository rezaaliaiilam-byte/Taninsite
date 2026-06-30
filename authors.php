<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: authors.php
 * نقش: گرید نویسندگان / صفحه فهرست نویسندگان
 * مسیر: C:/xampp/htdocs/neonava/authors.php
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
// صفحه‌بندی
// ------------------------------------------------------------
$perPage = 12;
$page = max(1, getInt('page', 1));

$totalItems = dbCount("
    SELECT COUNT(*)
    FROM users
    WHERE is_active = 1
");

$pagination = getPagination($totalItems, $page, $perPage);

// ------------------------------------------------------------
// نویسندگان
// فقط کسانی که فعال‌اند
// ------------------------------------------------------------
$authors = dbFetchAll("
    SELECT
        u.*,
        (SELECT COUNT(*) FROM posts p WHERE p.author_id = u.id AND p.status = 'published') AS post_count,
        (SELECT COALESCE(SUM(p.views),0) FROM posts p WHERE p.author_id = u.id AND p.status = 'published') AS total_views
    FROM users u
    WHERE u.is_active = 1
    ORDER BY post_count DESC, u.created_at DESC
    LIMIT ? OFFSET ?
", [$pagination['per_page'], $pagination['offset']]);

// ------------------------------------------------------------
// آمار کلی
// ------------------------------------------------------------
$totalPublishedPosts = dbCount("SELECT COUNT(*) FROM posts WHERE status = 'published'");
$totalViews = (int)dbFetchColumn("SELECT COALESCE(SUM(views),0) FROM posts WHERE status = 'published'");

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle = 'نویسندگان';
$pageDescription = 'فهرست نویسندگان و خبرنگاران طنین غرب';
$pageKeywords = 'نویسندگان, خبرنگاران, تحریریه, طنین غرب';
$pageType = 'website';
$pageUrl = url('authors.php');

$pageImage = getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))
    ? uploadUrl(getSetting('site_og_image', ''))
    : url('static/img/og-default.jpg');

$breadcrumbItems = [
    ['title' => 'نویسندگان', 'url' => '']
];

$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'CollectionPage',
    'name'     => $pageTitle,
    'description' => $pageDescription,
    'url'      => $pageUrl,
];

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-6">

    <!-- هدر صفحه -->
    <section class="mb-8">
        <div class="rounded-[30px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
            <div class="p-6 md:p-8 relative">
                <div class="absolute inset-0 opacity-5 bg-gradient-to-br from-sky-500 to-cyan-500"></div>

                <div class="relative z-10">
                    <div class="flex flex-wrap items-center gap-3 mb-4">
                        <span class="inline-flex px-4 py-2 rounded-full text-sm font-black bg-sky-600 text-white">
                            تحریریه
                        </span>
                        <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                            <?= formatNumber($totalItems) ?> نویسنده
                        </span>
                    </div>

                    <h1 class="text-xl sm:text-3xl md:text-5xl font-black leading-[1.6] sm:leading-[1.8] text-slate-900 dark:text-white mb-4">
                        نویسندگان طنین غرب
                    </h1>

                    <p class="text-base md:text-lg text-slate-600 dark:text-slate-300 leading-9 max-w-4xl mb-6">
                        با اعضای تحریریه و نویسندگان فعال طنین غرب آشنا شوید و مطالب منتشرشده توسط هر نویسنده را دنبال کنید.
                    </p>

                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                            <div class="text-[11px] text-slate-400 mb-1">نویسندگان فعال</div>
                            <div class="font-black text-xl text-slate-800 dark:text-slate-100"><?= formatNumber($totalItems) ?></div>
                        </div>

                        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                            <div class="text-[11px] text-slate-400 mb-1">خبرهای منتشرشده</div>
                            <div class="font-black text-xl text-slate-800 dark:text-slate-100"><?= formatNumber($totalPublishedPosts) ?></div>
                        </div>

                        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                            <div class="text-[11px] text-slate-400 mb-1">بازدید کل</div>
                            <div class="font-black text-xl text-slate-800 dark:text-slate-100"><?= formatNumber($totalViews) ?></div>
                        </div>

                        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                            <div class="text-[11px] text-slate-400 mb-1">پوشش خبری</div>
                            <div class="font-black text-xl text-slate-800 dark:text-slate-100">سراسری</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- گرید نویسندگان -->
    <section class="mb-8">
        <?php if (!empty($authors)): ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-6">
                <?php foreach ($authors as $author): ?>
                    <article class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md transition p-6">
                        <div class="flex flex-col items-center text-center">
                            <div class="mb-4">
                                <?= renderAvatar($author, 96) ?>
                            </div>

                            <div class="mb-3">
                                <div class="text-xl font-black text-slate-900 dark:text-white mb-1">
                                    <?= clean($author['full_name']) ?>
                                </div>
                                <div class="text-xs text-slate-400 mb-2">
                                    @<?= clean($author['username']) ?>
                                </div>
                                <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold
                                    <?=
                                        match ($author['role']) {
                                            'superadmin' => 'bg-violet-100 text-violet-700 dark:bg-violet-950/40 dark:text-violet-300',
                                            'admin'      => 'bg-blue-100 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300',
                                            'editor'     => 'bg-amber-100 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300',
                                            default      => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
                                        }
                                    ?>">
                                    <?= clean(roleName($author['role'])) ?>
                                </span>
                            </div>

                            <?php if (!empty($author['bio'])): ?>
                                <p class="text-sm text-slate-600 dark:text-slate-400 leading-8 line-clamp-3 mb-5">
                                    <?= clean($author['bio']) ?>
                                </p>
                            <?php else: ?>
                                <p class="text-sm text-slate-400 leading-8 mb-5">
                                    این نویسنده هنوز توضیحی درباره خود ثبت نکرده است.
                                </p>
                            <?php endif; ?>

                            <div class="w-full grid grid-cols-2 gap-3 mb-5">
                                <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                                    <div class="text-[11px] text-slate-400 mb-1">تعداد خبر</div>
                                    <div class="font-black text-lg text-slate-800 dark:text-slate-100">
                                        <?= formatNumber((int)$author['post_count']) ?>
                                    </div>
                                </div>
                                <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                                    <div class="text-[11px] text-slate-400 mb-1">بازدید کل</div>
                                    <div class="font-black text-lg text-slate-800 dark:text-slate-100">
                                        <?= formatNumber((int)$author['total_views']) ?>
                                    </div>
                                </div>
                            </div>

                            <div class="w-full flex flex-col sm:flex-row gap-3">
                                <a href="<?= url('author.php?id=' . (int)$author['id']) ?>"
                                   class="flex-1 inline-flex items-center justify-center gap-2 px-5 py-3 rounded-2xl bg-gradient-to-l from-sky-600 to-cyan-500 text-white font-bold text-sm shadow hover:-translate-y-0.5 transition">
                                    <i class="bi bi-person"></i>
                                    مشاهده پروفایل
                                </a>

                                <a href="<?= url('author.php?id=' . (int)$author['id']) ?>#author-posts"
                                   class="flex-1 inline-flex items-center justify-center gap-2 px-5 py-3 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-slate-700 dark:text-slate-300 font-bold text-sm hover:border-sky-400 hover:text-sky-600 dark:hover:text-sky-400 transition">
                                    <i class="bi bi-newspaper"></i>
                                    مطالب نویسنده
                                </a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($pagination['total_pages'] > 1): ?>
                <div class="mt-8">
                    <?= renderPagination($pagination, url('authors.php')) ?>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                <?= renderEmptyState('هیچ نویسنده‌ای برای نمایش وجود ندارد.') ?>
            </div>
        <?php endif; ?>
    </section>

</div>

<?php require_once __DIR__ . '/core/footer.php'; ?>