# خطة تنفيذ الباك إند — منصة سوق السيارات المستعملة

> **المرجع الوظيفي:** BRD v1.0 — ديسمبر 2026
> **النطاق:** Backend كامل (REST API للجوال `/api/v1` + Dashboard عادي بـ Laravel Blade) على Laravel + MySQL + Docker، مع Object Storage وRedis/Queue.
> **الاستخدام:** الخطة جاهزة للتحويل المباشر إلى Issues وTasks وMigrations.

> **ملاحظة مرجعية:** نص BRD v1.0 (تفاصيل القسم 7 و8 و9.3 و10.7 و13 و14 والملحقين أ وب) غير موجود داخل المستودع الحالي. اعتمدت الخطة أسماء الجداول/المسارات/العقود كـ**خط أساس وظيفي** مطابق لما ذُكر في الطلب، مع تمييز القرارات المفتوحة بـ `[قرار مبدئي]`. عند إرفاق BRD تُطابَق فقط: أسماء الجداول/الأعمدة، تسميات المسارات، نصوص الملحق ب، وأرقام معايير القسم 13 — دون تغيير المعمارية أو الاستراتيجيات.

---

## 0. الملخص التنفيذي والقواعد الحاكمة

### 0.1 الالتزامات الثابتة (Non-Negotiables)

| البند | الالتزام |
|---|---|
| Framework | Laravel 13 (المستودع الحالي `laravel/framework ^13.17`، PHP `^8.3`، وحاوية التطوير `php:8.4-fpm-alpine`) |
| المعمارية | **Modular Monolith** نظيف: Controllers نحيفة، FormRequests، Actions/Services، DTOs، API Resources، Policies، Enums، Domain Events |
| Database | **MySQL 8.4 LTS** (InnoDB، `utf8mb4_0900_ai_ci`)، لا PostgreSQL |
| Search | MySQL FULLTEXT (`ngram`) + `search_text` مُطبَّع + فهارس مركبة؛ لا محرك بحث خارجي في المرحلة 1 |
| Containerization | Docker Compose: PHP-FPM Alpine + Nginx + MySQL + Redis + Queue Worker + Scheduler + MinIO (تطوير) + شبكة `shared_db_net` خارجية |
| Dashboard | Laravel Blade Server-rendered، RTL كامل، Dark Mode، بدون SPA/Filament |
| Storage | S3/R2-compatible Object Storage + Queue Jobs لمعالجة الصور (إزالة EXIF/GPS + WebP) |
| Guest-first | التصفح والبحث وعرض تفاصيل الإعلان المنشور بدون حساب |
| المراجعة إلزامية | **لا يُنشر أي إعلان دون موافقة بشرية (Moderator/Super Admin)** — لا يوجد مسار نشر تلقائي في الكود |
| Spare Parts | `spare_parts_enabled = false`، حجز `listings.type = 'car'`، إنشاء `spare_part_categories` و`spare_part_listings` فارغتين، بدون Routes/Controllers/UI/روابط ظاهرة |
| الصور | 5–15 صورة، حد 10MB للملف، فحص MIME حقيقي، إزالة EXIF/GPS، توليد WebP بأحجام متعددة، إعادة ترتيب |
| البلاغات | حد 10 بلاغات/يوم/مستخدم، إخفاء تلقائي عند 3 بلاغات مفتوحة من مستخدمين مختلفين |
| كشف الرقم | حد 30 كشف/يوم/مستخدم عبر `contact_events` |
| NFR-1.2 | زمن استجابة البحث والتصفح < 300ms (P95) على بيئة مرجعية محددة |

### 0.2 الفجوات الحالية في المستودع (تُعالج في المرحلة 0)

- `docker-compose.yml` يحتوي `app` + `nginx` فقط (منفذ 8088)، مع `shared_db_net` خارجية، بدون MySQL/Redis/Queue/Scheduler/MinIO.
- `docker/php/Dockerfile` لا يحتوي `pdo_mysql` فعلياً (فيه `pdo` فقط)، ولا `redis`/`gd`/`imagick`؛ يجب إضافة الإضافات المطلوبة.
- `.env.example` و`phpunit.xml` يعتمدان SQLite و`QUEUE_CONNECTION=database`/`sync`؛ يجب التحويل إلى MySQL + Redis، مع إلزام اختبار MySQL في CI لعمليات FULLTEXT والمفاتيح المركبة.
- لا توجد حزم Sanctum / Flysystem S3 / CSV / معالجة صور / FCM.
- لا يوجد `routes/api.php` ولا Exception Rendering موحّد للـ API.
- `app/Models/User.php` نموذج افتراضي (email/password)؛ يُستبدل بنموذج مستخدم الجوال (phone/OTP) مع فصل `admins` للوحة التحكم.

### 0.3 مبادئ حاكمة للتنفيذ

1. **كل تغيير حالة إعلان** يمر عبر `ListingWorkflow` داخل Transaction + `SELECT ... FOR UPDATE` + قيد انتقال صريح + كتابة `listing_status_history` + Domain Event.
2. **كل إجراء إداري** يمر عبر Action يسجّل `admin_audit_logs` (قبل/بعد)، ونصوص الحالة/الرفض تُخزَّن كأكواد (`code`) وتُعرض من ملفات اللغة/الإعدادات.
3. **لا منطق أعمال في Controllers**؛ Controller = تفويض + استدعاء Action + إرجاع Resource.
4. **الأخطاء موحّدة** عبر `ErrorCode` Enum + Exception Renderer، ورسائل عربية من `lang/ar` (الملحق ب).
5. **PII بأقل قدر**: الهاتف لا يظهر في أي Resource عام، اللوحة/VIN مشفّرة at-rest وغير مُعادة أبداً للجمهور، السجلات تحجب OTP/التوكنات/الهواتف.
6. **قابلية القياس**: كل استعلام قائمة له فهرس مقصود و`per_page` محدود، وكل علاقة تُحمَّل مسبقاً (Eager Loading) لمنع N+1.
7. **Feature Flag fail-closed**: أي ميزة مفقودة/معطلة = غير مسجلة في الراوتر (404) وغير ظاهرة في الإعدادات المُعادة للتطبيق.

---

## 1. معمارية المشروع وهيكلة المجلدات وDocker

### 1.1 نمط المعمارية والاعتماديات بين الوحدات

Modular Monolith داخل تطبيق Laravel واحد بحدود واضحة:

```
HTTP Layer  ->  Domain Layer (Actions/Services/Models/Enums/Events)  ->  Infrastructure (MySQL/Redis/S3/SMS/FCM)
```

- `Http` لا يحتوي قواعد أعمال، ولا تستدعي الـ Domain أي كلاس من `Http`.
- الدومينات تتخاطب عبر **Actions/Interfaces** أو **Domain Events**؛ لا استعلامات متقاطعة عشوائية.
- `Admin` دومين تنسيقي (Orchestration) يستدعي Actions الخاصة بالدومينات ولا يكرر منطقها.
- `Shared` يحوي: `ApiResponse`، `ErrorCode`، `RequestId`، `PhoneNumber`، `SearchTextNormalizer`، `Image` helpers.

### 1.2 هيكلة المجلدات المقترحة

```
app/
├── Domain/
│   ├── Auth/
│   │   ├── Actions/        # RequestOtpAction, VerifyOtpAction, LogoutAction, DeleteAccountAction, UpdateProfileAction
│   │   ├── Services/       # OtpService, OtpRateLimiter, TokenService, PhoneNormalizer
│   │   ├── DTOs/           # OtpRequestData, VerifiedSessionData
│   │   ├── Enums/          # OtpPurpose, UserStatus
│   │   ├── Models/         # User, OtpCode, DeviceToken, Admin
│   │   └── Events/         # UserRegistered, UserLoggedIn, AccountAnonymized
│   ├── Geo/
│   │   ├── Actions/        # CreateAreaAction, UpdateAreaAction, ToggleAreaAction
│   │   ├── Models/         # Governorate, Area
│   │   └── Services/       # GeoLookupService (cached)
│   ├── Catalog/
│   │   ├── Actions/        # CreateBrandAction, UpdateModelAction...
│   │   ├── Models/         # Brand, CarModel, Color, BodyType, FuelType, Transmission, ListingCondition
│   │   └── Services/       # CatalogCache, CatalogImporter, CatalogExporter
│   ├── Listings/
│   │   ├── Actions/        # CreateDraftAction, UpdateListingAction, SubmitListingAction, MarkSoldAction, RenewListingAction, DeleteListingAction
│   │   ├── Services/       # ListingWorkflow, ListingSubmissionValidator, ListingQueryService, ExpireListingsService
│   │   ├── DTOs/           # ListingDraftData, ListingSearchFilters
│   │   ├── Enums/          # ListingStatus, ListingType, ListingTransition, ReviewableField
│   │   ├── Models/         # Listing, ListingStatusHistory
│   │   ├── Events/         # ListingSubmitted, ListingApproved, ListingRejected, ListingSuspended, ListingSold, ListingExpired
│   │   └── Exceptions/     # InvalidStatusTransitionException, VersionConflictException
│   ├── Media/
│   │   ├── Jobs/           # ProcessListingImageJob, DeleteListingImageJob, CleanupOrphanImagesJob
│   │   ├── Services/       # ImageProcessor (Imagick), ImageValidator, MediaStorage, ImagePipeline
│   │   ├── Models/         # ListingImage
│   │   └── Enums/          # ImageProcessingStatus
│   ├── Search/
│   │   ├── SearchTextNormalizer.php
│   │   ├── ListingSearchQuery.php
│   │   ├── SearchTextBuilder.php
│   │   └── Jobs/RebuildListingSearchTextJob.php
│   ├── Engagement/
│   │   ├── Actions/        # ToggleFavouriteAction, RevealContactAction, SubmitReportAction, ResolveReportAction
│   │   ├── Services/       # ContactRateLimiter, ReportAutoHideService
│   │   └── Models/         # Favourite, Report, ContactEvent
│   ├── Notifications/
│   │   ├── Services/       # NotificationService, PushSender, FcmPushSender, SmsSender, SmsProviderAdapter
│   │   ├── Jobs/           # SendPushJob, SendSmsJob
│   │   ├── Notifications/  # ListingApprovedNotification, ListingRejectedNotification, ListingSuspendedNotification, ListingExpiredNotification
│   │   └── Models/         # NotificationDelivery
│   ├── Analytics/
│   │   ├── Services/       # AnalyticsRecorder, ViewDeduplicator
│   │   ├── Models/         # AnalyticsEvent
│   │   └── Enums/          # AnalyticsEventName
│   ├── Admin/
│   │   ├── Actions/        # ApproveListingAction, RejectListingAction, SuspendListingAction, RestoreListingAction, ImportCatalogAction
│   │   ├── Services/       # AuditLogger, AdminAuthService
│   │   ├── Models/         # AdminAuditLog, Setting, FeatureFlag, CatalogImport, CatalogImportError
│   │   └── Enums/          # AdminRole, AuditAction
│   ├── SpareParts/         # هيكل فارغ (بدون Routes/Controllers) — Flag فقط
│   │   └── Models/         # SparePartCategory, SparePartListing (غير مستخدمين الآن)
│   └── Shared/
│       ├── Enums/ErrorCode.php
│       ├── Support/ApiResponse.php, PhoneNumber.php, HashedId.php
│       └── Exceptions/DomainException.php
├── Http/
│   ├── Controllers/
│   │   ├── Api/V1/   # AuthController, ConfigController, LookupController, ListingController, MyListingController, ListingImageController, FavouriteController, ReportController, ContactController, NotificationController, DeviceController, AnalyticsEventController
│   │   └── Admin/    # AuthController, DashboardController, ListingReviewController, ListingController, ReportController, UserController, CatalogController, ImportController, SettingController, FeatureFlagController, AuditLogController, AdminUserController
│   ├── Requests/Api/V1/, Requests/Admin/
│   ├── Resources/Api/V1/
│   ├── Middleware/   # ForceJson, RequestId, EnsureAdminRole, EnsureActiveUser, OptionalSanctum, EnsureAdminActive
│   └── Views/ (Blade) # resources/views/admin/...
├── Policies/         # ListingPolicy, ListingImagePolicy, ReportPolicy, CatalogPolicy, SettingPolicy, FeatureFlagPolicy, AdminPolicy
├── Providers/        # AppServiceProvider, DomainServiceProvider, AdminAuthServiceProvider, EventServiceProvider
└── Support/
config/
├── listings.php      # الحدود، الحالات، حقول المراجعة، أكواد الرفض (الملحق ب)
├── media.php         # أحجام WebP، حدود الأبعاد، MIME المسموحة
└── features.php      # تعريف المفاتيح الافتراضية (spare_parts_enabled => false)
database/
├── data/             # governorates.php, brands.php, vehicle_lookups.php (مطابقة الملحق أ)
├── migrations/
├── seeders/
└── factories/
lang/ar/              # api.php, validation.php, auth.php, notifications.php, admin.php (نصوص الملحق ب)
docs/
├── EXECUTION_PLAN.md
└── openapi.yaml      # يُحدَّث مع كل Endpoint
```

> `config/listings.php` و`lang/ar/*` هي مصدر نصوص الملحق ب (رسائل النجاح/الخطأ/أسباب الرفض/الإشعارات/حالات الإعلان). لا نصوص عربية hard-coded داخل Controllers.

### 1.3 الوحدات (Domains) والمسؤوليات

| الوحدة | تملك | أهم Actions/Services | أحداث تُصدرها |
|---|---|---|---|
| Auth & OTP | `users`, `otp_codes`, `device_tokens`, Sanctum، `admins` (model) | RequestOtp, VerifyOtp, Logout, UpdateProfile, RequestDeleteOtp, DeleteAccount | UserRegistered, UserLoggedIn, AccountAnonymized |
| Lookups & Geo | `governorates`, `areas`, جداول الخيارات | GeoLookupService (Cache)، CRUD إداري | CatalogChanged |
| Brands & Models | `brands`, `car_models` | CatalogCache، CSV Importer/Exporter | CatalogChanged |
| Listings & Lifecycle | `listings`, `listing_status_history` | CreateDraft, UpdateListing, Submit, Approve/Reject/Suspend/Restore, MarkSold, Renew, Delete, Expire, ListingQueryService | ListingSubmitted/Approved/Rejected/Suspended/Sold/Expired |
| Media & EXIF | `listing_images` + Object Storage | ImageValidator, ImageProcessor, ProcessListingImageJob, Reorder, SetPrimary, Cleanup | ImageProcessed, ImageFailed |
| Search Engine | `listings.search_text` + FULLTEXT | SearchTextNormalizer, SearchTextBuilder, ListingSearchQuery | SearchPerformed (Analytics) |
| Favourites & Reports | `favourites`, `reports`, `contact_events` | ToggleFavourite, RevealContact, SubmitReport, AutoHide, ResolveReport | FavouriteChanged, ContactRevealed, ReportSubmitted, ReportResolved |
| Notifications | `notifications`, `notification_deliveries` | NotificationService, PushSender, SmsSender, SendPushJob, SendSmsJob | NotificationSent/Failed |
| Analytics | `analytics_events` | AnalyticsRecorder, ViewDeduplicator | — |
| Admin & RBAC | `admin_audit_logs`, `settings`, `feature_flags`, `catalog_imports`, `catalog_import_errors` | AuditLogger, AdminAuthService, SettingsService, FeatureFlagService | AdminActionPerformed |
| Spare Parts Flag | `spare_part_categories`, `spare_part_listings` (فارغتان) + `spare_parts_enabled=false` | لا شيء في المرحلة 1 | — |

### 1.4 مسار الطلب (Request Flow)

1. Nginx → PHP-FPM → Laravel.
2. Middleware عالمي: `RequestId` (توليد/تمرير `X-Request-Id`)، `ForceJson` لمسارات API، HTTPS/TrustProxies في الإنتاج.
3. Route Middleware: `throttle` المناسب، `auth:sanctum` / `auth:admin`، `role:moderator|super_admin`.
4. FormRequest: تحقق + `authorize()` (استدعاء Policy عند الحاجة).
5. Controller يستدعي Action ← Action يفتح Transaction عند الحاجة، يستخدم Service/Model، ويطلق Event بعد commit (`DB::afterCommit`).
6. API Resource يحوّل النموذج (ULID كمعرّف، لا PII) داخل غلاف `ApiResponse`.
7. الاستثناءات: `bootstrap/app.php` → Render موحّد `{ error: { code, message, internal_code, fields?, request_id } }`؛ 429 مع `Retry-After`.

### 1.5 تصميم Docker Compose

#### الخدمات (Services)

| Service | Image / Build | الدور | ملاحظات |
|---|---|---|---|
| `app` | build `./docker/php` (PHP 8.4 FPM Alpine) | PHP-FPM فقط | لا ينشر منفذاً للخارج؛ إضافات: `pdo_mysql`, `redis` (phpredis), `exif`, `gd`, `imagick`, `intl`, `zip`, `bcmath`, `pcntl`, `opcache` |
| `nginx` | `nginx:1.27-alpine` | Reverse proxy + static + TLS | داخلياً 80؛ تطوير `8088:80`؛ إنتاج 443 عبر reverse proxy أمامي |
| `mysql` | `mysql:8.4` | قاعدة البيانات | `ngram_token_size=2`، `sql_mode` صارم، InnoDB، Named Volume |
| `redis` | `redis:7-alpine` | Cache + Queue + Session + Rate limiting | `appendonly yes`، Named Volume، بدون منفذ خارجي في الإنتاج |
| `queue` | نفس صورة `app` | `php artisan queue:work redis --queue=media,notifications,default --tries=3 --backoff=10 --sleep=2` | يمكن تشغيل أكثر من replica؛ `media` و`notifications` منفصلتان |
| `scheduler` | نفس صورة `app` | `schedule:work` تطوير / `cron` → `schedule:run` كل دقيقة إنتاج | قائد واحد فقط |
| `minio` (profile `dev`) | `minio/minio` | S3 محلي للصور | console 9001، API 9000؛ bucket خاص للرفع المؤقت وعام للـ WebP |
| `mailpit` (profile `dev` اختياري) | `axllent/mailpit` | بريد التطوير (استعادة كلمة مرور الأدمن) | — |

#### الشبكات (Networks)

- `carsystem_net` (bridge داخلي خاص بالمشروع): `app`, `nginx`, `mysql`, `redis`, `queue`, `scheduler`, `minio`, `mailpit`.
- `shared_db_net` (external): تُربط بها `app` (و`mysql` عند الحاجة) للوصول لقاعدة بيانات مشتركة. في الإنتاج إذا كانت MySQL مشتركة على `shared_db_net`، يُعطَّل service `mysql` المحلي عبر profile `embedded-db` ويُضبط `DB_HOST` على اسم حاوية MySQL المشتركة.
- لا يُنشر للخارج سوى `nginx` (وفي التطوير قد يُنشر `mysql` على منفذ غير قياسي مثل `3307` للأدوات فقط).

#### الأحجام (Volumes)

| Volume | يُركَّب على | الغرض |
|---|---|---|
| `carsystem_mysql_data` | `/var/lib/mysql` | بيانات MySQL |
| `carsystem_redis_data` | `/data` | AOF Redis |
| `carsystem_minio_data` | `/data` | كائنات S3 المحلية |
| `carsystem_vendor` | `/var/www/html/vendor` | Vendor cache (تطوير) |
| `carsystem_storage_app` | `/var/www/html/storage/app` | ملفات مؤقتة/استيراد |
| `carsystem_storage_logs` | `/var/www/html/storage/logs` | Logs |

- **تطوير:** bind mount للكود `.:/var/www/html` مع volumes للأسماء التي لا يجب أن يطغى عليها host (vendor, storage).
- **إنتاج:** صورة immutable تُبنى بـ `COPY . .` بعد `composer install --no-dev --optimize-autoloader` و`npm run build`، بدون bind mount.

#### Healthchecks وترتيب الإقلاع

- `mysql`: `mysqladmin ping -h 127.0.0.1 -u root -p...`، `start_period: 30s`.
- `redis`: `redis-cli ping`.
- `queue` و`scheduler`: `depends_on: mysql (service_healthy), redis (service_healthy), app (started)`.
- `nginx`: `depends_on: app`، فحص `wget -qO- http://localhost/up`.
- `restart: unless-stopped` لجميع الخدمات مع `deploy.resources.limits` في الإنتاج (مثال: app 1 CPU/512MB، mysql 1 CPU/1GB، redis 512MB).

#### Dockerfile (مطلوب تحديثه)

```dockerfile
FROM php:8.4-fpm-alpine AS base
RUN apk add --no-cache git curl zip unzip icu-dev libzip-dev oniguruma-dev \
      libpng-dev libjpeg-turbo-dev freetype-dev imagemagick imagemagick-dev \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install pdo pdo_mysql mbstring exif pcntl bcmath intl zip opcache gd \
    && pecl install redis imagick && docker-php-ext-enable redis imagick
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
WORKDIR /var/www/html
```

