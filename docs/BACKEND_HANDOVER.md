# MOGOKIN: Laporan Handover Backend & Web Admin Dashboard

Dokumen ini mencatat pembaruan menyeluruh sistem backend MOGOKIN (Laravel 11, PostgreSQL 18.6, Laravel Sanctum) setelah pembangunan penuh **Dashboard Web Admin (Layar A01–A05)**, 8 tabel domain PostgreSQL 18, dan penyelarasan audit review pre-demo.

---

## 1. Ringkasan Pembangunan (Tahap 0 s.d. Tahap 6 + Perbaikan Audit)

| Tahap | Modul & Layar | Status | Keterangan |
|---|---|---|---|
| **Tahap 0** | Tutup Celah Login Admin API | **Selesai (100%)** | Mobile API menolak login admin (HTTP 403) dengan pesan persis `"Admin masuk lewat web dashboard"`, tanpa penerbitan token. |
| **Tahap 1** | Auth Web Admin & Layar A01 | **Selesai (100%)** | Middleware `admin`, rute session `web` (`/admin/login`, `/admin/logout`), view login A01 (kanvas 1440×900, token `#0B1B33` & `#E11D2E`, Plus Jakarta Sans). |
| **Tahap 2** | Migrasi, Model & Seeder 8 Tabel Domain | **Selesai (100%)** | 8 tabel domain (`users`, `vehicles`, `verifications`, `service_requests`, `service_items`, `service_status_logs`, `payments`, `reviews`) dengan *partial unique index* & *check constraints* PostgreSQL 18. Tabel `messages` ditunda ke iterasi chat real-time. |
| **Tahap 3** | A03 Verifikasi Bengkel Mitra | **Selesai (100%)** | Antrean verifikasi, pencarian nama/bengkel (`ILIKE` adaptif), filter tab status, pratinjau 4 dokumen privat, aksi Approve & Reject (alasan wajib) dalam transaksi DB, endpoint API `POST /api/mitra/documents` dengan validasi NIK 16 digit. |
| **Tahap 4** | A02 Overview & Radar Montir | **Selesai (100%)** | 4 Kartu Metrik (Montir Siaga, Order, Volume Transaksi, Fee Platform 10%), filter periode, peta Leaflet OpenStreetMap + polling JSON 30 detik. Status siaga dan GPS dapat diubah runtime via `PATCH /api/mitra/status`. |
| **Tahap 5** | A04 Transaksi & Rekonsiliasi Finansial | **Selesai (100%)** | Tabel rekonsiliasi, filter rentang tanggal inklusif, metode, status bayar, pencarian kode/nama, baris ringkasan, serta **deteksi anomali formula** (banner peringatan & badge merah jika `platform_fee != 10% * amount` atau `mitra_earnings != 90%`). |
| **Tahap 6** | A05 Detail Order & Audit Trail | **Selesai (100%)** | Halaman baca-saja: 3 kartu entitas (Pengendara, Mitra, Motor), peta lokasi jemput mogok Leaflet, rincian biaya transparan, ulasan, serta timeline audit trail lengkap. |

---

## 2. Klarifikasi Implementasi & Batasan Teknis (Catatan Demo Dosen)

1. **Status Siaga & Radar Montir Real-time:**
   - Montir dapat mengaktifkan/menonaktifkan status siaga dan memperbarui koordinat GPS secara runtime melalui endpoint mobile `PATCH /api/mitra/status`.
   - Real-time radar di web admin A02 mengandalkan mekanisme **HTTP Polling berkala (30 detik)** ke endpoint `/admin/montir-sebaran`, bukan koneksi WebSocket persistent.
2. **Push Notification (FCM):**
   - Rute `PATCH /api/fcm-token` telah aktif menyimpan token perangkat.
   - Karena kredensial Firebase Service Account JSON belum dipasang pada `.env`, pengiriman push notifikasi saat ini masih berupa **simulasi log server (`Log::info`)**.
3. **Deteksi Anomali Formula (A04):**
   - Transaksi yang mengalami deviasi dari aturan pembagian hasil (10% platform, 90% mitra) secara otomatis memicu banner peringatan rekonsiliasi pada header tabel dan diberi badge merah `Anomali Formula`.
