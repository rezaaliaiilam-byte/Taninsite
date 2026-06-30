<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: single.php
 * نقش: نمایش خبر تکی + بازدید با هر رفرش + سایدبار حرفه‌ای + نظرات
 * مسیر: C:/xampp/htdocs/neonava/single.php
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
// گرفتن slug
// ------------------------------------------------------------
$slug = trim(getInput('slug'));

if ($slug === '') {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

// ------------------------------------------------------------
// دریافت خبر
// ------------------------------------------------------------
$post = dbFetchOne("
    SELECT
        p.*,
        c.name AS category_name,
        c.slug AS category_slug,
        c.color AS category_color,
        u.full_name AS author_name,
        u.username AS author_username,
        u.bio AS author_bio,
        u.avatar AS author_avatar,
        u.id AS author_user_id
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    INNER JOIN users u ON u.id = p.author_id
    WHERE p.slug = ? AND p.status = 'published'
    LIMIT 1
", [$slug]);

if (!$post) {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

// ------------------------------------------------------------
// ثبت بازدید — با هر رفرش یک بازدید ثبت می‌شود
// ------------------------------------------------------------
dbExecute("UPDATE posts SET views = views + 1 WHERE id = ?", [(int)$post['id']]);

dbInsert('post_views', [
    'post_id'    => (int)$post['id'],
    'ip_address' => getUserIP(),
    'user_agent' => mb_substr(getUserAgent(), 0, 500),
    'viewed_at'  => date('Y-m-d H:i:s'),
]);

$post['views'] = (int)dbFetchColumn("SELECT views FROM posts WHERE id = ?", [(int)$post['id']]);

// ------------------------------------------------------------
// برچسب‌ها
// ------------------------------------------------------------
$postTags = getPostTags((int)$post['id']);

// ------------------------------------------------------------
// اخبار مرتبط
// ------------------------------------------------------------
$relatedPosts = dbFetchAll("
    SELECT
        p.*,
        c.name AS category_name,
        c.slug AS category_slug,
        c.color AS category_color
    FROM posts p
    INNER JOIN categories c ON c.id = p.category_id
    WHERE p.status = 'published'
      AND p.category_id = ?
      AND p.id != ?
    ORDER BY p.published_at DESC, p.created_at DESC
    LIMIT 4
", [(int)$post['category_id'], (int)$post['id']]);

if (count($relatedPosts) < 4) {
    $existingIds = array_map(fn($rp) => (int)$rp['id'], $relatedPosts);
    $existingIds[] = (int)$post['id'];

    $placeholders = implode(',', array_fill(0, count($existingIds), '?'));
    $fallbackPosts = dbFetchAll("
        SELECT
            p.*,
            c.name AS category_name,
            c.slug AS category_slug,
            c.color AS category_color
        FROM posts p
        INNER JOIN categories c ON c.id = p.category_id
        WHERE p.status = 'published'
          AND p.id NOT IN ($placeholders)
        ORDER BY p.published_at DESC, p.created_at DESC
        LIMIT " . (4 - count($relatedPosts)) . "
    ", $existingIds);

    $relatedPosts = array_merge($relatedPosts, $fallbackPosts);
}

// ------------------------------------------------------------
// سایدبار حرفه‌ای
// ------------------------------------------------------------
$sidebarCategoryPosts = dbFetchAll("
    SELECT id, title, slug, image, views, published_at, created_at
    FROM posts
    WHERE status = 'published'
      AND category_id = ?
      AND id != ?
    ORDER BY published_at DESC, created_at DESC
    LIMIT 6
", [(int)$post['category_id'], (int)$post['id']]);

$sidebarLatestPosts = dbFetchAll("
    SELECT id, title, slug, image, views, published_at, created_at
    FROM posts
    WHERE status = 'published'
      AND id != ?
    ORDER BY published_at DESC, created_at DESC
    LIMIT 5
", [(int)$post['id']]);

// ------------------------------------------------------------
// نظرات
// ------------------------------------------------------------
$comments = dbFetchAll("
    SELECT *
    FROM comments
    WHERE post_id = ?
      AND status = 'approved'
    ORDER BY parent_id ASC, created_at ASC
", [(int)$post['id']]);

$rootComments = [];
$childComments = [];

foreach ($comments as $comment) {
    if (!empty($comment['parent_id'])) {
        $childComments[(int)$comment['parent_id']][] = $comment;
    } else {
        $rootComments[] = $comment;
    }
}

// ------------------------------------------------------------
// فرم ثبت نظر
// ------------------------------------------------------------
$commentErrors = [];
$commentForm = [
    'author_name'    => '',
    'author_email'   => '',
    'author_website' => '',
    'content'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && postInput('form_type') === 'comment_form') {
    checkCsrf();

    // ── Honeypot: اگر فیلد مخفی پر شده باشد، ربات است ──────
    if (trim(postInput('website_url')) !== '') {
        // بدون خطا، فقط ساکت رد می‌کنیم
        redirect(postUrl($post['slug']) . '#comments');
    }

    // ── Rate-limit: حداکثر ۳ کامنت در ۱۰ دقیقه از یک IP ───
    $commentIp = getUserIP();
    $tenMinAgo = date('Y-m-d H:i:s', time() - 600);
    $recentComments = dbCount(
        "SELECT COUNT(*) FROM comments WHERE ip_address = ? AND created_at > ?",
        [$commentIp, $tenMinAgo]
    );
    if ($recentComments >= 3) {
        $commentErrors['general'] = 'شما در بازه کوتاهی نظرات زیادی ارسال کرده‌اید. لطفاً چند دقیقه صبر کنید.';
    }

    $commentForm['author_name']    = trim(postInput('author_name'));
    $commentForm['author_email']   = trim(postInput('author_email'));
    $commentForm['author_website'] = trim(postInput('author_website'));
    $commentForm['content']        = trim(postInput('content'));
    $parentId                      = postInt('parent_id');

    if ($commentForm['author_name'] === '') {
        $commentErrors['author_name'] = 'نام شما الزامی است.';
    }

    if ($commentForm['author_email'] === '') {
        $commentErrors['author_email'] = 'ایمیل شما الزامی است.';
    } elseif (!filter_var($commentForm['author_email'], FILTER_VALIDATE_EMAIL)) {
        $commentErrors['author_email'] = 'ایمیل معتبر نیست.';
    }

    if ($commentForm['author_website'] !== '' && !filter_var($commentForm['author_website'], FILTER_VALIDATE_URL)) {
        $commentErrors['author_website'] = 'آدرس وب‌سایت معتبر نیست.';
    }

    if ($commentForm['content'] === '') {
        $commentErrors['content'] = 'متن نظر الزامی است.';
    } elseif (mb_strlen($commentForm['content'], 'UTF-8') < 5) {
        $commentErrors['content'] = 'متن نظر خیلی کوتاه است.';
    }

    if ($parentId > 0) {
        $parentExists = dbCount(
            "SELECT COUNT(*) FROM comments WHERE id = ? AND post_id = ?",
            [$parentId, (int)$post['id']]
        );
        if ($parentExists === 0) {
            $parentId = null;
        }
    } else {
        $parentId = null;
    }

    if (empty($commentErrors)) {
        $commentModeration = getSetting('comment_moderation', '1');
        $commentStatus = ($commentModeration === '1') ? 'pending' : 'approved';

        $insertId = dbInsert('comments', [
            'post_id'        => (int)$post['id'],
            'parent_id'      => $parentId,
            'author_name'    => $commentForm['author_name'],
            'author_email'   => $commentForm['author_email'],
            'author_website' => $commentForm['author_website'],
            'content'        => $commentForm['content'],
            'status'         => $commentStatus,
            'ip_address'     => getUserIP(),
            'user_agent'     => mb_substr(getUserAgent(), 0, 500),
            'created_at'     => date('Y-m-d H:i:s'),
        ]);

        if ($insertId > 0) {
            setFlash(
                $commentStatus === 'approved'
                    ? 'نظر شما با موفقیت ثبت شد.'
                    : 'نظر شما ثبت شد و پس از بررسی نمایش داده خواهد شد.',
                $commentStatus === 'approved' ? 'success' : 'info'
            );
            redirect(postUrl($post['slug']) . '#comments');
        } else {
            $commentErrors['general'] = 'خطا در ثبت نظر. لطفاً دوباره تلاش کنید.';
        }
    }
}

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle = !empty($post['meta_title']) ? $post['meta_title'] : $post['title'];
$pageDescription = !empty($post['meta_description'])
    ? $post['meta_description']
    : ($post['excerpt'] ?: generateExcerpt($post['content'], 160));

$pageKeywords = !empty($post['meta_keywords'])
    ? $post['meta_keywords']
    : implode(', ', array_map(fn($t) => $t['name'], $postTags));

$pageType = 'article';
$pageUrl = postUrl($post['slug']);
$pageImage = !empty($post['image']) && uploadedFileExists($post['image'])
    ? uploadUrl($post['image'])
    : (
        getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))
            ? uploadUrl(getSetting('site_og_image', ''))
            : url('static/img/og-default.jpg')
    );

// تاریخ‌های مقاله برای Open Graph
$pagePublishedTime = !empty($post['published_at'])
    ? date('c', strtotime($post['published_at']))
    : date('c', strtotime($post['created_at']));
$pageModifiedTime = !empty($post['updated_at'])
    ? date('c', strtotime($post['updated_at']))
    : $pagePublishedTime;
$pageSection = $post['category_name'] ?? '';

$breadcrumbItems = [
    [
        'title' => $post['category_name'],
        'url'   => categoryUrl($post['category_slug'])
    ],
    [
        'title' => $post['title'],
        'url'   => ''
    ]
];

// Publisher با لوگو
$_siteName  = getSetting('site_name', 'طنین غرب');
$_siteUrl   = getSetting('site_url', BASE_URL);
$_siteLogo  = getSetting('site_logo', '');
$_publisher = [
    '@type' => 'NewsMediaOrganization',
    'name'  => $_siteName,
    'url'   => $_siteUrl,
];
if (!empty($_siteLogo) && uploadedFileExists($_siteLogo)) {
    $_publisher['logo'] = [
        '@type'  => 'ImageObject',
        'url'    => uploadUrl($_siteLogo),
        'width'  => 600,
        'height' => 60,
    ];
}

// تعداد کلمات
$_wordCount = count(preg_split('/\s+/u', trim(strip_tags($post['content'] ?? '')), -1, PREG_SPLIT_NO_EMPTY));

// کلمات کلیدی از تگ‌ها
$_keywords = array_map(fn($t) => $t['name'], $postTags);

$jsonLd = [
    '@context'         => 'https://schema.org',
    '@type'            => 'NewsArticle',
    'headline'         => mb_substr($post['title'], 0, 110),
    'description'      => mb_substr(strip_tags($pageDescription), 0, 300),
    'datePublished'    => $pagePublishedTime,
    'dateModified'     => $pageModifiedTime,
    'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $pageUrl],
    'url'              => $pageUrl,
    'author'           => ['@type' => 'Person', 'name' => $post['author_name']],
    'publisher'        => $_publisher,
    'image'            => ['@type' => 'ImageObject', 'url' => $pageImage, 'width' => 1200, 'height' => 630],
    'articleSection'   => $post['category_name'] ?? '',
    'inLanguage'       => 'fa',
    'wordCount'        => $_wordCount,
];
if (!empty($_keywords)) {
    $jsonLd['keywords'] = implode(', ', $_keywords);
}

// [سئو] پاس دادن news_keywords به header.php
$newsKeywords = $_newsKeywords;

require_once __DIR__ . '/core/header.php';
?>

<div class="container mx-auto px-4 py-6">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">

        <!-- سایدبار -->
        <aside class="xl:col-span-3 order-2 xl:order-1 space-y-5">
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">در این دسته</div>
                <div class="sidebar-widget-body">
                    <a href="<?= categoryUrl($post['category_slug']) ?>"
                       class="flex items-center justify-between rounded-2xl border border-slate-200 dark:border-slate-700 px-4 py-4 hover:border-sky-400 hover:bg-sky-50 dark:hover:bg-sky-950/20 transition">
                        <div class="flex items-center gap-3">
                            <span class="w-4 h-4 rounded-full" style="background-color: <?= clean($post['category_color']) ?>"></span>
                            <div>
                                <div class="font-black text-base"><?= clean($post['category_name']) ?></div>
                                <div class="text-xs text-slate-400 mt-1">مطالب مرتبط با این موضوع</div>
                            </div>
                        </div>
                        <i class="bi bi-arrow-left text-slate-400"></i>
                    </a>
                </div>
            </div>

            <div class="sidebar-widget">
                <div class="sidebar-widget-header">مطالب بیشتر از این دسته</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($sidebarCategoryPosts)): ?>
                        <?php foreach ($sidebarCategoryPosts as $sp): ?>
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
                        <?= renderEmptyState('مطلب دیگری در این دسته وجود ندارد.') ?>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($postTags)): ?>
                <div class="sidebar-widget">
                    <div class="sidebar-widget-header">برچسب‌ها</div>
                    <div class="sidebar-widget-body">
                        <?php foreach ($postTags as $tag): ?>
                            <a href="<?= tagUrl($tag['slug']) ?>" class="sidebar-tag">
                                #<?= clean($tag['name']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="sidebar-widget">
                <div class="sidebar-widget-header">آخرین خبرها</div>
                <div class="sidebar-widget-body">
                    <?php if (!empty($sidebarLatestPosts)): ?>
                        <?php foreach ($sidebarLatestPosts as $lp): ?>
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

        <!-- ستون اصلی -->
        <article class="xl:col-span-9 order-1 xl:order-2">

            <!-- هدر -->
            <header class="mb-6">
                <div class="mb-4 flex flex-wrap items-center justify-start gap-2">
                    <a href="<?= categoryUrl($post['category_slug']) ?>"
                       class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold text-white"
                       style="background-color: <?= clean($post['category_color']) ?>">
                        <?= clean($post['category_name']) ?>
                    </a>



                    <?php if ((int)$post['is_featured'] === 1): ?>
                        <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-amber-500 text-white">
                            <i class="bi bi-star-fill ml-1"></i>
                            ویژه
                        </span>
                    <?php endif; ?>
                </div>

                <h1 class="text-xl sm:text-2xl md:text-4xl xl:text-5xl font-black leading-[1.6] sm:leading-[1.7] md:leading-[1.8] text-slate-900 dark:text-white mb-5 text-balance text-right">
                    <?= clean($post['title']) ?>
                </h1>

                <!-- کادر خلاصه خبر -->
                <?php if (!empty($post['excerpt'])): ?>
                    <div class="rounded-[24px] border border-sky-100 dark:border-sky-900/40 bg-sky-50/80 dark:bg-sky-950/10 p-5 md:p-6 shadow-sm mb-5">
                        <div class="flex items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-black text-sky-700 dark:text-sky-400 mb-2">
                                   
                                </div>
                                <p class="text-base md:text-lg text-slate-700 dark:text-slate-200 leading-9">
                                    <?= clean($post['excerpt']) ?>
                                </p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- کادر متای خبر — رسپانسیو بهتر -->
                <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 shadow-sm mb-2">
                    <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 gap-3">

                        <div class="flex items-center gap-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-3">
                            <?= renderAvatar([
                                'full_name' => $post['author_name'],
                                'avatar'    => $post['author_avatar']
                            ], 36) ?>
                            <div class="min-w-0">
                                <div class="text-[11px] text-slate-400">نویسنده</div>
                                <div class="font-bold text-sm text-slate-700 dark:text-slate-200 truncate">
                                    <?= clean($post['author_name']) ?>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-3">
                            <div class="w-9 h-9 rounded-xl bg-sky-100 dark:bg-sky-950/30 text-sky-600 dark:text-sky-400 flex items-center justify-center flex-shrink-0">
                                <i class="bi bi-clock"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="text-[11px] text-slate-400">تاریخ انتشار</div>
                                <div class="font-bold text-sm text-slate-700 dark:text-slate-200 truncate">
                                    <?= jalaliDateWithDay($post['published_at'] ?: $post['created_at']) ?>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-3">
                            <div class="w-9 h-9 rounded-xl bg-emerald-100 dark:bg-emerald-950/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center flex-shrink-0">
                                <i class="bi bi-eye"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="text-[11px] text-slate-400">بازدید</div>
                                <div class="font-bold text-sm text-slate-700 dark:text-slate-200">
                                    <?= formatNumber((int)$post['views']) ?> بازدید
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-3">
                            <div class="w-9 h-9 rounded-xl bg-violet-100 dark:bg-violet-950/30 text-violet-600 dark:text-violet-400 flex items-center justify-center flex-shrink-0">
                                <i class="bi bi-chat-dots"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="text-[11px] text-slate-400">نظرات</div>
                                <div class="font-bold text-sm text-slate-700 dark:text-slate-200">
                                    <?= toPersianDigits(count($rootComments)) ?> نظر
                                </div>
                            </div>
                        </div>

                        <?php
                        /* زمان تخمینی مطالعه — میانگین ۲۰۰ کلمه در دقیقه فارسی */
                        $_readMinutes = max(1, (int)ceil($_wordCount / 200));
                        ?>
                        <div class="flex items-center gap-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-3">
                            <div class="w-9 h-9 rounded-xl bg-amber-100 dark:bg-amber-950/30 text-amber-600 dark:text-amber-400 flex items-center justify-center flex-shrink-0">
                                <i class="bi bi-book"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="text-[11px] text-slate-400">زمان مطالعه</div>
                                <div class="font-bold text-sm text-slate-700 dark:text-slate-200">
                                    <?= toPersianDigits($_readMinutes) ?> دقیقه
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </header>

            <!-- تصویر -->
            <?php if (!empty($post['image']) && uploadedFileExists($post['image'])): ?>
                <figure class="mb-6">
                    <div class="rounded-[28px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
                        <img src="<?= uploadUrl($post['image']) ?>"
                             alt="<?= !empty($post['image_caption']) ? clean($post['image_caption']) : clean($post['title']) ?>"
                             class="w-full post-featured-img"
                             loading="eager">
                    </div>
                    <?php if (!empty($post['image_caption'])): ?>
                    <figcaption class="text-center text-xs text-slate-400 dark:text-slate-500 mt-2 px-4 italic">
                        <?= clean($post['image_caption']) ?>
                    </figcaption>
                    <?php endif; ?>
                </figure>
            <?php endif; ?>

            <!-- متن -->
            <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 md:p-8 shadow-sm mb-6">
                <?= renderPostContent($post['content']) ?>

                <?php if (!empty($post['source_name'])): ?>
                <div class="mt-6 pt-5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-2 text-sm text-slate-500 dark:text-slate-400">
                    <i class="bi bi-link-45deg text-sky-500 flex-shrink-0"></i>
                    <span class="font-bold">منبع:</span>
                    <?php if (!empty($post['source_url'])): ?>
                        <a href="<?= clean($post['source_url']) ?>"
                           target="_blank" rel="noopener noreferrer nofollow"
                           class="text-sky-600 dark:text-sky-400 hover:underline font-bold">
                            <?= clean($post['source_name']) ?>
                        </a>
                    <?php else: ?>
                        <span class="font-bold text-slate-700 dark:text-slate-300"><?= clean($post['source_name']) ?></span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- برچسب‌ها -->
            <?php if (!empty($postTags)): ?>
                <section class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 shadow-sm mb-6">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="font-black text-lg text-slate-800 dark:text-slate-100">
                            <i class="bi bi-tags ml-2 text-sky-500"></i>
                            برچسب‌ها
                        </span>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach ($postTags as $tag): ?>
                                <a href="<?= tagUrl($tag['slug']) ?>"
                                   class="inline-flex px-4 py-2 rounded-full border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-sm font-bold text-slate-600 dark:text-slate-300 hover:border-sky-400 hover:text-sky-600 dark:hover:text-sky-400 transition">
                                    #<?= clean($tag['name']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <!-- اشتراک‌گذاری -->
            <section class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 shadow-sm mb-6">
                <?= shareButtons($pageUrl, $post['title']) ?>
            </section>

            <!-- نویسنده -->
            <section class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm mb-8">
                <div class="flex flex-col md:flex-row gap-5 items-start">
                    <div class="flex-shrink-0">
                        <?= renderAvatar([
                            'full_name' => $post['author_name'],
                            'avatar'    => $post['author_avatar']
                        ], 88) ?>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h2 class="text-2xl font-black text-slate-900 dark:text-white mb-2">
                            <?= clean($post['author_name']) ?>
                        </h2>
                        <p class="text-sm text-slate-500 dark:text-slate-400 mb-3">
                            نویسنده / تحریریه طنین غرب
                        </p>
                        <?php if (!empty($post['author_bio'])): ?>
                            <p class="text-sm leading-8 text-slate-600 dark:text-slate-300 mb-4">
                                <?= clean($post['author_bio']) ?>
                            </p>
                        <?php endif; ?>
                        <a href="<?= authorUrl((int)$post['author_user_id']) ?>"
                           class="inline-flex items-center gap-2 px-5 py-3 rounded-2xl bg-sky-600 hover:bg-sky-700 text-white font-bold text-sm transition">
                            <i class="bi bi-person"></i>
                            مشاهده پروفایل نویسنده
                        </a>
                    </div>
                </div>
            </section>

            <!-- اخبار مرتبط -->
            <section class="mb-8 reveal-on-scroll">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg sm:text-2xl md:text-4xl font-black">اخبار مرتبط</h2>
                    <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
                </div>

                <?php if (!empty($relatedPosts)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <?php foreach ($relatedPosts as $related): ?>
                            <article class="rounded-[26px] overflow-hidden border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md transition">
                                <a href="<?= postUrl($related['slug']) ?>" class="block">
                                    <div class="relative h-56 overflow-hidden bg-slate-100 dark:bg-slate-800">
                                        <img src="<?= postImage($related['image']) ?>"
                                             alt="<?= clean($related['title']) ?>"
                                             class="w-full h-full object-cover object-top"
                                             loading="lazy">
                                        <div class="absolute top-4 right-4">
                                            <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold text-white"
                                                  style="background-color: <?= clean($related['category_color']) ?>">
                                                <?= clean($related['category_name']) ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="p-4">
                                        <h3 class="font-black text-xl leading-[1.9] line-clamp-2 mb-3">
                                            <?= clean($related['title']) ?>
                                        </h3>
                                        <div class="text-xs text-slate-400 flex items-center gap-3">
                                            <span><?= jalaliDateShort($related['published_at'] ?: $related['created_at']) ?></span>
                                            <span><?= formatNumber((int)$related['views']) ?> بازدید</span>
                                        </div>
                                    </div>
                                </a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6">
                        <?= renderEmptyState('خبر مرتبطی برای نمایش وجود ندارد.') ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- نظرات -->
            <section id="comments" class="mb-8 reveal-on-scroll">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg sm:text-2xl md:text-4xl font-black">نظرات</h2>
                    <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800 mr-4"></div>
                </div>

                <div class="space-y-4 mb-8">
                    <?php if (!empty($rootComments)): ?>
                        <?php foreach ($rootComments as $comment): ?>
                            <div class="rounded-[26px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 shadow-sm">
                                <div class="flex gap-4 items-start">
                                    <div class="flex-shrink-0">
                                        <?= renderAvatar(['full_name' => $comment['author_name'], 'avatar' => ''], 52) ?>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center justify-between gap-3 mb-2">
                                            <div>
                                                <div class="font-black text-base text-slate-900 dark:text-white">
                                                    <?= clean($comment['author_name']) ?>
                                                </div>
                                                <div class="text-xs text-slate-400 mt-1">
                                                    <?= jalaliDateTimeFull($comment['created_at']) ?>
                                                </div>
                                            </div>
                                            <button type="button"
                                                    class="reply-comment-btn px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-sky-100 dark:hover:bg-sky-900/30 text-slate-600 dark:text-slate-300 hover:text-sky-700 dark:hover:text-sky-300 text-xs font-bold transition"
                                                    data-parent-id="<?= (int)$comment['id'] ?>"
                                                    data-parent-name="<?= clean($comment['author_name']) ?>">
                                                <i class="bi bi-reply ml-1"></i>
                                                پاسخ
                                            </button>
                                        </div>

                                        <div class="text-sm leading-8 text-slate-600 dark:text-slate-300">
                                            <?= nl2br(clean($comment['content'])) ?>
                                        </div>

                                        <?php if (!empty($childComments[(int)$comment['id']])): ?>
                                            <div class="mt-5 space-y-3 border-r-2 border-sky-200 dark:border-sky-900/40 pr-4">
                                                <?php foreach ($childComments[(int)$comment['id']] as $reply): ?>
                                                    <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/50 p-4">
                                                        <div class="flex items-center justify-between gap-3 mb-2">
                                                            <div class="font-bold text-sm text-slate-800 dark:text-slate-100">
                                                                <?= clean($reply['author_name']) ?>
                                                            </div>
                                                            <div class="text-xs text-slate-400">
                                                                <?= jalaliDateTimeFull($reply['created_at']) ?>
                                                            </div>
                                                        </div>
                                                        <div class="text-sm leading-8 text-slate-600 dark:text-slate-300">
                                                            <?= nl2br(clean($reply['content'])) ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="rounded-[26px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8">
                            <?= renderEmptyState('هنوز نظری برای این خبر ثبت نشده است.') ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- فرم -->
                <div class="rounded-[28px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm">
                    <div class="flex items-center justify-between gap-4 mb-5">
                        <h3 class="text-2xl font-black text-slate-900 dark:text-white">ثبت نظر</h3>
                        <div id="replyInfo" class="hidden text-xs px-4 py-2 rounded-full bg-sky-100 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 font-bold"></div>
                    </div>

                    <?php if (!empty($commentErrors['general'])): ?>
                        <div class="mb-4 rounded-2xl border border-red-200 bg-red-50 dark:bg-red-950/30 dark:border-red-900/40 text-red-700 dark:text-red-300 px-4 py-3 text-sm">
                            <?= clean($commentErrors['general']) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="#comments" id="commentForm" class="space-y-4">
                        <?= csrfField() ?>
                        <input type="hidden" name="form_type" value="comment_form">
                        <input type="hidden" name="parent_id" id="parentIdField" value="0">
                        <!-- honeypot: مخفی از کاربر، ربات‌ها آن را پر می‌کنند -->
                        <div style="display:none!important;position:absolute;left:-9999px" aria-hidden="true">
                            <input type="text" name="website_url" value="" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">نام شما</label>
                                <input type="text" name="author_name"
                                       value="<?= clean($commentForm['author_name']) ?>"
                                       class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-sky-500/30"
                                       placeholder="نام و نام خانوادگی">
                                <?php if (!empty($commentErrors['author_name'])): ?>
                                    <p class="text-xs text-red-500 mt-1.5"><?= clean($commentErrors['author_name']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">ایمیل</label>
                                <input type="email" name="author_email"
                                       value="<?= clean($commentForm['author_email']) ?>"
                                       class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-sky-500/30"
                                       placeholder="example@mail.com"
                                       dir="ltr">
                                <?php if (!empty($commentErrors['author_email'])): ?>
                                    <p class="text-xs text-red-500 mt-1.5"><?= clean($commentErrors['author_email']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">وب‌سایت (اختیاری)</label>
                            <input type="url" name="author_website"
                                   value="<?= clean($commentForm['author_website']) ?>"
                                   class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-sky-500/30"
                                   placeholder="https://example.com"
                                   dir="ltr">
                            <?php if (!empty($commentErrors['author_website'])): ?>
                                <p class="text-xs text-red-500 mt-1.5"><?= clean($commentErrors['author_website']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">متن نظر</label>
                            <textarea name="content"
                                      rows="5"
                                      class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm leading-8 outline-none focus:ring-2 focus:ring-sky-500/30 resize-none"
                                      placeholder="نظر خود را بنویسید..."><?= clean($commentForm['content']) ?></textarea>
                            <?php if (!empty($commentErrors['content'])): ?>
                                <p class="text-xs text-red-500 mt-1.5"><?= clean($commentErrors['content']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <button type="submit"
                                    class="inline-flex items-center gap-2 px-6 py-3 rounded-2xl bg-gradient-to-l from-sky-600 to-cyan-500 text-white font-bold text-sm shadow hover:-translate-y-0.5 transition">
                                <i class="bi bi-send"></i>
                                ثبت نظر
                            </button>

                            <button type="button"
                                    id="cancelReplyBtn"
                                    class="hidden inline-flex items-center gap-2 px-5 py-3 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 font-bold text-sm hover:bg-slate-50 dark:hover:bg-slate-800 transition">
                                <i class="bi bi-x-lg"></i>
                                لغو پاسخ
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        </article>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ─── ۱. Reply Comments ──────────────────────────────── */
    const replyButtons = document.querySelectorAll('.reply-comment-btn');
    const parentIdField = document.getElementById('parentIdField');
    const replyInfo = document.getElementById('replyInfo');
    const cancelReplyBtn = document.getElementById('cancelReplyBtn');

    replyButtons.forEach(btn => {
        btn.addEventListener('click', function () {
            const parentId = this.getAttribute('data-parent-id');
            const parentName = this.getAttribute('data-parent-name');
            if (parentIdField) parentIdField.value = parentId;
            if (replyInfo) {
                replyInfo.classList.remove('hidden');
                replyInfo.textContent = 'در حال پاسخ به: ' + parentName;
            }
            if (cancelReplyBtn) cancelReplyBtn.classList.remove('hidden');
            document.getElementById('commentForm')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    cancelReplyBtn?.addEventListener('click', function () {
        if (parentIdField) parentIdField.value = 0;
        if (replyInfo) { replyInfo.classList.add('hidden'); replyInfo.textContent = ''; }
        this.classList.add('hidden');
    });

    /* ─── ۲. Reading Progress Bar ───────────────────────── */
    const progressBar = document.getElementById('readingProgressBar');
    const article     = document.querySelector('article.xl\\:col-span-9');
    if (progressBar && article) {
        const update = () => {
            const rect   = article.getBoundingClientRect();
            const total  = article.offsetHeight - window.innerHeight;
            const scrolled = Math.max(0, -rect.top);
            const pct    = total > 0 ? Math.min(100, (scrolled / total) * 100) : 0;
            progressBar.style.width = pct + '%';
            /* رنگ تدریجی: آبی → سبز */
            const hue = Math.round(200 + pct * 0.8);
            progressBar.style.background = `hsl(${hue},80%,50%)`;
        };
        window.addEventListener('scroll', update, { passive: true });
        update();
    }

    /* ─── ۳. Scroll-reveal (Intersection Observer) ──────── */
    const revealEls = document.querySelectorAll('.reveal-on-scroll');
    if ('IntersectionObserver' in window && revealEls.length) {
        const io = new IntersectionObserver((entries) => {
            entries.forEach(e => {
                if (e.isIntersecting) {
                    e.target.classList.add('revealed');
                    io.unobserve(e.target);
                }
            });
        }, { threshold: 0.12 });
        revealEls.forEach(el => io.observe(el));
    } else {
        revealEls.forEach(el => el.classList.add('revealed'));
    }

    /* ─── ۴. Image Lightbox ─────────────────────────────── */
    const featuredImg = document.querySelector('.post-featured-img');
    const lightbox    = document.getElementById('imgLightbox');
    const lbImg       = document.getElementById('lbImg');
    const lbClose     = document.getElementById('lbClose');

    if (featuredImg && lightbox && lbImg) {
        featuredImg.style.cursor = 'zoom-in';
        featuredImg.addEventListener('click', () => {
            lbImg.src = featuredImg.src;
            lightbox.classList.add('active');
            document.body.style.overflow = 'hidden';
        });
        const closeLb = () => {
            lightbox.classList.remove('active');
            document.body.style.overflow = '';
        };
        lbClose?.addEventListener('click', closeLb);
        lightbox.addEventListener('click', e => { if (e.target === lightbox) closeLb(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLb(); });
    }

    /* ─── ۵. Copy Link Toast ────────────────────────────── */
    window.copyPageLink = function() {
        navigator.clipboard.writeText(window.location.href).then(() => {
            showToast('لینک کپی شد ✓');
        }).catch(() => {
            const ta = document.createElement('textarea');
            ta.value = window.location.href;
            ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            showToast('لینک کپی شد ✓');
        });
    };

    function showToast(msg) {
        let t = document.getElementById('copyToast');
        if (!t) {
            t = document.createElement('div');
            t.id = 'copyToast';
            document.body.appendChild(t);
        }
        t.textContent = msg;
        t.classList.add('toast-show');
        clearTimeout(t._timer);
        t._timer = setTimeout(() => t.classList.remove('toast-show'), 2500);
    }

    /* ─── ۶. Sticky Share — show/hide ───────────────────── */
    const stickyShare = document.getElementById('stickyShare');
    const shareSection = document.querySelector('.share-section-anchor');
    if (stickyShare) {
        const checkShare = () => {
            const scrollY = window.scrollY;
            const docH    = document.documentElement.scrollHeight - window.innerHeight;
            /* نشون بده وقتی بیشتر از ۳۰٪ اسکرول شده و به آخر نرسیده */
            if (scrollY > window.innerHeight * 0.3 && scrollY < docH - 200) {
                stickyShare.classList.add('share-visible');
            } else {
                stickyShare.classList.remove('share-visible');
            }
        };
        window.addEventListener('scroll', checkShare, { passive: true });
        checkShare();
    }

});
</script>

<!-- Reading Progress Bar -->
<div id="readingProgressBar" style="
    position:fixed; top:0; right:0; height:3px; width:0;
    z-index:9999; transition:width .1s linear;
    border-radius:0 2px 2px 0;
    box-shadow:0 0 8px rgba(56,189,248,.6);
" aria-hidden="true"></div>

<!-- Image Lightbox -->
<div id="imgLightbox" style="
    display:none; position:fixed; inset:0; z-index:10000;
    background:rgba(0,0,0,.92); align-items:center; justify-content:center;
    cursor:zoom-out; backdrop-filter:blur(4px);
" aria-modal="true" role="dialog" aria-label="تصویر بزرگ">
    <button id="lbClose" style="
        position:absolute; top:1rem; left:1rem;
        background:rgba(255,255,255,.15); border:none; color:#fff;
        width:40px; height:40px; border-radius:50%; font-size:1.2rem;
        cursor:pointer; display:flex; align-items:center; justify-content:center;
        transition:background .2s;
    " aria-label="بستن">✕</button>
    <img id="lbImg" src="" alt="" style="
        max-width:92vw; max-height:90vh; object-fit:contain;
        border-radius:12px; box-shadow:0 20px 60px rgba(0,0,0,.5);
        animation:lbFadeIn .25s ease;
    ">
</div>

<!-- Sticky Share Sidebar -->
<div id="stickyShare" style="
    position:fixed; left:1rem; top:50%; transform:translateY(-50%);
    z-index:500; display:flex; flex-direction:column; gap:.5rem;
    opacity:0; pointer-events:none; transition:opacity .3s, transform .3s;
    transform:translateY(-50%) translateX(-60px);
" aria-label="اشتراک‌گذاری">
</div>

<style>
/* ─── Lightbox active ─── */
#imgLightbox.active { display:flex !important; }
@keyframes lbFadeIn {
    from { opacity:0; transform:scale(.92); }
    to   { opacity:1; transform:scale(1); }
}

/* ─── Sticky Share ─── */
#stickyShare.share-visible {
    opacity: 1;
    pointer-events: auto;
    transform: translateY(-50%) translateX(0);
}
.sticky-share-btn {
    width: 42px; height: 42px;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    color: #fff; font-size: 1.1rem;
    text-decoration: none;
    transition: transform .2s, box-shadow .2s;
    box-shadow: 0 3px 10px rgba(0,0,0,.2);
}
.sticky-share-btn:hover { transform: scale(1.15); box-shadow: 0 5px 16px rgba(0,0,0,.3); }
.ssb-telegram  { background: #26a5e4; }
.ssb-whatsapp  { background: #25d366; }
.ssb-copy      { background: #64748b; cursor:pointer; border:none; }
@media(max-width:767px) { #stickyShare { display:none !important; } }

/* ─── Toast ─── */
#copyToast {
    position: fixed; bottom: 1.5rem; left: 50%; transform: translateX(-50%) translateY(60px);
    background: #0f172a; color: #fff; padding: .65rem 1.4rem;
    border-radius: 999px; font-size: .82rem; font-weight: 700;
    z-index: 20000; opacity: 0; transition: opacity .25s, transform .25s;
    white-space: nowrap; box-shadow: 0 4px 20px rgba(0,0,0,.3);
    pointer-events: none;
}
#copyToast.toast-show { opacity: 1; transform: translateX(-50%) translateY(0); }

/* ─── Scroll Reveal ─── */
.reveal-on-scroll {
    opacity: 0;
    transform: translateY(24px);
    transition: opacity .5s ease, transform .5s ease;
}
.reveal-on-scroll.revealed {
    opacity: 1;
    transform: translateY(0);
}
.reveal-on-scroll:nth-child(2) { transition-delay: .08s; }
.reveal-on-scroll:nth-child(3) { transition-delay: .16s; }
.reveal-on-scroll:nth-child(4) { transition-delay: .24s; }

/* ─── متا grid ─── */
@media(max-width:639px) {
    .post-meta-grid { grid-template-columns: 1fr 1fr !important; }
    .post-meta-grid > *:last-child:nth-child(odd) { grid-column: span 2; }
}
</style>

<?php
/* ساخت دکمه‌های Sticky Share با PHP تا XSS-safe باشن */
$_shareUrl   = rawurlencode($pageUrl);
$_shareTitle = rawurlencode($post['title']);
?>
<script>
(function(){
    var ss = document.getElementById('stickyShare');
    if (!ss) return;
    var url   = '<?= addslashes($pageUrl) ?>';
    var title = '<?= addslashes(clean($post['title'])) ?>';
    ss.innerHTML = `
        <a href="https://t.me/share/url?url=${encodeURIComponent(url)}&text=${encodeURIComponent(title)}"
           target="_blank" rel="noopener" class="sticky-share-btn ssb-telegram" title="اشتراک در تلگرام">
            <i class="bi bi-telegram"></i>
        </a>
        <a href="https://api.whatsapp.com/send?text=${encodeURIComponent(title+' '+url)}"
           target="_blank" rel="noopener" class="sticky-share-btn ssb-whatsapp" title="اشتراک در واتساپ">
            <i class="bi bi-whatsapp"></i>
        </a>
        <button onclick="copyPageLink()" class="sticky-share-btn ssb-copy" title="کپی لینک">
            <i class="bi bi-link-45deg"></i>
        </button>
    `;
})();
</script>

<?php require_once __DIR__ . '/core/footer.php'; ?>