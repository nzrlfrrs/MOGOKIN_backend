<div align="center">

  <a href="https://git.informatikapolines.id/kai/mogokin-web-laravel/releases/tag/v1.6.28">
    <img src="docs/readme/hero-banner.svg" alt="MOGOKIN Backend Animated Banner" width="100%" />
  </a>

  <br/><br/>

  <img src="public/images/logo.png" alt="MOGOKIN Logo" width="124" />

  <h1>MOGOKIN Backend API &amp; Web Admin SPA</h1>

  <p><strong>On-Demand Roadside Assistance Dispatch Engine, Sanctum REST API, and Real-Time Operations Dashboard.</strong></p>

  <p>
    <a href="https://git.informatikapolines.id/kai/mogokin-web-laravel/releases/tag/v1.6.28"><img src="https://img.shields.io/badge/Gitea_Release-v1.6.28-16A34A?style=for-the-badge&logo=gitea&logoColor=white" alt="Gitea Release v1.6.28" /></a>
    <a href="https://github.com/nzrlfrrs/MOGOKIN_backend/releases/tag/v1.6.28"><img src="https://img.shields.io/badge/GitHub_Mirror-v1.6.28-0F172A?style=for-the-badge&logo=github&logoColor=white" alt="GitHub Mirror v1.6.28" /></a>
    <a href="https://mogokin-api.indonesiacentral.cloudapp.azure.com/admin/login"><img src="https://img.shields.io/badge/Live_Demo-Azure_24%2F7-16A34A?style=for-the-badge&logo=microsoftazure&logoColor=white" alt="Live Demo Azure 24/7" /></a>
    <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.4-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.4" /></a>
    <a href="https://laravel.com/"><img src="https://img.shields.io/badge/Laravel-12_Sanctum-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 12" /></a>
    <a href="https://vuejs.org/"><img src="https://img.shields.io/badge/Admin_SPA-Inertia_+_Vue_3-4FC08D?style=for-the-badge&logo=vuedotjs&logoColor=white" alt="Inertia Vue 3" /></a>
    <a href="https://www.postgresql.org/"><img src="https://img.shields.io/badge/PostgreSQL-16-4169E1?style=for-the-badge&logo=postgresql&logoColor=white" alt="PostgreSQL 16" /></a>
    <img src="https://img.shields.io/badge/PHPUnit-353%2F353_Passed-22C55E?style=for-the-badge&logo=phpunit&logoColor=white" alt="PHPUnit 353 Passed" />
    <a href="https://www.figma.com/design/O49bK7rqAGgCQ2A5ng9vdm/MOGOKIN?node-id=0-1"><img src="https://img.shields.io/badge/UI%2FUX-Figma-F24E1E?style=for-the-badge&logo=figma&logoColor=white" alt="Figma" /></a>
    <img src="https://img.shields.io/badge/License-MIT-0F172A?style=for-the-badge" alt="License MIT" />
  </p>

  <p>
    <a href="#-executive-summary">Executive Summary</a> &bull;
    <a href="#-visual-previews">Visual Previews</a> &bull;
    <a href="#-key-features">Key Features</a> &bull;
    <a href="#-system-architecture--tech-stack">Architecture</a> &bull;
    <a href="#-project-directory-structure">Structure</a> &bull;
    <a href="#-getting-started--setup-guide">Setup Guide</a> &bull;
    <a href="#-team--credits">Team &amp; Credits</a>
  </p>

</div>

---

## 📌 Executive Summary

Motorists experiencing sudden vehicle breakdowns often face panic, unverified roadside pricing, and difficulty sharing exact pickup coordinates with nearby workshops. **MOGOKIN Backend** serves as the central transactional engine and administrative control tower for the MOGOKIN ecosystem (**PBL-202601-07, Politeknik Negeri Semarang**).

