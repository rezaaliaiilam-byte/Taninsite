<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: sidebar.php
 * نقش: سایدبار عمومی فرانت سایت — بازطراحی مدرن ۲۰۲۵
 * مسیر: C:/xampp/htdocs/neonava/sidebar.php
 * ============================================================
 */

if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)) {
    http_response_code(403);
    exit('Access Denied');
}

// آخرین خبرها
$sidebarLatestPosts = dbFetchAll("
    SELECT p.id, p.title, p.slug, p.image, p.views, p.published_at, p.created_at,
           c.name AS category_name, c.slug AS category_slug, c.color AS category_color
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    WHERE p.status = 'published'
    ORDER BY p.published_at DESC, p.created_at DESC
    LIMIT 6
");

// دسته‌بندی‌ها با تعداد خبر
$sidebarCategories = dbFetchAll("
    SELECT c.id, c.name, c.slug, c.color,
           (SELECT COUNT(*) FROM posts p WHERE p.category_id = c.id AND p.status = 'published') AS post_count
    FROM categories c
    WHERE c.parent_id IS NULL OR c.parent_id = 0
    ORDER BY c.sort_order ASC, c.name ASC
    LIMIT 10
");

// برچسب‌های پرکاربرد
$sidebarTags = dbFetchAll("
    SELECT t.id, t.name, t.slug, COUNT(pt.post_id) AS post_count
    FROM tags t
    LEFT JOIN post_tags pt ON pt.tag_id = t.id
    LEFT JOIN posts p ON p.id = pt.post_id AND p.status = 'published'
    GROUP BY t.id
    HAVING post_count > 0
    ORDER BY post_count DESC, t.name ASC
    LIMIT 20
");

$sidebarSocials = [
    'telegram'  => getSetting('social_telegram', ''),
    'instagram' => getSetting('social_instagram', ''),
    'aparat'    => getSetting('social_aparat', ''),
];

$sidebarSiteName        = getSetting('site_name', 'طنین غرب');
$sidebarSiteDescription = getSetting('site_description', 'پرتال خبری و تحلیلی طنین غرب');
?>

<div class="space-y-5">

    <!-- ==================================================== -->
    <!-- ویجت معرفی سایت                                       -->
    <!-- ==================================================== -->
    <section class="sidebar-widget">
        <div class="sidebar-widget-header">
            <i class="bi bi-newspaper text-sky-500 text-sm"></i>
            درباره <?= clean($sidebarSiteName) ?>
        </div>
        <div class="sidebar-widget-body">
            <div class="rounded-2xl overflow-hidden relative"
                 style="background:linear-gradient(135deg,rgba(3,105,161,.08),rgba(6,182,212,.06))">
                <div class="absolute top-0 right-0 w-24 h-24 rounded-full opacity-10"
                     style="background:var(--grad-primary);transform:translate(30%,-30%)"></div>
                <div class="p-4 relative z-10">
                    <div class="flex items-start gap-3 mb-4">
                        <div class="w-11 h-11 rounded-2xl flex items-center justify-center flex-shrink-0 text-white"
                             style="background:var(--grad-primary);box-shadow:0 8px 20px rgba(3,105,161,.3)">
                            <i class="bi bi-newspaper text-base"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="font-black text-base text-slate-900 dark:text-white mb-1">
                                <?= clean($sidebarSiteName) ?>
                            </div>
                            <p class="text-sm text-slate-600 dark:text-slate-300 leading-7">
                                <?= clean($sidebarSiteDescription) ?>
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="<?= pageUrl('about') ?>"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-2xl text-white font-bold text-xs transition hover:opacity-90"
                           style="background:var(--grad-primary);box-shadow:0 6px 16px rgba(3,105,161,.25)">
                            <i class="bi bi-info-circle"></i>
                            درباره ما
                        </a>
                        <a href="<?= pageUrl('contact') ?>"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900/70 text-slate-700 dark:text-slate-300 font-bold text-xs hover:border-sky-400 hover:text-sky-600 dark:hover:text-sky-400 transition">
                            <i class="bi bi-chat-dots"></i>
                            تماس با ما
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================================================== -->
    <!-- آخرین اخبار                                           -->
    <!-- ==================================================== -->
    <section class="sidebar-widget">
        <div class="sidebar-widget-header">
            <i class="bi bi-clock-history text-sky-500 text-sm"></i>
            آخرین اخبار
        </div>
        <div class="sidebar-widget-body">
            <?php if (!empty($sidebarLatestPosts)): ?>
                <?php foreach ($sidebarLatestPosts as $post): ?>
                    <article class="sidebar-post-item">
                        <a href="<?= postUrl($post['slug']) ?>"
                           class="sidebar-post-thumb flex-shrink-0">
                            <img src="<?= postImage($post['image']) ?>"
                                 alt="<?= clean($post['title']) ?>"
                                 loading="lazy">
                        </a>
                        <div class="min-w-0 flex-1">
                            <div class="mb-1">
                                <a href="<?= categoryUrl($post['category_slug']) ?>"
                                   class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold text-white"
                                   style="background-color:<?= clean($post['category_color']) ?>">
                                    <?= clean($post['category_name']) ?>
                                </a>
                            </div>
                            <h3 class="font-bold text-sm leading-7 line-clamp-2 mb-1">
                                <a href="<?= postUrl($post['slug']) ?>"
                                   class="hover:text-sky-600 dark:hover:text-sky-400 transition text-slate-900 dark:text-white">
                                    <?= clean($post['title']) ?>
                                </a>
                            </h3>
                            <div class="text-[11px] text-slate-400 flex items-center gap-2.5">
                                <span class="flex items-center gap-1">
                                    <i class="bi bi-clock"></i>
                                    <?= timeAgo($post['published_at'] ?: $post['created_at']) ?>
                                </span>
                                <span class="w-1 h-1 rounded-full bg-slate-300 dark:bg-slate-600"></span>
                                <span class="flex items-center gap-1">
                                    <i class="bi bi-eye"></i>
                                    <?= formatNumber((int)$post['views']) ?>
                                </span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <?= renderEmptyState('آخرین خبری برای نمایش وجود ندارد.') ?>
            <?php endif; ?>
        </div>
    </section>

    <!-- ==================================================== -->
    <!-- دسته‌بندی‌ها                                          -->
    <!-- ==================================================== -->
    <section class="sidebar-widget">
        <div class="sidebar-widget-header">
            <i class="bi bi-grid-3x3-gap-fill text-sky-500 text-sm"></i>
            دسته‌بندی‌ها
        </div>
        <div class="sidebar-widget-body">
            <?php if (!empty($sidebarCategories)): ?>
                <div>
                    <?php foreach ($sidebarCategories as $cat): ?>
                        <a href="<?= categoryUrl($cat['slug']) ?>"
                           class="sidebar-cat-item group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="w-3 h-3 rounded-full flex-shrink-0 shadow-sm"
                                      style="background-color:<?= clean($cat['color'] ?: '#0ea5e9') ?>"></span>
                                <span class="font-bold text-sm text-slate-700 dark:text-slate-200 group-hover:text-sky-600 dark:group-hover:text-sky-400 transition truncate">
                                    <?= clean($cat['name']) ?>
                                </span>
                            </div>
                            <span class="sidebar-cat-count">
                                <?= toPersianDigits((int)$cat['post_count']) ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <?= renderEmptyState('دسته‌بندی‌ای برای نمایش وجود ندارد.') ?>
            <?php endif; ?>
        </div>
    </section>

    <!-- ==================================================== -->
    <!-- برچسب‌ها                                              -->
    <!-- ==================================================== -->
    <section class="sidebar-widget">
        <div class="sidebar-widget-header">
            <i class="bi bi-tags-fill text-sky-500 text-sm"></i>
            برچسب‌ها
        </div>
        <div class="sidebar-widget-body">
            <?php if (!empty($sidebarTags)): ?>
                <div class="flex flex-wrap">
                    <?php foreach ($sidebarTags as $tag): ?>
                        <a href="<?= tagUrl($tag['slug']) ?>"
                           class="sidebar-tag">
                            #<?= clean($tag['name']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <?= renderEmptyState('برچسبی برای نمایش وجود ندارد.') ?>
            <?php endif; ?>
        </div>
    </section>

    <!-- ==================================================== -->
    <!-- شبکه‌های اجتماعی                                      -->
    <!-- ==================================================== -->
    <section class="sidebar-widget">
        <div class="sidebar-widget-header">
            <i class="bi bi-share-fill text-sky-500 text-sm"></i>
            ما را دنبال کنید
        </div>
        <div class="sidebar-widget-body">
            <?php if (!empty($sidebarSocials['telegram'])): ?>
                <a href="<?= clean($sidebarSocials['telegram']) ?>" target="_blank" rel="noopener noreferrer"
                   class="sidebar-social-btn social-telegram">
                    <span class="flex items-center gap-3">
                        <i class="bi bi-telegram text-xl"></i>
                        <span>
                            <div class="font-extrabold">تلگرام</div>
                            <div class="text-[11px] opacity-75 font-normal">کانال رسمی ما</div>
                        </span>
                    </span>
                    <i class="bi bi-arrow-left opacity-70"></i>
                </a>
            <?php endif; ?>

            <?php if (!empty($sidebarSocials['instagram'])): ?>
                <a href="<?= clean($sidebarSocials['instagram']) ?>" target="_blank" rel="noopener noreferrer"
                   class="sidebar-social-btn social-instagram">
                    <span class="flex items-center gap-3">
                        <i class="bi bi-instagram text-xl"></i>
                        <span>
                            <div class="font-extrabold">اینستاگرام</div>
                            <div class="text-[11px] opacity-75 font-normal">پیج رسمی ما</div>
                        </span>
                    </span>
                    <i class="bi bi-arrow-left opacity-70"></i>
                </a>
            <?php endif; ?>

            <?php if (!empty($sidebarSocials['aparat'])): ?>
                <a href="<?= clean($sidebarSocials['aparat']) ?>" target="_blank" rel="noopener noreferrer"
                   class="sidebar-social-btn social-aparat">
                    <span class="flex items-center gap-3">
                        <i class="bi bi-play-circle text-xl"></i>
                        <span>
                            <div class="font-extrabold">آپارات</div>
                            <div class="text-[11px] opacity-75 font-normal">کانال ویدیویی ما</div>
                        </span>
                    </span>
                    <i class="bi bi-arrow-left opacity-70"></i>
                </a>
            <?php endif; ?>

            <?php if (empty($sidebarSocials['telegram']) && empty($sidebarSocials['instagram']) && empty($sidebarSocials['aparat'])): ?>
                <?= renderEmptyState('لینک شبکه اجتماعی فعالی ثبت نشده است.') ?>
            <?php endif; ?>
        </div>
    </section>

</div>
