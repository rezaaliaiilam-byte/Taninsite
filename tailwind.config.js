/** @type {import('tailwindcss').Config} */
/**
 * ============================================================
 * پروژه: طنین غرب (neonava)
 * فایل: tailwind.config.js
 * نقش: تنظیمات Tailwind CSS برای build محلی
 * 
 * [بهینه‌سازی سرعت] به‌جای CDN (350KB)، با این config یک فایل
 * CSS کوچک (~15-30KB) فقط با کلاس‌های استفاده‌شده build می‌شود.
 * ============================================================
 */
module.exports = {
  // content: فایل‌هایی که Tailwind برای purge بررسی می‌کند
  content: [
    "./*.php",
    "./core/*.php",
    "./core/header.php",
    "./core/footer.php",
  ],
  darkMode: 'class',
  theme: {
    extend: {
      fontFamily: {
        'vazir': ['Vazirmatn', 'sans-serif'],
      },
      colors: {
        'neon': {
          50:  '#eef9ff',
          100: '#d8f1ff',
          200: '#b9e7ff',
          300: '#89daff',
          400: '#52c4ff',
          500: '#2aa4ff',
          600: '#1486f5',
          700: '#0d6de1',
          800: '#1158b6',
          900: '#144b8f',
          950: '#112f57',
        },
        'accent': {
          light: '#0ea5e9',
          DEFAULT: '#0284c7',
          dark: '#0369a1',
        }
      },
      scale: {
        '103': '1.03',
      }
    }
  },
  plugins: [],
}
