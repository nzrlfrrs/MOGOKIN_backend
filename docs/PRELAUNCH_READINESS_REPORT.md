# MOGOKIN Pre-Launch Readiness & Hardening Report

Dokumen ini merangkum hasil audit, hardening keamanan/konkurensi, observability proaktif, serta keterbatasan yang masih ada (*what is verified solid vs what is still shaky*) pada backend **MOGOKIN (`kai/mogokin-web-laravel`)** menjelang demonstrasi & peluncuran UAS.

---

## 1. Ringkasan Status Kesiapan (REPORT)

### Verified Solid (Siap & Terproteksi)
- **[PASS] Rate Limiting Menyeluruh (`#180`)**:
  - `POST /api/register`: `throttle:api-register` (10 req/menit per IP, 5 req/menit per email).
  - `POST /api/login`: `throttle:api-login` (15 req/menit per IP, 10 req/menit per email).
  - `POST /api/otp/request` & `/api/otp/verify`: `throttle:api-otp-request` (6/IP, 4/email) & `throttle:api-otp-verify` (10/IP, 8/email).
  - `POST /api/auth/forgot-password` & `/api/auth/reset-password`: `throttle:api-forgot-password` (10/menit per IP + 3/15 menit per email di controller) & `throttle:api-reset-password` (15/menit per IP + kunci setelah 5x OTP salah per email).
  - Global API (`throttle:api`): 120 req/menit per akun terautentikasi, 60 req/menit per IP tamu.
  - Upload endpoints (`throttle:api-upload`): 20 req/menit per user/IP pada dokumen KYC mitra, QRIS, bukti komisi, bukti bayar, dan foto inspeksi.
  - Respons JSON `429 Too Many Requests` seragam (`success: false`, `message`, `retry_after`, header `Retry-After`).
- **[PASS] Concurrency & Race-Condition Safety (`#180`)**:
  - `AuthController::register()` menangkap `UniqueConstraintViolationException` / SQLSTATE `23505`/`23000` untuk email duplikat serentak dan mengembalikan HTTP `422` bersih (bukan `500`).
  - `ServiceRequestController::store()` menggunakan `pg_advisory_xact_lock` per hari pada PostgreSQL + bounded retry loop (maksimal 5 percobaan) untuk alokasi nomor urut `MGN-YYYYMMDD-XXXX` agar tidak bentrok saat order pertama hari itu atau lonjakan pesanan serentak.
  - `MitraOrderController::accept()`, `ServiceRequestController::storePayment()`, dan `cancel()` sudah terkunci menggunakan `DB::transaction` + `lockForUpdate()`.
- **[PASS] CSPRNG OTP (`#180`)**:
  - `AuthController::requestOtp()` dan `forgotPassword()` memakai `random_int(100000, 999999)` (cryptographically secure PRNG), menggantikan `mt_rand()`.
- **[PASS] Scoped Big-Upload Guard & PHP-FPM Concurrency Tuning (`#180`)**:
  - `docker/nginx.conf`: `server_tokens off`, `client_max_body_size 25M` secara global untuk melindungi seluruh rute API dari payload raksasa, sementara batas `105M` dibatasi eksklusif pada `location = /admin/app-release` (direct `fastcgi_pass` tanpa internal redirect).
  - `docker/php-fpm-www.conf`: pool PHP-FPM dinaikkan dari default Alpine `5` worker menjadi `pm.max_children = 24` (`start_servers = 4`, `min_spare_servers = 3`, `max_spare_servers = 8`, `max_requests = 500`).
- **[PASS] Proactive Failure & Slow-Request Alerting + Multi-Channel Webhook (`#181`, `v1.6.28`)**:
  - `MonitorApiPerformance` menambahkan header `X-Response-Time-Ms` pada setiap respons API dan memicu `[MOGOKIN_ALERT][SLOW_REQUEST]` bila durasi >= `MOGOKIN_SLOW_REQUEST_MS` (default `1500 ms`).
  - `AppServiceProvider` memantau akumulasi query database lambat melalui `DB::whenQueryingForLongerThan` (`MOGOKIN_SLOW_QUERY_MS`, default `500 ms`).
  - `bootstrap/app.php` (`$exceptions->reportable`) melaporkan exception server `5xx` melalui `OperationalAlertService` (mengabaikan `4xx`/validasi/auth normal), dengan auto-format **Discord Rich Embed** (warna per severity), **Telegram Bot API HTML** (`?chat_id=...` atau `MOGOKIN_ALERT_TELEGRAM_CHAT_ID`), dan **Slack/Generic JSON**, pengiriman async via `SendOperationalAlertJob`, deduplikasi `Cache::add` (`60s`), serta perintah uji `php artisan mogokin:test-alert`.
