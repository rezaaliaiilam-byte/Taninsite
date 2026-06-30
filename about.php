<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: about.php
 * نقش: صفحه درباره ما + معرفی + آمار + تیم
 * مسیر: C:/xampp/htdocs/neonava/about.php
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
// داده‌های آماری
// ------------------------------------------------------------
$stats = [
    'posts'      => dbCount("SELECT COUNT(*) FROM posts WHERE status = 'published'"),
    'authors'    => dbCount("SELECT COUNT(*) FROM users WHERE is_active = 1"),
    'categories' => dbCount("SELECT COUNT(*) FROM categories"),
    'comments'   => dbCount("SELECT COUNT(*) FROM comments WHERE status = 'approved'"),
    'views'      => (int)dbFetchColumn("SELECT COALESCE(SUM(views),0) FROM posts WHERE status = 'published'"),
];

// ------------------------------------------------------------
// تیم / نویسندگان برتر
// ------------------------------------------------------------
$teamMembers = dbFetchAll("
    SELECT
        u.id, u.full_name, u.username, u.role, u.bio, u.avatar, u.created_at,
        (SELECT COUNT(*) FROM posts p WHERE p.author_id = u.id AND p.status = 'published') AS post_count
    FROM users u
    WHERE u.is_active = 1
    ORDER BY 
        CASE WHEN u.role = 'superadmin' THEN 1
             WHEN u.role = 'admin' THEN 2
             WHEN u.role = 'editor' THEN 3
             ELSE 4 END,
        post_count DESC,
        u.created_at ASC
    LIMIT 6
");

// ------------------------------------------------------------
// چند خبر نمونه برای معرفی برند
// ------------------------------------------------------------
$featuredPosts = dbFetchAll("
    SELECT
        p.id, p.title, p.slug, p.image, p.excerpt, p.views,
        c.name AS category_name, c.color AS category_color
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    WHERE p.status = 'published'
    ORDER BY p.is_featured DESC, p.views DESC, p.published_at DESC
    LIMIT 3
");

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle = 'درباره ما';
$pageDescription = 'درباره رسانه طنین غرب، تیم تحریریه، مأموریت خبری و آمار فعالیت ما بیشتر بدانید.';
$pageKeywords = 'درباره ما, طنین غرب, تحریریه, تیم خبری, رسانه';
$pageType = 'website';
$pageUrl = pageUrl('about');

$pageImage = getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))
    ? uploadUrl(getSetting('site_og_image', ''))
    : url('static/img/og-default.jpg');

$breadcrumbItems = [
    ['title' => 'درباره ما', 'url' => '']
];

