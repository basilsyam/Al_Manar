# المنار | دليل التشغيل والأمان والنشر

منصة المنار للفرص والمنح الدراسية للطلبة الفلسطينيين، مبنية بـ PHP (`strict_types`) وPDO مع MySQL/MariaDB وواجهة سريعة مدعومة بتطبيق ويب تقدمي (PWA) بدون تبعيات خارجية.

## المسارات النظيفة

- **العام:** `/` (الرئيسية)، `/scholarships` (البحث والفلاتر بواقع `4` بطاقات لكل صفحة)، `/scholarship/{id}` (صفحة المنحة)، `/about` (حول المنار)، `/offline` (وضع عدم الاتصال)، `/manifest.webmanifest`، `/sw.js`.
- **الإدارة:** `/manage/login`، `/manage/dashboard`، `/manage/scholarships/create`، `/manage/scholarships/{id}/edit`، و`POST /manage/logout`.
- ملف `admin-entry.php` محجوب عن الطلب المباشر في `.htaccess` و`scripts/dev-router.php`، وأي مسار إداري مُخمّن على `index.php?page=...` يرجع `404`.

## إعداد قاعدة البيانات والأسرار

1. للتطوير المحلي تبقى الإعدادات الافتراضية في `config/database.php` (أو متغيرات البيئة `ALMANAR_DB_HOST` و`ALMANAR_DB_PORT` و`ALMANAR_DB_DATABASE` و`ALMANAR_DB_USERNAME` و`ALMANAR_DB_PASSWORD`).
2. للاستضافة المشتركة (InfinityFree): انسخ `config/database.example.php` إلى `config/database.local.php` وضع فيه بيانات القاعدة الفعلية، ولا تستخدم حساب `root` أو كلمة مرور فارغة في الإنتاج (يرفض `Database::connection()` ذلك تلقائيًا خارج التطوير المحلي).
3. راجع `config/app.php` لضبط حدود البحث (`max_search_length`, `max_search_page`, `search_rate_limit`) وتدوير السجل (`log_max_bytes`, `log_max_files`) وعناوين البروكسي الموثوقة (`trusted_proxies`) فقط عند استخدام Cloudflare/Reverse Proxy.

## ترحيل قاعدة البيانات (`schema_migrations`)

- **تثبيت جديد:** استورد `database/schema.sql` في قاعدة فارغة؛ يتضمن المخطط الجداول كلها بما فيها `login_limits` (مفتاح `BINARY(32)`), `search_limits`, و`schema_migrations`.
- **ترقية قاعدة قائمة (سبق استيراد `001_login_limits.sql` فيها):**
  1. صدّر نسخة احتياطية كاملة قبل البدء.
  2. استورد `database/migrations/002_security_and_limits.sql` من phpMyAdmin (أو شغّل محليًا `C:\xampp\php\php.exe scripts/migrate.php`). يسجّل السكربت والترحيل النسخة `001_login_limits` إن وُجدت دون إعادة إنشائها، ثم يرقّي `login_limits` ويُنشئ `search_limits`، ولا يسجل `002_security_and_limits` إلا بعد نجاح التنفيذ.

## تتبع الإصدارات والرجوع السريع محليًا (Git محلي فقط)

> المشروع غير مرتبط بمستودع خارجي؛ احتفظ بالتتبع محليًا على جهازك فقط. يستثني `.gitignore` ملفات الأسرار (`config/database.php`, `config/database.local.php`) والسجلات والنسخ الاحتياطية والصور المرفوعة ويبقي ملفات `.htaccess` متتبعة.

```powershell
git init
git add .
git commit -m "chore: baseline pre-launch release"
git tag -a v1.0.0 -m "Pre-launch hardened release"
```

للرجوع إلى آخر إصدار سليم قبل الترقية:
- للملفات: `git checkout v1.0.0 -- .htaccess app config/app.php includes index.php admin-entry.php` (أو استعادة أرشيف النسخة السابقة عبر FTP).
- لقاعدة البيانات: استعد أحدث ملف `.sql` محفوظ قبل الترقية في قاعدة نظيفة أو عبر phpMyAdmin مع إعادة مجلد `uploads/scholarships/`.