- **[PASS] Dedicated Supervisor Queue Worker untuk SMTP OTP, Push FCM & Alert Webhook (`v1.6.28`)**:
  - `docker/supervisord.conf` menjalankan worker antrean khusus `[program:queue-worker]` sebagai `www-data` (`artisan queue:work --sleep=1 --tries=3 --backoff=5 --max-time=3600 --timeout=30 --memory=192`).
  - `FcmService` (`SendFcmPushJob`), `AuthController` (`SendOtpMailJob`), dan `OperationalAlertService` (`SendOperationalAlertJob`) otomatis mengantrekan pengiriman I/O eksternal saat `QUEUE_CONNECTION != sync` agar worker PHP-FPM tidak pernah tertahan oleh latensi SMTP Gmail atau Google FCM.
- **[PASS] Redis 7 Ready Stack & Async Server-Side GD Photo Optimizer (`v1.6.28`)**:
  - `Dockerfile` menambahkan ekstensi `phpredis` (`redis`) dan `docker-compose.yml` menyertakan layanan ringan `redis:7-alpine` (`--maxmemory 64mb --maxmemory-policy allkeys-lru --save ""`, healthcheck `redis-cli ping`, default `REDIS_HOST=redis`) sehingga `CACHE_STORE=redis` siap aktif kapan saja di belakang atomic Nginx `limit_req_zone`.
  - `ImageOptimizerService` + `OptimizeUploadedImageJob` (native PHP GD + EXIF auto-orient, tanpa dependensi baru) otomatis memperkecil foto keluhan dan foto inspeksi > `1600px` secara asinkron dengan penggantian atomik hanya saat ukuran/dimensi benar-benar berkurang.

---

### Still Shaky / Keterbatasan & Trade-Off yang Jujur
- **[WATCH] Password Reset `data.role` (Trade-Off UX Mobile)**:
  - `POST /api/auth/forgot-password` tetap menyertakan `data.role` (`user`/`mitra`) bagi email non-admin yang terdaftar karena layar `ForgotPasswordScreen` Flutter (`v1.6.22+35`) memakainya untuk auto-detect tema dan navigasi peran (`PasswordResetTest`). Risiko enumerasi dimitigasi dengan atomic Nginx `api_auth_strict` (`10/min` per IP) + Laravel `3 req / 15 menit` per email + CSPRNG `random_int()` + `hash_equals()`. Untuk hardening tingkat perbankan di fase pasca-UAS, `data.role` dapat dipindahkan agar baru dikembalikan pada tahap `reset-password` setelah OTP terverifikasi (perlu sinkronisasi rilis Mobile).
- **[WATCH] Aktivasi Env Webhook & Redis pada Dokploy Azure**:
  - Seluruh dukungan kode Discord/Telegram webhook (`MOGOKIN_ALERT_WEBHOOK_URL`) dan container `redis:7-alpine` sudah terpasang penuh di stack `v1.6.28`; admin cukup mengisi URL webhook Discord/Telegram di tab Environment Dokploy lalu menjalankan `php artisan mogokin:test-alert` untuk mengaktifkan notifikasi langsung ke ponsel, serta menyetel `CACHE_STORE=redis` bila ingin memindahkan cache aplikasi dari file/DB ke Redis.
- **[WATCH] Arsitektur Single-Node VM Azure**:
  - Deployment Azure saat ini berjalan di 1 VPS (container `app` + `db` PostgreSQL 16 + `redis` 7). Sangat memadai untuk kebutuhan demo UAS hingga ribuan pengguna harian; untuk skala nasional (>10.000 user aktif serentak), jalur upgrade berikutnya adalah multi-node app di belakang load balancer + managed PostgreSQL/Redis.

---

## 2. Bukti Stress-Test (`RUN 1 BEFORE` vs `RUN 2 AFTER`)

Pengujian dilakukan menggunakan skrip [scripts/prelaunch_stress_test.py](../scripts/prelaunch_stress_test.py) pada mode `--mode safe-live` (aman untuk produksi: payload `POST /api/register` sengaja tidak lengkap agar selalu berhenti di validasi `422` atau throttle `429` tanpa menulis 1 pun baris sampah ke database).

### RUN 1 (Baseline Sebelum Hardening - Live Azure `v1.6.24`)
Perintah:
```bash
python scripts/prelaunch_stress_test.py \
  --base-url https://mogokin-api.indonesiacentral.cloudapp.azure.com \
  --concurrency 75 --register-burst 20 --workers 20 --mode safe-live --expect-429
```

