# راهنمای راه‌اندازی روی سرور (neonava)

## ✅ چک‌لیست قبل از go-live

### ۱. تنظیمات اجباری در `core/db.php`

```php
define('APP_ENV', 'production');   // حتماً production باشد
define('BASE_URL', 'https://yourdomain.ir');  // دامنه واقعی با https

define('DB_HOST', 'localhost');
define('DB_NAME', 'your_db_name');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_strong_password');
```

### ۲. تنظیمات در `.htaccess`

```apache
RewriteBase /          # اگه سایت روی دامنه مستقل است
ErrorDocument 404 /404.php

# بعد از فعال کردن SSL این خط را فعال کنید:
# Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"
```

### ۳. دیتابیس

1. یک دیتابیس MySQL/MariaDB با charset `utf8mb4` بسازید
2. فایل `database/schema.sql` را import کنید
3. **مهم**: رمز همه کاربران پیش‌فرض `12345678` است — بلافاصله تغییر دهید

### ۴. مجوزهای فایل (Permissions)

```bash
chmod 755 /path/to/site
chmod 755 uploads/
chmod 755 logs/
chmod 644 .htaccess
chmod 644 robots.txt
```

### ۵. فایل `robots.txt`

خط آخر را با دامنه واقعی آپدیت کنید:
```
Sitemap: https://yourdomain.ir/sitemap.xml
```

### ۶. پنل ادمین — تنظیمات اولیه

بعد از نصب وارد `/panel` شوید و تنظیم کنید:
- نام سایت
- آدرس سایت (BASE_URL)
- لوگو و favicon
- شبکه‌های اجتماعی
- رمز همه کاربران

### ۷. SSL/HTTPS

- گواهینامه Let's Encrypt را نصب کنید
- بعد از نصب خط HSTS در `.htaccess` را فعال کنید
- مطمئن شوید `BASE_URL` با `https://` شروع می‌شود

---

## 📁 ساختار پوشه‌ها

```
/
├── core/           ← فایل‌های هسته (قابل دسترسی عمومی نیست)
├── database/       ← اسکیما دیتابیس (قابل دسترسی عمومی نیست)
├── logs/           ← لاگ‌های PHP (قابل دسترسی عمومی نیست)
├── panel/          ← پنل مدیریت
├── static/         ← CSS، JS، تصاویر استاتیک
├── uploads/        ← فایل‌های آپلودشده
├── feed.php        ← فید RSS (دسترسی: /feed)
├── sitemap.xml.php ← نقشه سایت (دسترسی: /sitemap.xml)
└── robots.txt      ← راهنمای ربات‌های جستجو
```

---

## 🔒 امنیت

- پوشه `core/` و `database/` و `logs/` از طریق `.htaccess` بلاک شده‌اند
- پوشه `uploads/` اجازه اجرای PHP ندارد
- Session با SameSite=Lax و HttpOnly=true تنظیم شده
- CSRF روی همه فرم‌ها فعال است
- Brute-force login: ۵ تلاش ناموفق → ۱۵ دقیقه lockout
- کامنت‌ها: honeypot + rate-limit (۳ کامنت در ۱۰ دقیقه)
- شمارش بازدید: یک‌بار در روز به‌ازای هر IP

---

## 🗺️ URLهای مهم

| صفحه | آدرس |
|------|-------|
| خانه | `/` |
| پنل ادمین | `/panel` |
| آرشیو | `/archive` |
| جستجو | `/search` |
| فید RSS | `/feed` |
| نقشه سایت | `/sitemap.xml` |
| robots | `/robots.txt` |
