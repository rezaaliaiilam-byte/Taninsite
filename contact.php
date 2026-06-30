<?php
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: contact.php
 * نقش: صفحه تماس با ما + فرم تماس + ثبت در دیتابیس + ارسال ایمیل
 * مسیر: C:/xampp/htdocs/neonava/contact.php
 * ============================================================
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/mail.php';

// ------------------------------------------------------------
// حالت تعمیرات
// ------------------------------------------------------------
checkMaintenanceMode();

// ------------------------------------------------------------
// تنظیمات سایت
// ------------------------------------------------------------
$siteName        = getSetting('site_name', 'طنین غرب');
$siteDescription = getSetting('site_description', 'پرتال خبری طنین غرب');
$adminEmail      = getSetting('admin_email', 'admin@localhost.test');
$siteFooter      = getSetting('site_footer', '');

$socialTelegram  = getSetting('social_telegram', '');
$socialInstagram = getSetting('social_instagram', '');
$socialAparat    = getSetting('social_aparat', '');

// ------------------------------------------------------------
// مقادیر فرم
// ------------------------------------------------------------
$form = [
    'name'    => '',
    'email'   => '',
    'phone'   => '',
    'subject' => '',
    'message' => '',
];

$errors = [];

// ------------------------------------------------------------
// پردازش فرم تماس
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && postInput('form_type') === 'contact_form') {
    checkCsrf();

    $form['name']    = trim(postInput('name'));
    $form['email']   = trim(postInput('email'));
    $form['phone']   = trim(postInput('phone'));
    $form['subject'] = trim(postInput('subject'));
    $form['message'] = trim(postInput('message'));

    // --------------------------------------------------------
    // اعتبارسنجی
    // --------------------------------------------------------
    if ($form['name'] === '') {
        $errors['name'] = 'نام و نام خانوادگی الزامی است.';
    } elseif (mb_strlen($form['name'], 'UTF-8') > 150) {
        $errors['name'] = 'نام واردشده بیش از حد طولانی است.';
    }

    if ($form['email'] === '') {
        $errors['email'] = 'ایمیل الزامی است.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'ایمیل معتبر نیست.';
    }

    if ($form['phone'] !== '') {
        $normalizedPhone = toEnglishDigits($form['phone']);
        if (!preg_match('/^[0-9\+\-\s\(\)]{7,20}$/', $normalizedPhone)) {
            $errors['phone'] = 'شماره تماس معتبر نیست.';
        }
    }

    if ($form['subject'] === '') {
        $errors['subject'] = 'موضوع پیام الزامی است.';
    } elseif (mb_strlen($form['subject'], 'UTF-8') > 255) {
        $errors['subject'] = 'موضوع بیش از حد طولانی است.';
    }

    if ($form['message'] === '') {
        $errors['message'] = 'متن پیام الزامی است.';
    } elseif (mb_strlen($form['message'], 'UTF-8') < 10) {
        $errors['message'] = 'متن پیام خیلی کوتاه است.';
    }

    // --------------------------------------------------------
    // بررسی ضد اسپم ساده
    // --------------------------------------------------------
    $lastMessageCount = dbCount("
        SELECT COUNT(*)
        FROM contact_messages
        WHERE ip_address = ?
          AND created_at >= DATE_SUB(NOW(), INTERVAL 3 MINUTE)
    ", [getUserIP()]);

    if ($lastMessageCount >= 3) {
        $errors['general'] = 'تعداد درخواست‌های شما در مدت کوتاه زیاد بوده است. لطفاً چند دقیقه بعد دوباره تلاش کنید.';
    }

    // --------------------------------------------------------
    // ذخیره در دیتابیس و ارسال ایمیل
    // --------------------------------------------------------
    if (empty($errors)) {

        // ارسال ایمیل به ادمین
        $emailSent = false;
        if (!empty($adminEmail)) {
            $emailHtml = buildContactEmailHtml($form, $siteName);
            $emailSent = sendMail(
                $adminEmail,
                'پیام جدید از فرم تماس: ' . $form['subject'],
                $emailHtml,
                $form['email']   // Reply-To: آدرس فرستنده
            );
        }

        // لاگ وضعیت ایمیل
        $emailLog = $emailSent
            ? 'ایمیل با موفقیت ارسال شد — ' . date('Y-m-d H:i:s')
            : 'ارسال ایمیل ناموفق یا غیرفعال — پیام در دیتابیس ذخیره شد — ' . date('Y-m-d H:i:s');

        $insertId = dbInsert('contact_messages', [
            'name'       => $form['name'],
            'email'      => $form['email'],
            'phone'      => $form['phone'],
            'subject'    => $form['subject'],
            'message'    => $form['message'],
            'ip_address' => getUserIP(),
            'user_agent' => mb_substr(getUserAgent(), 0, 500),
            'is_read'    => 0,
            'email_log'  => $emailLog,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if ($insertId > 0) {
            setFlash('پیام شما با موفقیت ثبت شد. در اولین فرصت بررسی خواهد شد.', 'success');
            redirect('contact.php');
        } else {
            $errors['general'] = 'خطا در ثبت پیام. لطفاً دوباره تلاش کنید.';
        }
    }
}

// ------------------------------------------------------------
// آخرین پیام‌های نمایشی (فقط به‌صورت آمار، نه محتوای واقعی)
// ------------------------------------------------------------
$totalMessages = dbCount("SELECT COUNT(*) FROM contact_messages");

// ------------------------------------------------------------
// SEO
// ------------------------------------------------------------
$pageTitle = 'تماس با ما';
$pageDescription = 'برای ارتباط با تحریریه و مدیریت سایت طنین غرب از این صفحه استفاده کنید.';
$pageKeywords = 'تماس با ما, ارتباط با تحریریه, پشتیبانی, پیام';
$pageType = 'website';
$pageUrl = url('contact.php');

$pageImage = getSetting('site_og_image', '') && uploadedFileExists(getSetting('site_og_image', ''))
    ? uploadUrl(getSetting('site_og_image', ''))
    : url('static/img/og-default.jpg');

$breadcrumbItems = [
    ['title' => 'تماس با ما', 'url' => '']
];

$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'ContactPage',
    'name'     => 'تماس با ما',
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
            <div class="p-6 md:p-8 relative">
                <div class="absolute inset-0 opacity-5 bg-gradient-to-br from-sky-500 to-cyan-500"></div>

                <div class="relative z-10">
                    <div class="flex flex-wrap items-center gap-3 mb-4">
                        <span class="inline-flex px-4 py-2 rounded-full text-sm font-black bg-sky-600 text-white">
                            ارتباط با ما
                        </span>
                        <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                            <?= formatNumber($totalMessages) ?> پیام ثبت‌شده
                        </span>
                    </div>

                    <h1 class="text-xl sm:text-3xl md:text-5xl font-black leading-[1.6] sm:leading-[1.8] text-slate-900 dark:text-white mb-4">
                        تماس با تحریریه طنین غرب
                    </h1>

                    <p class="text-base md:text-lg text-slate-600 dark:text-slate-300 leading-9 max-w-4xl">
                        اگر پیشنهاد، انتقاد، گزارش خطا یا درخواست همکاری دارید، از طریق فرم زیر با ما در ارتباط باشید.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================================================== -->
    <!-- محتوا                                                -->
    <!-- ==================================================== -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">

        <!-- ------------------------------------------------ -->
        <!-- فرم تماس                                          -->
        <!-- ------------------------------------------------ -->
        <div class="xl:col-span-8">

            <section class="rounded-[30px] border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6 md:p-8">
                <div class="flex items-center justify-between gap-4 mb-6">
                    <h2 class="text-lg sm:text-2xl md:text-3xl font-black">ارسال پیام</h2>
                    <span class="text-xs text-slate-400">پاسخ‌گویی در اولین فرصت</span>
                </div>

                <?php if (!empty($errors['general'])): ?>
                    <div class="mb-5 rounded-2xl border border-red-200 bg-red-50 dark:bg-red-950/30 dark:border-red-900/40 text-red-700 dark:text-red-300 px-4 py-3 text-sm">
                        <?= clean($errors['general']) ?>
                    </div>
                <?php endif; ?>

                <?= renderFlashMessages() ?>

                <form method="POST" action="" id="contactForm" class="space-y-5">
                    <?= csrfField() ?>
                    <input type="hidden" name="form_type" value="contact_form">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <!-- نام -->
                        <div>
                            <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">نام و نام خانوادگی</label>
                            <input type="text"
                                   name="name"
                                   value="<?= clean($form['name']) ?>"
                                   class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-sky-500/30"
                                   placeholder="نام کامل شما">
                            <?php if (!empty($errors['name'])): ?>
                                <p class="text-xs text-red-500 mt-1.5"><?= clean($errors['name']) ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- ایمیل -->
                        <div>
                            <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">ایمیل</label>
                            <input type="email"
                                   name="email"
                                   value="<?= clean($form['email']) ?>"
                                   class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-sky-500/30"
                                   placeholder="example@mail.com"
                                   dir="ltr">
                            <?php if (!empty($errors['email'])): ?>
                                <p class="text-xs text-red-500 mt-1.5"><?= clean($errors['email']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- موبایل -->
                    <div>
                        <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">شماره تماس (اختیاری)</label>
                        <input type="text"
                               name="phone"
                               value="<?= clean($form['phone']) ?>"
                               class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-sky-500/30"
                               placeholder="0912..."
                               dir="ltr">
                        <?php if (!empty($errors['phone'])): ?>
                            <p class="text-xs text-red-500 mt-1.5"><?= clean($errors['phone']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- موضوع -->
                    <div>
                        <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">موضوع پیام</label>
                        <input type="text"
                               name="subject"
                               value="<?= clean($form['subject']) ?>"
                               class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-sky-500/30"
                               placeholder="موضوع پیام شما">
                        <?php if (!empty($errors['subject'])): ?>
                            <p class="text-xs text-red-500 mt-1.5"><?= clean($errors['subject']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- پیام -->
                    <div>
                        <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">متن پیام</label>
                        <textarea name="message"
                                  rows="7"
                                  class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-4 py-3 text-sm leading-8 outline-none focus:ring-2 focus:ring-sky-500/30 resize-none"
                                  placeholder="پیام خود را با جزئیات بنویسید..."><?= clean($form['message']) ?></textarea>
                        <?php if (!empty($errors['message'])): ?>
                            <p class="text-xs text-red-500 mt-1.5"><?= clean($errors['message']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- دکمه -->
                    <div class="pt-2">
                        <button type="submit"
                                class="inline-flex items-center gap-2 px-8 py-4 rounded-2xl bg-gradient-to-l from-sky-600 to-cyan-500 text-white font-black text-sm shadow-lg shadow-sky-500/25 hover:-translate-y-0.5 transition-all">
                            <i class="bi bi-send"></i>
                            ارسال پیام
                        </button>
                    </div>
                </form>
            </section>

        </div>

        <!-- ------------------------------------------------ -->
        <!-- سایدبار اطلاعات تماس                               -->
        <!-- ------------------------------------------------ -->
        <aside class="xl:col-span-4 space-y-5">

            <!-- اطلاعات تماس -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">راه‌های ارتباطی</div>
                <div class="sidebar-widget-body space-y-4">

                    <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                        <div class="flex items-center gap-3">
                            <div class="w-11 h-11 rounded-2xl bg-sky-100 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 flex items-center justify-center">
                                <i class="bi bi-envelope"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="text-xs text-slate-400 mb-1">ایمیل رسمی</div>
                                <a href="mailto:<?= clean($adminEmail) ?>" class="font-bold text-sm text-slate-700 dark:text-slate-200 hover:text-sky-600 dark:hover:text-sky-400 transition break-all">
                                    <?= clean($adminEmail) ?>
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 px-4 py-4">
                        <div class="flex items-center gap-3">
                            <div class="w-11 h-11 rounded-2xl bg-emerald-100 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300 flex items-center justify-center">
                                <i class="bi bi-globe2"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="text-xs text-slate-400 mb-1">وب‌سایت</div>
                                <a href="<?= clean(url()) ?>" class="font-bold text-sm text-slate-700 dark:text-slate-200 hover:text-sky-600 dark:hover:text-sky-400 transition break-all" dir="ltr">
                                    <?= clean(url()) ?>
                                </a>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- شبکه‌های اجتماعی -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">شبکه‌های اجتماعی</div>
                <div class="sidebar-widget-body">
                    <div class="flex flex-wrap gap-2">
                        <?php if ($socialTelegram !== ''): ?>
                            <a href="<?= clean($socialTelegram) ?>" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-4 py-3 rounded-2xl bg-sky-100 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 font-bold text-sm hover:bg-sky-200 dark:hover:bg-sky-950/50 transition">
                                <i class="bi bi-telegram"></i>
                                تلگرام
                            </a>
                        <?php endif; ?>

                        <?php if ($socialInstagram !== ''): ?>
                            <a href="<?= clean($socialInstagram) ?>" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-4 py-3 rounded-2xl bg-pink-100 dark:bg-pink-950/30 text-pink-700 dark:text-pink-300 font-bold text-sm hover:bg-pink-200 dark:hover:bg-pink-950/50 transition">
                                <i class="bi bi-instagram"></i>
                                اینستاگرام
                            </a>
                        <?php endif; ?>

                        <?php if ($socialAparat !== ''): ?>
                            <a href="<?= clean($socialAparat) ?>" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-4 py-3 rounded-2xl bg-rose-100 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 font-bold text-sm hover:bg-rose-200 dark:hover:bg-rose-950/50 transition">
                                <i class="bi bi-play-circle"></i>
                                آپارات
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- یادداشت -->
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">نکته</div>
                <div class="sidebar-widget-body">
                    <div class="rounded-2xl border border-sky-100 dark:border-sky-900/40 bg-sky-50/80 dark:bg-sky-950/10 p-4">
                        <div class="text-xs font-black text-sky-700 dark:text-sky-400 mb-2">پاسخ‌گویی</div>
                        <p class="text-sm text-slate-600 dark:text-slate-300 leading-8">
                            پیام‌های شما مستقیماً در سامانه ثبت شده و برای بررسی به تحریریه و مدیریت سایت ارجاع داده می‌شود.
                        </p>
                    </div>
                </div>
            </div>

        </aside>
    </div>
</div>

<?php require_once __DIR__ . '/core/footer.php'; ?>