4. **Dokumen Sampel Demo:**
   - Berkas fisik yang belum diunggah oleh mitra di seeder demo menampilkan SVG placeholder dengan teks eksplisit `[Pratinjau Data Sampel Demo — Dokumen Fisik Asli Belum Diunggah]`.
   - Unggah KTP mitra baru melalui API mewajibkan dan memvalidasi format NIK 16 digit numerik unik.

---

## 3. Rute Dashboard Web Admin (`routes/web.php`)

```text
GET  /admin/login                           → Formulir Login Web Admin (Layar A01)
POST /admin/login                           → Proses Login Session (Throttle: 6,1)
POST /admin/logout                          → Keluar dari Sesi Web
GET  /admin                                 → Redirect ke /admin/overview

[Grup Terproteksi auth + admin]:
GET  /admin/overview                        → Layar A02 Overview & Peta Sebaran Montir
GET  /admin/montir-sebaran                  → Polling JSON Sebaran Montir (Web Session)
GET  /admin/verifikasi                      → Layar A03 Tabel Verifikasi Bengkel Mitra
GET  /admin/verifikasi/{id}                 → Layar A03 Detail & 4 Dokumen Legalitas
POST /admin/verifikasi/{id}/approve         → Setujui Pengajuan Verifikasi
POST /admin/verifikasi/{id}/reject          → Tolak Pengajuan (Wajib Alasan)
GET  /admin/verifikasi/{id}/document/{type} → Pratinjau Dokumen Aman (KTP/NIB/Foto/Sertifikat)
GET  /admin/transaksi                       → Layar A04 Transaksi & Rekonsiliasi Finansial
GET  /admin/orders/{id}                     → Layar A05 Detail Order & Timeline Audit Trail
```

---

## 4. Rute REST API Mobile (`routes/api.php`)

```text
[Publik]:
POST  /api/login                     → Login Pengendara & Mitra (Tolak role admin HTTP 403)
POST  /api/register                  → Registrasi Pengendara / Mitra
POST  /api/otp/request               → Permintaan Kode OTP (Simulasi)
POST  /api/otp/verify                → Verifikasi Kode OTP (Simulasi)

[Terproteksi auth:sanctum]:
GET   /api/profile                   → Ambil Profil Pengguna Aktif
POST  /api/logout                    → Revoke Sanctum Token
PATCH /api/fcm-token                 → Registrasi FCM Token (Simulasi Log)
PATCH /api/mitra/status              → Toggle Online & Update Koordinat GPS (Role Mitra)
POST  /api/mitra/documents           → Unggah Dokumen Verifikasi KTP/NIB/Foto (Role Mitra)
GET   /api/admin/montir-sebaran      → API JSON Sebaran Montir (Role Admin)
```

---

## 5. Akun Default Pengujian Seeder

| Peran | Email | Kata Sandi | Keterangan |
|---|---|---|---|
| **Admin** | `admin@mogokin.id` | `password123` | Akses Portal Dashboard Admin Internal |
| **Mitra (Bengkel 1)** | `mitra@mogokin.id` | `password123` | Bengkel Sinar Jaya (Status: Approved, Online) |
| **Mitra (Bengkel 2)** | `mitra2@mogokin.id` | `password123` | Bengkel Berkah Abadi (Status: Pending, Online) |
| **Mitra (Bengkel 3)** | `mitra3@mogokin.id` | `password123` | Bengkel Hendro Jaya (Status: Rejected, Offline) |
| **User (Pengendara 1)** | `user@mogokin.id` | `password123` | Jizdan Fahrezi (Honda Vario 160 `H 4821 TGH`) |
| **User (Pengendara 2)** | `user2@mogokin.id` | `password123` | Rangga Permana (Honda Beat Street `H 5678 XYZ`) |
| **User (Pengendara 3)** | `user3@mogokin.id` | `password123` | Siti Aminah (Vespa Primavera `H 9900 ZZZ`) |

---

## 6. Hasil Pengujian Otomatis (PHPUnit)

Seluruh **52 skenario uji coba otomatis (237 assertions)** lulus 100%, teruji di SQLite maupun langsung di atas engine produksi nyata **PostgreSQL 18.6** (`mogokin_test`).