- `php.ini`: `upload_max_filesize=12M`, `post_max_size=13M`, `memory_limit=256M` (worker الصور 512M), `expose_php=Off`, `date.timezone=UTC`.
- سياسة ImageMagick (`policy.xml`): تقييد الذاكرة/الأبعاد/الصيغ (منع PDF/SVG/PS، حد 40MP) لمنع decompression bombs.
- `opcache.validate_timestamps=1` تطوير / `=0` إنتاج.

#### Nginx / HTTPS / HSTS

- `client_max_body_size 13m` (رفع صورة واحدة لكل طلب؛ الحد التطبيقي 10MB).
- `fastcgi_read_timeout 60s`، تمرير `X-Request-Id`، إخفاء `X-Powered-By`، حظر `.env`/`.git`/`storage` الداخلي، static caching للأصول.
- رؤوس أمان: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` (أو CSP frame-ancestors), `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, CSP للوحة.
- إنتاج: TLS 1.2/1.3 عبر reverse proxy (Traefik/Caddy/Nginx على VPS Hostinger) → Nginx داخلي، إجبار HTTPS (`URL::forceScheme('https')` + TrustProxies)، `Strict-Transport-Security: max-age=31536000; includeSubDomains` (يُفعَّل بعد التأكد من HTTPS لكل النطاقات الفرعية).
- تطوير: `http://localhost:8088` عبر منفذ Nginx الحالي.

#### Queue & Scheduler

- **قوائم Redis:** `media` (صور)، `notifications` (Push/SMS)، `default` (بريد/استيراد CSV كبير).
- `queue:work` عبر `restart: unless-stopped` مع reclaim. مراقبة `failed_jobs` و`queue:retry`.
- Jobs حرجة idempotent (معالجة صورة لنفس `image_id` لا تكرر الناتج؛ إشعار له `notification_id` + قناة + مستخدم).
- **Scheduler** (`routes/console.php`):
  - `listings:expire` كل 15 دقيقة (published المنتهية).
  - `listings:send-expiry-reminders` يومياً 09:00 (اختياري حسب BRD).
  - `otp:prune` يومياً.
  - `media:cleanup-orphans` يومياً.
  - `analytics:aggregate` يومياً (اختياري 1ب).
  - `queue:monitor media,notifications,default --max=1000` كل 5 دقائق.
  - `sanctum:prune-expired --hours=24` يومياً.
  - `imports:recover-stale` كل ساعة.
- إنتاج: cron: `* * * * * docker compose exec -T scheduler php artisan schedule:run >> /dev/null 2>&1` أو `schedule:work` كخدمة واحدة.

### 1.6 الحزم المطلوبة

| الحزمة | الاستخدام | المرحلة |
|---|---|---|
| `laravel/sanctum` | توكنات API للجوال | 0 |
| `league/flysystem-aws-s3-v3` | تخزين S3/R2/MinIO | 0 |
| `intervention/image` v3 (مع Imagick) أو Imagick مباشرة | معالجة الصور — Imagick مباشرة للتحكم الكامل بإزالة EXIF | 0 |
| `league/csv` | قراءة/كتابة CSV streaming | 0 |
| `kreait/laravel-firebase` (أو `firebase-php`) | إرسال FCM HTTP v1 | 1ب |
| `larastan/larastan` (dev) | Static analysis (مستوى 6 كهدف) | 0 |
| `laravel/pint` (موجود) | Code style | 0 |

> لا Filament/SPA/Admin Panel. الواجهة Blade + Tailwind (Vite الموجود) + JS بسيط.

### 1.7 أوامر التشغيل

```bash
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan test
docker compose exec app vendor/bin/pint --test
docker compose exec app vendor/bin/phpstan analyse
```

أوامر Artisan مطلوبة: `admin:create {email} {--role=super_admin}`, `listings:expire`, `listings:send-expiry-reminders`, `otp:prune`, `media:cleanup-orphans`, `listings:reindex-search {--chunk=500}`, `imports:recover-stale`.

---

## 2. تصميم قاعدة البيانات لـ MySQL 8.4

### 2.1 الاتفاقيات العامة

- **Engine:** `InnoDB` لكل الجداول.
- **Charset/Collation:** `utf8mb4` / `utf8mb4_0900_ai_ci` على مستوى قاعدة البيانات والاتصال.
- **المفاتيح:** `BIGINT UNSIGNED AUTO_INCREMENT` داخلياً، مع `public_id CHAR(26)` (ULID) للجداول المكشوفة للعميل (`listings`, `listing_images`, `users`, `device_tokens`) لمنع التعداد. الجداول المرجعية الصغيرة (governorates/areas/brands/models/lookups) تُستخدم بمعرّفها الرقمي لأن قوائمها عامة ومخزنة مؤقتاً.
- **التواريخ:** `TIMESTAMP` بتوقيت UTC (`time_zone='+00:00'`، `app.timezone=UTC`)، والـ API يعيد ISO-8601 UTC.
- **Soft Deletes:** لـ `users`, `listings`, `listing_images` (و`spare_part_listings` مستقبلاً). الجداول المرجعية تُعطَّل بـ `is_active=0` ولا تُحذف؛ الحذف الفعلي ممنوع عبر FK `RESTRICT`.
- **Enums:** MySQL `ENUM` مع `enum` cast في Laravel؛ القيم ثابتة حسب دورة الحياة.
- **المال:** `DECIMAL(12,2) UNSIGNED` بالجنيه المصري (الواجهة ترسل أعداداً صحيحة؛ يسمح بكسور مستقبلية). لا `FLOAT`.
- **الهواتف:** E.164 (`+2010XXXXXXXX`) بعد Normalization، `VARCHAR(20)`، `UNIQUE` (NULL بعد الحذف؛ MySQL يسمح بتعدد NULL).
- **تسمية الفهارس:** `uniq_*`, `idx_*`, `ft_*`, `fk_*`.
- **`sql_mode`:** `STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`.
- **العدّادات المشتقة** (`favourites_count`, `reports_count`, `views_count`) تُحدَّث داخل نفس Transaction/Atomic increment، وتُصحَّح دورياً بأمر Artisan اختياري.

### 2.2 مخطط العلاقات

```mermaid
erDiagram
  USERS ||--o{ LISTINGS : owns
  USERS ||--o{ FAVOURITES : adds
  USERS ||--o{ REPORTS : submits
  USERS ||--o{ CONTACT_EVENTS : reveals
  USERS ||--o{ DEVICE_TOKENS : registers
  USERS ||--o{ NOTIFICATIONS : receives
  ADMINS ||--o{ LISTING_STATUS_HISTORY : acts
  ADMINS ||--o{ ADMIN_AUDIT_LOGS : writes
  GOVERNORATES ||--o{ AREAS : contains
  GOVERNORATES ||--o{ LISTINGS : located_in
  AREAS ||--o{ LISTINGS : located_in
  BRANDS ||--o{ CAR_MODELS : has
  BRANDS ||--o{ LISTINGS : of
  CAR_MODELS ||--o{ LISTINGS : of
  LISTINGS ||--o{ LISTING_IMAGES : has
  LISTINGS ||--o{ LISTING_STATUS_HISTORY : logs
  LISTINGS ||--o{ FAVOURITES : receives
  LISTINGS ||--o{ REPORTS : receives
  LISTINGS ||--o{ CONTACT_EVENTS : logs
  LISTINGS ||--o{ ANALYTICS_EVENTS : tracks
  SPARE_PART_CATEGORIES ||--o{ SPARE_PART_LISTINGS : has
```

### 2.3 الجداول بالتفصيل

#### 2.3.1 `users` (مستخدمو الجوال — OTP)

| العمود | النوع | ملاحظات |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `public_id` | CHAR(26) NOT NULL | ULID، `UNIQUE` |
| `phone` | VARCHAR(20) NULL | E.164، `UNIQUE` (NULL بعد الحذف) |
| `phone_hash` | CHAR(64) NULL | HMAC-SHA256(phone, APP_KEY pepper) لمنع إساءة الاستخدام بعد الحذف؛ `INDEX` (غير فريد — OD-15) |
| `phone_verified_at` | TIMESTAMP NULL | |
| `name` | VARCHAR(100) NULL | |
| `avatar_path` | VARCHAR(255) NULL | |
| `status` | ENUM('active','suspended','deleted') DEFAULT 'active' | `suspended` يمنع OTP/التوكنات |
| `push_enabled` | TINYINT(1) DEFAULT 1 | تفضيل إشعارات |
| `last_active_at` | TIMESTAMP NULL | |
| `anonymized_at` | TIMESTAMP NULL | يُضبط عند حذف الحساب |
| `created_at`, `updated_at`, `deleted_at` | TIMESTAMP | SoftDeletes |

فهارس: `uniq_users_public_id`, `uniq_users_phone`, `idx_users_phone_hash`, `idx_users_status_created (status, created_at)`.

#### 2.3.2 `admins` (لوحة التحكم — Email/Password)

| العمود | النوع | ملاحظات |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `name` | VARCHAR(100) | |
| `email` | VARCHAR(190) UNIQUE | |
| `password` | VARCHAR(255) | bcrypt/argon2 |
| `role` | ENUM('moderator','super_admin') DEFAULT 'moderator' | RBAC |
| `is_active` | TINYINT(1) DEFAULT 1 | |
| `last_login_at` | TIMESTAMP NULL | |
| `remember_token` | VARCHAR(100) NULL | |
| `created_at`, `updated_at` | TIMESTAMP | |

فهارس: `uniq_admins_email`, `idx_admins_role_active (role, is_active)`. لا حذف؛ التعطيل `is_active=0`.

#### 2.3.3 `otp_codes`

| العمود | النوع | ملاحظات |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `phone` | VARCHAR(20) NOT NULL | E.164 |
| `purpose` | ENUM('login','delete_account') DEFAULT 'login' | |
| `code_hash` | CHAR(64) NOT NULL | HMAC-SHA256(code, app pepper) — لا plaintext |
| `attempts` | TINYINT UNSIGNED DEFAULT 0 | حد 5 |
| `expires_at` | TIMESTAMP NOT NULL | TTL 5 دقائق |
| `consumed_at` | TIMESTAMP NULL | single-use |
| `ip_hash` | CHAR(64) NULL | |
| `created_at` | TIMESTAMP | |

فهارس: `idx_otp_phone_purpose_created (phone, purpose, created_at)`, `idx_otp_expires (expires_at)`, `idx_otp_phone_consumed (phone, purpose, consumed_at)`. عند طلب OTP جديد تُستهلك/تُبطل الرموز السابقة لنفس `(phone,purpose)`.

#### 2.3.4 `personal_access_tokens` (Sanctum)

هيكل Sanctum القياسي (`id`, `tokenable_type`, `tokenable_id`, `name`, `token` unique 64, `abilities` text, `last_used_at`, `expires_at`, `created_at`, `updated_at`) + فهرس `tokenable`. التوكنات للجوال فقط (`abilities: ["mobile"]`)، صلاحية `expires_at` 30 يوماً (OD-03)، وتُلغى عند Logout/الحذف/التعليق.

#### 2.3.5 `device_tokens`

| العمود | النوع | ملاحظات |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `public_id` | CHAR(26) UNIQUE | |
| `user_id` | BIGINT UNSIGNED FK → users ON DELETE CASCADE | |
| `platform` | ENUM('ios','android') | |
| `token` | VARCHAR(255) NOT NULL UNIQUE | FCM registration token |
| `app_version` | VARCHAR(30) NULL | |
| `is_active` | TINYINT(1) DEFAULT 1 | |
| `last_used_at` | TIMESTAMP NULL | |
| `created_at`, `updated_at` | TIMESTAMP | |

فهارس: `uniq_device_tokens_token`, `idx_device_tokens_user_active (user_id, is_active)`. عند إعادة تسجيل نفس التوكن لمستخدم آخر يُعاد إسناده (منع تسريب الإشعارات).

#### 2.3.6 `governorates`

`id INT UNSIGNED PK AI`, `name_ar VARCHAR(100)`, `name_en VARCHAR(100)`, `slug VARCHAR(100) UNIQUE`, `is_active TINYINT(1) DEFAULT 1`, `sort_order SMALLINT UNSIGNED DEFAULT 0`, `created_at`, `updated_at`.
فهارس: `uniq_governorates_slug`, `idx_governorates_active_sort (is_active, sort_order)`.

#### 2.3.7 `areas`

| العمود | النوع | ملاحظات |
|---|---|---|
| `id` | INT UNSIGNED PK AI | |
| `governorate_id` | INT UNSIGNED NOT NULL FK → governorates ON DELETE RESTRICT | |
| `name_ar` | VARCHAR(120) NOT NULL | |
| `name_en` | VARCHAR(120) NULL | |
| `name_key` | VARCHAR(120) NOT NULL | `SearchTextNormalizer` على الاسم (المعادي/المعادى) |
| `is_active` | TINYINT(1) DEFAULT 1 | |
| `sort_order` | SMALLINT UNSIGNED DEFAULT 0 | |
| `created_at`, `updated_at` | TIMESTAMP | |

فهارس وقيود:
- `UNIQUE uniq_areas_governorate_name_key (governorate_id, name_key)` — **يمنع تكرار المنطقة داخل المحافظة**.
- `UNIQUE uniq_areas_id_governorate (id, governorate_id)` — مطلوب للمفتاح المركب من `listings`.
- `INDEX idx_areas_governorate_active_sort (governorate_id, is_active, sort_order)`.

#### 2.3.8 `brands`

`id INT UNSIGNED PK AI`, `name_ar VARCHAR(100)`, `name_en VARCHAR(100) NULL`, `name_key VARCHAR(120)` (مُطبَّع), `slug VARCHAR(120) UNIQUE`, `aliases JSON NULL` (أسماء بديلة للبحث: "مرسيدس", "مرسيدس بنز", "Mercedes"), `logo_path VARCHAR(255) NULL`, `is_popular TINYINT(1) DEFAULT 0`, `is_active TINYINT(1) DEFAULT 1`, `sort_order SMALLINT UNSIGNED DEFAULT 0`, `created_at`, `updated_at`.
فهارس: `uniq_brands_slug`, `uniq_brands_name_key`, `idx_brands_active_popular_sort (is_active, is_popular, sort_order)`.

#### 2.3.9 `car_models`

| العمود | النوع | ملاحظات |
|---|---|---|
| `id` | INT UNSIGNED PK AI | |
| `brand_id` | INT UNSIGNED NOT NULL FK → brands ON DELETE RESTRICT | |
| `name_ar` | VARCHAR(120) | |
| `name_en` | VARCHAR(120) NULL | |
| `name_key` | VARCHAR(120) | مُطبَّع |
| `slug` | VARCHAR(160) UNIQUE | مثل `toyota-corolla` |
| `aliases` | JSON NULL | "النترا"/"إلنترا"/"Elantra" |
| `year_start` | SMALLINT UNSIGNED NULL | اختياري للتحقق من السنة |
| `year_end` | SMALLINT UNSIGNED NULL | NULL = حتى الآن |
| `is_active` | TINYINT(1) DEFAULT 1 | |
| `sort_order` | SMALLINT UNSIGNED DEFAULT 0 | |
| `created_at`, `updated_at` | TIMESTAMP | |

فهارس وقيود:
- `UNIQUE uniq_car_models_brand_name_key (brand_id, name_key)`.
- `UNIQUE uniq_car_models_id_brand (id, brand_id)` — للمفتاح المركب من `listings`.
- `INDEX idx_car_models_brand_active_sort (brand_id, is_active, sort_order)`.

#### 2.3.10 جداول الخيارات المرجعية (Lookups)

خمسة جداول بنفس الشكل الأساسي: `colors` (تضيف `hex_code CHAR(7) NULL`), `body_types`, `fuel_types`, `transmissions`, `listing_conditions`:
`id INT UNSIGNED PK AI`, `name_ar VARCHAR(100)`, `name_en VARCHAR(100) NULL`, `slug VARCHAR(100) UNIQUE`, `is_active TINYINT(1) DEFAULT 1`, `sort_order SMALLINT UNSIGNED DEFAULT 0`, `created_at`, `updated_at`.
تُخدَّم عبر `/api/v1/lookups/options` وتُخزَّن في Redis وتُستبعد عند `CatalogChanged`. (إن ورد جدول موحّد `lookup_values` في BRD القسم 7 يُدمج دون تغيير الواجهة.)

#### 2.3.11 `listings`

| المجموعة | العمود | النوع | ملاحظات |
|---|---|---|---|
| هوية | `id` | BIGINT UNSIGNED PK AI | |
| | `public_id` | CHAR(26) NOT NULL UNIQUE | ULID (route key) |
| | `user_id` | BIGINT UNSIGNED NOT NULL FK → users ON DELETE RESTRICT | |
| | `type` | ENUM('car') NOT NULL DEFAULT 'car' | **محجوز** — لا قيم أخرى في المرحلة 1 |
| | `status` | ENUM('draft','pending','published','rejected','suspended','sold','expired','deleted') NOT NULL DEFAULT 'draft' | |
| المركبة | `brand_id` | INT UNSIGNED NULL FK → brands RESTRICT | اختياري في draft، إلزامي عند submit |
| | `model_id` | INT UNSIGNED NULL | مع composite FK |
| | `governorate_id` | INT UNSIGNED NULL FK → governorates RESTRICT | |
| | `area_id` | INT UNSIGNED NULL | مع composite FK |
| | `color_id`, `body_type_id`, `fuel_type_id`, `transmission_id`, `condition_id` | INT UNSIGNED NULL | FKs RESTRICT لجداول الخيارات |
| | `year` | SMALLINT UNSIGNED NULL | 1980..current+1 |
| | `price` | DECIMAL(12,2) UNSIGNED NULL | EGP |
| | `mileage` | INT UNSIGNED NULL | كم |
| المحتوى | `title` | VARCHAR(150) NULL | |
| | `description` | TEXT NULL | حد 5000 حرف |
| | `search_text` | TEXT NULL | مُطبَّع + FULLTEXT ngram |
| بيانات حساسة | `plate_number` | TEXT NULL | **مشفَّر بـ Laravel encrypted cast** |
| | `vin` | TEXT NULL | مشفَّر؛ 17 حرفاً عند الإدخال |
| مراجعة/تواريخ | `rejection_reason_code` | VARCHAR(50) NULL | كود من `config/listings.php` |
| | `moderation_note` | VARCHAR(500) NULL | ملاحظة المشرف الحالية |
| | `submitted_at` | TIMESTAMP NULL | آخر إرسال للمراجعة |
| | `reviewed_at` | TIMESTAMP NULL | |
| | `reviewed_by_admin_id` | BIGINT UNSIGNED NULL FK → admins SET NULL | |
| | `published_at` | TIMESTAMP NULL | لا يُحدَّث عند الموافقة على تعديل (منع bump) |
| | `first_published_at` | TIMESTAMP NULL | يُضبط مرة واحدة |
| | `expires_at` | TIMESTAMP NULL | |
| | `sold_at` | TIMESTAMP NULL | |
| | `auto_suspended_at` | TIMESTAMP NULL | عند الإخفاء التلقائي بالبلاغات |
| عدّادات | `views_count` | INT UNSIGNED DEFAULT 0 | |
| | `favourites_count` | INT UNSIGNED DEFAULT 0 | |
| | `reports_count` | SMALLINT UNSIGNED DEFAULT 0 | بلاغات open من مستخدمين مختلفين |
| تزامن | `content_version` | INT UNSIGNED DEFAULT 1 | يزداد مع كل تغيير محتوى/صور مؤثر على المراجعة |
| | `created_at`, `updated_at`, `deleted_at` | TIMESTAMP | SoftDeletes (status=deleted أيضاً) |

**المفاتيح المركبة (تطبيق التبعية على مستوى DB):**

```sql
ALTER TABLE listings
  ADD CONSTRAINT fk_listings_area_governorate
    FOREIGN KEY (area_id, governorate_id) REFERENCES areas (id, governorate_id)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT fk_listings_model_brand
    FOREIGN KEY (model_id, brand_id) REFERENCES car_models (id, brand_id)
    ON DELETE RESTRICT ON UPDATE RESTRICT;
```

> MySQL InnoDB يطبّق `MATCH SIMPLE`: إذا كان `area_id`/`model_id` يساوي `NULL` لا يُفحص الجزء المركب — وهذا مقصود لأن الحقل اختياري في draft. لذلك نُضيف FK مستقلاً على `governorate_id` و`brand_id` لضمان صلاحية المحافظة/الماركة حتى لو كان الحقل الفرعي فارغاً. عند `submit` يكون الحقلان + التبعية إلزاميين عبر FormRequest (`Rule::exists('areas','id')->where('governorate_id', $gov)` و`Rule::exists('car_models','id')->where('brand_id', $brand)`)، فالـ FK خط الدفاع الأخير ضد race/سكربتات.

