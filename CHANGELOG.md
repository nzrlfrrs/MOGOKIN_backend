# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.6.28] - 2026-12-11

### Added
- **Multi-Channel Operational Alert Webhooks (Discord / Telegram / Slack) & CLI Test Command**:
  - Upgraded `App\Services\OperationalAlertService` with automatic channel formatting for **Discord Rich Embeds** (severity-colored cards + structured fields), **Telegram Bot API HTML** (`?chat_id=...` extraction or `MOGOKIN_ALERT_TELEGRAM_CHAT_ID` with HTML escaping), and Slack/Generic JSON fallback, plus non-blocking async dispatch via `App\Jobs\SendOperationalAlertJob`.
  - Added `php artisan mogokin:test-alert {--message=}` in `routes/console.php` to verify live webhook delivery on demand with masked URL reporting.
- **Dedicated Supervisor Queue Worker for Async FCM Push & SMTP OTP Emails**:
  - Added `[program:queue-worker]` running as `www-data` in `docker/supervisord.conf` (`queue:work --sleep=1 --tries=3 --backoff=5 --max-time=3600 --timeout=30 --memory=192`).
  - Added `App\Jobs\SendFcmPushJob` (`FcmService` automatic async offload when `QUEUE_CONNECTION != sync` & `FCM_ASYNC=true`) and `App\Jobs\SendOtpMailJob` (`AuthController::requestOtp` & `forgotPassword` async offload with sync fallback preserved for tests).
- **Async Server-Side GD Photo Optimizer**:
  - Added `App\Services\ImageOptimizerService` & `App\Jobs\OptimizeUploadedImageJob` (native PHP GD + EXIF auto-orient, `<=1600px` downscale, atomic replacement only on real size/dimension reduction, 20 MP memory guard) hooked after commit on `ServiceRequestController::store()` and `MitraOrderController::storeInspection()`.
- **Redis 7 Ready Container Stack & Expanded Hardening Tests**:
  - Installed `phpredis` (`redis`) extension in `Dockerfile`, added lightweight `redis:7-alpine` (`64MB` LRU) with healthcheck and `REDIS_HOST=redis` default in `docker-compose.yml`, and updated `.env.example`, `.env.production.example`, and `docs/PRELAUNCH_READINESS_REPORT.md`.
  - Added 4 automated tests in `tests/Feature/PrelaunchHardeningTest.php` (`353/353` PHPUnit passed, `3,042` assertions on PHP 8.4; Vite SPA `602` modules built cleanly).

## [1.6.27] - 2026-12-11

### Fixed
- **Direct Exact Match `GET /api` & Live `RUN 3: PASSED` Proof**:
  - Added `location = /api` in `docker/nginx.conf` above `location ^~ /api/` so `GET /api` (without trailing slash) returns `HTTP 200 OK` directly without Nginx's trailing-slash `301` redirect to `http://`.
  - Recorded live Azure `RUN 3: PASSED` telemetry in `docs/PRELAUNCH_READINESS_REPORT.md` (150 parallel `/api/pricing` -> `42`x `200`, `108`x `429`, `p95=568.4ms`, `0` `5xx`; 25 parallel `/api/register` -> `10`x `422`, `15`x `429`, `p95=440.5ms`, `0` `5xx`; `349/349` PHPUnit passed).

## [1.6.26] - 2026-12-11

### Fixed
- **Atomic Nginx L7 Edge Rate-Limiting (`#183`)**:
  - Diagnosed real production concurrency lost-updates on Laravel `FileStore::increment()` during live Azure `v1.6.25` 20-worker burst testing (`RUN 2`: 75 concurrent `/api/pricing` hits recorded only 24 increments, 20 `/api/register` hits recorded 8 increments).
  - Added atomic C shared-memory Nginx `limit_req_zone` (`map $http_x_forwarded_for $limit_client_ip`, `api_general` 120r/m burst=59 nodelay on `location ^~ /api/`, `api_auth_strict` 10r/m burst=9/14 nodelay on `/api/register`, `/api/auth/forgot-password`, `/api/auth/reset-password`, plus `error_page 429 = @rate_limited` returning unified JSON `429` + `Retry-After`) in `docker/nginx.conf`.
  - Updated `PrelaunchHardeningTest`, `docs/PRELAUNCH_READINESS_REPORT.md`, `README.md`, `docs/readme/hero-banner.svg`, and Web Admin SPA version badge to `v1.6.26` (`349/349` PHPUnit passed, `3,011` assertions on PHP 8.4).

## [1.6.25] - 2026-12-11

### Security & Hardening
- **Pre-Launch API Rate Limiting, Concurrency Safety, CSPRNG OTP & Nginx/PHP-FPM Hardening (`#180`)**:
  - Added named rate limiters in `AppServiceProvider` and wired `routes/api.php`: `api-register` (10/min IP & 5/min email), `api-forgot-password` (10/min IP), `api-reset-password` (15/min IP), global `throttle:api` (120/min authenticated user, 60/min guest IP), and `api-upload` (20/min per user/IP on KYC documents, QRIS, commission proof, payment proof, and multi-photo inspection uploads), with unified JSON `429` + `Retry-After` rendering in `bootstrap/app.php`.
  - Wrapped `AuthController::register()` `User::create()` in unique-email race handling (returns HTTP `422` instead of `500`), replaced `mt_rand()` with `random_int(100000, 999999)` for OTP login & password reset, and hardened `ServiceRequestController::store()` daily `MGN-YYYYMMDD-XXXX` sequence generation with PostgreSQL `pg_advisory_xact_lock` + 5-attempt unique-collision retry.
  - Scoped `client_max_body_size` in `docker/nginx.conf` to `25M` globally (`server_tokens off`, `30s` body/send timeouts) with `105M` isolated strictly to `location = /admin/app-release` (direct `fastcgi_pass`), and added `docker/php-fpm-www.conf` raising PHP-FPM workers from default `5` to `pm.max_children = 24`.

