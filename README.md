# Assignment Cleaner · Moodle 5.0 · 0.1.1 alpha

## اعلان نسخهٔ جدید

برای مخزن خصوصی، یک Fine-grained personal access token فقط برای همین مخزن با مجوز Contents: Read-only ایجاد کنید. مقدار آن را در محیط اجرای Cron مودل با نام `ASSIGNMENTCLEANER_GITHUB_TOKEN` قرار دهید. توکن را در افزونه، مخزن یا چت وارد نکنید. بدون این تنظیم درخواستی به گیت‌هاب ارسال نمی‌شود.

در مدیریت سایت ← سرور ← وظایف زمان‌بندی‌شده، وظیفهٔ «بررسی نسخهٔ جدید پاکسازی تکالیف» را اجرا کنید یا منتظر اجرای روزانه در ساعت ۴ بمانید. وضعیت در صفحهٔ گزارش افزونه نمایش داده می‌شود. در صورت وجود نسخهٔ جدید، مدیران کل اعلان دریافت می‌کنند. نسخه‌های آزمایشی، انتشارهای آزمایشی بعدی را هم می‌بینند. نصب دستی است.

## راهنمای آزمایش

۱. فقط در کپی آزمایشی سایت، فایل ZIP را از مدیریت سایت ← افزونه‌ها ← نصب افزونه‌ها بارگذاری کنید. مسیر نصب دستی `local/assignmentcleaner` است.

۲. در مدیریت سایت ← گزارش‌ها ← مدیریت و پاکسازی تکالیف، طبقه را انتخاب کنید. زیرطبقه‌ها اختیاری هستند. طبقات و درس‌های مخفی نیز در جستجو می‌آیند.

۳. ابتدا با یک درس آزمایشی و فایل‌های ساختگی پیش‌نمایش بگیرید. شناسهٔ درس همان عدد پارامتر id در نشانی صفحهٔ درس است. تاریخ بر اساس منطقهٔ زمانی کاربر محاسبه می‌شود. سقف پیش‌نمایش ۵۰۰ فایل است.

۴. گزارش اکسل را بررسی کنید. گزارش شامل خود فایل‌ها نیست. پیش از حذف، جداگانه نسخهٔ پشتیبان همراه داده‌های کاربران بگیرید و بازیابی آن را آزمایش کنید.

۵. پیش‌نمایش ۱۵ دقیقه معتبر است. پس از تأیید، اجرای وظیفه به کرون مودل وابسته است. اگر فهرست عوض شود یا یک ساعت گذشته باشد، حذف لغو می‌شود. نتیجه را در گزارش اجرای وظایف بررسی کنید.

هر تیک فقط همان طبقه را انتخاب می‌کند. دکمهٔ کنار طبقه کل شاخه را انتخاب یا لغو می‌کند. ترکیب چند شاخه مجاز است. حذف روی تمام فایل‌های پیش‌نمایش اعمال می‌شود. بعد از تغییر فیلترها دوباره پیش‌نمایش بگیرید.

مجوز `local/assignmentcleaner:manage` در سطح سیستم است. پیش‌فرض فقط مدیران کل سایت دسترسی دارند. اعطای این مجوز به یک نقش در سطح سیستم، همهٔ طبقات را در دسترس آن نقش قرار می‌دهد.

## Scope

Individual assignment file submissions only. File counts are recalculated. Grades, submission status, online text and feedback are left intact. A submitted response may therefore appear empty. Use inactive courses with no concurrent edits. Shared content and trash retention can delay or reduce disk savings.

No automatic backups, recurring cleanup or restore feature. Test against Moodle 5.0 before production use. From a configured Moodle PHPUnit installation run `vendor/bin/phpunit local/assignmentcleaner/tests/cleaner_test.php`.

Licensed under GPL-3.0-or-later.