### Cara Menjalankan Pengujian di PostgreSQL 18.6:
Gunakan skrip otomatisasi yang telah disediakan:
```powershell
powershell -ExecutionPolicy Bypass -File scripts/test-pgsql.ps1
# atau lewat composer shortcut:
composer test:pgsql
```

### Keluaran Asli Mentah Terminal (Raw Terminal Output):
```text
>>> Memeriksa koneksi ke PostgreSQL 18 & database mogokin_test...
>>> Membersihkan cache konfigurasi Laravel...

 INFO Configuration cache cleared successfully. 

>>> Menjalankan seluruh test suite menggunakan phpunit.pgsql.xml...
----------------------------------------------------------------------
PHPUnit 12.5.38 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.4.25
Configuration: E:\IK-B\SMS 3\PBL\BACKEND\mogokin-api\phpunit.pgsql.xml

Time: 00:15.004, Memory: 64.00 MB

Admin Auth Web (Tests\Feature\AdminAuthWeb)
 ✔ Admin login screen can be rendered
 ✔ Guest accessing admin overview is redirected to admin login
 ✔ Admin root redirects to admin overview
 ✔ Admin can login with correct credentials
 ✔ Admin login fails with invalid credentials
 ✔ Non admin user is rejected at admin login
 ✔ Non admin user accessing admin route gets 403 forbidden
 ✔ Admin can logout

Admin Order Detail (Tests\Feature\AdminOrderDetail)
 ✔ Non admin cannot access order detail
 ✔ Admin can view order detail with cost breakdown and entities
 ✔ Timeline displays all history logs in ascending order

Admin Overview (Tests\Feature\AdminOverview)
 ✔ Non admin cannot access overview
 ✔ Admin can view overview with matching metric values
 ✔ Period filter works on overview
 ✔ Web montir sebaran polling endpoint returns json
 ✔ Api montir sebaran endpoint requires admin token

Admin Transaction (Tests\Feature\AdminTransaction)
 ✔ Non admin cannot access transactions
 ✔ Admin can view transactions and summary matches sum of rows
 ✔ Date filter is inclusive at both ends
 ✔ Filter by status and method
 ✔ Admin can search transactions by code or user name
 ✔ Anomaly detection flags inconsistent transactions

Admin Verification (Tests\Feature\AdminVerification)
 ✔ Non admin cannot access verification index
 ✔ Admin can view verifications list
 ✔ Admin can filter verifications by status
 ✔ Admin can approve verification
 ✔ Admin reject requires rejection reason
 ✔ Admin can reject verification with valid reason
 ✔ Mitra can upload document via api
 ✔ Admin can search verifications by workshop or owner name

Auth Api (Tests\Feature\AuthApi)
 ✔ User can login successfully
 ✔ Mitra can login successfully
 ✔ Admin cannot login via mobile api
 ✔ Login fails with invalid credentials
 ✔ User can register
 ✔ Authenticated user can get profile
 ✔ Authenticated user can logout
 ✔ User can update fcm token
 ✔ User can clear fcm token with null
 ✔ Fcm token requires authentication
 ✔ User can request and verify otp

Example (Tests\Feature\Example)
 ✔ The application returns a successful response

Financial Calculation (Tests\Unit\FinancialCalculation)
 ✔ Payment creation automatically calculates and persists split in database
 ✔ Payment creation preserves custom anomaly and flags it
 ✔ Financial service unit methods

Mitra Status (Tests\Feature\MitraStatus)
 ✔ Mitra can update online status and coordinates
 ✔ Mitra can toggle offline without passing coordinates
 ✔ Non mitra cannot update mitra status
 ✔ Coordinates validation rules

Model Relation (Tests\Feature\ModelRelation)
 ✔ User has relations to vehicles and verifications
 ✔ Service request has complete relations
 ✔ Service status logs partial unique index enforces single active status

OK (52 tests, 237 assertions)
----------------------------------------------------------------------
>>> Pengujian di PostgreSQL 18.6 Selesai.
```
Terbukti query pencarian (`ILIKE`), seluruh CHECK constraints, partial unique index, dan foreign keys bekerja sempurna pada PostgreSQL 18.6.