$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'AboutPage',
    'name'     => $pageTitle,
    'description' => $pageDescription,
    'url'      => $pageUrl,
];

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-6">

    <!-- ==================================================== -->
    <!-- هدر صفحه                                             -->
    <!-- ==================================================== -->
    <section class="mb-8">
        <div class="rounded-[30px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
            <div class="p-6 md:p-10 relative">
                <div class="absolute inset-0 opacity-5 bg-gradient-to-br from-sky-500 to-cyan-500"></div>

                <div class="relative z-10">
                    <div class="flex flex-wrap items-center gap-3 mb-4">
                        <span class="inline-flex px-4 py-2 rounded-full text-sm font-black bg-sky-600 text-white">
                            درباره ما
                        </span>
                        <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                            رسانه خبری و تحلیلی
                        </span>
                    </div>

                    <h1 class="text-xl sm:text-3xl md:text-5xl font-black leading-[1.6] sm:leading-[1.8] text-slate-900 dark:text-white mb-5">
                        طنین غرب؛ روایت دقیق، سریع و مسئولانه از خبر
                    </h1>

                    <p class="text-base md:text-lg text-slate-600 dark:text-slate-300 leading-9 max-w-5xl">
                        طنین غرب با تمرکز بر پوشش حرفه‌ای رویدادها، تحلیل دقیق تحولات و انتشار محتوای خبری قابل اتکا، تلاش می‌کند
                        تصویری روشن، متوازن و به‌روز از وقایع روز در اختیار مخاطبان خود قرار دهد.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================================================== -->
    <!-- معرفی و مأموریت                                      -->
    <!-- ==================================================== -->
    <section class="grid grid-cols-1 xl:grid-cols-12 gap-8 mb-8">

        <!-- متن اصلی -->
        <div class="xl:col-span-8">
            <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 md:p-8 shadow-sm">
                <h2 class="text-lg sm:text-2xl md:text-4xl font-black mb-5">مأموریت ما</h2>

                <div class="text-sm md:text-base text-slate-600 dark:text-slate-300 leading-9 space-y-5">
                    <p>
                        در طنین غرب، خبر فقط مجموعه‌ای از داده‌ها و تیترها نیست؛ بلکه بخشی از حافظه جمعی جامعه است.
                        ما تلاش می‌کنیم اخبار را با تکیه بر دقت، سرعت، مسئولیت‌پذیری و رعایت اصول حرفه‌ای روزنامه‌نگاری منتشر کنیم.
                    </p>

                    <p>
                        مأموریت ما ساختن فضایی خبری است که در آن مخاطب بتواند هم به آخرین رویدادها دسترسی داشته باشد،
                        هم از تحلیل‌ها و روایت‌های عمیق‌تر بهره ببرد. به همین دلیل، در کنار خبر فوری،
                        بر گزارش‌های زمینه‌ای، پرونده‌های ویژه و نگاه‌های تحلیلی نیز تمرکز داریم.
                    </p>

                    <p>
                        حوزه‌های اصلی پوشش ما شامل سیاست، اقتصاد، اجتماع، فرهنگ، ورزش، سلامت و فناوری است.
                        تلاش می‌کنیم در هر یک از این حوزه‌ها، ضمن رعایت بی‌طرفی حرفه‌ای، تصویری دقیق و چندلایه از رویدادها ارائه کنیم.
                    </p>
                </div>

                <!-- بلوک ارزش‌ها -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-8">
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/40 p-5">
                        <div class="w-12 h-12 rounded-2xl bg-sky-100 dark:bg-sky-950/30 text-sky-600 dark:text-sky-400 flex items-center justify-center mb-4">
                            <i class="bi bi-lightning-charge text-xl"></i>
                        </div>
                        <h3 class="font-black text-lg mb-2">سرعت</h3>
                        <p class="text-sm text-slate-500 dark:text-slate-400 leading-8">
                            پوشش سریع و دقیق رخدادها با حفظ کیفیت و صحت اطلاعات
                        </p>
                    </div>

                    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/40 p-5">
                        <div class="w-12 h-12 rounded-2xl bg-emerald-100 dark:bg-emerald-950/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center mb-4">
                            <i class="bi bi-shield-check text-xl"></i>
                        </div>
                        <h3 class="font-black text-lg mb-2">اعتماد</h3>
                        <p class="text-sm text-slate-500 dark:text-slate-400 leading-8">
                            اتکا به منابع معتبر و پایبندی به اصول حرفه‌ای رسانه
                        </p>
                    </div>

                    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/40 p-5">
                        <div class="w-12 h-12 rounded-2xl bg-violet-100 dark:bg-violet-950/30 text-violet-600 dark:text-violet-400 flex items-center justify-center mb-4">
                            <i class="bi bi-bar-chart-line text-xl"></i>
                        </div>
                        <h3 class="font-black text-lg mb-2">تحلیل</h3>
                        <p class="text-sm text-slate-500 dark:text-slate-400 leading-8">
                            فراتر از تیتر، با نگاه تحلیلی به روندها و زمینه‌ها
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- ستون کناری معرفی -->
        <aside class="xl:col-span-4 space-y-5">
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">چرا طنین غرب؟</div>
                <div class="sidebar-widget-body">
                    <div class="space-y-3 text-sm text-slate-600 dark:text-slate-300 leading-8">
                        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/50 p-4">
                            <div class="font-black mb-2">پوشش چندحوزه‌ای</div>
                            <p>از سیاست و اقتصاد تا فناوری و سلامت، با نگاهی یکپارچه و حرفه‌ای.</p>
                        </div>

                        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/50 p-4">
                            <div class="font-black mb-2">تحریریه پویا</div>
                            <p>ترکیبی از نویسندگان، دبیران و تحلیل‌گران با تجربه رسانه‌ای متنوع.</p>
                        </div>

                        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/50 p-4">
                            <div class="font-black mb-2">نگاه مخاطب‌محور</div>
                            <p>تمرکز بر تجربه کاربری، خوانایی بالا و ارائه محتوای قابل اعتماد.</p>
                        </div>
                    </div>
                </div>
            </div>
        </aside>

    </section>

    <!-- ==================================================== -->
    <!-- آمارها                                                -->
    <!-- ==================================================== -->
    <section class="mb-8">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg sm:text-2xl md:text-4xl font-black">آمار و ارقام</h2>
            <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4">
            <div class="rounded-[24px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 text-center shadow-sm">
                <div class="text-3xl font-black text-sky-600 dark:text-sky-400 mb-2"><?= formatNumber($stats['posts']) ?></div>
                <div class="text-sm font-bold text-slate-600 dark:text-slate-300">خبر منتشرشده</div>
            </div>

            <div class="rounded-[24px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 text-center shadow-sm">
                <div class="text-3xl font-black text-emerald-600 dark:text-emerald-400 mb-2"><?= formatNumber($stats['authors']) ?></div>
                <div class="text-sm font-bold text-slate-600 dark:text-slate-300">عضو تحریریه</div>
            </div>

            <div class="rounded-[24px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 text-center shadow-sm">
                <div class="text-3xl font-black text-violet-600 dark:text-violet-400 mb-2"><?= formatNumber($stats['categories']) ?></div>
                <div class="text-sm font-bold text-slate-600 dark:text-slate-300">دسته خبری</div>
            </div>

            <div class="rounded-[24px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 text-center shadow-sm">
                <div class="text-3xl font-black text-amber-600 dark:text-amber-400 mb-2"><?= formatNumber($stats['comments']) ?></div>
                <div class="text-sm font-bold text-slate-600 dark:text-slate-300">نظر تأییدشده</div>
            </div>

            <div class="rounded-[24px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 text-center shadow-sm col-span-2 md:col-span-1">
                <div class="text-3xl font-black text-rose-600 dark:text-rose-400 mb-2"><?= formatNumber($stats['views']) ?></div>
                <div class="text-sm font-bold text-slate-600 dark:text-slate-300">مجموع بازدید</div>
            </div>
        </div>
    </section>

    <!-- ==================================================== -->
    <!-- تیم ما                                                 -->
    <!-- ==================================================== -->
    <section class="mb-8">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg sm:text-2xl md:text-4xl font-black">تیم ما</h2>
            <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
        </div>

        <?php if (!empty($teamMembers)): ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-6">
                <?php foreach ($teamMembers as $member): ?>
                    <article class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md transition p-6">
                        <div class="flex flex-col items-center text-center">
                            <div class="mb-4">
                                <?= renderAvatar($member, 90) ?>
                            </div>

                            <h3 class="text-xl font-black text-slate-900 dark:text-white mb-1">
                                <?= clean($member['full_name']) ?>
                            </h3>

                            <div class="text-xs text-slate-400 mb-3">
                                @<?= clean($member['username']) ?>
                            </div>

                            <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold
                                <?=
                                    match ($member['role']) {
                                        'superadmin' => 'bg-violet-100 text-violet-700 dark:bg-violet-950/40 dark:text-violet-300',
                                        'admin'      => 'bg-blue-100 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300',
                                        'editor'     => 'bg-amber-100 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300',
                                        default      => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
                                    }
                                ?>">
                                <?= clean(roleName($member['role'])) ?>
                            </span>

                            <?php if (!empty($member['bio'])): ?>
                                <p class="text-sm text-slate-600 dark:text-slate-400 leading-8 line-clamp-3 mt-4 mb-4">
                                    <?= clean($member['bio']) ?>
                                </p>
                            <?php else: ?>
                                <p class="text-sm text-slate-400 leading-8 mt-4 mb-4">
                                    توضیحی برای این عضو ثبت نشده است.
                                </p>
                            <?php endif; ?>

                            <div class="w-full flex items-center justify-between rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-3 mb-4">
                                <span class="text-xs text-slate-400">تعداد مطالب</span>
                                <span class="font-black"><?= formatNumber((int)$member['post_count']) ?></span>
                            </div>

                            <a href="<?= authorUrl((int)$member['id']) ?>"
                               class="w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-2xl bg-gradient-to-l from-sky-600 to-cyan-500 text-white font-bold text-sm shadow hover:-translate-y-0.5 transition">
                                <i class="bi bi-person"></i>
                                مشاهده پروفایل
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                <?= renderEmptyState('اطلاعات تیم در دسترس نیست.') ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- ==================================================== -->
    <!-- محتوای شاخص ما                                         -->
    <!-- ==================================================== -->
    <?php if (!empty($featuredPosts)): ?>
        <section class="mb-8">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg sm:text-2xl md:text-4xl font-black">محتوای شاخص ما</h2>
                <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <?php foreach ($featuredPosts as $post): ?>
                    <article class="rounded-[26px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden shadow-sm hover:shadow-md transition">
                        <a href="<?= postUrl($post['slug']) ?>" class="block">
                            <div class="relative h-52 overflow-hidden bg-slate-100 dark:bg-slate-800">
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
                                    <?= clean($post['excerpt'] ?: '') ?>
                                </p>

                                <div class="text-xs text-slate-400">
                                    <?= formatNumber((int)$post['views']) ?> بازدید
                                </div>
                            </div>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/core/footer.php'; ?>