**الفهارس (مصممة لاستعلامات القوائم والبحث):**

| الفهرس | الأعمدة | يخدم |
|---|---|---|
| `uniq_listings_public_id` | `(public_id)` | route binding |
| `idx_listings_feed` | `(status, published_at, id)` | أحدث الإعلانات المنشورة + pagination |
| `idx_listings_gov_feed` | `(status, governorate_id, published_at)` | تصفح محافظة + الأحدث |
| `idx_listings_brand_model` | `(status, brand_id, model_id, year)` | فلترة ماركة/موديل/سنة |
| `idx_listings_price` | `(status, price)` | ترتيب/فلترة سعر |
| `idx_listings_gov_price` | `(status, governorate_id, price)` | محافظة + سعر |
| `idx_listings_gov_brand_feed` | `(status, governorate_id, brand_id, published_at)` | محافظة + ماركة + الأحدث |
| `idx_listings_user_status` | `(user_id, status, updated_at)` | "إعلاناتي" |
| `idx_listings_expiry` | `(status, expires_at)` | `listings:expire` |
| `ft_listings_search` | FULLTEXT `(search_text)` WITH PARSER ngram | البحث النصي |

**قاعدة اختيار الفهارس:** كل استعلامات القائمة تبدأ بـ `status = 'published'`، لذا `status` أول عمود في الفهارس المركبة لضمان `ref` + `range/order` بدل Full Scan. لا نضيف فهرساً لكل تركيبة؛ نغطي أنماط الوصول الأساسية ونراجع `EXPLAIN ANALYZE` و`slow_query_log` في المرحلة 1هـ ونضيف فقط عند الحاجة المثبتة بالقياس.

**FULLTEXT (MySQL-specific):**

```sql
ALTER TABLE listings
  ADD FULLTEXT INDEX ft_listings_search (search_text) WITH PARSER ngram;
```

- يُضبط `ngram_token_size=2` في إعداد MySQL عند إنشاء الحاوية (قيمة ثابتة تحتاج إعادة بناء الفهرس إن تغيّرت).
- `innodb_ft_enable_stopword=OFF` لعدم إسقاط كلمات عربية قصيرة مثل "في" وضمان اتساق البحث.
- `search_text` من نوع `TEXT` (وصف ≤ 5000 حرف) لتجنب تجاوز 64KB مع الدمج.
- الفهرس يُنشأ في Migration عبر `DB::statement()` (لأن Schema Builder لا يدعم `WITH PARSER`).

#### 2.3.12 `listing_images`

| العمود | النوع | ملاحظات |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `public_id` | CHAR(26) UNIQUE | |
| `listing_id` | BIGINT UNSIGNED NOT NULL FK → listings ON DELETE CASCADE | |
| `disk` | VARCHAR(30) DEFAULT 's3' | |
| `original_path` | VARCHAR(500) NULL | نسخة مؤقتة خاصة تُحذف بعد المعالجة/التنظيف |
| `variants` | JSON NULL | `{"large":"listings/..","medium":"..","thumb":".."}` |
| `mime` | VARCHAR(30) NULL | `image/webp` للنواتج |
| `size_bytes` | INT UNSIGNED NULL | حجم الناتج الأكبر |
| `width`, `height` | SMALLINT UNSIGNED NULL | أبعاد الناتج الأكبر |
| `sort_order` | TINYINT UNSIGNED DEFAULT 0 | 0..14 |
| `is_primary` | TINYINT(1) DEFAULT 0 | |
| `primary_key` | BIGINT UNSIGNED GENERATED ALWAYS AS (IF(is_primary = 1, listing_id, NULL)) STORED | UNIQUE — **صورة رئيسية واحدة كحد أقصى لكل إعلان** |
| `processing_status` | ENUM('pending','processing','ready','failed') DEFAULT 'pending' | |
| `failure_code` | VARCHAR(40) NULL | كود داخلي غير حساس |
| `processed_at` | TIMESTAMP NULL | |
| `created_at`, `updated_at`, `deleted_at` | TIMESTAMP | |

فهارس: `uniq_listing_images_public_id`, `uniq_listing_images_primary_key (primary_key)`, `idx_listing_images_listing_sort (listing_id, sort_order)`, `idx_listing_images_listing_status (listing_id, processing_status)`, `idx_listing_images_status_created (processing_status, created_at)`. حد 15 صورة يُفرض في `ImagePipeline` داخل Transaction مع `lockForUpdate` على الإعلان.

#### 2.3.13 `listing_status_history`

`id BIGINT UNSIGNED PK AI`, `listing_id BIGINT UNSIGNED FK → listings ON DELETE CASCADE`, `from_status ENUM(...) NULL`, `to_status ENUM(...) NOT NULL`, `actor_type ENUM('user','admin','system') NOT NULL`, `actor_id BIGINT UNSIGNED NULL` (بلا FK — السجل تاريخي حتى لو حُذف الحساب), `reason_code VARCHAR(50) NULL`, `note VARCHAR(500) NULL`, `metadata JSON NULL` (مثل `reports_count_at_suspend`, `content_version`), `created_at TIMESTAMP`.
فهارس: `idx_status_history_listing_created (listing_id, created_at)`, `idx_status_history_to_created (to_status, created_at)`, `idx_status_history_actor (actor_type, actor_id)`.

#### 2.3.14 `favourites`

`id BIGINT UNSIGNED PK AI`, `user_id BIGINT UNSIGNED NOT NULL FK → users ON DELETE CASCADE`, `listing_id BIGINT UNSIGNED NOT NULL FK → listings ON DELETE CASCADE`, `created_at TIMESTAMP`.
قيود: `UNIQUE uniq_favourites_user_listing (user_id, listing_id)`, `INDEX idx_favourites_listing (listing_id)`, `INDEX idx_favourites_user_created (user_id, created_at)`. الإضافة Idempotent مع increment مرة واحدة عند الإنشاء.

#### 2.3.15 `reports`

| العمود | النوع | ملاحظات |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `listing_id` | BIGINT UNSIGNED NOT NULL FK → listings ON DELETE CASCADE | |
| `reporter_user_id` | BIGINT UNSIGNED NULL FK → users ON DELETE SET NULL | يُفرَّغ عند حذف الحساب |
| `reason_code` | ENUM('fraud','sold','wrong_info','duplicate','prohibited','other') | التسميات العربية من الملحق ب |
| `description` | VARCHAR(1000) NULL | |
| `status` | ENUM('open','dismissed','actioned') DEFAULT 'open' | |
| `reviewed_by_admin_id` | BIGINT UNSIGNED NULL FK → admins SET NULL | |
| `reviewed_at` | TIMESTAMP NULL | |
| `resolution_note` | VARCHAR(500) NULL | |
| `created_at`, `updated_at` | TIMESTAMP | |

فهارس: `UNIQUE uniq_reports_listing_reporter (listing_id, reporter_user_id)` (يمنع تكرار بلاغ نفس المستخدم؛ مع NULL يتعدد مسموح)، `INDEX idx_reports_status_created (status, created_at)`, `INDEX idx_reports_listing_status (listing_id, status)`, `INDEX idx_reports_reporter_created (reporter_user_id, created_at)`.

#### 2.3.16 `contact_events`

`id BIGINT UNSIGNED PK AI`, `listing_id BIGINT UNSIGNED NOT NULL FK → listings ON DELETE CASCADE`, `user_id BIGINT UNSIGNED NULL FK → users ON DELETE SET NULL`, `ip_hash CHAR(64) NULL`, `user_agent_hash CHAR(64) NULL`, `channel ENUM('phone','whatsapp') DEFAULT 'phone'`, `created_at TIMESTAMP`.
فهارس: `idx_contact_events_user_created (user_id, created_at)` — **مصدر الحقيقة لحد 30/24 ساعة**، `idx_contact_events_listing_created (listing_id, created_at)`, `idx_contact_events_created (created_at)`.

#### 2.3.17 `notifications` و`notification_deliveries`

- `notifications`: جدول Laravel القياسي (`uuid` PK، `type`، `notifiable_type`/`notifiable_id`، `data` JSON/Text، `read_at` NULL، `created_at`/`updated_at`)، مع `INDEX (notifiable_type, notifiable_id, read_at)` و`INDEX (notifiable_type, notifiable_id, created_at)`. `data` يحوي: `title`, `body`, `deep_link`, `listing_public_id`, `reason_code`, `category`.
- `notification_deliveries`: `id`, `notification_id CHAR(36) NULL`, `user_id BIGINT UNSIGNED NULL FK SET NULL`, `channel ENUM('push','sms')`, `status ENUM('queued','sent','failed','skipped')`, `provider VARCHAR(30) NULL`, `provider_message_id VARCHAR(191) NULL`, `error_code VARCHAR(50) NULL`, `attempts TINYINT UNSIGNED DEFAULT 0`, `sent_at TIMESTAMP NULL`, `created_at`, `updated_at`; فهارس `(user_id, created_at)`، `(channel, status, created_at)`، `(notification_id)`.

#### 2.3.18 `settings`

`id BIGINT UNSIGNED PK AI`, `key VARCHAR(100) UNIQUE`, `value JSON`, `group VARCHAR(50)` (`limits`, `moderation`, `media`, `notifications`), `description VARCHAR(255) NULL`, `updated_by_admin_id BIGINT UNSIGNED NULL FK SET NULL`, `created_at`, `updated_at`.
قيم افتراضية: `contact_reveal_daily_limit=30`, `report_daily_limit=10`, `report_auto_hide_threshold=3`, `listing_ttl_days=30`, `images_min=5`, `images_max=15`, `image_max_mb=10`, `otp_ttl_seconds=300`, `otp_max_attempts=5`. `admin_review_required` ثابت فعلياً ولا يُستخدم لتعطيل المراجعة.
Cache: `Cache::rememberForever('settings.all', ...)` مع `SettingsService::flush()` عند التعديل.

#### 2.3.19 `feature_flags`

`id BIGINT UNSIGNED PK AI`, `key VARCHAR(100) UNIQUE`, `is_enabled TINYINT(1) DEFAULT 0`, `description VARCHAR(255) NULL`, `updated_by_admin_id BIGINT UNSIGNED NULL FK SET NULL`, `created_at`, `updated_at`.
Seed: `spare_parts_enabled = false`. `FeatureFlagService::enabled($key)` fail-closed (مفتاح غير موجود = false)، Cache `features.all` يُفرَّغ بالتعديل، وكل تبديل يُسجَّل في `admin_audit_logs`.

#### 2.3.20 `admin_audit_logs` (Append-only)

| العمود | النوع | ملاحظات |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `admin_id` | BIGINT UNSIGNED NULL FK → admins SET NULL | NULL = إجراء نظامي |
| `action` | VARCHAR(100) NOT NULL | `listing.approved`, `report.actioned`, `setting.updated`, `feature_flag.updated`, `admin.login`, `catalog.imported`, `contact.revealed`... |
| `entity_type` | VARCHAR(100) NULL | `listing`, `user`, `brand`, `setting`, `admin`... |
| `entity_id` | VARCHAR(64) NULL | ULID أو رقم كـ string |
| `before` | JSON NULL | الحقول المتغيرة فقط (بدون أسرار) |
| `after` | JSON NULL | |
| `metadata` | JSON NULL | مثل `content_version`, `ip_hash`, `user_agent`, `import_id` |
| `created_at` | TIMESTAMP | لا `updated_at` |

فهارس: `idx_audit_entity (entity_type, entity_id, created_at)`, `idx_audit_admin_created (admin_id, created_at)`, `idx_audit_action_created (action, created_at)`. لا Update/Delete (لا مسارات/صلاحيات لذلك).

#### 2.3.21 `analytics_events`

`id BIGINT UNSIGNED PK AI`, `event_name VARCHAR(64) NOT NULL`, `user_id BIGINT UNSIGNED NULL FK → users ON DELETE SET NULL`, `anonymous_id CHAR(64) NULL` (hash لمعرّف جهاز/جلسة), `listing_id BIGINT UNSIGNED NULL FK → listings ON DELETE SET NULL`, `properties JSON NULL`, `occurred_at TIMESTAMP NOT NULL`, `created_at TIMESTAMP`.
فهارس: `idx_analytics_event_time (event_name, occurred_at)`, `idx_analytics_listing_event_time (listing_id, event_name, occurred_at)`, `idx_analytics_user_time (user_id, occurred_at)`. لا PII خام في `properties` (لا هاتف/OTP/لوحة/VIN/توكن). الاحتفاظ 12 شهراً (OD-14) مع أمر حذف/أرشفة شهري.

#### 2.3.22 `catalog_imports` و`catalog_import_errors`

- `catalog_imports`: `id`, `admin_id BIGINT UNSIGNED NULL FK SET NULL`, `type ENUM('governorates','areas','brands','models')`, `original_filename VARCHAR(255)`, `disk VARCHAR(30)`, `path VARCHAR(500)`, `status ENUM('pending','processing','completed','completed_with_errors','failed') DEFAULT 'pending'`, `total_rows INT UNSIGNED DEFAULT 0`, `created_rows INT UNSIGNED DEFAULT 0`, `updated_rows INT UNSIGNED DEFAULT 0`, `failed_rows INT UNSIGNED DEFAULT 0`, `error_file_path VARCHAR(500) NULL`, `started_at`, `finished_at`, `created_at`, `updated_at`. فهارس: `(type, created_at)`, `(status)`.
- `catalog_import_errors`: `id`, `import_id BIGINT UNSIGNED FK → catalog_imports ON DELETE CASCADE`, `row_number INT UNSIGNED NOT NULL`, `column_name VARCHAR(100) NULL`, `error_code VARCHAR(50) NULL`, `message VARCHAR(500) NOT NULL` (عربي), `raw_data JSON NULL`, `created_at`. فهرس `(import_id, row_number)`. تقرير الأخطاء يُعرض في اللوحة صفحةً بصفحة ويُنزَّل CSV باسم `import-{id}-errors.csv`.

#### 2.3.23 `spare_part_categories` و`spare_part_listings` (فارغتان الآن)

- `spare_part_categories`: `id INT UNSIGNED PK AI`, `parent_id INT UNSIGNED NULL FK → spare_part_categories ON DELETE SET NULL`, `name_ar VARCHAR(120)`, `name_en VARCHAR(120) NULL`, `name_key VARCHAR(120)`, `slug VARCHAR(140) UNIQUE`, `is_active TINYINT(1) DEFAULT 1`, `sort_order SMALLINT UNSIGNED DEFAULT 0`, `created_at`, `updated_at`; فهرس `(parent_id, is_active, sort_order)` و`INDEX name_key`.
- `spare_part_listings`: `id BIGINT UNSIGNED PK AI`, `public_id CHAR(26) UNIQUE`, `user_id BIGINT UNSIGNED NOT NULL FK → users RESTRICT`, `category_id INT UNSIGNED NULL FK → spare_part_categories RESTRICT`, `brand_id INT UNSIGNED NULL FK → brands RESTRICT`, `model_id INT UNSIGNED NULL`, `governorate_id INT UNSIGNED NULL FK → governorates RESTRICT`, `area_id INT UNSIGNED NULL`, `condition ENUM('new','used','refurbished') NULL`, `fitment JSON NULL`, `title VARCHAR(150)`, `description TEXT`, `price DECIMAL(12,2) NULL`, `search_text TEXT NULL`, `status ENUM('draft','pending','published','rejected','suspended','sold','expired','deleted') DEFAULT 'draft'`, `rejection_reason_code VARCHAR(50) NULL`, `submitted_at`, `published_at`, `expires_at`, `sold_at`, `views_count`, `content_version`, `created_at`, `updated_at`, `deleted_at`; نفس المفاتيح المركبة `(area_id, governorate_id)` و`(model_id, brand_id)` ونفس فهارس `status/published_at` + FULLTEXT ngram على `search_text`. **لا Seeders ولا Routes ولا Controllers ولا عناصر قائمة في اللوحة.**

> جداول Laravel الإطارية: `password_reset_tokens`, `sessions` (إن استُخدم Database session؛ سنستخدم Redis في الإنتاج), `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` — تبقى كما هي (تُستخدم `failed_jobs`/`job_batches` حتى مع Redis queue).

### 2.4 استراتيجية البحث العربي (MySQL)

#### خطوات التطبيع (`SearchTextNormalizer::normalize()`)

تُطبَّق نفس الدالة عند الكتابة (`search_text`) وعند الاستعلام (`q`):

1. Unicode NFKC/NFC عبر `Normalizer` (intl) لتحويل الصيغ المتكافئة.
2. إزالة التشكيل: `[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]`.
3. إزالة التطويل (Tatweel) `\x{0640}`.
4. توحيد الحروف: `أ إ آ ٱ → ا`، `ى → ي`، `ة → ه`، `ؤ → و`، `ئ → ي`، وحذف الهمزة المنفردة `ء`.
5. توحيد الأرقام: `٠-٩` و`۰-۹` → `0-9`.
6. تحويل اللاتيني إلى lowercase، وإزالة كل الترقيم/الرموز ما عدا الحروف العربية/اللاتينية/الأرقام والمسافات.
7. ضغط المسافات المتعددة و`trim`.
8. عدم حذف "ال" التعريفية (لتفادي دمج "الفيوم" و"فيوم") — الاعتماد على ngram للبحث الجزئي.

#### تكوين `search_text` (`SearchTextBuilder`)

يُدمج: `title` + `description` + `brand.name_ar` + `brand.name_en` + `brand.aliases` + `model.name_ar` + `model.name_en` + `model.aliases` + `year` + `color.name_ar` + `governorate.name_ar` + `area.name_ar` + `body_type.name_ar` + `fuel_type.name_ar` + `transmission.name_ar` + `condition.name_ar` ← يُطبَّع الكل ويُدمج بمسافات. يُعاد البناء عبر Observer عند تغيير الحقول المؤثرة، وعبر `RebuildListingSearchTextJob` المجمّع عند إعادة تسمية ماركة/موديل/منطقة (بدون لمس `updated_at` إلا عند الحاجة).

#### الاستعلام

- `q` بعد التطبيع: إذا طوله < 2 → 422 `SEARCH_QUERY_TOO_SHORT` (OD-16: لا بحث بحرف واحد). الحد الأقصى 100 حرف.
- تقسيم `q` لمسافات، إسقاط ما طوله < 2، حد أقصى 8 توكنات، تنقية كل توكن من عمليات Boolean (`+ - > < ( ) ~ * " @`) ثم وضعه بين علامتي اقتباس وتسبيقه بـ `+` (AND semantics) — ngram يضمن مطابقة الجزء داخل الكلمة.
- `MATCH(search_text) AGAINST(:boolean_query IN BOOLEAN MODE)` + `MATCH(...)` في SELECT لحساب Relevance عند `sort=relevance` (افتراضي مع وجود `q`).
- بدون `q`: ترتيب حسب `published_at DESC, id DESC` (index `idx_listings_feed`).
- كل الفلاتر (gov/area/brand/model/year/price/mileage/color/body/fuel/transmission/condition) تُطبَّق كـ WHERE مع أعمدة مرقّمة، مع التحقق أن `area` تتبع `governorate` (422 إن لا).
- اقتراحات `/lookups/brands?q=` تعتمد على `name_key LIKE 'term%'` (يستخدم فهرس `name_key` prefix) أو فلترة في الذاكرة من الكاش.
- لا تصحيح إملائي (typo tolerance) في المرحلة 1 (OD-16).
- **ملاحظة أداء:** FULLTEXT مع فلاتر قد يختار الخطة غير المثلى؛ نتحقق بـ `EXPLAIN ANALYZE` على 100k إعلان في 1هـ، ونضبط الاستعلام (تقليل المرشحين / JOIN على IDs / حدود) مع بقاء MySQL.

### 2.5 الفهارس وNFR-1.2 (< 300ms)

**هدف القياس:** P95 < 300ms لـ `GET /api/v1/listings` (بدون/مع `q` وفلاتر) و`GET /listings/{id}` على بيئة مرجعية: 2 vCPU / 4GB RAM، MySQL 8.4 على نفس المضيف، 100,000 إعلان published موزعة على 27 محافظة و50 ماركة/300 موديل، Redis للكاش.

| الاستعلام | الفهرس المستهدف | ملاحظات |
|---|---|---|
| أحدث المنشور | `idx_listings_feed (status, published_at, id)` | `ORDER BY published_at DESC, id DESC` بدون filesort |
| محافظة + أحدث | `idx_listings_gov_feed` | |
| ماركة/موديل/سنة | `idx_listings_brand_model` | range على year |
| سعر/ترتيب سعر | `idx_listings_price` / `idx_listings_gov_price` | |
| بحث نصي | `ft_listings_search` | مع فلاتر مرقّمة |
| إعلاناتي | `idx_listings_user_status` | |
| تفاصيل | `uniq_listings_public_id` + eager load | استعلام واحد + `whereIn` للصور |

