# MOGOKIN: Laporan Handover Backend & Web Admin Dashboard

Dokumen ini mencatat pembaruan sistem backend MOGOKIN (Laravel 11, PostgreSQL 18, Laravel Sanctum) setelah pembangunan penuh **Dashboard Web Admin (Layar A01–A05)** dan 7 tabel penopang ERD 9 tabel.

---

## 1. Ringkasan Pembangunan (Tahap 0 s.d. Tahap 6)

| Tahap | Modul & Layar | Status | Keterangan |
|---|---|---|---|
| **Tahap 0** | Tutup Celah Login Admin API | **Selesai (100%)** | Mobile API menolak login admin (HTTP 403) dengan pesan persis `"Admin masuk lewat web dashboard"`, tanpa penerbitan token. |
| **Tahap 1** | Auth Web Admin & Layar A01 | **Selesai (100%)** | Middleware `admin`, rute session `web` (`/admin/login`, `/admin/logout`), view login A01 (kanvas 1440×900, token `#0B1B33` & `#E11D2E`, Plus Jakarta Sans). |
| **Tahap 2** | Migrasi, Model & Seeder ERD 9 Tabel | **Selesai (100%)** | 7 tabel penopang (`vehicles`, `verifications`, `service_requests`, `service_items`, `service_status_logs`, `payments`, `reviews`) dengan *partial unique index* PostgreSQL 18. |
| **Tahap 3** | A03 Verifikasi Bengkel Mitra | **Selesai (100%)** | Tabel verifikasi, filter tab status, pratinjau 4 dokumen terproteksi auth admin, aksi Approve & Reject (alasan wajib) dalam transaksi DB, endpoint API `POST /api/mitra/documents`. |
| **Tahap 4** | A02 Overview & Sebaran Montir Real-time | **Selesai (100%)** | 4 Kartu Metrik (Montir Siaga, Order, Volume Transaksi, Fee Platform 10%), filter periode (Hari ini, 7 hari, Bulan ini), peta Leaflet + OpenStreetMap + polling JSON 30 detik. |
| **Tahap 5** | A04 Transaksi & Rekonsiliasi Finansial | **Selesai (100%)** | Tabel rekonsiliasi, filter rentang tanggal inklusif, metode, status bayar, baris ringkasan (Total Nominal, Fee Platform 10%, Hak Mitra 90%, Jumlah Order), deteksi anomali formula. |
| **Tahap 6** | A05 Detail Order & Audit Trail | **Selesai (100%)** | Halaman baca-saja: 3 kartu entitas (Pengendara, Mitra, Motor), peta lokasi penjemputan darurat Leaflet, rincian biaya transparan, ulasan, serta timeline audit trail lengkap. |

---

## 2. Struktur Rute Web Admin (`routes/web.php`)

```
GET  /admin/login                     → Formulir Login Web Admin (Layar A01)
POST /admin/login                     → Proses Login Session (Throttle: 6,1)
POST /admin/logout                    → Keluar dari Sesi Web
GET  /admin                           → Redirect ke /admin/overview

[Grup Terproteksi auth + admin]:
GET  /admin/overview                  → Layar A02 Overview & Peta Sebaran Montir
GET  /admin/montir-sebaran            → Polling JSON Sebaran Montir (Web Session)
GET  /admin/verifikasi                → Layar A03 Tabel Verifikasi Bengkel Mitra
GET  /admin/verifikasi/{id}           → Layar A03 Detail & 4 Dokumen Legalitas
POST /admin/verifikasi/{id}/approve   → Setujui Pengajuan Verifikasi
POST /admin/verifikasi/{id}/reject    → Tolak Pengajuan (Wajib Alasan)
GET  /admin/verifikasi/{id}/document/{type} → Pratinjau Dokumen Aman (KTP/NIB/Foto/Sertifikat)
GET  /admin/transaksi                 → Layar A04 Transaksi & Rekonsiliasi Finansial
GET  /admin/orders/{id}               → Layar A05 Detail Order & Timeline Audit Trail
```

---

## 3. Tambahan Rute API Mobile (`routes/api.php`)

```
POST /api/mitra/documents            → Upload Berkas Mitra (multipart, auth:sanctum, role mitra)
GET  /api/admin/montir-sebaran       → API JSON Sebaran Montir (auth:sanctum + admin)
```

---

## 4. Akun Default Pengujian Seeder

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

## 5. Hasil Pengujian Otomatis (PHPUnit)

Semua 43 skenario uji coba otomatis lulus 100%:
```powershell
php artisan test
```
*Hasil:*
```json
{"tool":"phpunit","result":"passed","tests":43,"passed":43,"assertions":201,"duration_ms":6209}
```
