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

Seluruh **51 skenario uji coba otomatis (232 assertions)** lulus 100%, teruji langsung di **SQLite In-Memory** maupun di engine produksi nyata **PostgreSQL 18.6**:

```powershell
php artisan test
```
*Hasil:*
```json
{"tool":"phpunit","result":"passed","tests":51,"passed":51,"assertions":232,"duration_ms":7480}
```

*Pengujian di Database PostgreSQL 18.6 Nyata (`mogokin_test`):*
```powershell
$env:DB_CONNECTION='pgsql'; $env:DB_DATABASE='mogokin_test'; php artisan test
```
*Hasil:*
```json
{"tool":"phpunit","result":"passed","tests":51,"passed":51,"assertions":232,"duration_ms":20792}
```
Semua query pencarian (`ILIKE`), CHECK constraints, dan partial unique index terbukti valid di PostgreSQL 18.6.