**إجراءات إلزامية لتحقيق NFR:**

- Eager Loading صريح: `brand:id,name_ar,name_en`, `model:id,brand_id,name_ar,name_en`, `governorate`, `area`, `primaryImage` (`hasOne` بـ `is_primary=1` و`processing_status='ready'`)، `images` للتفاصيل. لا استعلامات داخل Resources.
- Resource القائمة يعيد الحقول المختصرة فقط (`ListingCardResource`: public_id, title, price, year, mileage, brand, model, governorate, area, primary_image thumb/medium, is_favourited إن وُجد).
- `per_page`: افتراضي 20، أقصى 50. `page`: حد أقصى 100. [قرار مبدئي] `paginate` مع `total` للقائمة القياسية، و`simplePaginate` عند وجود `q` (بدون COUNT مكلف) مع `has_more`؛ يُثبَّت العقد في `docs/openapi.yaml`.
- Cache: المحافظات/المناطق/الماركات/الموديلات/الخيارات/الإعدادات/Feature Flags في Redis (TTL طويل + تفريغ عند `CatalogChanged`)، مع `ETag`/`Cache-Control` لـ GET العام.
- `views_count`: زيادة ذرّية `increment('views_count')` بعد الاستجابة مع dedupe في Redis (`SET view:{listing}:{viewerHash}:{Ymd} NX EX 86400`) لمنع التضخيم.
- مراقبة: `slow_query_log` (long_query_time=200ms)، `log_queries_not_using_indexes` في staging، اختبار k6 لسيناريو تصفح/بحث/تفاصيل، وتسجيل نتائج `EXPLAIN ANALYZE` في PR تحسين البحث.
- عند تجاوز الميزانية بعد كل التحسينات: التوسع الرأسي/قراءة replica ثم إعادة تقييم محرك بحث خارجي كمشروع منفصل — **ليس ضمن هذه الخطة**.

### 2.6 التحقق من التبعيات والقواعد على مستوى DB

| القاعدة | طبقة التطبيق | طبقة DB |
|---|---|---|
| `area_id` يجب أن يتبع `governorate_id` | `Rule::exists('areas','id')->where('governorate_id',$gov)` + `AreaBelongsToGovernorate` في `ListingSubmissionValidator` | `FOREIGN KEY (area_id, governorate_id) REFERENCES areas(id, governorate_id)` + `UNIQUE (id, governorate_id)` على areas |
| `model_id` يجب أن يتبع `brand_id` | `Rule::exists('car_models','id')->where('brand_id',$brand)` | `FOREIGN KEY (model_id, brand_id) REFERENCES car_models(id, brand_id)` + `UNIQUE (id, brand_id)` على car_models |
| سنة الموديل ضمن `car_models.year_start/year_end` | Custom rule `YearWithinModelRange` | — |
| العناصر المرجعية نشطة (`is_active=1`) عند الاختيار | Custom rule `ActiveLookup` | — |
| المنطقة فريدة داخل المحافظة | FormRequest unique | `UNIQUE (governorate_id, name_key)` |
| الموديل فريد داخل الماركة | FormRequest unique | `UNIQUE (brand_id, name_key)` |
| المفضلة فريدة لكل مستخدم/إعلان | `firstOrCreate` داخل Transaction | `UNIQUE (user_id, listing_id)` |
| بلاغ واحد لكل مستخدم/إعلان | فحص + استثناء 409 | `UNIQUE (listing_id, reporter_user_id)` |
| صورة رئيسية واحدة | Transaction | `UNIQUE (primary_key)` generated |
| عدم حذف مرجع مستخدم | — | `ON DELETE RESTRICT` على FKs المرجعية |
| حد الصور 5–15 | `ImagePipeline` + `ListingSubmissionValidator` مع `lockForUpdate` | — |
| `content_version` | `UpdateListingAction`/`ImagePipeline` increment | — |

### 2.7 سلامة العدّادات والـ Soft Delete

- **المفضلة:** Transaction: `firstOrCreate` مع فحص `wasRecentlyCreated` → إن أُنشئ سجل `increment('favourites_count')`؛ الحذف: إن حُذف سجل `decrement` مع `GREATEST(0, ...)`.
- **البلاغات:** Transaction + `lockForUpdate` على صف الإعلان → إنشاء البلاغ → إعادة حساب `reports_count` = عدد البلاغات `open` من مستخدمين مختلفين → إذا `status='published'` و`count >= threshold(3)` استدعاء `ListingWorkflow::autoSuspend` (history + `auto_suspended_at` + Event).
- **الحذف:** حذف الإعلان = `status='deleted'` + `deleted_at=now()` + history (SoftDeletes). الصور تبقى مرتبطة للتدقيق ثم تُنظَّف ملفاتها بعد فترة الاحتفاظ؛ لا استعادة للمستخدم (إعادة إنشاء = إعلان جديد). الحذف الفعلي فقط عبر Retention Command إداري مع Audit.
- **انتهاء:** `listings:expire` يختار `status='published' AND expires_at <= now()` على دفعات `chunkById(500)`، لكل إعلان Transaction مع `lockForUpdate` وتحقق مكرر ثم انتقال `published → expired` (system actor).
- **تصحيح العدّادات (اختياري):** `php artisan listings:recount-counters` يقارن المخزّن مع الفعلي (تعديل فقط مع `--fix`).

### 2.8 إعداد MySQL على مستوى الخادم

- `character-set-server=utf8mb4`, `collation-server=utf8mb4_0900_ai_ci`.
- `ngram_token_size=2` (ثابت)، `innodb_ft_enable_stopword=0`.
- `sql_mode` صارم، `default_time_zone='+00:00'`.
- `innodb_buffer_pool_size` ≈ 50–60% من RAM المتاحة (بيئة 4GB: 1GB–1.5GB).
- `max_connections` مناسب (200+) مع مراقبة.
- `slow_query_log=1`, `long_query_time=0.2` في staging/prod.
- نسخ احتياطي: `mysqldump --single-transaction --routines --triggers` يومياً + binlog إن أمكن + اختبار استعادة شهرياً.

---

## 3. خطة الـ APIs (`/api/v1`) وعقود الاستجابة والأمان

### 3.1 الاتفاقيات العامة

- **Base URL:** `/api/v1` (تسجيل `routes/api.php` مع prefix `api/v1`).
- **الصيغة:** JSON فقط (`Accept: application/json`)، UTF-8.
- **المصادقة:** `Authorization: Bearer <sanctum-token>` لمسارات Auth/Owner. لا Cookies/CSRF على API. Dashboard يستخدم Session + CSRF على guard `admin`.
- **المعرّفات:** `public_id` (ULID) للإعلانات والصور والأجهزة/الإشعارات. الجداول المرجعية بأرقامها.
- **التواريخ:** ISO-8601 UTC (`2026-12-26T10:15:00Z`).
- **الترويسات:** `X-Request-Id` (يُعاد كما أُرسل أو يُولَّد)، `Accept-Language` (افتراضي `ar`، النصوص العربية من `lang/ar`؛ الأخطاء عربية دائماً في المرحلة 1).
- **الترقيم:** Query `page` (1+) و`per_page` (افتراضي 20، أقصى 50). الرد:
  ```json
  {
    "data": [ ... ],
    "meta": { "current_page": 1, "per_page": 20, "total": 123, "last_page": 7, "has_more": true },
    "links": { "first": "...", "last": "...", "prev": null, "next": "..." }
  }
  ```
  عند `simplePaginate` في البحث النصي: `meta` بدون `total/last_page` ويُستبدل بـ `has_more`؛ يُثبَّت الشكل في OpenAPI.
- **النجاح:** عنصر واحد `{ "data": {...} }`؛ قائمة بالشكل أعلاه؛ إجراء نصي `{ "data": {...}, "message": "..." }`؛ 201 للإنشاء؛ 202 لرفع الصورة (قيد المعالجة)؛ 204 للحذف بدون محتوى.
- **الفرز والفلاتر:** قائمة بيضاء صريحة (لا `orderBy` من المدخلات)؛ مفتاح غير معروف → 422 `UNKNOWN_FILTER`.
- **Idempotency:** POST favourites/reports محمية بقيد فريد؛ رفع الصور لا يتطلب مفتاح Idempotency (كل طلب صورة جديدة)؛ لا حاجة لمفتاح عام في المرحلة 1.
- **الإصدار:** تغييرات كاسرة = `/api/v2`، إضافات متوافقة فقط داخل v1.