Built with **Laravel 12**, **Laravel Sanctum**, **Inertia v3 + Vue 3**, and **PostgreSQL 16**, this repository powers both the REST API for the [MOGOKIN Mobile Flutter App (Gitea Primary)](https://git.informatikapolines.id/kai/mogokin-mobile-flutter) (Motorist &amp; Partner Mechanic roles) and the **100% SPA Web Admin Dashboard** running 24/7 on Azure Jakarta via Dokploy HTTPS (deployed directly from Gitea `kai/mogokin-web-laravel`). It guarantees race-safe order matching (`lockForUpdate()`), transparent 10%/90% direct-payment reconciliation without internal wallets, monthly commission invoicing, and full administrative audit trails.

---

## 🖼️ Visual Previews

Captured from the Web Admin SPA deployment (`v1.6.28` live) at [mogokin-api.indonesiacentral.cloudapp.azure.com](https://mogokin-api.indonesiacentral.cloudapp.azure.com/admin/login):

<table>
  <tr>
    <td width="50%" align="center">
      <b>Admin Portal Login</b><br/><br/>
      <img src="docs/readme/admin-login.png" alt="MOGOKIN Admin Login Portal" width="100%" style="border-radius: 12px; box-shadow: 0 8px 24px rgba(15,23,42,0.14);" /><br/>
      <em>Split-screen internal admin authentication with sunlit FLORA AI urban dispatch studio illustration.</em>
    </td>
    <td width="50%" align="center">
      <b>Real-Time KPI &amp; SOS Fleet Map</b><br/><br/>
      <img src="docs/readme/admin-overview.png" alt="MOGOKIN Admin Overview and Live SOS Map" width="100%" style="border-radius: 12px; box-shadow: 0 8px 24px rgba(15,23,42,0.14);" /><br/>
      <em>Live KPI cards (period filters) paired with Leaflet real-time mechanic standby and pulsing SOS order pins.</em>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <b>Workshop KYC Verification</b><br/><br/>
      <img src="docs/readme/admin-verifications.png" alt="MOGOKIN Workshop Verification Panel" width="100%" style="border-radius: 12px; box-shadow: 0 8px 24px rgba(15,23,42,0.14);" /><br/>
      <em>Filterable partner onboarding queue with KTP/NIB/workshop photo preview and 7-day SLA enforcement.</em>
    </td>
    <td width="50%" align="center">
      <b>Monthly 10% Commission Billing</b><br/><br/>
      <img src="docs/readme/admin-commissions.png" alt="MOGOKIN Monthly Commission Billing" width="100%" style="border-radius: 12px; box-shadow: 0 8px 24px rgba(15,23,42,0.14);" /><br/>
      <em>Automated monthly partner commission invoices, transfer proof verification, and auto-reactivation workflow.</em>
    </td>
  </tr>
</table>

---

## 🚀 Key Features

### 📍 Geo-Spatial Dispatch &amp; Order State Machine
- **Haversine Proximity Radar (`GET /api/mitra/orders/nearby`) &amp; Distance Call Fee Pricing (`#154`)**: Computes real-time distances from online verified mechanics with per-partner decline filtering, 60-minute radar TTL, and Gojek-style automatic call fee calculation (`CallFeePricingService`, default `Rp 10.000` for `0-2 km` + `Rp 2.500/km` extra, flat 24h) locked on order acceptance, exposed at `GET /api/pricing`, and attached as `estimated_call_fee`, `has_qris`, and `has_bank_account` on `GET /api/mitra`.
- **Preferred Workshop Priority (`preferred_mitra_id`)**: Grants a 45-second exclusive offer window to a rider's chosen **online & verified** workshop before automatically falling back to nearby broadcast if declined, offline, unverified, or timed out.
- **Race-Safe 7-Step Lifecycle, Multi-Photo Inspection, Humanized Status Logs &amp; 24-Hour Edit Review**: Enforces sequential state transitions (`mencari_montir` &rarr; `diterima` &rarr; `menuju_lokasi` &rarr; `tiba` &rarr; `inspeksi` &rarr; `menunggu_pembayaran` &rarr; `selesai`) inside `DB::transaction` + `lockForUpdate()`, prevents concurrent double active orders, humanizes `ServiceStatusLog` status notes (`Status diperbarui menjadi Menuju Lokasi.`) via controller + model `Attribute` accessor across API and Web Admin (`#167` / PR `#168`), supports **multi-photo inspection uploads (up to 4 photos via `inspection_photos[]` with legacy `inspection_photo` fallback, JSON column migration, and `inspection_photo_urls` output)** (`#9` / PR `#11`), enforces static QRIS/bank guards, filters `all_mitras_declined` to the 15 km radius, exposes `PUT /api/service-requests/{id}/review` for 24-hour review editing (`422` thereafter), and orders `statusLogs` DESC cleanly via `reorder()`.
- **User &amp; Mitra Notification Centers, Data-Only Chat FCM (`#160`), Rich Mitra FCM (`#149`) &amp; Chat Unread Count**: Provides dedicated **Rider Notification Center endpoints (`GET /api/notifications`, `PATCH /api/notifications/read`, `/read-all`, `/{id}/read`)** alongside expanded **Mitra notification feeds (`review_received`, `commission_settled`, `commission_warning`)** (`#8` / PR `#10`), groups unread order chat notifications per `service_request_id` with `order_status`/`invoice_id` metadata &amp; normalized `Transfer Bank` payment labels (`#160` / PR `#161`), dispatches chat pushes via high-priority `data-only` FCM payloads for Android `MessagingStyle` thread bundling, routes all partner push events (`incoming_order`, `payment_proof_uploaded`, `payment_submitted`, `review_received`, `commission_*`) through rich `data-only` payloads (`#149` / PR `#150`), and eliminates N+1 review queries via grouped `COUNT`/`AVG` aggregation.
- **UAS Clean Data &amp; 4 Legal Documents Sync (`#160`, PR `#161`)**: `UasMitraAssetSyncService` + `mogokin:sync-uas-assets` + idempotent migration populate all 4 private legal KYC documents (KTP, workshop photo, NIB, mechanic certificate) for every workshop while strictly preserving `verification_status`/`rejection_reason`/`verified_at`, diversify duplicate/missing avatars, and clean test diagnoses &amp; inspection photos automatically on deploy.
- **Two-Way Order Chat &amp; Decline Signaling**: Dedicated `order_messages` endpoints restricted strictly to active ongoing orders (`422` when completed/cancelled) plus `all_mitras_declined` real-time fallback signaling.

### 🔐 Multi-Role Auth, Multi-Device Sync &amp; Hardening
- **Multi-Device FIFO Sanctum Auth**: Allows up to **3 concurrent active devices** per user/partner account with per-device FCM push tokens and automatic FIFO eviction of the oldest session.
- **HTML Email OTP &amp; Password Reset with Account Role Detection (`#158`, PR `#159`; `#173`, PR `#174`)**: Branded Opsi C urgent-first dark-banner HTML + plain-text OTP login (5-minute TTL, max 5 attempts, 60s rate limit) and isolated 10-minute password reset templates featuring inline FLORA hero artwork (`illustration_otp_hero.png`), revoking all previous Sanctum sessions on reset, returning `data.role` (`user`/`mitra`) cleanly for registered non-admin accounts (`#173` / PR `#174`) so mobile auto-switches role UI & routing seamlessly while keeping unregistered/admin forgot-password responses opaque, backed by bounded 15s SMTP timeout handling (`503` fail-loud).
- **Async Queue Worker, Multi-Channel Alerts, Redis 7 Stack &amp; GD Photo Optimizer (`v1.6.28`)**: Adds a dedicated `www-data` Supervisor queue worker (`docker/supervisord.conf`), offloads FCM pushes (`SendFcmPushJob`), OTP/reset emails (`SendOtpMailJob`), and alert webhooks (`SendOperationalAlertJob`) off PHP-FPM when `QUEUE_CONNECTION != sync`, upgrades `OperationalAlertService` with native **Discord Rich Embed**, **Telegram HTML** (`?chat_id=` / `MOGOKIN_ALERT_TELEGRAM_CHAT_ID`), and `php artisan mogokin:test-alert`, adds `phpredis` + `redis:7-alpine` (`64MB` LRU) to `Dockerfile` &amp; `docker-compose.yml`, and optimizes oversized uploaded photos (`>1600px`) asynchronously via native PHP GD (`ImageOptimizerService` + `OptimizeUploadedImageJob`).
- **Pre-Launch Rate Limiting, Concurrency Safety, CSPRNG OTP &amp; Proactive Alerting (`#180`, `#181`, `#183`)**: Extends rate limiting across `api-register` (10/IP, 5/email), `api-forgot-password` (10/IP), `api-reset-password` (15/IP), global `throttle:api` (120/min user, 60/min guest), and `throttle:api-upload` (20/min) with unified JSON `429` + `Retry-After` responses; switches OTP generation to `random_int()` CSPRNG; guards concurrent `register()` duplicate emails (`422`) and daily `MGN-YYYYMMDD-XXXX` sequence generation via PostgreSQL `pg_advisory_xact_lock` + bounded retry; scopes Nginx `client_max_body_size` (`25M` global, `105M` isolated to `/admin/app-release`) and tunes PHP-FPM (`pm.max_children = 24`); and adds `MonitorApiPerformance` (`X-Response-Time-Ms`), slow-query (`>=500ms`) &amp; slow-request (`>=1500ms`) + 5xx exception hooks via `OperationalAlertService` (with deduped optional webhook), `scripts/prelaunch_stress_test.py`, and `docs/PRELAUNCH_READINESS_REPORT.md`.
- **Strict Trust-Boundary Guards, Audit Consistency (`#171`, PR `#172`), Dual-Key Rate-Limiting (`PR #166`), Private Document Streaming (`#151`) &amp; Overdue Commission Enforcement**: Enforces dual-key `email + IP` rate-limiting (`api-login`, `api-otp-request`, `api-otp-verify`) resistant to `X-Forwarded-For` spoofing, locks re-uploads of `approved` workshop KYC documents (`422`) and cleans legacy `public` disk files (`PR #166`), prevents zero-total inspection order deadlocks (`#171` / PR `#172`), protects manual Admin suspensions from overdue billing overwrites, syncs `users.fcm_token` on logout and FIFO eviction, filters partner notification feeds by online status, overdue guard, 15 km radius, and pending payment confirmations, blocks `admin` role on mobile APIs (`403`), blocks unverified partners from toggling Online (`mitra_unverified`), blocks overdue partners on `MitraOrderController` (`403 commission_overdue`), excludes overdue workshops from `GET /api/mitra` while exposing `operational_hours` &amp; `emergency_24h`, rejects overdue `preferred_mitra_id` (`422`), serves partner KYC status (`GET /api/mitra/documents`) and owner-only private document streams (`GET /api/mitra/documents/{type}`) with MIME-safe hardened uploads &amp; old-file cleanup, sanitizes Leaflet popup DOM &amp; SVG fallbacks, and permits selective login/profile reads for commission-overdue partners so they can settle invoices cleanly.

### 💳 Direct-Payment Reconciliation &amp; 10% Commission Billing
- **Zero-Wallet Business Model**: `FinancialService::splitPayment()` automatically splits every settled order into **10% platform fee** and **90% partner earnings** directly per transaction with no internal wallet or withdrawal balance.
- **Payment Proof &amp; Mechanic Confirmation**: Supports `tunai`, `qris`, and `transfer_bank` with optional 5 MB MIME-validated proof uploads (`pending_confirmation`), partner confirmation endpoint (`POST /api/mitra/orders/{id}/confirm-payment`), and Web Admin proof previews.
- **Automated Monthly Commission Billing**: Includes `mitra_commission_invoices`, scheduled Artisan commands (`commissions:generate` &amp; `commissions:enforce-overdue`), hardened `MitraCommissionController::uploadProof()` (MIME-detected extensions, 8-hex random filenames, DB-failure rollback, and safe old-proof cleanup), partner invoice APIs (`/api/mitra/commissions`), and Web Admin approval/rejection with automatic account reactivation.

### 🖥️ 100% Web Admin SPA &amp; Cloud Operations
- **Inertia v3 + Vue 3 Dashboard (`v1.6.28`)**: Zero-reload SPA featuring a full-viewport responsive executive login split screen (`100dvh`, sunlit FLORA AI urban dispatch studio `16:9` showcase `#169`, clean email placeholder `#164`, consistent across `1366x768 @ 125%` through `1920x1080`), multi-tab session-expiry detection with a clean **"Anda Telah Keluar"** redirect dialog (`401` + `X-Mogokin-Session-Expired` + cross-tab `localStorage` sync), outer-layer desktop collapsible sidebar toggle (`240px` / `76px` with smooth transitions), **spatial-origin dropdown transitions (`AdminSelect.vue` top/bottom origin &amp; `AdminLayout.vue` `profile-pop` `top right`) + consistent `scale(0.96)` tactile button press (`#177` / PR `#178`)**, Overview analytics + full-width **6-color Leaflet operational fleet map (`#155`, `#162`: Siaga `#10B981`, OTW `#2563EB`, Inspeksi `#F59E0B`, Bayar `#7C3AED`, Luring `#64748B`, inline pulsing `36x36` SOS `#E11D2E` pins, dashed active-order route lines, side-by-side pin offset on arrival, sticky-topbar scroll clearance, and TKP GPS sync on `tiba`)** with interactive legend &amp; `Tugas` drawer tab (15s polling, weather HUD, and `Semua Pin` adaptive fit-bounds reset), live **Distance Call Fee Management (`/admin/tarif`)**, **Mobile APK Release &amp; Auto-Update Distribution (`/admin/app-release`, `GET /api/app-version`, `GET /api/app-version/apk` with SHA-256 verification and `100M` Nginx/PHP upload support `#175`)**, Order Timeline Details, responsive Workshop Verification, Transaction Reconciliation (integer Rupiah, formatted method badges, CSV export, and corporate A4 landscape Print/PDF report with official MOGOKIN letterhead, readable filters, status/method breakdown, and grand total footer), redesigned `Users/Index.vue` &amp; `Users/Show.vue` with real profile avatars, formatted weekly hours, QRIS zoom preview, &amp; modalized Suspend with inline validation, `AdminConfirmModal.vue` (`danger`/`warning`/`info`/`success`), scroll-safe elevated `AdminSelect.vue` (`z-index: 10050`), Commission Billing (`/admin/komisi` animated rejection &amp; `Teleport` proof modals), auto/manual refresh, **UAS Roleplay Demo Script &amp; Live Azure Account Verification (`docs/ROLEPLAY_DEMO_UAS.md`, `#148` / PR `#179`)**, and Activity Audit Trail.
- **24/7 Production Infrastructure**: Containerized with PHP 8.4-FPM Alpine (`phpredis` + `gd`), Nginx (atomic `limit_req_zone`), Supervisor (`php-fpm` + `nginx` + `queue-worker`), PostgreSQL 16, and Redis 7 Alpine; deployed on **Azure Indonesia Central (Jakarta)** via Dokploy HTTPS with automated daily PostgreSQL backups (`scripts/backup.sh`, 02:00 WIB cron, 14-day retention).

---

## 🏗️ System Architecture &amp; Tech Stack

```mermaid
graph TD
    U[Motorist App - Flutter] -->|HTTPS REST + Sanctum| P[Dokploy Traefik SSL Proxy]
    M[Partner Mechanic App - Flutter] -->|HTTPS REST + Sanctum| P
    A[Web Admin Browser] -->|HTTPS Inertia v3 SPA| P

    P --> N[Nginx + PHP 8.4-FPM Container]
    N --> API[Laravel 12 API Controllers]
    N --> SPA[Inertia + Vue 3 Admin Controllers]

    API -->|Eloquent + Row Locking| DB[(PostgreSQL 16)]
    SPA -->|Eloquent + Audit Trail| DB
    API -->|Status Observer| FCM[Firebase Cloud Messaging]
    API -->|OTP & Reset| SMTP[Mail / OTP Service]
    DB -->|Daily 02:00 WIB Cron| BK[Compressed SQL Backups]
```

| Layer | Technology | Purpose |
| :--- | :--- | :--- |
| **Backend Framework** | Laravel 12 (PHP 8.4) | REST API, business logic, queue/observer events, Artisan schedulers |
| **Authentication** | Laravel Sanctum + Session Guard | Multi-device FIFO Bearer tokens (mobile) &amp; hardened web sessions (admin) |
| **Web Admin SPA** | Inertia.js v3, Vue 3.5, Vite 8, Leaflet | Zero-reload SPA, real-time SOS &amp; mechanic fleet mapping |
| **Database** | PostgreSQL 16 (SQLite for fast tests) | Relational persistence with row-level `lockForUpdate()` concurrency control |
| **Notifications** | Firebase Cloud Messaging (FCM) + SMTP | Multi-device push status alerts &amp; HTML email OTP verification |
| **Cloud &amp; DevOps** | Docker Compose, Dokploy, Azure VPS (Jakarta) | Automated Git deployments, Let's Encrypt SSL, `/up` healthcheck, daily `pg_dump` cron |
| **Quality Assurance** | PHPUnit (`353` tests, `3,042` assertions) | End-to-end API, async queue worker/FCM/OTP/GD optimizer &amp; Discord/Telegram alert formatting (`v1.6.28`), pre-launch rate-limiting, concurrency &amp; alerting hardening (`#180`, `#181`, `#183`), in-app auto-update &amp; APK verification (`#175` / PR `#176`), audit bugfix regressions (`#171` / PR `#172`), OTP/forgot role auto-detection (`#173` / PR `#174`), dual-key Auth/OTP rate-limiting &amp; approved KYC lock (`PR #166`), humanized status logs, arrival GPS sync &amp; Overview fleet map pins, UAS KYC document &amp; asset sync, data-only chat FCM grouping, distance pricing, Opsi C HTML OTP mail, security hardening, private KYC streaming, rich FCM data-only, billing, and Web Admin regression coverage |

---

## 📂 Project Directory Structure

```text
mogokin_backend/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/               # Inertia SPA controllers (Overview, Pricing, AppRelease, Verification, Commission, ActivityLog, Users, Orders, Transactions)
│   │   │   └── Api/                 # REST API controllers (Auth, AppVersion, ServiceRequest, MitraOrder, MitraCommission, MitraNotification, UserNotification, Message, Vehicle, Pricing)
│   │   ├── Middleware/              # EnsureUserIsAdmin, EnsureUserIsActive, HandleInertiaRequests, MonitorApiPerformance, ValidateJsonPayload
│   │   └── Requests/Api/            # FormRequest validators (5 MB image MIME checks, preferred_mitra_id, payments, multi-photo inspection)
│   ├── Jobs/                        # Async queue jobs (SendFcmPushJob, SendOtpMailJob, SendOperationalAlertJob, OptimizeUploadedImageJob)
│   ├── Mail/                        # OtpVerificationMail (HTML + plain-text inline assets)
│   ├── Models/                      # User, Vehicle, Verification, ServiceRequest, ServiceStatusLog, ServiceItem, Payment, Review, MitraCommissionInvoice, AdminActivityLog, AppSetting
│   ├── Observers/                   # ServiceStatusLogObserver (triggers multi-device FCM push alerts)
│   └── Services/                    # FinancialService (10%/90% split), CallFeePricingService, MobileReleaseService, OperationalAlertService, ImageOptimizerService, CommissionBillingService, FcmService, UasMitraAssetSyncService
├── database/
│   ├── migrations/                  # 31 schema migrations (PostgreSQL 16 & SQLite compatible)
│   └── seeders/                     # DatabaseSeeder & DemoScenarioSeeder (default admin, rider, verified/pending workshops)
├── docker/                          # nginx.conf (atomic limit_req_zone + scoped 25M/105M), php-fpm-www.conf (24 workers), supervisord.conf (php-fpm + nginx + queue-worker), entrypoint.sh
├── docs/
│   ├── DEPLOY.md                    # Azure Dokploy & Docker Compose production deployment runbook
│   ├── PRELAUNCH_READINESS_REPORT.md # Pre-launch hardening matrix, stress-test proof & honest trade-offs (#181)
│   ├── ROLEPLAY_DEMO_UAS.md         # 4-member UAS Roleplay Demo script & live Azure account audit (#148)
│   ├── SWIMLANE_SCENARIO_TESTING_BACKEND.md # 6 UML 2.5 Swimlane Activity Diagrams & Scenario/Integration Testing (#147)
│   ├── diagrams/                    # 6 static SVG UML swimlanes (SCN-01..SCN-06) & printable PNG-export HTML gallery
│   └── readme/                      # Animated SVG hero banner &amp; live Web Admin screenshots
├── resources/js/
│   ├── components/admin/            # Reusable Vue 3 components (AdminConfirmModal, AdminSelect, MetricCard, StatusPill, Pagination, ToastStack, TableSkeleton, EmptyState)
│   ├── layouts/AdminLayout.vue      # Outer-toggle collapsible SPA sidebar (v1.6.28), cross-tab session guard, pending counter badge, and animated profile dropdown
│   └── pages/Admin/                 # 10 Inertia Vue 3 modules (Overview, Pricing, AppRelease, Verifications, Transactions, Commissions, ActivityLogs, Users, Notifications, Orders)
├── routes/                          # api.php (REST endpoints), web.php (Admin SPA), console.php (commission schedulers & mogokin:test-alert)
├── scripts/                         # backup.sh (cron PostgreSQL backup) & prelaunch_stress_test.py (concurrency & 429 verifier)
├── tests/Feature/                   # 353 automated PHPUnit feature, security &amp; hardening tests (API + Web Admin)
├── Dockerfile                       # Multi-stage PHP 8.4-FPM Alpine (phpredis + gd) + Vite 8 production build
└── docker-compose.yml               # App + PostgreSQL 16 + Redis 7 Alpine stack with healthchecks & persistent volumes
```

---

## 💻 Getting Started &amp; Setup Guide

### Prerequisites
- **PHP >= 8.2** (recommended **PHP 8.4**) with `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `sodium`
- **Composer 2.x** &amp; **Node.js 20+ / npm** (for Vite 8 + Vue 3 SPA assets)
- **PostgreSQL 16+** (or **Docker &amp; Docker Compose** for containerized setup)

### Option A: Local Development Setup
```bash
# 1. Clone the repository
git clone https://git.informatikapolines.id/kai/mogokin-web-laravel.git
cd mogokin-web-laravel

# 2. Install PHP & Frontend dependencies
composer install
npm install && npm run build

# 3. Configure environment
cp .env.example .env
php artisan key:generate
# Update DB_CONNECTION=pgsql, DB_DATABASE, DB_USERNAME, DB_PASSWORD in .env

# 4. Run migrations, seed demo accounts, and link public storage
php artisan storage:link
php artisan migrate:fresh --seed

# 5. Start the local server
php artisan serve --host=0.0.0.0 --port=8000
```

### Option B: Docker Compose (Production-Like)
```bash
cp .env.production.example .env
# Set APP_KEY, APP_URL, and DB_PASSWORD in .env
docker compose up -d --build

# Optional: seed initial demo accounts once
docker compose exec app php artisan db:seed --force
```

### Verification &amp; Default Demo Accounts
```bash
# Run full automated test suite (353 tests, 3,042 assertions)
php artisan test
```

| Role | Email | Password | Access Channel |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin@mogokin.id` | `password123` | Web Admin SPA (`/admin/login`) |
| **Pengendara (Rider)** | `user@mogokin.id` | `password123` | Mobile Flutter App |
| **Mitra (Workshop)** | `mitra@mogokin.id` | `password123` | Mobile Flutter App (Approved &amp; Online) |

---

## 👥 Team &amp; Credits

Developed by **Team PBL-202601-07 (IK-2B)**, D3 Teknik Informatika, **Politeknik Negeri Semarang (POLINES)**:

| Member | NIM | Role | Profile |
| :--- | :--- | :--- | :--- |
| **Jizdan Yuflikh Rachmat** | `3.34.25.1.12` | System Analyst, Fullstack Integrator &amp; DevOps | Gitea `@chin` &middot; [@UnnamedPeople-Chin](https://github.com/UnnamedPeople-Chin) |
| **Nazriel Farras Khairiya Putra Sisworo** | `3.34.25.1.20` | Web Admin SPA, Billing &amp; QA Lead | Gitea `@kai` &middot; [@nzrlfrrs](https://github.com/nzrlfrrs) |
| **Muhammad Aziz Rangga Pamungkas** | `3.34.25.1.15` | DBA, Backend Security &amp; API Architect | Gitea `@Rangga` |
| **Faizah Mufidah** | `3.34.25.1.07` | UI/UX Designer &amp; Frontend Mobile Developer | Gitea `@faizahmuf` |

**Project Managers &amp; Lecturers:**
- **Amran Yobioktabera, S.Kom., M.Kom.** (Pemrograman Web I)
- **Suko Tyas Pernanda, S.ST., M.Cs.** (Mobile Programming)

**Related Resources:**
- 🌿 Primary Gitea Releases (Polines): [kai/mogokin-web-laravel/releases (v1.6.28)](https://git.informatikapolines.id/kai/mogokin-web-laravel/releases/tag/v1.6.28) &middot; [GitHub Mirror](https://github.com/nzrlfrrs/MOGOKIN_backend/releases/tag/v1.6.28)
- 📱 Mobile Flutter Repository: [kai/mogokin-mobile-flutter (Gitea Primary)](https://git.informatikapolines.id/kai/mogokin-mobile-flutter) &middot; [UnnamedPeople-Chin/mogokin-app (GitHub Mirror)](https://github.com/UnnamedPeople-Chin/mogokin-app)
- 🌐 Live Web Admin &amp; API: [mogokin-api.indonesiacentral.cloudapp.azure.com](https://mogokin-api.indonesiacentral.cloudapp.azure.com/admin/login)
- 📊 Public Project Timeline: [unnamedpeople-chin.github.io/mogokin-timeline](https://unnamedpeople-chin.github.io/mogokin-timeline/)
- 🎨 UI/UX Design System: [Figma MOGOKIN](https://www.figma.com/design/O49bK7rqAGgCQ2A5ng9vdm/MOGOKIN?node-id=0-1)
