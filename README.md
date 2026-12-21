# Assignment Cleaner · Moodle 5.0 · 0.2.0 alpha

## اعلان نسخهٔ جدید

از نسخهٔ ۰.۱.۲ آلفا، افزونه فهرست انتشارهای عمومی را بدون توکن از گیت‌هاب می‌خواند. اجرای کرون مودل و دسترسی سرور به `api.github.com` لازم است. برای ارتقا از نسخه‌های قبلی، فایل `assignmentcleaner.zip` را از بخش Releases دریافت و یک بار به‌صورت دستی نصب کنید.

در مدیریت سایت ← سرور ← وظایف زمان‌بندی‌شده، وظیفهٔ «بررسی نسخهٔ جدید پاکسازی تکالیف» را اجرا کنید یا منتظر اجرای روزانه در ساعت ۴ بمانید. وضعیت در صفحهٔ گزارش افزونه نمایش داده می‌شود. در صورت وجود نسخهٔ جدید، مدیران کل اعلان دریافت می‌کنند. نسخه‌های آزمایشی، انتشارهای آزمایشی بعدی را هم می‌بینند. نصب دستی است.

## راهنمای آزمایش

۱. فقط در کپی آزمایشی سایت، فایل ZIP را از مدیریت سایت ← افزونه‌ها ← نصب افزونه‌ها بارگذاری کنید. مسیر نصب دستی `local/assignmentcleaner` است.

۲. در مدیریت سایت ← گزارش‌ها ← مدیریت و پاکسازی تکالیف، شاخه‌ها را باز کنید. با تیک طبقه همهٔ درس‌های زیر آن، حتی درس‌های مخفی، انتخاب می‌شوند. می‌توانید تیک هر درس را جداگانه بردارید.

۳. نوع داده‌ها را انتخاب کنید. از فهرست پسوندهای محدودهٔ انتخابی، پسوندهایی را که باید بمانند علامت بزنید. حروف بزرگ و کوچک تفاوتی ندارند. پیش‌نمایش تعداد و حجم فایل‌ها و تعداد سایر موارد را برای هر درس نشان می‌دهد. سقف ثابت تعداد فایل وجود ندارد. زمان اجرا و فضای موقت به منابع سرور وابسته است.

۴. گزارش اکسل را بررسی کنید. گزارش شامل خود فایل‌ها نیست. پیش از حذف، جداگانه نسخهٔ پشتیبان همراه داده‌های کاربران بگیرید و بازیابی آن را آزمایش کنید.

۵. پیش‌نمایش ۱۵ دقیقه معتبر است. پس از تأیید، اجرای وظیفه به کرون مودل وابسته است. اگر فهرست عوض شود یا یک ساعت گذشته باشد، حذف لغو می‌شود. نتیجه را در گزارش اجرای وظایف بررسی کنید.

حداقل حجم و استثنای پسوند فقط به فایل‌ها مربوطند. وضعیت ارسال و تلاش روی محتوای خود تکلیف اعمال نمی‌شود. تاریخ بر اساس منطقهٔ زمانی کاربر است. نمرهٔ انتخاب‌شده به حالت بدون نمره برمی‌گردد. متن و فایل‌های جاسازی‌شده در آن جدا هستند.

مجوز `local/assignmentcleaner:manage` در سطح سیستم است. پیش‌فرض فقط مدیران کل سایت دسترسی دارند. اعطای این مجوز به یک نقش در سطح سیستم، همهٔ طبقات را در دسترس آن نقش قرار می‌دهد.

## Scope

The additional system capability `local/assignmentcleaner:content` is required for everything except student file uploads. Individual attempts only. Submission status is preserved. Scope covers standard assignment data, not rubrics, history, group submissions or embedded media. Use inactive courses with no concurrent edits. File sizes are logical totals, not guaranteed disk savings. Recreate pending cleanup previews after upgrading from 0.1.x.

No automatic backups, recurring cleanup or restore feature. Test against Moodle 5.0 before production use. From a configured Moodle PHPUnit installation run `vendor/bin/phpunit local/assignmentcleaner/tests/cleaner_test.php`.

Licensed under GPL-3.0-or-later.