### 3.2 شكل الأخطاء الموحّد

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "البيانات المدخلة غير صحيحة.",
    "internal_code": "E-VAL-422",
    "fields": {
      "price": ["السعر مطلوب."],
      "area_id": ["المنطقة المختارة لا تتبع المحافظة."]
    },
    "request_id": "01JEXAMPLEREQUESTID0000000"
  }
}
```

- `code`: رمز ثابت للعميل (UPPER_SNAKE) من `ErrorCode` Enum.
- `message`: رسالة عربية جاهزة للعرض (من الملحق ب / ملفات الترجمة).
- `internal_code`: رمز داخلي للتتبع في اللوجات والدعم (مثل `E-AUTH-002`).
- `fields`: تظهر فقط لأخطاء التحقق (422) — مفتاح الحقل بالإنجليزية، رسائل عربية.
- `request_id`: نفس `X-Request-Id` في الترويسة، ويُسجَّل مع الاستثناء في اللوج.
- 429 يضيف `"retry_after_seconds": N` + ترويسة `Retry-After`.
- 5xx لا يكشف تفاصيل داخلية؛ التفاصيل في اللوج فقط (مع `request_id`).
- لا يُعاد أبداً: stack trace, SQL, اسم ملف, OTP, توكن، هاتف كامل في سياق الخطأ.

| `code` | HTTP | `internal_code` | متى |
|---|---|---|---|
| `VALIDATION_FAILED` | 422 | E-VAL-422 | FormRequest/قواعد عمل |
| `AUTH_REQUIRED` | 401 | E-AUTH-401 | بدون توكن صالح |
| `AUTH_TOKEN_EXPIRED` | 401 | E-AUTH-402 | توكن منتهي/ملغى |
| `ACCOUNT_SUSPENDED` | 403 | E-AUTH-403 | مستخدم موقوف |
| `OTP_RATE_LIMITED` | 429 | E-OTP-429 | تجاوز حدود الإرسال |
| `OTP_INVALID` | 422 | E-OTP-422 | رمز خاطئ |
| `OTP_EXPIRED` | 422 | E-OTP-423 | منتهي/مستهلك |
| `OTP_ATTEMPTS_EXCEEDED` | 422 | E-OTP-424 | 5 محاولات |
| `SEARCH_QUERY_TOO_SHORT` | 422 | E-SRCH-422 | `q` أقل من حرفين |
| `LISTING_NOT_FOUND` | 404 | E-LIST-404 | غير موجود أو غير منشور لغير المالك |
| `LISTING_NOT_OWNED` | 403 | E-LIST-403 | محاولة تعديل/حذف إعلان غيرك |
| `INVALID_STATUS_TRANSITION` | 409 | E-LIST-409 | انتقال حالة غير مسموح |
| `CONTENT_VERSION_CONFLICT` | 409 | E-LIST-410 | تعديل المالك أثناء قرار المشرف |
| `IMAGES_MIN_REQUIRED` | 422 | E-LIST-422-IMG | أقل من 5 صور جاهزة عند submit |
| `IMAGE_LIMIT_EXCEEDED` | 422 | E-MEDIA-422 | أكثر من 15 صورة |
| `IMAGE_TOO_LARGE` | 413 | E-MEDIA-413 | > 10MB |
| `IMAGE_INVALID_TYPE` | 415 | E-MEDIA-415 | MIME حقيقي غير مسموح |
| `CONTACT_RATE_LIMITED` | 429 | E-CNT-429 | > 30 كشف/24 ساعة |
| `REPORT_RATE_LIMITED` | 429 | E-RPT-429 | > 10 بلاغات/24 ساعة |
| `REPORT_DUPLICATE` | 409 | E-RPT-409 | بلاغ سابق لنفس الإعلان |
| `RATE_LIMITED` | 429 | E-RATE-429 | حد عام |
| `NOT_FOUND` | 404 | E-SYS-404 | مسار/مورد غير موجود |
| `SERVER_ERROR` | 500 | E-SYS-500 | خطأ غير متوقع |

### 3.3 Endpoints حسب الـ Domain

> الرموز: `G` = Guest (بدون توكن؛ إن أُرسل توكن صالح يُستخدم للسياق مثل `is_favourited`)، `U` = Auth (مستخدم نشط)، `O` = Owner فقط (Policy). مسارات الأدمن Web تحت `/admin/*` (القسم 4).

#### 3.3.1 System & Config

| Method | Path | Auth | الوصف |
|---|---|---|---|
| GET | `/app/config` | G | الحدود والمزايا: `feature_flags` (فيها `spare_parts_enabled=false`)، `limits` (min_images=5, max_images=15, max_image_mb=10, listing_ttl_days, otp_ttl_seconds, contact_reveal_daily_limit, report_daily_limit)، `report_reasons` (code+label عربي)، `supported_mime`، روابط الدعم |
| GET | `/lookups/governorates` | G | المحافظات النشطة |
| GET | `/lookups/governorates/{governorate}/areas` | G | مناطق نشطة داخل المحافظة |
| GET | `/lookups/brands?q=&popular=1` | G | ماركات نشطة (بحث prefix على `name_key`) |
| GET | `/lookups/brands/{brand}/models?year=` | G | موديلات نشطة للماركة |
| GET | `/lookups/options` | G | colors, body_types, fuel_types, transmissions, listing_conditions, year_range, price_range |
| GET | `/health` | G | فحص صحة خفيف (DB+Redis) للـ LB — أو الاعتماد على `/up` |

كل Lookups مخزنة مؤقتاً في Redis مع `ETag` (يرجع 304 عند التطابق) و`Cache-Control: public, max-age=300, stale-while-revalidate=600`.

#### 3.3.2 Auth & Account

| Method | Path | Auth | الوصف | Rate limit |
|---|---|---|---|---|
| POST | `/auth/otp/request` | G | إرسال OTP (login أو إنشاء حساب تلقائي عند التحقق). Body: `phone`, `purpose?=login`. استجابة 200 عامة للصيغة الصحيحة (لا تكشف وجود الحساب) | 1/60ث، 5/ساعة، 10/يوم للهاتف؛ 30/ساعة للـ IP |
| POST | `/auth/otp/verify` | G | Body: `phone`, `code`, `device{platform, token?}`, `name?`. يعيد `token`, `token_expires_at`, `user` | 10/15د للهاتف+IP؛ 5 محاولات للرمز |
| GET | `/auth/me` | U | بيانات المستخدم الحالي + `push_enabled` + إحصائيات مختصرة | 120/د |
| PATCH | `/users/me` | U | تحديث `name`, `push_enabled` | 60/د |
| POST | `/auth/logout` | U | إلغاء التوكن الحالي + تعطيل `device_token` إن مُرر | 30/د |
| POST | `/auth/account/delete/request` | U | إرسال OTP بغرض `delete_account` | 3/ساعة، 1/60ث |
| DELETE | `/auth/account` | U | Body: `code` (OTP حذف). حذف الحساب وإخفاء الهوية (تفاصيل 3.4) | 5/ساعة |

> إعادة الإرسال تستخدم نفس `POST /auth/otp/request` مع cooldown 60 ثانية؛ قبل انتهائه → 429 `OTP_RATE_LIMITED` مع `retry_after_seconds`.

#### 3.3.3 Public Listings (Guest-first)

| Method | Path | Auth | الوصف |
|---|---|---|---|
| GET | `/listings` | G | بحث/تصفح المنشور فقط. Filters: `q`, `governorate_id`, `area_id`, `brand_id`, `model_id`, `year_from`, `year_to`, `price_from`, `price_to`, `mileage_max`, `color_id`, `body_type_id`, `fuel_type_id`, `transmission_id`, `condition_id`, `sort` (`newest\|price_asc\|price_desc\|year_desc\|mileage_asc\|relevance`), `page`, `per_page` |
| GET | `/listings/{listing}` | G | تفاصيل إعلان منشور فقط (`public_id`). يعيد الصور الجاهزة، المواصفات، الموقع، اسم البائع (اختياري/مختصر)، `is_favourited` إن وُجد توكن. **لا يعيد الهاتف/اللوحة/VIN**. يسجّل `listing_viewed` مع dedupe |
| POST | `/listings/{listing}/contact` | U | كشف رقم البائع؛ حد 30/24س (مصدر الحقيقة `contact_events`). يعيد `phone`, `whatsapp_url`, `remaining_today`؛ يسجّل الحدث + analytics. غير منشور → 404؛ المالك لا يُحتسب ضده ويعيد رقمه |
| POST | `/listings/{listing}/favourite` | U | إضافة/تأكيد مفضلة (Idempotent؛ 201 عند الإنشاء، 200 إن موجودة) |
| DELETE | `/listings/{listing}/favourite` | U | إزالة (Idempotent؛ 204) |
| GET | `/favourites` | U | قائمة المفضلة (ListingCard) مرقمة + الأحدث إضافة |
| POST | `/listings/{listing}/reports` | U | Body: `reason_code`, `description?`. حد 10/24س + قيد فريد؛ إخفاء تلقائي عند 3. يعيد 201 |
| POST | `/events` | G/U | أحداث تحليلات من العميل (batch ≤ 100 حدث) — [OD-14] |

#### 3.3.4 My Listings & Images (Owner)

| Method | Path | Auth | الوصف |
|---|---|---|---|
| GET | `/my/listings?status=&page=` | U | إعلانات المستخدم بكل الحالات (ما عدا deleted إلا بفلتر صريح) |
| POST | `/my/listings` | U | إنشاء **Draft** (حقولا جزئية؛ يكفي type=car). يعيد 201 |
| GET | `/my/listings/{listing}` | O | تفاصيل كاملة للمالك (`status`, `rejection_reason`, `moderation_note`, حالة الصور، `content_version`, لوحة/VIN مقنّعة إن وُجدت) |
| PATCH | `/my/listings/{listing}` | O | تعديل. الحالات: `draft`, `rejected`, `pending`, `published` (قواعد 3.6). غير مسموح → 409 |
| DELETE | `/my/listings/{listing}` | O | حذف منطقي (status=deleted + deleted_at) من `draft\|pending\|rejected\|expired\|published\|sold`؛ deleted → 409 |
| POST | `/my/listings/{listing}/submit` | O | `draft\|rejected\|expired → pending`. يتحقق من اكتمال الحقول + 5..15 صورة ready + التبعيات |
| POST | `/my/listings/{listing}/withdraw` | O | سحب من المراجعة: `pending → draft` |
| POST | `/my/listings/{listing}/sold` | O | `published → sold` |
| POST | `/my/listings/{listing}/renew` | O | `expired → pending` (تجديد؛ لا يُنشر تلقائياً) |
| POST | `/my/listings/{listing}/images` | O | Multipart `image` (ملف واحد/طلب). الحالات: `draft\|rejected\|pending\|published`. حد 10MB، MIME حقيقي JPEG/PNG/WebP، حد 15 صورة. يعيد 202 `{id, processing_status:"pending"}` |
| PATCH | `/my/listings/{listing}/images/reorder` | O | Body: `image_ids` (ترتيب كامل). يحفظ `sort_order` 0..N-1 |
| PUT | `/my/listings/{listing}/images/{image}/primary` | O | تعيين صورة رئيسية (ready؛ الأخرى تُصفَّر) |
| DELETE | `/my/listings/{listing}/images/{image}` | O | حذف صورة (منطقي ثم تنظيف ملفات). عند `published` → إعادة للمراجعة |
| POST | `/my/listings/{listing}/images/{image}/retry` | O | إعادة معالجة صورة `failed` (اختياري) |

#### 3.3.5 Notifications & Devices

| Method | Path | Auth | الوصف |
|---|---|---|---|
| GET | `/notifications?unread=1&page=` | U | قائمة إشعارات المستخدم (In-App) |
| GET | `/notifications/unread-count` | U | `{ "data": { "count": 2 } }` |
| POST | `/notifications/{notification}/read` | U | تعليم كمقروء (idempotent) |
| POST | `/notifications/read-all` | U | تعليم الكل كمقروء |
| POST | `/devices` | U | تسجيل/تحديث FCM token (`platform`, `token`, `app_version`) — upsert مع إعادة الإسناد للمستخدم الحالي |
| DELETE | `/devices/{device}` | O | إلغاء تسجيل جهاز (عند Logout) |

#### 3.3.6 Spare Parts (غير موجودة في المرحلة 1)

لا مسارات `/spare-parts/*`، ولا مفاتيح إلا `spare_parts_enabled=false` في `/app/config`. في المرحلة 2 تُسجَّل خلف middleware `feature:spare_parts_enabled` (يرجع 404 عند التعطيل).

### 3.4 المصادقة، الخصوصية، والأمان

#### OTP وSanctum

- رمز 6 أرقام عشوائي (`random_int`)؛ تخزين `HMAC-SHA256(code, APP_KEY)` فقط؛ تحقق بـ `hash_equals`.
- TTL 5 دقائق؛ استخدام واحد؛ 5 محاولات لكل رمز (`attempts` ذرّي)؛ تجاوزها يستهلك الرمز؛ الطلب الجديد يُبطل الرموز السابقة.
- Rate limiting متعدد النوافذ على `request` و`verify` عبر Redis + فحص DB للحدود اليومية (مصدر الحقيقة).
- SMS تطوير: `log` driver (الكود في اللوج للتطوير فقط بعلامة واضحة)؛ اختبارات `fake`؛ ممنوع كود ثابت في الإنتاج. مزود الإنتاج خلف `SmsSender`.
- نجاح التحقق: إنشاء المستخدم إن لم يوجد (`phone_verified_at=now()`, `status=active`) → إصدار Sanctum token (`abilities: ["mobile"]`، صلاحية 30 يوماً — OD-03) → ربط `device_token` إن أُرسل → إرجاع `token` و`user`.
- التوكنات تُرفض (`EnsureActiveUser`) إذا `users.status != active` أو `deleted_at != null`؛ Logout يحذف التوكن الحالي؛ حذف الحساب يحذف كل التوكنات والأجهزة.
- لوحة التحكم: Guard منفصل `admin`، جلسة Web + CSRF، `session regenerate` عند الدخول، حد 5/دقيقة لكل email+IP، رسالة خطأ عامة، تعطيل `is_active` يقطع الجلسات عند الطلب التالي (`EnsureAdminActive`).

#### كشف الرقم و`contact_events`

- لا هاتف البائع في أي Resource عام.
- `POST /listings/{listing}/contact` (Auth إلزامي):
  1. تحقق أن الإعلان منشور (غير ذلك 404).
  2. إن كان المستخدم هو المالك: أعِد هاتف المالك دون تسجيل `contact_event`.
  3. داخل Transaction: اقرأ `contact_events` للمستخدم في آخر 24 ساعة؛ إن ≥ 30 → 429 `CONTACT_RATE_LIMITED` مع `retry_after_seconds` (من أقدم حدث في النافذة).
  4. أنشئ `contact_event` (+ Redis throttle موازٍ 30/24h؛ DB هو الفيصل).
  5. أعِد `phone`، `whatsapp_url` (`https://wa.me/20...`)، `remaining_today`، وسجّل `contact_revealed` (Analytics بدون الهاتف في الخصائص).
- [OD-01] الكشف يتطلب حساباً؛ الزائر يحصل على 401 `AUTH_REQUIRED` مع CTA لتسجيل الدخول.
- [OD-10] لا إشعار للبائع بكل كشف في المرحلة 1 (تحليلات فقط)؛ إشعار مجمّع لاحقاً.

#### إخفاء لوحة السيارة وVIN

- `plate_number` و`vin` اختيارية (OD-09)؛ تُخزَّن مشفّرة (`encrypted` cast) في `listings`.
- **لا تُعاد أبداً** في `/listings` أو `/listings/{id}` أو `/my/listings` (حتى للمالك) [قرار مبدئي: لا يُعاد أي جزء للجوال].
- لوحة التحكم: `moderator` يرى مقنّعاً (`•••• 1234`)، و`super_admin` يمكنه الكشف الكامل عبر زر صريح يُسجَّل في `admin_audit_logs` (`listing.sensitive_revealed`) مع سبب اختياري.
- عدم إرسالها لأي خدمة خارجية (S3 للصور فقط لا تشمل هذه الحقول).
- التحقق: VIN 17 حرفاً `[A-HJ-NPR-Z0-9]{17}` (uppercase) عند الإدخال؛ لوحة ≤ 15 حرفاً وفق regex في `config/listings.php`.

#### حذف الحساب وإخفاء الهوية

`DELETE /auth/account` يتطلب OTP `purpose=delete_account` (يُطلب عبر `/auth/account/delete/request`). داخل Transaction:

1. التحقق من OTP والهاتف (من التوكن) — فشل → 422.
2. `users`: `name=null`, `avatar_path=null`, `phone=null`, `phone_hash` يبقى (HMAC)، `status='deleted'`, `deleted_at=now()`, `anonymized_at=now()`, `push_enabled=0`, `phone_verified_at=null`.
3. حذف كل `personal_access_tokens` و`device_tokens` و`favourites` و`notifications` للمستخدم.
4. الإعلانات: كل إعلانات المستخدم غير المحذوفة → `status='deleted'` + `deleted_at` + history (`actor_type=user`, reason `account_deleted`)؛ تُزال من البحث فوراً.
5. `reports.reporter_user_id=null` (تبقى البلاغات للتدقيق)؛ `contact_events.user_id=null`؛ `analytics_events.user_id=null`.
6. حذف `otp_codes` الخاصة بالهاتف.
7. إطلاق `AccountAnonymized` بعد commit.

- الاستجابة 204. إعادة التسجيل بنفس الهاتف تنشئ مستخدماً جديداً [OD-15]. لا حذف فيزيائي لصف `users` حفاظاً على المراجع (reports/audit/status history). [OD-13] تنفيذ فوري بتأكيد OTP بدون فترة سماح.

### 3.5 حدود المعدل (Rate Limiting)

| المسار/الإجراء | المفتاح | الحد | الاستجابة |
|---|---|---|---|
| OTP request | `otp:req:phone:{hmac(phone)}` | 1/60ث | 429 `OTP_RATE_LIMITED` + `retry_after_seconds` |
| | نفس المفتاح | 5/ساعة | 429 |
| | نفس المفتاح | 10/يوم | 429 |
| | `otp:req:ip:{ip_hash}` | 30/ساعة | 429 |
| OTP verify | `otp:verify:{hmac(phone)}:{ip_hash}` | 10/15د | 429 |
| | `otp_codes.attempts` | 5 للرمز ثم إبطال | 422 `OTP_ATTEMPTS_EXCEEDED` |
| Contact reveal | `contact:user:{id}` + DB count `contact_events` | 30/24س (متجددة) | 429 `CONTACT_RATE_LIMITED` |
| | `contact:ip:{ip_hash}` (ثانوي) | 90/يوم | 429 (اختياري OD-01) |
| Report submit | `report:user:{id}` + DB count `reports` | 10/24س | 429 `REPORT_RATE_LIMITED` |
| | فريد `(listing, reporter)` | 1/إعلان | 409 `REPORT_DUPLICATE` |
| Delete account OTP | `account:delete:{user_id}` | 3/ساعة، 1/60ث | 429 |
| رفع الصور | `images:upload:{user_id}` | 20/دقيقة | 429 `RATE_LIMITED` |
| General guest | `api:ip:{ip_hash}` | 60/دقيقة | 429 |
| General auth | `api:user:{id}` | 120/دقيقة | 429 |
| Lookups/config | `lookups:ip:{ip_hash}` | 240/دقيقة | 429 |
| Events batch | `events:{user\|ip}` | 60/دقيقة | 429 |
| Admin login | `admin:login:{email\|ip}` | 5/دقيقة | 429 (صفحة ويب) |

- التنفيذ: `RateLimiter::for()` في `AppServiceProvider` + `ThrottleRequests`؛ الحدود اليومية الحساسة تُفحص أيضاً من DB (count) لضمان السلوك الصحيح بعد إعادة تشغيل Redis.
- استجابة 429 موحّدة + `Retry-After` + ترويسات `X-RateLimit-Limit`/`X-RateLimit-Remaining` حيث ينطبق.
- الحدود تُقرأ من `settings` حيث يلزم (30/10/3/حد الصور) مع قيم افتراضية ثابتة في `config` إن غاب المفتاح.

### 3.6 دورة حياة الإعلان عبر API (قواعد التعديل)

- `POST /my/listings` ينشئ Draft بحقول جزئية.
- `PATCH` في `draft`: تعديل حر؛ لا يغيّر الحالة.
- `PATCH` في `rejected`: تعديل حر ثم `submit` (يرجع إلى `pending`).
- `PATCH` في `pending`: يسمح بالتعديل لكن يزيد `content_version`؛ قرار المشرف من نسخة قديمة → 409 `CONTENT_VERSION_CONFLICT`. [OD-19: الافتراضي السماح مع إصدار المحتوى].
- `PATCH` في `published`: إذا تضمّن أي **حقل محتوى قابل للمراجعة** → يتحول تلقائياً إلى `pending` (history: `published → pending`, reason `edit_requires_review`) ويختفي من القوائم العامة حتى الموافقة. الحقول القابلة للمراجعة: `title`, `description`, `price`, `brand_id`, `model_id`, `year`, `mileage`, حقول المواصفات (`color/body/fuel/transmission/condition`), `governorate_id`, `area_id`، وإضافة/حذف/إعادة ترتيب/تغيير الصورة الرئيسية. [قرار مبدئي: كل ما هو عام = قابل للمراجعة].
- `PATCH` في `sold|expired|deleted`: 409 `INVALID_STATUS_TRANSITION` (استثناء: `expired` يُجدَّد أولاً عبر `/renew`).
- `submit` يتحقق من: الحقول الإلزامية (`brand/model/gov/area/year/price/mileage/title/description/color/body/fuel/transmission/condition`)، تطابق سنة الموديل إن حُدد، 5–15 صورة `ready` (لا pending/failed)، وجود صورة رئيسية واحدة. الفشل → 422 `VALIDATION_FAILED` مع `fields`.
- **لا يوجد Endpoint للنشر المباشر**؛ النشر فقط عبر إجراء المشرف في اللوحة. اختبار آلي يضمن عدم وجود مسار يضبط `status=published` من API المالك/العامة.
- عند الموافقة: `pending → published`؛ `published_at = coalesce(published_at, now())` (لا bump عند تعديل)، `first_published_at = coalesce(first_published_at, now())`، `expires_at = now() + listing_ttl_days` إن كانت فارغة/منتهية، وإلا تُحترم الحالية.
- عند الرفض: `pending → rejected` مع `rejection_reason_code` إلزامي من القاموس، و`moderation_note` ≤ 500 حرف؛ إشعار للمالك (Push+In-App+SMS اختياري).
- `sold`: `published → sold` (سجل `sold_at`، يختفي من البحث).
- `expired`: Scheduler يحوّل المنشور المنتهي فقط؛ التجديد يعيد للمراجعة.

### 3.7 عقد الاستجابة للإعلان (أمثلة)

**ListingCardResource:**
```json
{
  "id": "01JEXAMPL0LISTING0000000001",
  "title": "تويوتا كورولا 2020 بحالة ممتازة",
  "price": 850000,
  "currency": "EGP",
  "year": 2020,
  "mileage": 60000,
  "brand": {"id": 1, "name_ar": "تويوتا", "name_en": "Toyota"},
  "model": {"id": 12, "name_ar": "كورولا", "name_en": "Corolla"},
  "governorate": {"id": 1, "name_ar": "القاهرة"},
  "area": {"id": 5, "name_ar": "المعادي"},
  "primary_image": {
    "thumb": "https://cdn.example.com/listings/.../thumb.webp",
    "medium": "https://cdn.example.com/listings/.../medium.webp"
  },
  "is_favourited": false,
  "published_at": "2026-12-20T12:00:00Z"
}
```

**ListingDetailResource** يضيف `description`, `images[]` (large/medium/thumb + `is_primary`), المواصفات بالأسماء، `seller` (`display_name`, `member_since` — لا هاتف/بريد)، `views_count`, `favourites_count`. **لا يحتوي أبداً** `phone`, `plate_number`, `vin`, `user_id` داخلي.

### 3.8 اختبارات الـ API الإلزامية

- لكل Endpoint: Feature test للنجاح + 401 + 403/404 (Ownership) + 422 (تحقق) + 429 عند الحدود (مع `Carbon::setTestNow`/`travel`).
- اختبار قواعد الحالة: كل انتقال ممنوع → 409 وبدون تغيير history.
- اختبار عدم تسريب PII: الاستجابات لا تحتوي هاتف/لوحة/VIN عامة/مالك؛ وتشفير الحقول في DB (المخزَّن ليس النص الصريح).
- اختبار التبعيات: `area_id` لا يتبع `governorate_id` → 422؛ إدخال مباشر عبر DB → FK exception (MySQL integration test).
- اختبارات الحدود: 30 contact ثم 429؛ 10 report ثم 429؛ 3 بلاغات → suspended + history system + إشعار.
- اختبار الحذف: بعد `DELETE /auth/account` كل الحقول/العلاقات كما في 3.4، والتوكن القديم 401.
- اختبار OTP: الانتهاء، إعادة الاستخدام، 5 محاولات، إبطال القديم، عدم وجود كود صريح في DB/اللوج.

---

## 4. لوحة التحكم (Admin Dashboard — Laravel Blade)

### 4.1 التقنيات والاتفاقيات

- **Blade Server-rendered** + Vite/Tailwind (موجود) + JS بسيط؛ لا SPA، لا Filament.
- Layout: `<html lang="ar" dir="rtl" class="dark">` مع تبديل Light/Dark محفوظ في `localStorage` (الافتراضي Dark) و`color-scheme`؛ خط عربي محلي/مع fallback نظام (لا CDN خارجي يخالف CSP).
- مسارات تحت `/admin` (prefix `admin.`)، Guard `admin`، Middleware: `auth:admin`, `admin.active`, `role:...` (أو `can:`)، CSRF في كل النماذج، Session driver Redis في الإنتاج، `SameSite=Lax; Secure; HttpOnly`.
- صفحة الدخول: email/password، Rate limit، رسائل عامة، إعادة توجيه للـ intended؛ لا تسجيل عام؛ إنشاء المشرفين عبر `php artisan admin:create`.
- CSRF + Blade escaping (`{{ }}`) افتراضياً؛ `{!! !!}` ممنوع على مدخلات المستخدم؛ CSP صارمة للوحة (بدون inline scripts).
- Pagination/Filters في كل الجداول عبر Query String؛ الحفاظ على الحالة في الروابط؛ تصدير CSV عند الحاجة.
- كل Action إداري يُنفَّذ عبر Domain Action (ليس تعديل Model مباشر) لتسجيل `listing_status_history` و`admin_audit_logs` بشكل موحد.

### 4.2 RBAC: مصفوفة الأدوار

| الصلاحية / الشاشة | `moderator` | `super_admin` |
|---|---|---|
| الدخول للوحة | نعم | نعم |
| النظرة العامة (الإحصائيات) | نعم | نعم |
| مراجعة الإعلانات (Pending): عرض، موافقة، رفض | نعم | نعم |
| كل الإعلانات: عرض، تعليق (suspended)، استعادة، حذف | نعم (مع سبب) | نعم |
| كشف لوحة/VIN كاملة | لا (مقنّع) | نعم (مع Audit) |
| كشف هاتف المستخدم كاملاً | لا (مقنّع) | نعم (مع Audit) |
| طوابير البلاغات: مراجعة، تجاهل، اتخاذ إجراء | نعم | نعم |
| إدارة المستخدمين: عرض، تعليق/تنشيط | نعم (هاتف مقنّع) | نعم (كامل + Audit) |
| إدارة الكتالوج (محافظات/مناطق/ماركات/موديلات/خيارات) | نعم | نعم |
| استيراد/تصدير CSV | لا | نعم |
| الإعدادات (Settings) | قراءة فقط | نعم |
| Feature Flags | قراءة فقط (مع تنبيه) | نعم (مع Audit) |
| سجل التدقيق (Audit Logs) | لا | نعم (قراءة/تصدير) |
| إدارة المشرفين (إنشاء/تعطيل/تغيير دور) | لا | نعم |
| كشف أسرار/مفاتيح/إعدادات البريد | لا | لا |

التنفيذ: `AdminRole` Enum + `Gate::before` لـ super_admin + Policies صريحة لكل كيان/إجراء + Middleware `role:` على المجموعات. اختبارات Feature لكل خلية (على الأقل: moderator يحصل على 403 في الإعدادات/المشرفين/الاستيراد/سجل التدقيق/كشف PII).

### 4.3 الشاشات

| # | الشاشة | Route | المحتوى والإجراءات | Audit |
|---|---|---|---|---|
| 1 | تسجيل الدخول | `GET/POST /admin/login` | Email/password، rate limit، remember me اختياري | `admin.login`, `admin.login_failed` |
| 2 | النظرة العامة | `GET /admin` | بطاقات: إعلانات بانتظار المراجعة، بلاغات مفتوحة، منشورة/مباعة/منتهية، مستخدمون جدد (7/30 يوم)، صور قيد المعالجة/فاشلة، استيرادات جارية؛ آخر النشاطات | — |
| 3 | طابور المراجعة | `GET /admin/listings?status=pending` | الأقدم إرسالاً أولاً؛ فلاتر (محافظة، ماركة، تاريخ الإرسال، وجود بلاغات)؛ عمود: الصورة الرئيسية، الماركة/الموديل/السنة، السعر، البائع (هاتف مقنّع)، `submitted_at`، حالة الصور | — |
| 4 | تفاصيل المراجعة | `GET /admin/listings/{listing}` | كل الحقول والصور (Lightbox)، تاريخ الحالة، البلاغات المرتبطة، نسخة المحتوى `content_version` (hidden)، لوحة/VIN مقنّعة. أزرار: **موافقة** / **رفض** (سبب إلزامي من القاموس + ملاحظة) / تعليق | `listing.approved`, `listing.rejected` |
| 5 | كل الإعلانات | `GET /admin/listings` (كل الحالات) | فلاتر (status, gov, brand, user, date, reports)؛ إجراءات: تعليق مع سبب، استعادة، حذف إداري؛ عرض التاريخ | `listing.suspended`, `listing.restored`, `listing.deleted` |
| 6 | البلاغات | `GET /admin/reports?status=open` و`GET /admin/reports/{listing}` | مجمّعة حسب الإعلان؛ عدد البلاغات ومستخدميها (مقنّعين)، أسباب/وصف؛ إجراء: تجاهل بلاغ (dismiss) / اتخاذ إجراء (actioned + تعليق أو رفض الإعلان) مع ملاحظة؛ إظهار علامة "مخفي تلقائياً (3 بلاغات)" | `report.dismissed`, `report.actioned` |
| 7 | المستخدمون | `GET /admin/users` و`GET /admin/users/{user}` | بحث بالهاتف/الاسم/المعرّف؛ الحالة، عدد الإعلانات/المفضلة، آخر نشاط؛ تعليق/تنشيط؛ عرض الإعلانات؛ الحسابات المحذوفة تظهر "مجهول" | `user.suspended`, `user.reactivated` |
| 8 | الكتالوج | `/admin/catalog/{governorates\|areas\|brands\|models\|options}` | CRUD، تفعيل/تعطيل، ترتيب، شعارات الماركات (رفع صورة)، منع حذف المرجع المستخدم (RESTRICT) وإظهار رسالة توجيه للتعطيل؛ كاش يُفرَّغ تلقائياً | `catalog.created/updated/deactivated` |
| 9 | الاستيراد/التصدير | `/admin/imports` | رفع CSV، اختيار النوع، قالب تحميل، حالة المعالجة، ملخص (total/created/updated/failed)، جدول أخطاء صفّاً بصف + تنزيل `errors.csv`؛ تصدير الحالي CSV | `catalog.imported`, `catalog.exported` |
| 10 | الإعدادات | `GET /admin/settings` (قراءة) و`PUT /admin/settings` (super_admin) | تعديل الحدود: contact 30، report 10، auto-hide 3، TTL الإعلان، حدود الصور/OTP، إعدادات إشعارات الرفض SMS؛ تحقق + تفريغ كاش + Audit قبل/بعد؛ توضيح أن حد المراجعة الإلزامية غير قابل للتعطيل | `setting.updated` |
| 11 | Feature Flags | `GET /admin/feature-flags` و`PUT /admin/feature-flags/{key}` | عرض `spare_parts_enabled=false` مع وصف "المرحلة 2 — غير متاحة"؛ للمشرف العام تبديل مع تحذير + Audit؛ لا يظهر أي رابط/قائمة للإعلانات في الواجهة | `feature_flag.updated` |
| 12 | سجل التدقيق | `GET /admin/audit-logs` (super_admin) | فلاتر (admin, action, entity_type, entity_id, date)؛ عرض before/after كـ Diff مقروء؛ تصدير CSV؛ غير قابل للتعديل/الحذف | — |
| 13 | المشرفون | `/admin/admins` (super_admin) | إنشاء مشرف (اسم/بريد/دور/كلمة مرور عشوائية أو إدخال)، تعطيل/تنشيط، تغيير الدور (مع منع تعطيل آخر super_admin) | `admin.created/disabled/role_changed` |

> القسم 9.3 من BRD قد يحتوي شاشات إضافية (مثل Broadcast Notifications أو Saved Searches)؛ تُضاف بنفس النمط وتُسجَّل في نفس جدول RBAC عند توفر النص. لا تُضاف شاشات Spare Parts الآن.

### 4.4 دورة حياة الإعلان (Listing Lifecycle)

#### جدول الانتقالات المسموحة

| من | إلى | المُنفّذ | الشرط / الملاحظات |
|---|---|---|---|
| — | `draft` | Owner (`POST /my/listings`) | إنشاء مسودة؛ history `null → draft` |
| `draft` | `pending` | Owner (`/submit`) | اكتمال الحقول + 5–15 صورة ready |
| `draft` | `deleted` | Owner / Admin | |
| `pending` | `published` | Moderator/Super Admin (Approve) | `content_version` مطابق؛ الصور ready؛ history; إشعار للمالك |
| `pending` | `rejected` | Moderator/Super Admin (Reject) | `rejection_reason_code` إلزامي؛ إشعار + SMS اختياري |
| `pending` | `draft` | Owner (`/withdraw`) | سحب قبل المراجعة |
| `pending` | `deleted` | Owner / Admin | |
| `published` | `pending` | Owner (تعديل محتوى/صور) | `edit_requires_review`؛ يختفي من العام |
| `published` | `suspended` | Admin (سبب) أو System (3 بلاغات) | `auto_suspended_at` عند النظام؛ إشعار للمالك |
| `published` | `sold` | Owner (`/sold`) | `sold_at` |
| `published` | `expired` | Scheduler | `expires_at <= now()` |
| `published` | `deleted` | Owner / Admin | |
| `rejected` | `pending` | Owner (تعديل + `/submit`) | مراجعة جديدة |
| `rejected` | `deleted` | Owner / Admin | |
| `suspended` | `published` | Moderator/Super Admin (Restore) | استعادة بعد المراجعة (تُكتب history) |
| `suspended` | `rejected` | Moderator/Super Admin | للإعلانات التي ثبت مخالفتها |
| `suspended` | `deleted` | Owner / Admin | |
| `sold` | `deleted` | Owner / Admin | لا رجوع إلى published؛ إعادة الإعلان = إنشاء جديد |
| `expired` | `pending` | Owner (`/renew`) | تجديد → مراجعة (OD-05) |
| `expired` | `deleted` | Owner / Admin | |
| `deleted` | — | — | نهائي للمستخدم |

- أي انتقال غير مدرج → `InvalidStatusTransitionException` → 409 `INVALID_STATUS_TRANSITION` (API) أو رسالة فلاش + 409/redirect (لوحة) مع عدم تغيير أي شيء.
- التنفيذ: Enum `ListingTransition` بدوال `canTransitionTo`، و`ListingWorkflow::transition(Listing $listing, ListingStatus $to, Actor $actor, ?string $reasonCode, array $meta)`:
  1. `DB::transaction`، إعادة جلب `Listing::whereKey(...)->lockForUpdate()->firstOrFail()`.
  2. التحقق من الانتقال + الصلاحية (Policy).
  3. تطبيق تحديثات الحالة/التواريخ/العدّادات.
  4. `listing_status_history` (from, to, actor_type/actor_id, reason_code, note, metadata مثل `content_version`, `reports_count`).
  5. إطلاق Domain Event بعد commit → إشعارات + Analytics.
- **`listing_status_history` هو السجل الرسمي** لكل تغيير، ويظهر في تفاصيل المراجعة/الإدارة. كل تغيير من اللوحة يُسجَّل أيضاً في `admin_audit_logs` (with before/after).

#### التعديل وإعادة المراجعة

- **الحقول القابلة للمراجعة (`ReviewableField`):** `title`, `description`, `price`, `brand_id`, `model_id`, `year`, `mileage`, `color_id`, `body_type_id`, `fuel_type_id`, `transmission_id`, `condition_id`, `governorate_id`, `area_id` + أي تغيير في الصور (إضافة، حذف، إعادة ترتيب، تغييرprimary).
- أي `PATCH` أو عملية صور على إعلان `published` يغيّر حقلاً قابلاً للمراجعة → في نفس الـ Transaction: `status = pending`, `submitted_at = now()`, `content_version++`, history `published → pending` (`edit_requires_review`)، Event (يرفع من القوائم/البحث فوراً لأن status != published). لا يُعاد `published_at` (منع bump عند الموافقة).
- **التزامن (Optimistic Lock):** صفحة المراجعة تحمل `content_version` مخفياً؛ `ApproveListingAction`/`RejectListingAction` تقارن النسخة تحت `lockForUpdate`؛ عند الاختلاف → 409 `CONTENT_VERSION_CONFLICT` مع رسالة "تم تعديل الإعلان من المالك؛ أعد تحميل الصفحة" ولا يُطبَّق القرار. تعديل المالك على `pending` مسموح (يزيد النسخة)، وعلى `draft/rejected` مسموح.
- **الإخفاء التلقائي:** في `SubmitReportAction`: Transaction + `lockForUpdate` على الإعلان → إنشاء البلاغ → `reports_count` = COUNT(open, reporter مختلف) → إذا `>= 3` و`status='published'` → `ListingWorkflow::transition(published → suspended, actor=system, reason=auto_report_threshold, metadata={reports_count:3})` + `auto_suspended_at=now()` + إشعار للمالك. البلاغات اللاحقة تُسجَّل لكن دون تكرار الانتقال (idempotent). تجاهل البلاغات (dismiss) لا يعيد النشر تلقائياً؛ المشرف يعيد النشر يدوياً بعد المراجعة.
- **انتهاء الصلاحية:** `expires_at` على الموافقة الأولى = `now()+ttl_days`؛ عند الموافقة على تعديل لإعلان كانت صلاحيته منتهية أثناء pending = `now()+ttl_days`؛ وإلا تبقى القيمة الحالية. `listings:expire` لا يمس `pending/suspended`؛ `expired` يظهر للمالك مع زر تجديد.

### 4.5 استيراد/تصدير CSV

- **المدخلات:** 4 أنواع: `governorates`, `areas`, `brands`, `models` (ويمكن إضافة `options` لاحقاً بنفس الآلية).
- **القوالب (UTF-8 مع BOM لأجل Excel العربي):**
  - `governorates.csv`: `name_ar,name_en,slug,is_active,sort_order`
  - `areas.csv`: `governorate_slug,name_ar,name_en,is_active,sort_order` (المفتاح الفريد: `(governorate_slug, normalized(name_ar))`؛ المحافظة موجودة مسبقاً وإلا خطأ صف)
  - `brands.csv`: `name_ar,name_en,slug,aliases,is_popular,is_active,sort_order` (`aliases` مفصولة بـ `|`)
  - `models.csv`: `brand_slug,name_ar,name_en,slug,aliases,year_start,year_end,is_active,sort_order`
- **التحقق لكل صف:** الحقول المطلوبة، طول/نوع، slug regex، `is_active`/`is_popular` Boolean، `year_start<=year_end`، وجود مرجع الأب (governorate/brand)، التكرار داخل الملف (نفس `name_key`/slug) وفي DB. القاعدة: **كل صف مستقل**؛ الصفوف الصحيحة تُطبَّق والخطأ يُسجَّل دون إسقاط الملف كله (Status: `completed_with_errors`). إن فشل القالب/الترويسة أو الملف غير قابل للقراءة → `failed` ورسالة عامة.
- **المعالجة:** رفع الملف إلى private disk → إنشاء `catalog_imports` (`pending`) → إرسال `ProcessCatalogImportJob` (queue `default`) → streaming عبر `league/csv` (بدون تحميل كامل في الذاكرة) → معالجة على دفعات 500 داخل Transaction لكل دفعة → `updateOrCreate` بمفاتيح فريدة (Idempotent) → تحديث العدّادات في `catalog_imports` دورياً → تسجيل الأخطاء في `catalog_import_errors` (row_number, column_name, error_code, message عربي, raw_data) وكتابة `error_file_path` CSV للتنزيل → `CatalogChanged` (تفريغ كاش + إعادة فهرسة search_text للموديلات/الماركات المتأثرة عبر Job مجمّع).
- **التقرير:** شاشة Import تُظهر الحالة والتقدم (polling بسيط أو تحديث الصفحة) + جدول أخطاء صفحةً بصفحة + زر تنزيل CSV. حد الملف: 10MB / 50,000 صف [OD-11]؛ تجاوزه → 422 برسالة.
- **التصدير:** Streamed download (`Content-Type: text/csv; charset=UTF-8` + BOM) لكل كتالوج/فلاتر؛ حماية CSV Injection: أي خلية تبدأ بـ `= + - @` تُسبق بعلامة `'`؛ لا PII في التصدير (الكتالوجات فقط).
- **الصلاحية:** `super_admin` فقط؛ كل عملية تُسجَّل في `admin_audit_logs` (import_id، filename، counts).

### 4.6 سجل التدقيق (Audit)

- يُكتب عبر `AuditLogger::log(action, entity, before, after, metadata)` داخل نفس Transaction للإجراء الإداري (إن رجع الإجراء للخلف لا يبقى Audit يتيم).
- أحداث إلزامية: تسجيل/فشل دخول المشرف، قرارات المراجعة (approve/reject/suspend/restore/delete)، معالجة البلاغات، تعديل المستخدمين، CRUD الكتالوج، الاستيراد/التصدير، تعديل الإعدادات/Feature Flags، إدارة المشرفين، كشف PII الحساس (هاتف/لوحة/VIN).
- لا يُسجَّل: كلمات المرور، OTP، التوكنات، محتوى الملفات، أسرار `.env`.
- شاشة العرض: Diff (before/after) مع تمييز القيم الحساسة (تُخزَّن مقنّعة/مشفّرة ولا تُعرض إلا للمشرف العام عند الحاجة عبر إجراء منفصل مُدقَّق)؛ غير قابل للحذف من الواجهة أو API.

### 4.7 الإعدادات وFeature Flags

- `SettingsService` يقرأ القيم مع Cache (`settings.all`)، والقيم الافتراضية من `config/listings.php` إن غاب المفتاح.
- `PUT /admin/settings` (super_admin): تحقق بالأرقام المنطقية (مثلاً 5 ≤ images_min ≤ images_max، 30 > auto_hide_threshold >= 1)، حفظ، تفريغ الكاش، Audit قبل/بعد.
- **`spare_parts_enabled`:** يظهر للقراءة للجميع في شاشة Feature Flags كـ "المرحلة 2 — غير متاحة"؛ للمشرف العام إمكانية التبديل مع تحذير أن الكود غير موجود، وتبقى القيمة الافتراضية `false`؛ لا تعرضه اللوحة كرابط/قائمة تنقل. اختبارات: `FeatureFlag::enabled('spare_parts_enabled') === false` في البذر، و`/app/config` يعيد false، ولا يوجد `route` يحتوي `spare-parts` في `route:list`.

---

## 5. خط أنابيب الصور والإشعارات والقياس

### 5.1 خط أنابيب الصور (Media Pipeline)

#### الاستقبال والتحقق (متزامن، خفيف)

1. `POST /my/listings/{listing}/images` (Owner + حالة تسمح بالتعديل + throttle 20/دقيقة).
2. فحوصات مبكرة:
   - الإعلان غير `deleted`؛ العدد الحالي (غير المحذوف) < 15 → وإلا 422 `IMAGE_LIMIT_EXCEEDED` (مع `lockForUpdate` على الإعلان لتجنب race).
   - `UploadedFile::isValid()`، الحجم ≤ 10MB (10240KB) → 413/422 `IMAGE_TOO_LARGE` (لا نعتمد على امتداد الملف).
   - **MIME الحقيقي** عبر `finfo` (و`getimagesize`/فك ترميز فعلي): يُسمح فقط `image/jpeg`, `image/png`, `image/webp` (raster)؛ رفض GIF/SVG/HEIC/PDF/تنفيذيات → 415 `IMAGE_INVALID_TYPE` (HEIC فجوة BRD محتملة، OD-08، حتى مراجعة النص الأصلي).
   - أبعاد قصوى 8000×8000 وحد بكسلات 40MP → رفض مبكر بـ 422 (منع decompression bombs) + سياسة ImageMagick `policy.xml`.
3. حفظ مؤقت على private disk (`s3` bucket خاص أو path `tmp/listings/{listing_ulid}/{uuid}`)، إنشاء صف `listing_images` بـ `processing_status=pending`, `sort_order` التالي، `is_primary=0`, `content_version` لا يزال دون تغيير حتى تصبح الصورة ready (أو يُحسب التغيير عند الإضافة الفعلية — نعتبر الإضافة reviewable من لحظة إنشاء الصف إن كان posted; الصورة pending لا تُرسل للعام).
4. `dispatch(ProcessListingImageJob::class)->onQueue('media')` بعد commit.
5. الاستجابة 202: `{ id (public_id), processing_status: "pending" }`. الجوال يستطلع حالة الإعلان (أو يعرض placeholder)؛ إشعار "الصورة جاهزة" غير ضروري في 1أ.

#### المعالجة (Queue Job — `ProcessListingImageJob`)

- Job idempotent: إن كانت الحالة `ready` ينتهي فوراً؛ إن كانت `processing` منذ قريب يتخطى؛ وإلا يضع `processing` (CAS).
- تنزيل الملف المؤقت إلى مسار محلي معزول.
- **Imagick:**
  1. قراءة EXIF Orientation و`autoOrient()` (تدوير فعلي) **قبل** إزالة البيانات.
  2. إزالة كل metadata/EXIF/ICC غير ضرورية (GPS, make/model/date/software)؛ `stripImage()` + إعادة الترميز؛ لا نسخ للأصل مع بياناته.
  3. قص/تحجيم تناسبي (بدون upscale) إلى:
     - `large`: أطول ضلع 1600px — WebP جودة 80
     - `medium`: أطول ضلع 800px — WebP جودة 78
     - `thumb`: أطول ضلع 320px — WebP جودة 75
     (القيم في `config/media.php`، قابلة للتعديل دون تغيير الكود.)
  4. التحقق أن الناتج WebP صالح (`getimagesize`) وليس فارغاً؛ لا نواتج بأبعاد 0.
- رفع النواتج إلى bucket العام بمسار `listings/{listing_ulid}/{image_ulid}/{variant}.webp` مع `Cache-Control: public, max-age=31536000, immutable` و`Content-Type: image/webp`.
- تحديث الصف: `processing_status=ready`, `variants`, `mime`, `size_bytes`, `width`, `height`, `processed_at`; حذف المؤقت (`original_path=null` + حذف الكائن الخاص).
- **الصورة الرئيسية:** بعد أول صورة تصبح ready، إن لم تكن هناك صورة رئيسية ready → تعيينها primary (داخل Transaction مع `lockForUpdate` على الإعلان؛ احترام UNIQUE `primary_key`).
- عند الفشل: `processing_status=failed`, `failure_code` (مثل `decode_failed`, `upload_failed`), تسجيل الاستثناء في اللوج، لا تفاصيل للمستخدم؛ السماح بحذف الصورة أو retry؛ Job `tries=3`, `backoff=10,30,60`, `timeout=120`, `failOnTimeout=true`.
- **إعادة الترميز هي خط الدفاع الأول** ضد polyglot/payloads المضمّنة في الصور؛ لا تُقدَّم نسخة أصلية أبداً.

#### إعادة الترتيب والرئيسية والحذف

- `PATCH .../images/reorder`: Transaction + `lockForUpdate` على الإعلان؛ تتحقق أن `image_ids` تطابق كل الصور غير المحذوفة للإعلان (لا نقص/زيادة/غريب → 422)؛ تُحدَّث `sort_order` بالتسلسل 0..N-1. إذا كان الإعلان `published` → `content_version++` + `published → pending` (`edit_requires_review`). (لا UNIQUE على sort_order لتفادي تعقيد التبديل.)
- `PUT .../primary`: الصورة يجب أن تكون ready؛ Transaction: `primary_key` للقديمة تُصفَّر (is_primary=0) ثم الجديدة is_primary=1؛ primary إلزامي عند submit؛ عند `published` → إعادة مراجعة.
- `DELETE .../images/{image}`: Soft delete للصف + decrement/إعادة حساب ترتيب الباقي؛ إن كانت primary تُعيَّن أول صورة ready تلقائياً (أو null)؛ حذف ملفات S3 بعد commit عبر `DeleteListingImageJob` (مع تجاهل عدم الوجود)؛ عند `published` → إعادة مراجعة؛ الحد الأدنى 5 يُفحص عند submit فقط (يمكن الحذف في draft ثم إضافة بديل).
- `POST .../retry`: يعيد إرسال Job لصورة failed (لا يزيد العدد).
- **تنظيف:** `media:cleanup-orphans` يومياً: صور soft-deleted منذ > 7 أيام → حذف ملفات + hard delete؛ ملفات `tmp/` بلا صف → حذف؛ jobs عالقة `processing` منذ > 30 دقيقة → إعادة جدولة أو failed.
- **الحدود النهائية:** 5 ≤ عدد الصور ready عند submit ≤ 15؛ عند `training`/`draft` يمكن 0..15؛ `failure_code` لا يكشف مساراً/استثناء.

#### اختبارات الصور

- Fixture JPEG مع GPS EXIF → بعد المعالجة: لا EXIF/GPS في أي ناتج WebP (`exiftool`/Imagick `getImageProfile` فارغ)، الاتجاه صحيح (صورة 90°).
- PNG/WebP صالحة → نواتج ثلاثة WebP بأبعاد متوقعة، بلا upscale.
- ملف تنفيذي بامتداد `.jpg` → 415 (MIME حقيقي)؛ SVG → رفض؛ 11MB → 413/422؛ 16 صورة → 422.
- Job idempotent (تشغيل مرتين لا ينتج نسخاً/أخطاء)؛ Race على الصورة الرئيسية (تسلسلي)؛ submit بـ 4 صور → 422؛ حذف صورة من published → pending + history.
- اختبار `policy.xml` (اختياري) برفض صورة ضخمة الأبعاد.

### 5.2 الإشعارات (المرحلة 1: Push + In-App + SMS اختياري للرفض)

#### القنوات والمعمارية

- **In-App (مضمون):** كتابة صف في `notifications` (Laravel DatabaseNotification) داخل نفس Transaction/بعد commit، ثم يُقرأ عبر `/notifications`. يظهر فوراً بعد إعادة جلب القائمة/العدّاد.
- **Push (FCM HTTP v1):** `SendPushJob` على قائمة `notifications` لكل أجهزة المستخدم النشطة (`device_tokens.is_active=1`)؛ يستخدم `PushSender` interface → `FcmPushSender` (Service Account JSON خارج المستودع عبر secret/volume). يحذف/يعطّل التوكن عند أخطاء `UNREGISTERED`/`INVALID_ARGUMENT`؛ لا يفشل العملية الأصلية إذا فشل Push؛ يسجّل `notification_deliveries`.
- **SMS (اختياري للرفض):** `SendSmsJob` عبر `SmsSender` interface (مزود الإنتاج يحدد لاحقاً — OD-02)؛ يُرسل فقط عند `sms_rejection_enabled=true` في `settings` (افتراضي: مفعّل إذا توفر مزود، وإلا `skipped` مع سبب `provider_not_configured`) وللمستخدم الذي ما زال `active`؛ يُسجَّل `delivery` (provider_message_id, attempts)؛ Idempotency key = `notification_id` لمنع الإرسال المزدوج عند retry.
- **السلوك عند الفشل:** In-App ينجح دائماً أولاً؛ Push/SMS best-effort مع retries محدودة (3 محاولات، backoff 10/60/300ث)؛ الفشل النهائي يُسجَّل ولا يُعاد إرسال الإشعار من الأساس.
- **تفضيلات:** `push_enabled=false` → Push `skipped` (In-App يبقى)؛ SMS transactional للرفض لا يتأثر بـ push_enabled لكن يُحترم إن كان للمستخدم خيار opt-out مستقبلاً [OD-07].
- **تسجيل الأجهزة:** upsert على `token` الفريد؛ عند تغيير المستخدم يُعاد الإسناد؛ عند Logout يُعطَّل token الجهاز (اختياري حسب body)؛ `DELETE /devices/{device}` يمنع الإشعارات لذلك الجهاز.

#### مصفوفة الإشعارات (المرحلة 1)

| الحدث | المُستلم | In-App | Push | SMS | Deep link |
|---|---|---|---|---|---|
| `ListingApproved` | المالك | نعم | نعم | لا | `app://listings/{public_id}` |
| `ListingRejected` | المالك | نعم | نعم | **نعم (اختياري/مُهيأ)** مع سبب الرفض (نص الملحق ب) | `app://my-listings/{public_id}` |
| `ListingSuspended` (إداري أو تلقائي 3 بلاغات) | المالك | نعم | نعم | لا | `app://my-listings/{public_id}` |
| `ListingExpired` | المالك | نعم | نعم | لا | `app://my-listings/{public_id}` |
| `ListingExpiringSoon` (قبل 3 أيام — OD-06) | المالك | نعم | نعم | لا | `app://my-listings/{public_id}` |
| `ListingRestored` | المالك | نعم | نعم | لا | `app://listings/{public_id}` |
| `ListingSold` | — | لا (إجراء المالك نفسه) | لا | لا | — |
| `ReportActioned` للمُبلّغ (اختياري 1ب) | المُبلّغ | نعم | لا | لا | `app://listings/{public_id}` |

- لا إشعار للمستخدم عن إجراءاته الذاتية.
- نص الإشعارات من `lang/ar/notifications.php` (الملحق ب) مع متغيرات (ماركة/موديل/سنة/سبب الرفض). عنوان ≤ 60 حرفاً، نص ≤ 180 حرفاً للـ Push.
- قائمة/عدّاد الإشعارات عبر API: `GET /notifications` (الافتراضي كل الإشعارات مرتبة تنازلياً، `unread=1` للغير مقروء)، `unread-count`، `read`، `read-all`.
- **الاختبارات:** إشعار الموافقة/الرفض يُكتب مرة واحدة؛ Push job idempotent؛ فشل FCM لا يكسر الـ action؛ توكن غير صالح يُعطَّل؛ `push_enabled=0`؛ SMS يرسل مرة واحدة فقط مع retry؛ لا إشعار لمستخدم محذوف/موقوف (SMS/Push skipped).

### 5.3 تتبع الأحداث والتحليلات (أحداث القسم 10.7)

- الجدول `analytics_events` (بدون PII خام)، والكتابة عبر `AnalyticsRecorder::record(event, userId?, listingId?, properties[], occurredAt?)` — داخل/بعد commit دون كسر العملية الأساسية (فشل التسجيل لا يفشل الطلب؛ يذهب للوج/طابور إن لزم).
- **أحداث الخادم (مصدر الحقيقة):**

| الحدث | مكان التسجيل | خصائص مقترحة |
|---|---|---|
| `user_otp_requested` | OTP request | `purpose` (بدون هاتف) |
| `user_registered` | Verify (مستخدم جديد) | — |
| `user_logged_in` | Verify | — |
| `search_performed` | `GET /listings` عند وجود `q`/فلاتر | `q_normalized`? (نعم للحصر التشغيلي، بدون PII), `filters_count`, `result_count`, `sort` |
| `listing_viewed` | `GET /listings/{id}` (dedupe يومي لكل viewer) | `source` (اختياري) |
| `listing_favourited` / `listing_unfavourited` | Favourite endpoints | — |
| `listing_contact_revealed` | Contact endpoint | `channel` (`phone`/`whatsapp`) |
| `listing_report_submitted` | Reports endpoint | `reason_code` |
| `listing_draft_created` | Create draft | — |
| `listing_submitted` | Submit | `images_count` |
| `listing_approved` / `listing_rejected` | Moderation actions | `review_duration_seconds` (من submitted_at), `reason_code` عند الرفض |
| `listing_suspended` / `listing_restored` | Admin/System | `reason_code`, `auto` |
| `listing_sold` / `listing_expired` / `listing_renewed` | Actions/Scheduler | — |
| `listing_contact_reveal_limit_hit` | Rate limiter | — |
| `notification_opened` | (اختياري من العميل) | `category` |
| `app_config_fetched` | Config endpoint (اختياري) | `app_version` |

- **أحداث العميل (اختيارية، 1ب):** `POST /events` batch JSON `[{name, occurred_at, properties, anonymous_id?}]` ≤ 100 حدث/طلب؛ تحقق من قائمة بيضاء لأسماء الأحداث وخصائص مسموحة (بدون PII)، rate limit 60/دقيقة، تخزين `anonymous_id` كـ hash. لا يُقبل أي حدث يحمل هاتف/OTP/لوحة/VIN.
- **الاحتفاظ:** 12 شهراً (OD-14) ثم أرشفة/حذف عبر أمر مجدول؛ تجميعات يومية اختيارية (جدول `daily_metrics` أو Cache محسوب) لبطاقات اللوحة.
- **اللوحة:** تعتمد على استعلامات `analytics_events` المجمّعة + العدّادات المباشرة في "النظرة العامة"؛ لا حاجة لمزود خارجي في المرحلة 1.
- **الاختبارات:** فشل التسجيل لا يفشل الطلب؛ لا PII في `properties`؛ dedupe المشاهدات يعمل؛ حدود `POST /events` تُطبق.

---

## 6. خارطة طريق التنفيذ (Phased Delivery) وMigrations وDoD

### 6.1 نظرة عامة على المراحل

| المرحلة | الهدف | المخرجات الرئيسية | معيار الخروج (Exit Criteria) |
|---|---|---|---|
| **Phase 0** | الأساس والبيئة | Docker كامل (MySQL/Redis/Queue/Scheduler/MinIO)، Laravel Modular، Sanctum/S3/CSV/Imagick، Exception/Response موحّد، CI على MySQL، إعداد `ngram_token_size=2` | `docker compose up` يقلع كل الخدمات healthy؛ `php artisan test` على MySQL ينجح؛ `/up` و`/api/v1/health` يعملان؛ الحزم مثبتة؛ OpenAPI skeleton |
| **Phase 1أ** | الحساب + الكتالوج + الإعلان + المراجعة + الصور | OTP/Sanctum، Lookups/Geo/Brands/Models + Seeders، Listings Draft→Submit→Approve/Reject + History + Expiry، Image pipeline كامل، Dashboard (Login/RTL/Dark + Review Queue + Detail)، Audit | مستخدم يسجل OTP، ينشئ Draft، يرفع 5 صور WebP، يرسل للمراجعة، والمشرف يوافق → يظهر منشوراً في التفاصيل؛ الرفض يظهر للمالك؛ لا مسار نشر بدون مراجعة (اختبار)؛ كل الصور بلا EXIF/GPS |
| **Phase 1ب** | الاكتشاف والتفاعل والإشعارات والقياس | بحث FULLTEXT/فلاتر/ترتيب + NFR baseline، مفضلة، كشف الرقم 30/يوم، بلاغات 10/يوم + إخفاء تلقائي 3، إشعارات In-App/Push/SMS رفض، Analytics 10.7، حذف الحساب + إخفاء الهوية، شاشات المستخدمين/البلاغات/الإعلانات في اللوحة | Guest يتصفح ويبحث بدون حساب؛ الحدود تعمل 429؛ 3 بلاغات تخفي تلقائياً؛ الإشعارات تصل؛ الحذف يخفي الهوية؛ لا PII في أي استجابة |
| **Phase 1هـ** | التقسية وعمليات الإدارة وجاهزية الإطلاق | CRUD الكتالوج + CSV Import/Export بتقرير أخطاء صفّاً بصف، Settings/Feature Flags/Audit Logs/Admins، رؤوس الأمان/HTTPS/HSTS/CSP، اختبار حمل وNFR، Backups/Restore، UAT وقائمة الإطلاق | كل شاشات القسم 9.3 تعمل مع RBAC؛ CSV يعطي تقرير أخطاء صفّاً بصف؛ P95 < 300ms على 100k؛ اختبار استعادة النسخة ناجح؛ Spare parts غير ظاهرة؛ توقيع قائمة الإطلاق |
| **Phase 2** | قطع الغيار (مؤجل — ليس ضمن البناء الحالي) | تفعيل `spare_parts_enabled`، Routes/Controllers/Resources/APIs، CRUD تصنيفات، واجهة جوال، لوحة إدارة، اختبارات | لا يُبدأ إلا بقرار عمل منفصل؛ الجداول جاهزة فارغة |

> تسمية المراحل تتبع ما ورد في BRD: `0`، `1أ`، `1ب`، `1هـ`، `2` (لا تُعاد تسميتها في الـ Issues).

### 6.2 تفصيل المهام (جاهزة للتحويل إلى Issues)

#### Phase 0 — الأساس

| ID | المهمة | Definition of Done |
|---|---|---|
| P0-01 | تحديث `docker-compose.yml`: mysql 8.4, redis 7, queue worker, scheduler, minio/mailpit profiles, healthchecks, named volumes, `carsystem_net` + `shared_db_net` | `docker compose config` صالح؛ كل الخدمات healthy؛ `queue` و`scheduler` يعملان؛ MySQL يقبل اتصال app |
| P0-02 | تحديث `docker/php/Dockerfile` و`php.ini`/ImageMagick policy + Nginx (13m, security headers, X-Request-Id, TLS/HSTS template) | الإضافات موجودة (`php -m`)، رفع 11MB يُرفض على Nginx/App بشكل متسق، رؤوس الأمان تظهر |
| P0-03 | تثبيت Sanctum/S3/CSV/Imagick/Larastan/`kreait/laravel-firebase`؛ ضبط Redis للـ cache/queue/session وS3 disks (`s3` عام + `private`) | `.env.example` محدث؛ `config/database.php` mysql default؛ اختبارات تستخدم mysql/redis |
| P0-04 | هيكل `app/Domain` + `ApiResponse`/`ErrorCode`/Exception Renderer/RequestId/ForceJson + `lang/ar` أساسية + `docs/openapi.yaml` skeleton + `routes/api.php` | استجابة 401/404/422/429/500 بالشكل الموحّد؛ `X-Request-Id` في كل استجابة |
| P0-05 | CI (GitHub Actions أو ما يعادله): MySQL 8.4 + Redis services، `pint --test`, `phpstan`, `phpunit` على MySQL، `composer audit` | CI يمر على PR؛ `migrate:fresh` على MySQL؛ `ngram_token_size=2` مضبوط في خدمة CI |
| P0-06 | إعدادات MySQL (my.cnf) + سكربت نسخ احتياطي/استعادة + `Makefile`/composer scripts للأوامر القياسية | `scripts/backup.sh` و`restore.sh` يعملان تجربةً واحدة ويُوثَّقان |
| P0-07 | `admin:create` command + Guard `admin` skeleton + Vite/Tailwind RTL/Dark layout | `/admin/login` يعمل؛ إنشاء مشرف عبر الأمر؛ Dark/RTL ظاهر |

#### Phase 1أ — الحساب والكتالوج والإعلان والمراجعة والصور

| ID | المهمة | Definition of Done |
|---|---|---|
| P1A-01 | Migrations: users (OTP schema), admins, otp_codes, device_tokens, personal_access_tokens, governorates, areas, brands, car_models, lookups, listings (+ composite FKs + fulltext), listing_images, listing_status_history, admin_audit_logs | `migrate:fresh` ينجح؛ اختبار MySQL يثبت UNIQUE/composite FK/fulltext؛ Rollback يعمل في التطوير |
| P1A-02 | Auth: PhoneNormalizer، OtpService، OtpRateLimiter، TokenService، Actions، Controllers، FormRequests، Resources، Rate limiters | اختبارات OTP (صحة/انتهاء/محاولات/إبطال/حدود)؛ لا plaintext OTP؛ `/auth/me` يعمل |
| P1A-03 | Geo/Catalog: Models، GeoLookupService (Redis cache + ETag)، Lookups endpoints، Seeders (المحافظات 27، Lookups، Brands من الملحق أ) | Endpoints lookups تعمل بدون توكن؛ Cache يُفرَّغ عند تغيير الكتالوج؛ Seeders idempotent |
| P1A-04 | Listings: Enums `ListingStatus/ListingTransition`، `ListingWorkflow`، CreateDraft/Update/Submit/Delete/Withdraw/Sold/Renew، `ListingSubmissionValidator`، Policies، Resources، Expire command + Scheduler | كل انتقالات 4.4 مغطاة باختبارات؛ لا نشر من الـ API؛ التبعيات area/model مرفوضة 422/DB؛ Expire يعمل |
| P1A-05 | Media: `ImageValidator` (MIME حقيقي، 10MB، أبعاد)، `ImageProcessor` (Imagick autoOrient/strip/resize/WebP)، `ProcessListingImageJob`، upload/reorder/primary/delete/retry endpoints، `media:cleanup-orphans` | اختبار EXIF/GPS/الاتجاه/WebP؛ 5–15؛ Job idempotent؛ 202 ثم ready؛ حذف الملفات المؤقتة |
| P1A-06 | Public detail endpoint + `MyListing` endpoints + `views_count` dedupe (أساسي) | Guest يرى منشوراً فقط؛ المالك يرى كل حالة؛ غير المنشور 404 للغير؛ لا PII |
| P1A-07 | Admin Dashboard: Login + RBAC + Layout RTL/Dark + Review Queue + Listing detail + Approve/Reject مع `content_version` + History view + `AuditLogger` + شاشة كل الإعلانات (أساسية) | Approve ينشر ويُشعر (In-App كتابة)؛ Reject يتطلب سبباً؛ التعارض 409؛ moderator/super_admin tests؛ Audit يُكتب |
| P1A-08 | اختبارات التكامل للمسار الكامل (OTP → Draft → 5 صور → Submit → Approve → Public → Edit → Pending) + Factories | اختبار End-to-End Feature يمر على MySQL؛ Pint/PHPStan نظيفان |

#### Phase 1ب — الاكتشاف والتفاعل والإشعارات والقياس

| ID | المهمة | Definition of Done |
|---|---|---|
| P1B-01 | Search: `SearchTextNormalizer` (وحدة tests لكل قاعدة تطبيع)، `SearchTextBuilder` + Observer، FULLTEXT ngram migration + الاستعلام/الفلاتر/الترتيب/الترقيم في `GET /listings` + `listings:reindex-search` | اختبارات عربية (أ/إ/آ، ى/ي، ة/ه، تشكيل، أرقام، عربي+إنجليزي)؛ خطة `EXPLAIN` موثقة؛ baseline زمن الاستجابة مسجل |
| P1B-02 | Favourites: endpoints + counter Transaction + ListingCard | Idempotency؛ العدّاد صحيح تحت التزامن؛ فهرس الصفحة |
| P1B-03 | Contact reveal: Action + ContactRateLimiter (DB+Redis) + analytics + `remaining_today`؛ تقنيع لوحة/VIN | 30 نجاح ثم 429؛ المالك مستثنى؛ لا هاتف في Resources؛ تشفير اللوحة/VIN في DB |
| P1B-04 | Reports: endpoint + فريد + حد 10/24h + `ReportAutoHideService` (lock + 3 بلاغات → suspended + history + `auto_suspended_at`) + شاشة البلاغات في اللوحة (dismiss/action) | 10 ثم 429؛ تكرار 409؛ 3 مستخدمين → suspended نظامي مع إشعار؛ تجاهل لا يعيد النشر تلقائياً |
| P1B-05 | Notifications: Notification classes + `NotificationService` (DB first) + FCM `SendPushJob` + `SmsSender`/`SendSmsJob` + device endpoints + In-App endpoints + triggers (Approved/Rejected/Suspended/Expired/Restored) + `notification_deliveries` | Matrix 5.2 مغطاة؛ Push job idempotent؛ SMS الرفض مرة واحدة؛ تعطيل توكن فاشل؛ تفضيل push |
| P1B-06 | Analytics: `AnalyticsRecorder` + أحداث الجدول 5.3 + `POST /events` (batch) + شاشة النظرة العامة بالأرقام | لا PII؛ فشل التسجيل لا يكسر الطلب؛ dedupe المشاهدات؛ حدود events |
| P1B-07 | Account deletion flow (OTP delete_account + anonymization Transaction) + Profile update + Logout + EnsureActiveUser + revoke tokens | اختبار كامل 3.4؛ التوكن القديم 401؛ إعلانات محذوفة من البحث؛ السجلات سليمة |
| P1B-08 | Dashboard: شاشات Users (عرض/تعليق/تنشيط)، Reports (مكتملة)، All Listings (suspend/restore/delete مع سبب)، History/Timeline، إشعارات مالك عند الرفض/التعليق | RBAC tests؛ كل إجراء يكتب history + audit؛ تعليق مستخدم يمنعه من OTP/API |
| P1B-09 | اختبارات الحمل الأولى لـ `GET /listings` + ضبط الفهارس/الاستعلامات | تقرير k6 + `EXPLAIN ANALYZE`؛ لا N+1 (اختبار عدد الاستعلامات) |

#### Phase 1هـ — التقسية وعمليات الإدارة وجاهزية الإطلاق

| ID | المهمة | Definition of Done |
|---|---|---|
| P1H-01 | Dashboard Catalog CRUD (Governorates/Areas/Brands/Models/Lookups) + رفع شعار الماركة + تفريغ الكاش + منع حذف المستخدم | CRUD tests؛ moderator مسموح؛ الحذف المرجعي يُرفض برسالة واضحة؛ كل تغيير Audit |
| P1H-02 | CSV Import/Export: templates، `CatalogImporter`/Exporter، `ProcessCatalogImportJob`، `catalog_imports`/`errors`، شاشة imports + تنزيل errors.csv + CSV injection guard + Audit | ملف صالح يستورد idempotent؛ ملف بأخطاء يعطي صفوفاً صحيحة + تقرير صفّاً بصف؛ reindex للـ search_text؛ super_admin فقط |
| P1H-03 | Settings + Feature Flags + Audit Logs viewer + Admin management (super_admin) + قفل `spare_parts_enabled` | تعديل إعداد يسري فوراً (كاش)؛ moderator 403 على الإعدادات/المشرفين/Audit؛ Audit قبل/بعد؛ لا رابط spare parts |
| P1H-04 | Security hardening: CSP/headers/HTTPS/HSTS/TrustProxies، admin brute-force/session، upload regression، IDOR matrix، secrets check، `composer audit`، مراجعة لوج redaction | Checklist أمني موقّع؛ اختبارات 401/403/429؛ لا أسرار في git؛ CSP بلا أخطاء console |
| P1H-05 | Performance & Capacity: Seed 100k، k6، `EXPLAIN ANALYZE`، slow log، ضبط buffer pool/FPM/workers، قياس معالجة الصور | تقرير P95 < 300ms لسيناريوهات البحث/التفاصيل/التصفح؛ خطة سعة موثقة (CPU/RAM/Storage) |
| P1H-06 | Ops: Logs منظمة + request_id، healthchecks (DB/Redis/Queue/Scheduler)، تنبيه `queue:monitor`/failed jobs، Backup/Restore drill، Runbook نشر VPS/Hostinger (deploy/rollback/migrations) | استعادة نسخة في بيئة staging ناجحة؛ Runbook مُختبر؛ مراقبة تعمل |
| P1H-07 | UAT & Acceptance: مطابقة القسم 13 (مصفوفة 6.6)، مراجعة نصوص الملحق ب، تدريب/تجهيز فريق المراجعة، Checklist الإطلاق | كل معيار قبول له اختبار/دليل؛ توقيع Product/Ops؛ لا إطلاق مع طابور مراجعة غير جاهز |
| P1H-08 | تجهيز بيانات الإطلاق: المناطق النهائية عبر CSV، Brands/Models من الملحق أ، نصوص الملحق ب، 27 محافظة، فحص Spare Parts flag | لا بيانات تجريبية في الإنتاج؛ `feature_flags.spare_parts_enabled=false`؛ فحص `route:list` |

#### Phase 2 — قطع الغيار (مؤجل)

| ID | المهمة | متى |
|---|---|---|
| P2-01 | تفعيل المسارات خلف `feature:spare_parts_enabled`، APIs، Controllers/Resources، CRUD تصنيفات في اللوحة، ربط الصور/المراجعة/البلاغات، إشعارات | بعد قرار عمل منفصل وموافقة على BRD المحدث — لا يبدأ الآن |
| P2-02 | تعبئة `spare_part_categories` واختبارات كاملة + تفعيل الـ Flag عبر Audit | بعد P2-01 |

### 6.3 ترتيب الـ Migrations والـ Seeders

#### ترتيب Migrations (كل ملف مستقل وقابل للـ Rollback)

1. تعديل `0001_01_01_000000_create_users_table.php` → `users` (phone/OTP schema) + `password_reset_tokens` + `sessions` (framework).
2. `2026_12_26_000005_create_personal_access_tokens_table.php` (Sanctum publish).
3. `..._000010_create_admins_table.php`.
4. `..._000020_create_otp_codes_table.php`.
5. `..._000030_create_device_tokens_table.php`.
6. `..._000040_create_governorates_table.php`.
7. `..._000050_create_areas_table.php` (يشمل `UNIQUE (id, governorate_id)` و`UNIQUE (governorate_id, name_key)`).
8. `..._000060_create_brands_table.php`.
9. `..._000070_create_car_models_table.php` (يشمل `UNIQUE (id, brand_id)` و`UNIQUE (brand_id, name_key)`).
10. `..._000080_create_vehicle_lookup_tables.php` (`colors`, `body_types`, `fuel_types`, `transmissions`, `listing_conditions`).
11. `..._000090_create_listings_table.php` (الأعمدة + الفهارس + FKs الفردية + المفاتيح المركبة + `ALTER TABLE ... FULLTEXT ... WITH PARSER ngram` عبر `DB::statement`).
12. `..._000100_create_listing_images_table.php` (يشمل generated `primary_key` + unique).
13. `..._000110_create_listing_status_history_table.php`.
14. `..._000120_create_favourites_table.php`.
15. `..._000130_create_reports_table.php`.
16. `..._000140_create_contact_events_table.php`.
17. `..._000150_create_notifications_tables.php` (`notifications` + `notification_deliveries`).
18. `..._000160_create_settings_table.php`.
19. `..._000170_create_feature_flags_table.php`.
20. `..._000180_create_admin_audit_logs_table.php`.
21. `..._000190_create_analytics_events_table.php`.
22. `..._000200_create_catalog_import_tables.php`.
23. `..._000210_create_spare_part_categories_table.php`.
24. `..._000220_create_spare_part_listings_table.php`.
25. (اختياري/قائم) `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks` — تبقى أو تُضاف عبر `php artisan queue:table`/`cache:table` إذا لم تكن موجودة.

> إعداد FULLTEXT يجب أن يكون بعد إنشاء الجدول؛ في الاختبارات التي تستخدم SQLite (إن سُمح بها محلياً) يُتخطى أمر FULLTEXT بـ `if (DB::getDriverName() === 'mysql')`، لكن **CI الإلزامي على MySQL**. لا نعتمد على SQLite للتحقق من البحث/المفاتيح المركبة.

#### ترتيب Seeders والبيانات

`DatabaseSeeder` (إنتاجي، idempotent، يعمل بـ `php artisan db:seed --force`؛ كل Seeder داخل Transaction ويستخدم `updateOrCreate` بمفاتيح slug/name_key):

1. `GovernorateSeeder` — الـ27 محافظة (الاسم العربي/الإنجليزي + slug + ترتيب): القاهرة، الجيزة، الإسكندرية، الدقهلية، البحر الأحمر، البحيرة، الفيوم، الغربية، الإسماعيلية، المنوفية، المنيا، القليوبية، الوادي الجديد، السويس، أسوان، أسيوط، بني سويف، بورسعيد، دمياط، الشرقية، جنوب سيناء، كفر الشيخ، مطروح، الأقصر، قنا، شمال سيناء، سوهاج. (البيانات في `database/data/governorates.php`؛ راجع BRD لأي تسمية/ترتيب مختلف.)
2. `VehicleLookupSeeder` — `colors`, `body_types`, `fuel_types`, `transmissions`, `listing_conditions` بأسماء عربية/إنجليزية من الملحق ب/القسم 7 (قيم أساسية: بنزين/ديزل/كهربائي/هايبرد؛ مانيوال/أوتوماتيك؛ سيدان/SUV/هاتشباك/كوبيه/بيك أب/فان؛ أبيض/أسود/فضي/رمادي/أحمر/أزرق/أخرى؛ جديدة/مستعملة/ممتازة/جيدة/تحتاج صيانة...).
3. `BrandSeeder` — **قائمة الملحق أ حرفياً** تُخزَّن في `database/data/brands.php` مع `name_ar`, `name_en`, `slug`, `aliases`, `is_popular`. قائمة مرجعية أولية للتحقق (تُستبدل بما في الملحق أ): تويوتا، هيونداي، كيا، نيسان، شيفروليه، مرسيدس-بنز، بي إم دبليو، فيات، رينو، سكودا، فولكس فاجن، أوبل، ميتسوبيشي، مازدا، سوزوكي، هوندا، فورد، جيلي، شيري، بي واي دي، إم جي، سيات، بيجو، ستروين، لاند روفر، جيب، لكزس، كاديلاك، إنفينيتي، دودج، كرايسلر، فولفو، أودي، بورش، ميني، رام، هافال، شانجان، جريت وول.
4. `ModelSeeder` (اختياري في الإنتاج) — إذا وردت موديلات أولية في الملحق أ/القسم 7؛ وإلا تُستورد الموديلات عبر CSV من اللوحة (P1H-02). يجب وجود بيانات موديلات كافية قبل الإطلاق.
5. `SettingsSeeder` — القيم الافتراضية (30، 10، 3، 30 يوم، 5–15، 10MB، 300ث، 5 محاولات).
6. `FeatureFlagSeeder` — `spare_parts_enabled = false` (وأي flags أخرى وردت في BRD بقيمها الافتراضية).
7. **`AreaSeeder` غير إنتاجي:** المناطق تُحمَّل عبر CSV في اللوحة (لا توجد قائمة مناطق في متطلباتك)؛ سكربت تطوير `dev` قد يزرع عينات فقط. [OD-17: بيانات المناطق الأولية مسؤولية عمل — لا إطلاق بدونها.]
8. `Admin` — ليس Seeder: `php artisan admin:create admin@example.com --role=super_admin` (كلمة مرور تفاعلية/عشوائية تُطبع مرة واحدة، لا تُخزَّن في الكود).
9. بيانات التطوير فقط (شرط `app()->environment('local','testing')` أو Command منفصل `db:seed --class=DemoSeeder`): مستخدمون/إعلانات/صور وهمية. ممنوع في الإنتاج.
10. نصوص الملحق ب — ملفات `lang/ar/*.php` + `config/listings.php` (أكواد الرفض/البلاغات) وليست Seeders؛ مراجعة نصية إلزامية في P1H-07.

### 6.4 Definition of Done (عام + لكل PR)

**الجودة إلزامية قبل دمج أي PR:**

- `vendor/bin/pint --test` نظيف، `vendor/bin/phpstan analyse` (Larastan مستوى 6) بلا أخطاء جديدة.
- `php artisan test` ينجح على MySQL + Redis (CI) — وليس SQLite فقط.
- لكل Endpoint/إجراء جديد: Feature tests للنجاح + 401/403/404/422/429 حيث تنطبق + تحديث `docs/openapi.yaml`.
- لكل تغيير حالة: اختبار انتقال مسموح + انتقال ممنوع + history + حدث/إشعار متوقع.
- لكل إجراء إداري: اختبار RBAC (moderator vs super_admin) + Audit log.
- لا استعلامات N+1 في Endpoint قائمة (اختبار `DB::listen`/`assertQueryCount` للمسارات الحرجة).
- لا أسرار/مفاتيح/OTP في الكود أو اللوج أو الاختبارات؛ تحديث `.env.example`.
- Migrations: `migrate:fresh --seed` يعمل؛ Rollback يعمل في التطوير؛ لا تعديل على Migration مدموجة في الإنتاج (إضافة Migration جديدة).
- لا تغيير كاسر في عقد API دون رفع الإصدار أو توثيق التوافق الخلفي.

**معايير قبول إضافية مرتبطة بالمرحلة:** كل مرحلة لا تُغلق حتى تمر اختبارات معايير القسم 13 المرتبطة بها (6.6) + مراجعة الكود من Tech Lead + تحديث الوثائق.

### 6.5 بوابة الإطلاق (Launch Gate)

**قاعدة غير قابلة للتفاوض: لا إطلاق بدون مراجعة الإعلانات.**

- ❌ لا يوجد أي مسار/Flag/Setting يسمح بالنشر التلقائي؛ `admin_review_required` وصفي فقط ولا يغيّر السلوك؛ اختبار آلي `test_owner_cannot_publish_listing_directly` + فحص `route:list` لا يوجد Endpoint publish للمالك.
- ✅ طابور المراجعة يعمل وتم اختباره (P1A-07/P1H-07)؛ هناك `super_admin` واحد على الأقل و`moderator` مدرَّب؛ إجراء المراجعة مُختبر تحت التزامن (content_version).
- ✅ كل إعلان يبدأ `pending` بعد submit ولا يظهر في `GET /listings` أو `GET /listings/{id}` حتى `Approve`.
- ✅ Feature Flag `spare_parts_enabled=false`؛ `spare_part_categories` و`spare_part_listings` فارغتان؛ لا Routes/قوائم/مفاتيح ظاهرة.
- ✅ 27 محافظة + Brands/Models من الملحق أ + Areas المستوردة + نصوص الملحق ب مراجَعة.
- ✅ اختبار حمل NFR: P95 < 300ms على 100k إعلان؛ اختبار استعادة Backup؛ HTTPS + HSTS + رؤوس الأمان مُطبَّقة.
- ✅ اختبارات الأمان (OTP brute force، IDOR، PII leakage، upload/MIME/EXIF، admin RBAC، Rate limits 30/10/3) ناجحة.
- ✅ المراقبة/التنبيهات (queue, failed jobs, DB, disk) + Runbook جاهزان؛ خطة دعم للمراجعة (أوقات/مسؤول) موثقة.

### 6.6 مصفوفة التغطية لمعايير القبول (القسم 13)

> نظراً لعدم توفر نص القسم 13 حرفياً، هذه المصفوفة تغطي الثيمات المتوقعة؛ عند إرفاق BRD تُستبدل بأرقام AC-xx الحقيقية وتُربط بكل Task/اختبار.

| الثيمة (معيار القبول) | المرحلة | دليل التحقق |
|---|---|---|
| تصفح/بحث/تفاصيل بدون حساب (Guest-first) | 1أ/1ب | Feature tests لمسارات `GET` بدون توكن؛ عدم وجود `auth` middleware |
| لا نشر بدون مراجعة بشرية | 1أ | اختبار submit→pending؛ اختبار عدم وجود مسار نشر للمالك؛ اختبار Approve فقط هو ما يجعل `status=published` |
| صور 5–15، 10MB، JPEG/PNG/WebP، WebP variants، إزالة EXIF/GPS، إعادة ترتيب | 1أ | اختبارات ImagePipeline + fixtures GPS + حدود + reorder |
| كشف الرقم بحد 30/يوم | 1ب | اختبار 30 نجاحاً ثم 429 + مصدر DB؛ المالك مستثنى |
| بلاغات 10/يوم + إخفاء تلقائي عند 3 | 1ب | اختبارات الحد/التكرار/الإخفاء + history system + إشعار |
| البحث P95 < 300ms (NFR-1.2) | 1ب/1هـ | k6 + EXPLAIN ANALYZE + slow log على 100k |
| إخفاء لوحة/VIN وعدم تسريب PII | 1أ/1ب | Assertions على JSON؛ فحص DB مشفّر؛ اختبار Resource |
| حذف الحساب مع إخفاء الهوية | 1ب | اختبار شامل لحقول/علاقات/توكنات/إعلانات |
| Spare Parts غير ظاهرة | 1هـ | Flag=false، route:list، /app/config، لا قائمة/رابط، الجداول فارغة |
| Dashboard RBAC (moderator vs super_admin) | 1أ/1هـ | مصفوفة 4.2 مختبرة أساسية (403 حيث يلزم) |
| CSV Import/Export مع تقرير أخطاء صفّاً بصف | 1هـ | اختبار ملف مختلط + تنزيل errors.csv + idempotency |
| نصوص الأخطاء/الحالات عربية (الملحق ب) | كل المراحل | مراجعة `lang/ar` + اختبارات تحقق من مفاتيح الرسائل |
| دورة حياة الإعلان وتاريخها وإعادة المراجعة عند التعديل | 1أ | اختبارات transition matrix + content_version + history |
| إشعارات القسم 10.7 / Push + In-App + SMS رفض | 1ب | اختبارات NotificationService/Jobs + matrix |
| Analytics Events | 1ب | اختبارات recorder + عدم PII + حد batch |
| Open Decisions مطبقة على المقترح المؤقت | 1هـ | مراجعة OD-01..OD-20 وتسجيل القرار النهائي |

### 6.7 القرارات المفتوحة (القسم 14) — لا توقف البناء

> التنفيذ يسير على "المقترح المؤقت" فوراً؛ يُسجَّل القرار النهائي في BRD/ADR عند توفره دون تغيير معمارية.

| ID | القرار المفتوح | المقترح المؤقت (الافتراضي للتنفيذ) | يُحسم قبل |
|---|---|---|---|
| OD-01 | هل الكشف عن رقم البائع متاح للزائر بدون حساب؟ | **لا** — يتطلب حساباً (401 `AUTH_REQUIRED` + CTA)، حد 30/يوم/مستخدم + 90/يوم/IP ثانوي | 1ب |
| OD-02 | مزود SMS واسم المرسل والتكلفة | واجهة `SmsSender` + `log` driver في التطوير؛ اختيار المزود إعدادي قبل الإنتاج | 1ب/1هـ |
| OD-03 | مدة صلاحية توكن Sanctum | 30 يوماً، إعادة مصادقة OTP عند الانتهاء؛ لا Refresh Token | 1أ |
| OD-04 | TTL/طول/محاولات OTP | 6 أرقام، 5 دقائق، 5 محاولات، إعادة إرسال 60ث | 1أ |
| OD-05 | مدة نشر الإعلان وآلية التجديد | 30 يوماً (`listing_ttl_days`)، التجديد يعيد إلى `pending` للمراجعة | 1أ |
| OD-06 | تذكير انتهاء الصلاحية | Push+In-App قبل 3 أيام (يومياً 09:00) | 1ب |
| OD-07 | SMS الرفض: افتراضي مفعّل/معطّل، وإمكانية Opt-out | مفعّل عند توفر مزود (`sms_rejection_enabled`)، للمستخدمين النشطين؛ Opt-out مستقبلاً | 1ب |
| OD-08 | دعم HEIC/صور أخرى (FR-6.2) | رفض HEIC/GIF/SVG في المرحلة 1 (JPEG/PNG/WebP فقط)؛ فجوة BRD محتملة مؤقتة حتى مراجعة النص الأصلي | 1أ |
| OD-09 | هل اللوحة/VIN إلزاميتان؟ | اختياريتان في نموذج الإعلان، مشفّرتين، لا تُعادان للجوال | 1أ |
| OD-10 | إشعار البائع عند كشف الرقم | لا إشعار فوري (تحليلات فقط)؛ إشعار مجمّع لاحقاً | 1ب |
| OD-11 | حد حجم/صفوف CSV | 10MB / 50,000 صف لكل ملف | 1هـ |
| OD-12 | فحص 2FA للوحة التحكم | غير مفعّل في 1أ؛ TOTP موصى به قبل الإطلاق العام (1هـ) | 1هـ |
| OD-13 | حذف الحساب: فوري أم فترة سماح؟ | فوري مع تأكيد OTP (بدون Grace Period) | 1ب |
| OD-14 | مزود التحليلات/الاحتفاظ | جدول داخلي `analytics_events`، احتفاظ 12 شهراً، بدون SDK خارجي؛ `POST /events` اختياري | 1ب |
| OD-15 | إعادة التسجيل بنفس الهاتف بعد الحذف | مسموحة بعد الحذف (مستخدم جديد)؛ `phone_hash` متاح للحجب مستقبلاً | 1ب |
| OD-16 | تصحيح إملائي/مرادفات في البحث | ngram بدون typo tolerance؛ مرادفات عبر `aliases` فقط؛ `q` ≥ حرفين | 1ب |
| OD-17 | مصدر بيانات المناطق الأولية | CSV من العمل عبر اللوحة؛ لا Seeder مناطق في الإنتاج | 1هـ (قبل الإطلاق) |
| OD-18 | عدد الإعلانات النشطة/المسودات لكل مستخدم | 10 إعلانات نشطة (pending+published+suspended) و50 مسودة كحد أقصى (إعداد قابل للتعديل) | 1أ |
| OD-19 | تعديل الإعلان أثناء `pending` | مسموح مع زيادة `content_version` وإبطال قرار المشرف القديم | 1أ |
| OD-20 | هل حد البلاغات التلقائي يشمل بلاغات قديمة/نافذة زمنية؟ | كل البلاغات `open` من مستخدمين مختلفين (بدون نافذة)؛ الإخفاء عند 3؛ المشرف يعيد النشر يدوياً | 1ب |
| OD-21 | آلية إعادة نشر الإعلان المباع | لا رجوع `sold→published`؛ إعادة النشر = إنشاء إعلان جديد (Clone مسودة اختياري لاحقاً) | 1أ |
| OD-22 | سياسة الاحتفاظ ببيانات/صور المحذوف | Soft delete + تنظيف ملفات الصور بعد 7 أيام؛ تصفية نهائية إدارية بعد 90 يوماً (اختياري) | 1هـ |
| OD-23 | إشعار المُبلّغ بنتيجة البلاغ | اختياري في 1ب (In-App فقط) | 1ب |
| OD-24 | الإبلاغ للزائر بدون حساب (FR-11.2) | غير مدعوم في المرحلة 1؛ يتطلب Bearer token ويعيد 401 للزائر. فجوة BRD محتملة مؤقتة حتى مراجعة النص الأصلي | 1ب |

### 6.8 المخاطر وتخفيفها

| الخطر | الأثر | التخفيف |
|---|---|---|
| أداء FULLTEXT مع فلاتر على بيانات كبيرة | تجاوز NFR-1.2 | قياس مبكر على 100k في 1ب/1هـ، فهارس مركبة، ضبط الاستعلام/المرشحين، slow log وk6 كبوابة إطلاق |
| تلوث/ازدواجية الكتالوج (ماركات/موديلات/مناطق) | تجربة بحث سيئة | مفاتيح `name_key` فريدة، استيراد CSV idempotent، تقرير أخطاء صفّاً بصف، Cache flush موثوق |
| ثغرات الصور (EXIF/GPS/ملفات خبيثة) | خصوصية/أمان | MIME حقيقي + إعادة ترميز Imagick + strip + WebP + policy.xml + اختبارات fixtures + عدم تقديم الأصل |
| إساءة استخدام OTP/SMS (تكلفة/Spam) | تكلفة وضغط | حدود متعددة النوافذ Redis+DB، إبطال الرموز، cooldown، مراقبة تكلفة المزود |
| تسريب PII (هاتف/لوحة/VIN) | قانوني/ثقة | تقنيع في Resources/اللوحة، تشفير at-rest، Audit للكشف الحساس، اختبارات عدم تسريب |
| نشر بدون مراجعة بسبب خطأ إعداد | مخالفة قاعدة الإطلاق | لا Flag للنشر التلقائي؛ اختبارات تمنع أي مسار publish من المالك؛ Portal gate 6.5 |
| فشل Queue Worker/معالجة الصور | صور عالقة/إعلان غير قابل للإرسال | idempotency، retries/backoff، مراقبة queue:monitor، retry endpoint، cleanup، فصل قوائم media/notifications |
| بيانات المناطق/الموديلات غير جاهزة عند الإطلاق | عدم اكتمال تجربة البحث | OD-17 كتبعية عمل مبكرة + قوالب CSV + استيراد تجريبي في staging |
| نقص اختبار MySQL محلياً (SQLite) | اختلاف سلوك FULLTEXT/FK | CI إلزامي MySQL 8.4 + اختبارات تكامل للمفاتيح المركبة والبحث |
| ضيق موارد VPS/Hostinger | بطء/انهيار | حدود حاويات، buffer pool مناسب، CDN/كاش، مراقبة، خطة سعة من 1هـ |

---

## ملحق أ — جاهزية التحويل إلى Issues

- كل صف في جداول 6.2 هو Issue مقترح: `ID` = عنوان المهمة، `Definition of Done` = معايير القبول، `المرحلة` = Milestone/Label (`phase-0`, `phase-1a`, `phase-1b`, `phase-1e`, `phase-2`)، والـ Domain = Label إضافي (`domain-auth`, `domain-listings`, `domain-media`, `domain-search`, `domain-admin`, `domain-engagement`, `domain-notifications`, `domain-analytics`, `domain-spare-parts`).
- كل Migration في 6.3 = Task فرعي ضمن P1A-01/P1B/P1H-02 مع تعيين المالك (Backend) والمراجع (Tech Lead).
- كل Endpoint في القسم 3 = Task فرعي مع تحديث `docs/openapi.yaml` كجزء من DoD.
- كل شاشة في 4.3 = Task فرعي ضمن P1A-07/P1B-08/P1H-01/P1H-03.
- كل OD في 6.7 = Issue قرار (Decision) مع Assignee من Product/Ops، وموعد الحسم في عمود "يُحسم قبل".

**ابدأ بـ:** P0-01 → P0-02 → P0-03 → P0-04 → P0-05 → P0-07 → P0-06، ثم P1A-01 بالترتيب المذكور في 6.3. لا تبدأ 1ب قبل إغلاق بوابة 1أ (خاصة اختبار عدم النشر بدون مراجعة وخط أنابيب الصور).