Hasil terukur pada `v1.6.24`:
- `GET /up`: `HTTP 200`
- `GET /api`: `HTTP 200` (`X-Response-Time-Ms=None`)
- `GET /api/pricing` (75 request paralel, 20 worker): `statuses={'200': 75}`, `5xx=0`, `p50=1353.0ms`, `p95=3881.6ms`, `p99=3905.0ms`, `rate_limited_429=0` (**GAGAL proteksi bot & antrean panjang karena `pm.max_children=5`**)
- `POST /api/register` (20 request paralel, 20 worker): `statuses={'422': 20}`, `5xx=0`, `p50=1806.1ms`, `p95=1948.6ms`, `rate_limited_429=0` (**GAGAL proteksi spam pendaftaran**)
- Verdict: **`RUN RESULT: FAILED`** (`pricing_rate_limit_active: False`, `register_rate_limit_active: False`).

### RUN 2 (Live Azure `v1.6.25` - Temuan Nyata Concurrency Race Cache!)
Hasil terukur setelah container `v1.6.25` (`pm.max_children = 24`) live di Azure:
- `GET /up`: `HTTP 200` (`204.6 ms`)
- `GET /api`: `HTTP 200` (`Server: nginx` tanpa versi, `X-Response-Time-Ms: 26.8`, `X-Ratelimit-Limit: 60`)
- `GET /api/pricing` (75 paralel, 20 worker): **p95 turun 7,3x** dari `3881.6 ms` -> **`531.9 ms`** (`wall=1894.4 ms`, `5xx=0`, `x_resp_ms_hits=75/75`), namun `statuses={'200': 75}` (`429=0`) dan sisa counter pasca-burst masih `36/60` (51 lost updates).
- `POST /api/register` (20 paralel, 20 worker): **p95 turun 3,3x** dari `1948.6 ms` -> **`594.9 ms`**, namun `statuses={'422': 20}` (`429=0`) dan sisa counter pasca-burst `1/10` (12 lost updates; request sekuensial berikutnya langsung kena `429 Retry-After: 41`).
- **Akar Masalah (`#183`)**: `CACHE_STORE=file` pada produksi memakai `Illuminate\Cache\FileStore::increment()` yang bersifat non-atomic (`getPayload` -> `+1` -> `put` tanpa `LOCK_EX`), sehingga 20 worker PHP-FPM serentak saling menimpa counter!
- **Perbaikan (`v1.6.26`)**: Dipasang **atomic L7 edge rate-limiting di `docker/nginx.conf`** (`limit_req_zone` shared-memory C dengan `map $http_x_forwarded_for $limit_client_ip`, `api_general` `120r/m burst=59 nodelay`, `api_auth_strict` `10r/m burst=9/14 nodelay`, `error_page 429 = @rate_limited` JSON seragam) di depan limiter per-email/per-user Laravel (*defense-in-depth*).

### RUN 3 (TERVERIFIKASI LIVE AZURE `v1.6.26` - PASSED!)
Perintah (150 request paralel melintasi dual-CGNAT 2 IP publik lokal):
```bash
python scripts/prelaunch_stress_test.py \
  --base-url https://mogokin-api.indonesiacentral.cloudapp.azure.com \
  --concurrency 150 --register-burst 25 --workers 25 --mode safe-live --expect-429
```

Hasil nyata terukur di produksi Azure:
- `GET /up`: `HTTP 200` (`114.2 ms`)
- `GET /api/`: `HTTP 200` (`X-Response-Time-Ms: 20.0`, `Server: nginx` tanpa versi)
- `GET /api/pricing` (150 paralel, 25 worker): `wall=2771.1 ms`, `p50=410.7 ms`, **`p95=568.4 ms`** (turun **6,8x** vs `v1.6.24`), `statuses={'200': 42, '429': 108}`, `5xx=0`, `net_err=0` (33 diblokir atomik di edge Nginx sebelum PHP-FPM + 75 diblokir oleh Laravel `throttle:api`).
- `POST /api/register` (25 paralel, 25 worker): `wall=654.8 ms`, `p50=318.9 ms`, **`p95=440.5 ms`** (turun **4,4x** vs `v1.6.24`), `statuses={'422': 10, '429': 15}`, `5xx=0`, `net_err=0` (8 diblokir atomik di edge Nginx + 7 diblokir oleh Laravel `api-register`).
- PHPUnit penuh PHP 8.4 (`v1.6.28`): **`353/353` tests (`3,042` assertions) PASSED** (termasuk 11 test hardening/async/webhook/GD optimizer di `PrelaunchHardeningTest`).
- Temuan minor `v1.6.26`: `location ^~ /api/` memicu `301` trailing-slash pada `GET /api` tanpa garis miring akhir -> langsung ditutup pada `v1.6.27` dengan `location = /api`.
- Verdict akhir: **`RUN RESULT: PASSED` (`EXIT=0`)**.