### Added
- **Proactive Observability, Stress-Test Suite & Pre-Launch Readiness Report (`#181`)**:
  - Added `App\Services\OperationalAlertService` & `App\Http\Middleware\MonitorApiPerformance` (`X-Response-Time-Ms` header, slow-request `>=1500ms` alert, `DB::whenQueryingForLongerThan` `>=500ms` alert, reportable 5xx exception alert, and deduplicated optional webhook via `MOGOKIN_ALERT_WEBHOOK_URL`).
  - Added `tests/Feature/PrelaunchHardeningTest.php` (7 hardening/observability tests), `scripts/prelaunch_stress_test.py` (parallel concurrency & rate-limit verifier), and `docs/PRELAUNCH_READINESS_REPORT.md` documenting verified safeguards alongside honest remaining trade-offs.

### Changed
- Updated API health version (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.25`.

## [1.6.24] - 2026-12-10

### Added
- **Web Admin Motion Polish & UAS Roleplay Demo Script (`#177`, PR `#178`; `#148`, PR `#179`)**:
  - Applied spatial-origin transitions to `AdminSelect.vue` (`top`/`bottom` flip) and `AdminLayout.vue` (`profile-pop` `top right`), plus consistent `scale(0.96)` tactile button press across Web Admin SPA buttons.
  - Added 4-member UAS Roleplay Demo Script & live Azure account audit in `docs/ROLEPLAY_DEMO_UAS.md`.

## [1.6.23] - 2026-12-07

### Added
- **In-App Auto-Update API & Admin APK Release Panel (`#175`, PR `#176`)**:
  - Added `App\Services\MobileReleaseService` backed by `app_settings` (`mobile_latest_release`) and persistent `storage/app/app-releases` with ZIP magic byte (`PK`) + `\ZipArchive` `AndroidManifest.xml` inspection, server-generated filenames (`mogokin-b<build>.apk`), server-computed SHA-256 checksums, path confinement, and old build pruning (retaining latest 2 builds).
  - Exposed public rate-limited endpoints `GET /api/app-version` (`?current_build=`, returning `update_available`, `must_update`, `sha256`, `file_size_bytes`, and `download_url`) and `GET /api/app-version/apk` (`application/vnd.android.package-archive`, `X-Content-Type-Options: nosniff`, `X-APK-SHA256`).
  - Added Web Admin SPA module `/admin/app-release` (`Admin\AppReleaseController`, `resources/js/pages/Admin/AppRelease/Index.vue`, sidebar menu `Rilis Aplikasi` in `AdminLayout.vue`, and `app_release.published`/`app_release.cleared` activity audit logs) and raised Docker Nginx/PHP upload limits to `100M`/`105M`.
  - Added 6 feature & security tests in `tests/Feature/AppAutoUpdateTest.php` (`342/342` PHPUnit tests, `2,854` assertions).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.23`.

## [1.6.22] - 2026-12-07

### Fixed
- **Backend Audit Hardening & Consistency (`#171`, PR `#172`)**:
  - Added `$totalAmount <= 0` -> HTTP `422` validation in `MitraOrderController::storeInspection()` to prevent permanent order/account deadlocks before advancing to `menunggu_pembayaran` (cleaning up any uploaded inspection photos on rejection).
  - Extracted `CommissionBillingService::applyOverdueLockToMitra()` so `enforceOverdue()`, `rejectPayment()`, and `approvePayment()` never overwrite or prematurely clear manual Admin account suspension metadata.
  - Added `AuthController::syncUserFcmToken()` invoked after `logout()` and FIFO >3-device session eviction so logged-out or evicted devices no longer receive stale FCM notifications.
  - Updated `MitraNotificationController` to filter `order_incoming` entries by `is_online`, absence of overdue commission invoices, and 15 km Haversine broadcast radius (excluding direct preferred-workshop matches), and added `payment_submitted` entries for `pending_confirmation` payments.
  - Added 4 regression tests in `tests/Feature/AuditBackendBugfixes171Test.php` (`336/336` PHPUnit tests, `2,766` assertions).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.22`.

## [1.6.21] - 2026-12-07

### Added
- **Account Role Auto-Detection in OTP & Password Reset Responses (`#173`, PR `#174`)**:
  - Updated `AuthController::requestOtp()`, `forgotPassword()`, and `resetPassword()` to include `data.role` (`user`/`mitra`) on HTTP `200` responses for registered non-admin accounts while keeping unregistered and admin `forgotPassword()` requests opaque without `data.role`.
  - Added regression coverage in `tests/Feature/AuthApiTest.php` and `tests/Feature/PasswordResetTest.php` (`332/332` PHPUnit tests, `2,739` assertions).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.21`.

## [1.6.20] - 2026-12-07

### Security
- **Public Auth/OTP Rate-Limiting & Approved KYC Document Lock (PR `#166`)**:
  - Registered dual-key `email + IP` named rate limiters in `AppServiceProvider` (`api-login`: 15/min IP & 10/min email; `api-otp-request`: 6/min IP & 4/min email; `api-otp-verify`: 10/min IP & 8/min email) attached in `routes/api.php` to prevent `X-Forwarded-For` spoofing bypass behind Azure reverse proxy.
  - Locked `MitraDocumentController::upload()` with HTTP `422` whenever a workshop verification is already `approved`, and extended `deleteManagedVerificationFile()` to clean up stale verification assets from `Storage::disk('public')` in addition to `local`.
  - Added 5 automated regression tests in `tests/Feature/AuthRateLimitTest.php` and `tests/Feature/MitraDocumentApiTest.php` (`330/330` PHPUnit tests, `2,728` assertions).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.20`.

## [1.6.19] - 2026-12-06

### Changed
- **Web Admin Login FLORA Illustration Refresh (`#169`, PR `#170`)**:
  - Replaced the legacy dark grey isometric `public/images/illustration_admin_login.png` with a custom sunlit urban dispatch studio FLORA AI illustration (`is2i-seedream-5-5-is2i`, quantized `1200x675` 16:9 PNG) aligned with MOGOKIN visual DNA.
  - Updated `resources/views/admin/auth/login.blade.php` showcase frame (`aspect-ratio: 16 / 9`, `outline: 1px solid oklch(1 0 0 / 0.1)`, `?v=1619`), refreshed `docs/readme/admin-login.png`, and added dimension validation (`1200x675`) in `AdminAuthWebTest` (`325/325` PHPUnit tests, `2,697` assertions).
  - Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.19`.

## [1.6.18] - 2026-12-06

### Fixed
- **Humanized Order Status Log Notes & Admin Login Email Placeholder (`#164`, PR `#165`; `#167`, PR `#168`)**:
  - Updated Web Admin login email placeholder from `admin@mogokin.id` to `"Masukkan email administrator"` (`resources/views/admin/auth/login.blade.php`, `AdminAuthWebTest`).
  - Added `ServiceStatusLog::statusLabel()`, `ServiceStatusLog::sanitizeNotes()`, and an Eloquent `notes` `Attribute` accessor so both new `MitraOrderController::updateStatus()` logs and legacy database status logs automatically render clean Indonesian phrases (`Status diperbarui menjadi Menuju Lokasi.`) without raw `snake_case` tokens across Mobile API and Web Admin (`Admin\OrderController::show`), backed by `UasMitraAssetSyncService::sanitizeLegacyStatusLogs()` reading `getRawOriginal('notes')` and `StatusLogNotesSanitizationTest` (`325/325` PHPUnit tests, `2,692` assertions).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.18`.

## [1.6.17] - 2026-12-06

### Fixed
- **Mitra Arrival GPS Sync & Web Admin Fleet Map SOS Pin (`#162`, PR `#163`)**:
  - Updated `UpdateStatusRequest` & `MitraOrderController::updateStatus` to accept optional `latitude`/`longitude` coordinates and snap partner coordinates cleanly to `pickup_latitude`/`pickup_longitude` on `tiba` when reported GPS is missing or within `<= 150m` (`<= 0.15 km` Haversine) of the TKP.
  - Exposed `mitra_id` in `active_orders` and `pickup_latitude`/`pickup_longitude` inside busy partners' `active_order` payload on `GET /admin/montir-sebaran` (`Admin\OverviewController`).
  - Applied explicit inline styling to Leaflet `sosIcon` (`36x36` centered radar pin), added dashed active-order `L.polyline` connectors when partner distance exceeds `~15m`, added side-by-side `anchorOffsetX = 14` offset when inspecting/awaiting payment within `<= 20m` of TKP, and added `scroll-margin-top: 84px` on `.map-section-card` and `#montir-map` (`resources/js/pages/Admin/Overview.vue`, `MitraArrivalAndOverviewMapTest`; `323/323` PHPUnit tests, `2,655` assertions).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.17`.

## [1.6.16] - 2026-12-06

### Added
- **UAS Clean Data & Complete 4 Legal Documents Sync (`#160`, PR `#161`)**:
  - Added `App\Services\UasMitraAssetSyncService`, Artisan command `mogokin:sync-uas-assets`, and idempotent migration `database/migrations/2026_12_06_000002_sync_uas_mitra_documents_and_clean_demo_data.php` (`DemoScenarioSeeder` integration) powered by a curated 19-file offline asset pool under `resources/assets/uas/` (`workshops`, `mechanics`, `riders`, `inspections`, open-source `DejaVuSans` fonts).
  - Generated all 4 private legal verification documents (`id_card_photo`, `workshop_photo`, `business_permit`, `mechanic_certificate` under `Storage::disk('local')`) and valid unique 16-digit dummy NIK numbers for every mitra account while strictly preserving existing `verification_status`, `rejection_reason`, and `verified_at`.
  - Diversified missing, broken, or duplicate-hash profile avatars onto `Storage::disk('public')` and replaced junk demo diagnoses (`bigger`, `tes`), tall mobile screenshots, missing inspection photos, and legacy `TRANSFER_BANK` status log notes.
- **High-Priority Data-Only Chat FCM & Grouped Unread Feeds (`#160`, PR `#161`)**:
  - Switched `MessageController::store` chat notifications to `FcmService::sendDataOnlyToUser()` carrying rich thread metadata (`type`, `service_request_id`, `service_code`, `message_id`, `sender_id`, `sender_name`, `recipient_role`, `sent_at_ms`, `message_preview`, `channel_id`) so Android bundles incoming chat bubbles cleanly per order using `MessagingStyleInformation`.
  - Added `Payment::methodLabel()` & `Payment::sanitizeNotes()` eliminating raw `TRANSFER_BANK` labels across order receipts and notifications, enriched `UserNotificationController` & `MitraNotificationController` with `order_status` and `invoice_id` metadata, and grouped unread order chat notifications into one clean entry per `service_request_id` (`319/319` PHPUnit tests, `2,635` assertions).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.16`.

## [1.6.15] - 2026-12-06

### Changed
- **OTP & Password Reset Email Redesign Opsi C (Urgent-First) (`#158`, PR `#159`)**:
  - Redesigned `resources/views/emails/otp.blade.php` and `resources/views/emails/otp-plain.blade.php` (`App\Mail\OtpVerificationMail`) with a dark `#0F172A` urgent-first verification banner, high-contrast centered 6-digit OTP box (`tracking`), context-aware copy for `login` vs `reset_password`, crisp inline FLORA hero illustration (`public/emails/illustration_otp_hero.png`) and logo (`public/emails/logo_mogokin_red.png`), and clean mobile-safe tables (`315/315` PHPUnit tests, `2,556` assertions).
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.15`.

## [1.6.14] - 2026-12-06

### Added
- **Distance-Based Automatic Call Fee Pricing & Web Admin `/admin/tarif` (`#154`, PR `#156`)**:
  - Added `app_settings` table migration (`database/migrations/2026_12_06_000001_create_app_settings_table.php`), `App\Models\AppSetting`, and `App\Services\CallFeePricingService` implementing Gojek/ShopeeFood-style distance billing (`base_fee = Rp 10.000` for `0-2 km`, `+ Rp 2.500/km` extra via `ceil(distance_km - base_distance_km)`, flat 24 hours).
  - Exposed public pricing rule endpoint `GET /api/pricing`, attached `pricing` config and per-workshop `estimated_call_fee`, `has_qris`, and `has_bank_account` to `GET /api/mitra` (`MitraPublicController::index`), initialized Haversine-locked `call_fee` in `ServiceRequestController@store` / `MitraOrderController@accept`, and enforced server-side call fee in `MitraOrderController@storeInspection` (optional `call_fee` in `StoreInspectionRequest`).
  - Added `/admin/tarif` SPA module (`Admin\PricingController`, `resources/js/pages/Admin/Pricing/Index.vue`, sidebar navigation in `AdminLayout.vue`, and `pricing.updated` activity log entries) with live preview calculator (`TestFeature: CallFeePricingTest`).
- **Overview Map 6-Color Operational Fleet Pins (`#155`, PR `#157`)**:
  - Enriched `GET /admin/montir-sebaran` (`Admin\OverviewController`) with `operational_state`, `operational_label`, `emergency_24h`, `active_order`, and `is_unassigned`, mapping mechanics cleanly into Emerald `#10B981` (`online_idle`), Sky `#2563EB` (`en_route`), Amber `#F59E0B` (`inspecting`), Violet `#7C3AED` (`waiting_payment`), Slate `#64748B` (`offline`), and Crimson pulsing SOS pins (`mencari_montir`).
  - Added 6-color interactive legend bar, `Tugas` drawer tab, and DOM-safe `buildMontirPopup` nodes in `resources/js/pages/Admin/Overview.vue` (`SecurityAuditFixTest` compliant; `312/312` PHPUnit tests, `2,499` assertions).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.14`.

## [1.6.13] - 2026-12-05

### Added
- Added `GET /api/mitra/documents` (`MitraDocumentController::index`) returning partner verification status, rejection reason, `verified_at`, saved `id_card_number` (NIK), and all 4 document slots (`id_card`, `workshop_photo`, `business_permit`, `mechanic_certificate`) with `uploaded`, `filename`, and `preview_url` (returns clean empty state HTTP 200 when uninitialized, HTTP 403 for non-mitra) (`#151`, PR `#152`).
- Added owner-only authenticated document preview streaming at `GET /api/mitra/documents/{type}` (`MitraDocumentController::show`) reading from private `Storage::disk('local')` with legacy fallback to `Storage::disk('public')`, strict allowlist validation (`422`), traversal guard (`..`), and cross-partner isolation (`404`/`403`) (`#151`, PR `#152`).
- Exposed `operational_hours` and `emergency_24h` on `GET /api/mitra` (`MitraPublicController::index`) so mobile workshop discovery displays live schedules and 24-hour emergency readiness (`#151`, PR `#152`).
- Added PHPUnit feature coverage in `MitraDocumentApiTest` and `MitraPublicListTest` (`307/307` passed, `2,436` assertions).

### Security
- Hardened `MitraDocumentController::upload()` with MIME-detected file extensions, 8-hex random filename suffixes, automatic storage rollback on database save failure, and post-save cleanup of replaced files under `verifications/`.

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.13`.

## [1.6.12] - 2026-12-05

### Added
- Converted all partner (Mitra) push notification types (`incoming_order`, `payment_proof_uploaded`, `payment_submitted`, `review_received`, `commission_paid`, `commission_rejected`, `commission_invoice`, `commission_created`, `commission_overdue`) in `FcmService::sendToUser()` to high-priority `data-only` FCM payloads (no top-level `notification` block) enriched with `rich_style`, `sub_text`, `illustration_key`, and `channel_id` so Android renders custom SOS RemoteViews and BigPicture cards cleanly without duplicate system banners (`#149`, PR `#150`).
- Enriched caller metadata across `ServiceRequestController`, `MitraOrderController`, `CommissionController`, and `CommissionBillingService` with `service_code`, `problem_type`, `pickup_address`, `distance_km`, `eta_minutes`, `amount_formatted`, `payment_method`, `rating`, `period_label`, and `invoice_id`.
- Added PHPUnit coverage in `FcmNotificationTest` verifying data-only CloudMessage payloads (`android.priority = high`, no notification block) and caller metadata (`301/301` passed, `2,397` assertions).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin SPA sidebar & login versions (`AdminLayout.vue`, `login.blade.php`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.12`.

## [1.6.11] - 2026-12-04

### Added
- Cross-tab Web Admin logout synchronization (`localStorage` event + Inertia `httpException` & `before` guards) displaying an accessible "Anda Telah Keluar" dialog with direct navigation back to `/admin/login?session_expired=1`, eliminating unresponsive Inertia iframe login modals when another tab logs out (`resources/js/app.js`, `resources/js/layouts/AdminLayout.vue`, `resources/js/pages/Admin/Overview.vue`).
- Server-side `401` JSON + `X-Mogokin-Session-Expired: 1` response for unauthenticated `X-Inertia` requests and version-change passthrough in `bootstrap/app.php`, `Admin\AuthController`, and `HandleInertiaRequests` (`AdminAuthWebTest`: 12/12 passed).

### Changed
- Redesigned Web Admin login page (`resources/views/admin/auth/login.blade.php`) into a responsive full-viewport split layout (`100dvh`) with fluid `clamp()` proportions and compact laptop height breakpoints (`1092x614` / `1366x768 @ 125%`, `1280x720`, `1440x900`, `1920x1080`, and mobile), real operational highlights, session-expired banner, and double-submit protection.
- Updated API health endpoint (`routes/api.php`), Web Admin sidebar version (`AdminLayout.vue`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.11`.

## [1.6.10] - 2026-12-04

### Fixed
- Replaced the placeholder inline SVG monogram in Web Admin `/admin/transaksi/print` (`resources/views/admin/transactions/print.blade.php`) with the official MOGOKIN logo (`public/emails/logo_mogokin_red.png`, embedded as a base64 data URI with asset fallback) and aligned the `MOGOKIN ADMIN` header wordmark with `AdminLayout.vue`.

## [1.6.9] - 2026-12-04

### Fixed
- Eliminated right-edge horizontal clipping on the Web Admin `/admin/transaksi` table at `1280px`+ viewports (even with the expanded sidebar) by introducing compact `.tx-table` cell rhythm and concise headers.
- Eliminated 12px right-edge digit clipping inside the A4 landscape sheet preview on `/admin/transaksi/print` by widening `.sheet` to `1180px` and compacting table cell padding.

## [1.6.8] - 2026-12-04

### Changed
- Redesigned Web Admin transaction print/PDF report (`resources/views/admin/transactions/print.blade.php`) with official MOGOKIN letterhead, A4 landscape screen preview sheet & sticky action toolbar, human-readable active filter badges, audit status pill, 4-card KPI & status/method breakdown grid, tabular-nums financial ledger table with grand total `tfoot` row, and verification footer.
- Enriched `Admin\TransactionController` (`printReport` and `index`) with human-readable filter labels (`Periode`, `Status`, `Metode`, `Bengkel`, `Pencarian`), status/method distribution summaries, and clean payment method labels (`Transfer Bank`, `QRIS`, `Tunai`).
- Polished `Admin/Transactions/Index.vue` to display formatted payment method labels instead of raw snake_case values, added `tabular-nums` alignment, and tightened column widths so the action column remains visible on laptop viewports.
- Updated API health endpoint (`routes/api.php`), Web Admin sidebar version label (`AdminLayout.vue`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.8`.

## [1.6.7] - 2026-12-04

### Added
- Rendered user and partner profile photos (`profile_photo_url`) with graceful initials fallback in Web Admin `Users/Index.vue` and `Users/Show.vue` (`app/Http/Controllers/Admin/UserController.php`).
- Added partner static QRIS preview (`qris_image_url`) with a clickable zoom lightbox modal and human-readable Indonesian weekly `operational_hours` formatting in `Admin/Users/Show.vue`.

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin sidebar version label (`AdminLayout.vue`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.7`.

## [1.6.6] - 2026-12-04

### Fixed
- Prevented full-page scroll jumps when opening `AdminSelect.vue` dropdowns across all 6 Web Admin SPA pages by computing `position: fixed` coordinates before mount, replacing ancestor-scrolling `el.scrollIntoView()` with internal listbox `scrollTop` math, using `focus({ preventScroll: true })`, and auto-closing the menu if its trigger scrolls out of view.
- Renamed the Overview map reset button from `Fokus Pin` to `Semua Pin`, automatically closed any open Leaflet popup and cleared drawer selection on click/filter change, and applied adaptive `paddingTopLeft` / `paddingBottomRight` in `fitMapToPins()` so markers never collide with the weather HUD or open workshop directory drawer (`resources/js/pages/Admin/Overview.vue`).

### Changed
- Updated API health endpoint (`routes/api.php`), Web Admin sidebar version label (`AdminLayout.vue`), `README.md`, and animated `docs/readme/hero-banner.svg` to `v1.6.6`.

## [1.6.5] - 2026-12-04

### Added
- User Notification Center API (`GET /api/notifications`, `PATCH /api/notifications/read`, `PATCH /api/notifications/read-all`, `PATCH /api/notifications/{id}/read`) and expanded Mitra notification feed with `review_received` (account), `commission_settled`, and `commission_warning` (finance) (GitHub #8, PR #10).
- Multi-photo inspection upload (max 4 photos via `inspection_photos[]` with legacy single `inspection_photo` fallback), `inspection_photos` JSON column migration on `service_requests`, and `inspection_photo_urls` response attribute (GitHub #9, PR #11).

### Changed
- Updated API health endpoint (`routes/api.php`) and Web Admin sidebar version label (`AdminLayout.vue`) to `v1.6.5`.

## [1.6.4] - 2026-12-03

### Added
- Regression tests covering overdue mitra exclusion in `GET /api/mitra` and `422` validation on overdue `preferred_mitra_id` in `POST /api/service-requests` (PR #141).

### Changed
- Moved the desktop sidebar collapse toggle button onto the outer shell layer cleanly overlapping the sidebar border with smooth width and label transitions in `AdminLayout.vue` and `resources/css/admin.css` (GitHub #5, PR #6).
- Removed the redundant floating Overview workshop directory pill button so only the right edge drawer handle remains in `Admin/Overview.vue` (GitHub #5, PR #6).
- Updated `README.md`, API health endpoint (`routes/api.php`), and Web Admin sidebar version label (`AdminLayout.vue`) to `v1.6.4`.

## [1.6.3] - 2026-12-03

### Added
- Desktop collapsible sidebar toggle (`240px` / `76px`) in `AdminLayout.vue` and `resources/css/admin.css` (#129, PR #130).
- Full-width Overview map with animated right slide-over workshop & SOS directory drawer, floating edge handle, Escape shortcut, `ResizeObserver`, weather HUD offset, and desktop `flyTo` pan compensation in `Admin/Overview.vue` (#136, PR #138).

### Changed
- Migrated commission rejection modal to `AdminConfirmModal` (`variant="danger"`) and upgraded proof preview to animated `Teleport` dialog with Escape/backdrop dismissal in `Admin/Commissions/Index.vue` (#133, PR #137).
- Eliminated N+1 review queries in `MitraPublicController::index()` using a single grouped `COUNT`/`AVG` aggregation query (PR #139).
- Updated API health endpoint (`routes/api.php`) and Web Admin sidebar version label (`AdminLayout.vue`) to `v1.6.3`.

### Fixed
- Raised `AdminSelect.vue` dropdown `z-index` (`10050`) above `AdminConfirmModal` backdrop (`9999`) so dropdowns inside modals remain visible and clickable (#129, PR #130).
- Enforced overdue commission blocking (`403 commission_overdue`) in `MitraOrderController::authorizeVerifiedActiveMitra()`, excluded overdue workshops from `GET /api/mitra`, and rejected overdue `preferred_mitra_id` (`422`) in `ServiceRequestController::store()` (#131, PR #135, PR #139).
- Synchronized `unread_messages_count`, `profile_photo`, and descending `statusLogs` ordering (`reorder('status_at', 'desc')->orderBy('id', 'desc')`) across `AuthController`, `MitraOrderController`, and `ServiceRequestController` (#131, PR #135, PR #139).
- Hardened `MitraCommissionController::uploadProof()` with MIME-detected extensions, 8-hex random filenames, DB-failure file rollback, and guarded old-proof cleanup (#132, PR #134).

## [1.6.2] - 2026-12-03

### Added
- Added `PUT /api/service-requests/{id}/review` endpoint (`ServiceRequestController::updateReview`) allowing customers to edit their review within 24 hours of order completion.
- Exposed `unread_messages_count` on `GET /api/service-requests/{id}` to power two-way unread chat badges for both User and Mitra apps.
- Added reusable animated `AdminConfirmModal.vue` component across Web Admin SPA with reduced-motion and Escape-key support.

### Changed
- Replaced all remaining native browser `window.confirm()` / `confirm()` dialogs in Web Admin (`Verifications/Show.vue`, `Users/Show.vue`, `Commissions/Index.vue`) with `AdminConfirmModal.vue`.
- Redesigned and polished `Admin/Users/Show.vue` (moved Suspend Account form into modal to eliminate header layout jump, upgraded hero profile card, contact/workshop tiles, activity KPI grid, and moderation summary).
- Updated API health endpoint (`routes/api.php`) and Web Admin sidebar version label (`AdminLayout.vue`) to `v1.6.2`.

## [1.6.1] - 2026-12-02

### Changed
- Updated API health endpoint (`routes/api.php`) and Web Admin sidebar version label (`AdminLayout.vue`) to `v1.6.1`.

### Fixed
- Filtered `all_mitras_declined` candidate calculation to the 15 km service radius and dispatched fallback broadcast FCM notifications when a preferred workshop declines an order (#119, PR #125).
- Displayed inline validation error feedback in `Admin/Users/Show.vue` when clicking Suspend Account without selecting a reason (#120, PR #123).
- Moved `ServiceStatusLogObserver` FCM dispatch into `DB::afterCommit()` and standardized order eager-loading in `MitraOrderController` (#121, PR #126).
- Included `menunggu_pembayaran` orders in the Overview SOS map and synchronized active online mechanic / pending verification metric counts (#122, PR #124).

## [1.6.0] - 2026-12-02

### Added
- Exposed eager-loaded `statusLogs` on `GET /api/service-requests` (`ServiceRequestController::index()`) so mobile order history details render status timelines immediately without pop-in delay (#107, PR #108).
- Added reusable `AdminSelect.vue` dropdown control and expanded `config/suspend.php` preset suspension reasons across Web Admin SPA tables (#109, PR #110).

### Changed
- Upgraded Web Admin Overview dashboard (`Overview.vue`, `OverviewController`) charts/metrics and aligned dropdown/filter controls across Users, Transactions, Commissions, Notifications, and Activity Logs (`v1.6.0`) (#109, PR #110).
- Allowed optional `payment_proof` uploads on `StorePaymentRequest` and synchronized mechanic live status/location telemetry endpoints (`#107`, PR `#108`).

### Fixed
- Synced `ServiceStatusLog` ordering and FCM notification dispatch guards alongside updated feature test coverage in `PaymentProofAndConfirmApiTest`, `FcmNotificationTest`, `AdminUserManagementTest`, and `AdminUserSuspensionTest` (#107, #109).

## [1.5.2] - 2026-12-01

### Changed
- Added bounded 15-second SMTP connection timeout (`MAIL_TIMEOUT`) in `config/mail.php` and updated API health/sidebar version labels to `v1.5.2`.

### Fixed
- Prevented silent OTP failures when SMTP is enabled by rolling back OTP cache/rate-limit and password reset token state and returning HTTP `503` on delivery errors in `Api\AuthController::requestOtp()` and `forgotPassword()`, with regression test coverage in `AuthApiTest`.

## [1.5.1] - 2026-12-01

### Changed
- Increased default `SESSION_LIFETIME` from `120` to `1440` minutes (24 hours) in `config/session.php` and `.env.production.example`, and updated API health/sidebar version labels to `v1.5.1`.

### Fixed
- Prevented manual `/admin/logout` and non-admin guard rejections in `Admin\AuthController` from cycling the shared admin `users.remember_token` across other browsers/tabs by using `Auth::guard('web')->logoutCurrentDevice()`, preserved `old('remember')` state in the admin login form, and added regression coverage in `AdminAuthWebTest`.

## [1.5.0] - 2026-12-01

### Added
- Dispatched `order_status_progress` data-only high-priority FCM payloads from `ServiceStatusLogObserver` via `FcmService::sendDataOnlyToUser()` to power Live Order Progress Notifications on Android (#84, PR #98).
- Exposed `profile_photo` paths for workshops and customers across `GET /api/mitra` and service-request order APIs (#99).
- Added manual and automatic data-table refresh controls across Web Admin SPA modules (#94, PR #105).

### Changed
- Filtered the Web Admin real-time fleet map (`/admin/overview`) to approved mechanics only with automatic `fitBounds()` framing and 15-second live polling (#100).
- Simplified Web Admin user management filters and status metrics to a clean 2-state model (`Aktif` / `Suspended`) (#89, PR #96).
- Removed unnecessary decimal digits on Web Admin nominal displays (#87, PR #101) and updated sidebar version label to `v1.5.0`.

### Fixed
- Added server-side static QRIS/bank guards, orphan `payment_proof` cleanup, and online verification guard for `preferred_mitra_id` orders (#90, #91, PR #97).
- Enforced a 24-hour post-completion deadline for submitting order reviews (#88, PR #102).
- Improved mobile responsiveness for verification document grids in `Verifications/Show.vue` (#93, PR #104) and froze simulated clock time in `AdminOverviewTest` (#92, PR #103).

## [1.4.4] - 2026-11-30

### Fixed
- Prevented deleting vehicles with existing `service_requests` history (HTTP `409`) in `VehicleController::destroy()` to protect order, payment, review, and commission records from `cascadeOnDelete()`, wrapped vehicle deletion and automatic `is_primary` promotion of the newest remaining vehicle inside `DB::transaction`, moved photo deletion after transaction commit, and added `VehicleDeleteGuardTest` (#85).

## [1.4.3] - 2026-11-29

### Added
- Added static workshop QRIS image support: nullable `qris_image` column on `users`, `POST /api/mitra/qris` and `DELETE /api/mitra/qris` endpoints with safe `mitra_qris` storage cleanup, `qris_image` exposure across auth/profile/service-request API responses, and feature tests (#76).

### Fixed
- Added strict time-range validation (`close > open`) on `PUT /api/mitra/operating-hours` along with regression tests (#81).

## [1.4.2] - 2026-11-27

### Added
- Added global Web Admin CSS classes (`.btn-primary`, `.form-label`, `.section-title`, `.summary-pill`, `.alert`, `.alert-warning`), `pending_confirmation` filter/badges across Transactions, Verifications, and print views, Inertia `<Pagination>` & `watch(filters)` in Commissions and Audit Trail, SPA navigation on Overview SOS popup links, and commission action audit logging (`commission.generated`, `commission.approved`, `commission.rejected`) (#72).
- Included mitra bank account details (`bank_name`, `bank_account_number`, `bank_account_holder`) on `GET /api/service-requests` and `GET /api/service-requests/{id}` for customer Transfer Bank display, plus 11 regression tests in `AuditV141BugfixesTest` (#75).

### Fixed
- Exposed `is_commission_overdue_locked` and `suspend_reason` across login, OTP verify, register, and profile payloads; normalized email case (`LOWER(email)`) across auth/OTP/reset endpoints; allowed overdue-locked mitras to update `PATCH /api/fcm-token` with `PersonalAccessToken::exists` guard (#74).
- Fixed Carbon `!Y-m` date overflow on days 29-31 in `CommissionBillingService` & `MitraCommissionInvoice`, prevented premature mitra reactivation while another past-due invoice remains `unpaid`/`pending_review`, aligned `is_overdue_locked` on `GET /api/mitra/commissions`, and standardized WIB (`Asia/Jakarta`) boundaries in `OverviewController` & `AdminActivityLogController` (#74).
- Cleaned up orphan `problem_photo` and `inspection_photo` files when requests fail or conflict (HTTP 409/422) (#73, #75).

### Security
- Rejected arbitrary string photo paths in `VehicleController` and `StoreInspectionRequest` (file uploads only) with strict `vehicles/` prefix deletion guard; tightened `MitraOrderController::decline()`, `MitraNotificationController` exclusive preferred-mitra filtering, and `VerificationController::approve()` `suspend_reason` reactivation guard (#73).

## [1.4.1] - 2026-11-27

### Added
- Included `id`, `service_request_id`, `customer_name`, `vehicle_label`, `problem_type`, and `pickup_address` in `recent_transactions` (expanded to latest 20 completed transactions) on `GET /api/mitra/earnings` with eager-loaded `user` and `vehicle` relations (#70).

### Fixed
- Fixed `scripts/backup.sh` for non-interactive cron execution (removed `-t` TTY flag on `docker exec`) and added automatic Dokploy/Compose PostgreSQL container name detection.

## [1.4.0] - 2026-11-26

### Added
- Multi-device FIFO authentication (up to 3 active Sanctum tokens per account with per-device FCM tokens), active mitra order sync (`GET /api/mitra/orders/active`), and mitra notifications API (`GET /api/mitra/notifications`, `PATCH /api/mitra/notifications/read`) (#51).
- Payment proof upload (`payment_proof`, `pending_confirmation` status) for QRIS/transfer payments, mitra payment confirmation endpoint (`POST /api/mitra/orders/{id}/confirm-payment`), and payment proof preview in Web Admin (#44).
- Monthly 10% platform commission billing (`mitra_commission_invoices`, `commissions:generate` & `commissions:enforce-overdue` Artisan commands, `/api/mitra/commissions`, and Web Admin `/admin/komisi` approval/rejection with automatic reactivation) (#52).
- Admin activity audit trail (`admin_activity_logs` and read-only `/admin/aktivitas` filterable view) recording verification approvals/rejections and user account status actions (#50).
- Specific workshop selection (`preferred_mitra_id`) with a 45-second exclusive offer window and automatic broadcast fallback when declined, offline, unverified, or timed out (#64).
- All-mitras-declined signal (`all_mitras_declined`, `last_decline_reason`) on `GET /api/service-requests/{id}` (#55).
- Web Admin UI polish: live SOS emergency order markers with manual map refresh on `/admin/overview` (#48), pending verification badge, global toast stack, accessible suspend confirmation modal, skeleton loaders, empty states (#49), city map login illustration (#56), and Inter/Plus Jakarta Sans/JetBrains Mono typography.

### Changed
- Standardized Notification Log status column labels to `Status Log` (`Terkini` / `Riwayat`) (#47) and streamlined Admin dropdown navigation (#43).

### Fixed
- Resolved HTTP 409 payment deadlock when retrying `pending`/`failed` payment records (#46).
- Allowed overdue-commission mitra accounts to sign in and read `GET /api/profile` so they can access billing and upload commission transfer proofs while blocking operational endpoints (#62).
- Blocked unverified (`pending`/`rejected`) mitra accounts from toggling Online (`mitra_unverified`) (#65).
- Restricted chat message submission (`POST /api/service-requests/{id}/messages`) strictly to active ongoing orders while preserving read history (#67).
- Prevented concurrent double active orders for both riders and mitras via `DB::transaction` + `lockForUpdate()` (#63) and blocked mitra cancellation once an order enters `menunggu_pembayaran` (#66).

## [1.3.0] - 2026-11-25

### Added
- Moved Web Admin `Administrator` navigation from the left sidebar into an interactive top-right profile dropdown menu (`Lihat Detail Akun Admin`, `Daftar Administrator`, and `Keluar`) in `AdminLayout.vue` (#39).
- Expanded inspection photo upload limit to 5 MB with strict image MIME validation (`jpg, jpeg, png, webp`) and MIME-safe file extension storage (#38).

### Fixed
- Permanently ensured `/var/lib/nginx/tmp/{client_body,proxy,fastcgi}` ownership (`www-data:www-data`) and permissions in `docker/entrypoint.sh` to prevent HTTP 500 multipart upload failures in production (#38).
- Fixed timezone handling (UTC vs WIB), metrics accuracy, query parameter validation, and verification actions across Web Admin (#32).
- Hardened mitra accept/decline authorization, database transaction locking during inspection/status transitions, and re-verification state resets (#31).
- Protected admin account deletion, cascade transaction handling, and session/token revocation on user suspension (#30).

### Security
- Sanitized Leaflet map popup HTML and SVG fallbacks, hardened vehicle photo upload validation, and enforced rate limits on OTP password resets (#29).

## [1.2.0] - 2026-11-24

### Added
- Migrated the Web Admin to an Inertia v3 and Vue 3 SPA across Overview (including Leaflet maps), Order Details, Workshops, Transactions, Users, Notifications, and Administrators.
- Added the `POST /api/service-requests/{id}/cancel` endpoint for rider cancellations.
- Added preset suspension reasons and average workshop-partner ratings in user management.
- Deployed the production Web Admin and API on Azure with Dokploy-managed HTTPS.

### Changed
- Made phone validation nullable where a phone number is optional.
- Limited the service-request radar cache TTL to 60 minutes and filtered declined workshops per partner.

### Fixed
- Prevented duplicate active `mencari_montir` service requests for the same rider.

## [1.1.0] - 2026-11-23

### Added
- Established the Inertia v3 and Vue 3 SPA foundation with the Administrators module and a responsive navigation drawer.

### Changed
- Unified the password-reset OTP routes and email presentation.

## [1.0.0]

### Added
- Initial UTS release with a Sanctum REST API, Blade-based Web Admin, and PostgreSQL persistence.