## النسخ الاحتياطي الأسبوعي والاستعادة (دون SSH أو Cron على InfinityFree)

1. أوقف النشر أو التعديل الإداري مؤقتًا أثناء أخذ النسخة لتتطابق الصور مع القاعدة.
2. **قاعدة البيانات:** من **phpMyAdmin ← Export ← Quick/Custom (SQL)** نزّل نسخة أسبوعية خارج الاستضافة (تشمل `scholarships`, `categories`, `scholarship_categories`, `admin_account`, `schema_migrations`).
3. **صور المنح:** عبر File Manager / FTP نزّل كامل مجلد `uploads/scholarships/` واحفظه مع ملف الـ SQL في مكان آمن على جهازك.
4. **محليًا عبر CLI:** أنشئ مجلدًا خارج جذر الموقع ثم نفّذ:
   `C:\xampp\php\php.exe scripts/backup.php D:\PrivateBackups`
   يكتب السكربت إلى ملف `.partial` مؤقت ولا يعتمده باسم `.sql` نهائي إلا بعد اكتمال الكتابة والتأكيد.
5. **الاستعادة:** استورد ملف `.sql` في قاعدة نظيفة، وانسخ صور `uploads/scholarships/` بنفس الأسماء، ثم حدّث بيانات الاتصال وتحقق من عدد المنح وتسجيل الدخول والصور قبل تحويل الموقع.

## قائمة الفحص اليدوي على InfinityFree قبل الإطلاق

- [ ] **تدوير كلمة مرور المدير محليًا** قبل تصدير القاعدة الحية (باستخدام `scripts/create-admin.php` أو حساب قوي غير كلمة التجربة، دون كتابة كلمة المرور في أي ملف متتبع).
- [ ] **صلاحيات مستخدم MySQL:** التأكد من صلاحيات التطبيق (`SELECT, INSERT, UPDATE, DELETE`) في لوحة الاستضافة وعدم استخدام حساب بدون كلمة مرور.
- [ ] **استثناء الملفات غير اللازمة من الرفع:** عدم رفع `storage/logs/application.log*` أو `storage/backups/*` أو `tests/` أو `scripts/` أو `review/` أو `config/database.php` المحلي إلى `htdocs` (مع الاحتفاظ بالسجلات محليًا).
- [ ] **تفعيل HTTPS و`mod_rewrite`:** اختبار تحميل `/` و`/scholarships` و`/scholarship/1` و`/about` و`/manage/login` عبر HTTPS، والتحقق من رفض `/admin-entry.php` و`/config/app.php` و`/database/schema.sql` و`/storage/logs/application.log`.
- [ ] **حدود الاستضافة والنسخ:** مراجعة حدود `Inodes` وCPU وMySQL connections وخيارات النسخ في لوحة InfinityFree.

## الاختبارات

- `C:\xampp\php\php.exe tests/backend.php` (ينشئ قواعد اختبار مؤقتة ويعزل البيانات ثم يحذفها).

## إدارة التصنيفات والأرشفة

في قاعدة قائمة نفّذ الترحيل 004 بعد 003 من phpMyAdmin أو شغّل سكربت الترحيل المحلي. يضيف الترحيل حالة الإخفاء للتصنيفات وأنواعها. النسخ الاحتياطي قبل ترقية قاعدة الاستضافة يسهّل الاستعادة. في التثبيت الجديد يتضمن schema.sql الأعمدة.

الإخفاء يحفظ العلاقة بالمنح ويزيل التصنيف أو النوع من عرض الزائر وفلاتره، ويمكن إظهاره ثانية من محرر المنحة. يمكن حذف النوع أو التصنيف غير المرتبط بمنح، وتحمي قاعدة البيانات الروابط القائمة. للتعديل والإخفاء والحذف في محرر المنحة يلزم اتصال بالشبكة وجلسة مدير نشطة.

تُخفى المنحة التلقائية من الزوار من اليوم التالي لموعدها، وتُسجّل كمؤرشفة عند زيارة المدير لأي صفحة إدارية بعد ذلك، وفق توقيت آسيا/الخليل. لإعادة نشرها بعد انقضاء الموعد، عدّل الموعد أو اختر الإخفاء اليدوي.
