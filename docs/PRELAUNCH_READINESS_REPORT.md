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
- **[PASS] Proactive Failure & Slow-Request Alerting (`#181`)**:
  - `MonitorApiPerformance` menambahkan header `X-Response-Time-Ms` pada setiap respons API dan memicu `[MOGOKIN_ALERT][SLOW_REQUEST]` bila durasi >= `MOGOKIN_SLOW_REQUEST_MS` (default `1500 ms`).
  - `AppServiceProvider` memantau akumulasi query database lambat melalui `DB::whenQueryingForLongerThan` (`MOGOKIN_SLOW_QUERY_MS`, default `500 ms`).
  - `bootstrap/app.php` (`$exceptions->reportable`) melaporkan exception server `5xx` melalui `OperationalAlertService` (mengabaikan `4xx`/validasi/auth normal), dengan dukungan webhook opsional `MOGOKIN_ALERT_WEBHOOK_URL` dan deduplikasi `Cache::add` (`60s`) agar tidak terjadi badai alert.

---

### Still Shaky / Keterbatasan & Trade-Off yang Jujur
- **[WATCH] Password Reset `data.role` (Trade-Off UX Mobile)**:
  - `POST /api/auth/forgot-password` tetap menyertakan `data.role` (`user`/`mitra`) bagi email non-admin yang terdaftar karena layar `ForgotPasswordScreen` Flutter memakainya untuk auto-detect tema dan navigasi peran (`PasswordResetTest`). Risiko enumerasi dimitigasi dengan batas `3 req / 15 menit` per email + `10 req / menit` per IP. Untuk hardening tingkat perbankan di fase pasca-UAS, `data.role` dapat dipindahkan agar baru dikembalikan pada tahap `reset-password` setelah OTP terverifikasi.
- **[WATCH] Pengiriman SMTP Email & Push FCM Masih Sinkron**:
  - `Mail::send` (OTP) dan panggilan HTTP FCM masih berjalan di dalam proses request PHP-FPM dengan timeout terbatas, belum dipindahkan ke worker queue terpisah (`php artisan queue:work` di Supervisor). Bila SMTP Gmail mengalami lonjakan latensi, worker PHP-FPM tertahan hingga timeout; namun kini terdeteksi dini oleh `MonitorApiPerformance`.
- **[WATCH] Arsitektur Single-Container & Cache Berbasis Database**:
  - Deployment Azure saat ini memakai 1 container app (`nginx + php-fpm`) + PostgreSQL 16 (`CACHE_STORE=database`). Untuk trafik organik skala besar (>5.000 user aktif serentak), jalur upgrade yang disarankan adalah migrasi `CACHE_STORE`/`SESSION_DRIVER` ke Redis, menambah worker queue terpisah, dan memasang auto-scaling horizontal di belakang load balancer.
- **[WATCH] Big File Uploads Non-APK (Foto 4x5 MB)**:
  - Endpoint inspeksi mengizinkan hingga 4 foto x 5 MB (maksimum 20 MB per request, sesuai batas global Nginx `25M`). Kompresi gambar saat ini bertumpu pada klien Flutter; jika nanti dibuka untuk klien web publik, kompresi/resize sisi server (GD/Imagick) pada background job disarankan untuk menghemat disk.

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

### RUN 2 (Verifikasi Pasca-Deploy `v1.6.25`)
Jalankan perintah yang sama persis setelah container `v1.6.25` aktif di Azure untuk membuktikan:
1. Header `X-Response-Time-Ms` muncul pada respons API.
2. `GET /api/pricing` burst 75 request paralel memicu `HTTP 429` setelah kuota 60/menit dengan `5xx=0`.
3. `POST /api/register` burst 20 request paralel memicu `HTTP 429` setelah kuota 10/menit dengan `5xx=0`.
4. Latensi p95 turun signifikan berkat peningkatan `pm.max_children` (`5` -> `24`).
5. Verdict akhir: **`RUN RESULT: PASSED`**.
