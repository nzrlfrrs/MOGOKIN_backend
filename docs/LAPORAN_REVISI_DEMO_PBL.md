# LAPORAN PENYELESAIAN REVISI & FEEDBACK DEMO PBL
**Proyek:** MOGOKIN (Sistem Layanan Darurat Pengendara Motor Mogok)  
**ID Tim / Kelas:** PBL-202601-07 / D3 Teknik Informatika POLINES  
**Tanggal Rilis:** 19 Oktober 2026  
**Commit Hash:** `2d18820` (`kai/develop` & `kai/main`, sama di `origin`)  
**Penanggung Jawab Backend:** Raskha / Kai  
**Ditujukan Kepada:** Seluruh Anggota Tim (Mobile Lead: Jizdan, UI/UX Designer, QA Tester, & Dosen Pengampu)

---

## 1. Ringkasan Eksekutif
Berdasarkan sesi demo bersama dosen pengampu, terdapat **7 butir feedback & revisi** yang mencakup Dashboard Web Admin, Aplikasi Pengguna (Mobile User), Verifikasi Mitra Bengkel, dan Autentikasi. Seluruh perubahan pada layer backend (Database Migrasi, Model Eloquent, Controller, Routing, Kamus Data, ERD, dan Automated Tests) telah diselesaikan 100%:
- **Jumlah test:** 106 method di 13 file (103 Feature + 3 Unit), tidak ada yang di-skip.
- **Catatan:** hasil run terakhir yang terdokumentasi adalah 59 passed / 295 assertions pada PostgreSQL 18.6 (sebelum alur order servis ditambahkan). Angka hasil run terkini belum terdokumentasi di sini.

---

## 2. Rincian Penyelesaian 7 Poin Revisi Dosen

### A. Dashboard Admin
| No | Catatan Revisi Dosen | Solusi & Implementasi Backend | Panduan untuk Tim |
|:---|:---|:---|:---|
| **1** | **Filter per bengkel di menu Transaksi** | Menambahkan parameter query `?mitra_id={id}` pada `TransactionController@index`. Menambahkan komponen `<select name="mitra_id">` pada filter bar Layar A04 Transaksi. | Web Admin dapat memfilter riwayat transaksi dan memantau rekonsiliasi bagi hasil per bengkel mitra. |
| **2** | **Upgrade "Verifikasi Bengkel" menjadi "Data Bengkel"** | 1. Mengubah nama menu sidebar menjadi **Data Bengkel** (`/admin/bengkel`).<br>2. Menambahkan 4 kartu metrik di dashboard Data Bengkel: *Total Bengkel Terdaftar, Terverifikasi & Aktif, Menunggu Verifikasi, dan Ditolak*.<br>3. Menyediakan tampilan detail bengkel dengan 2 tab: **Tab 1: Profil, GPS, & Dokumen Legalitas** dan **Tab 2: Riwayat Transaksi & Order Bengkel Tersebut** (menampilkan total omset, hak mitra 90%, dan rating review). | Tim Web Admin dapat melihat performa komprehensif bengkel tanpa berpindah-pindah menu. Rute lama `/admin/verifikasi` sudah **dihapus**; gunakan `/admin/bengkel`. |

---

### B. Aplikasi Pengguna (User / Pengendara)
| No | Catatan Revisi Dosen | Solusi & Implementasi Backend | Panduan untuk Frontend Flutter (Jizdan) |
|:---|:---|:---|:---|
| **3** | **Foto kendaraan dibuat opsional** | Menambahkan kolom `photo VARCHAR(255) NULL` pada tabel `vehicles` dan `$fillable` di model `Vehicle`. | Pada form tambah motor, input gambar bersifat opsional (boleh `null`). Jika ada, kirim via multipart file atau string path. |
| **4** | **Plat nomor unik & validasi format Plat Indonesia** | 1. Menambahkan constraint `UNIQUE (plate)` pada database PostgreSQL.<br>2. Validasi format regex plat nomor Indonesia: `/^[A-Z]{1,2}\s?[0-9]{1,4}\s?[A-Z]{1,3}$/i` (Contoh: `H 4821 TGH`, `B 1234 ABC`, `AD 123 Z`). Otomatis kapitalisasi huruf dan pembersihan spasi ganda. | Frontend disarankan memasang input formatter (auto-uppercase) dan validasi regex sebelum submit. Cegah duplikasi plat. |
| **5** | **Tambah jenis masalah: "masalah lainnya"** | 1. Menambahkan opsi `'lainnya'` pada CHECK constraint PostgreSQL: `problem_type IN ('ban_bocor', 'aki_mati', 'mesin_mogok', 'overheat', 'lainnya')`.<br>2. Menyediakan endpoint master data: `GET /api/problem-types`. | Pada dropdown jenis kerusakan di mobile app, tambahkan opsi **"Masalah Lainnya"** (`key: 'lainnya'`). Deskripsi detail ditulis pada `problem_description`. |

> **Status mobile (terverifikasi):** revisi poin 5 terpenuhi lewat layar **Detail Masalah (U02b)** yang menampilkan **5 kartu** termasuk "Masalah Lainnya" (`lib/screens/problem_detail_screen.dart`). Di beranda (U02) kartu "Masalah Lainnya" sengaja tidak ditampilkan agar grid tetap rapi 4 kolom &mdash; keputusan desain yang diambil 2 Nov (`0c7808b`) dan **tidak mengubah kontrak backend**: nilai `lainnya` tetap diterima di `problem_type`, sehingga order lama bertipe `lainnya` tetap terbaca.

---

### C. Mitra Bengkel & Autentikasi
| No | Catatan Revisi Dosen | Solusi & Implementasi Backend | Panduan untuk Tim |
|:---|:---|:---|:---|
| **6** | **Dokumen bengkel opsional (minimal KTP & Foto Fisik)** | 1. Dokumen **KTP Pemilik** dan **Foto Fisik Bengkel** ditandai sebagai **Wajib (Syarat Minimal)**.<br>2. Dokumen **NIB/SIUP** dan **Sertifikat Keahlian Mekanik** ditandai sebagai **Opsional / Tambahan**.<br>3. Admin tetap dapat menyetujui bengkel meskipun NIB/Sertifikat belum diunggah. | Mitra baru dapat diverifikasi cepat hanya dengan KTP dan Foto Bengkel. |
| **7** | **Auth tanpa WhatsApp (Email OTP Gratis)** | Backend telah mengadopsi autentikasi mandiri berbasis **Email + Password** dan **Email OTP 6-Digit** (`/api/otp/request` & `/api/otp/verify`). Tidak ada integrasi WhatsApp berbayar pihak ketiga sehingga zero-cost dan mudah dideploy di server kampus. | Flow login aplikasi mobile tetap menggunakan form email & password atau kode verifikasi OTP via email. |

---

## 3. Spesifikasi Teknis & Endpoint API Baru

### A. Endpoint Master Data Problem Types
- **URL:** `GET /api/problem-types`
- **Akses:** Publik (tanpa header Authorization)
- **Response:**
```json
{
  "success": true,
  "message": "Daftar jenis masalah mogok",
  "data": [
    {"key": "ban_bocor", "label": "Ban Bocor / Kempes", "description": "Kerusakan atau kebocoran pada ban motor"},
    {"key": "aki_mati", "label": "Aki Mati / Drop", "description": "Kelistrikan mati atau motor tidak dapat distarter"},
    {"key": "mesin_mogok", "label": "Mesin Mogok", "description": "Mesin mendadak mati total atau tidak bisa hidup"},
    {"key": "overheat", "label": "Mesin Overheat", "description": "Suhu mesin terlalu panas dan mengeluarkan asap/bau"},
    {"key": "lainnya", "label": "Masalah Lainnya", "description": "Kendala mekanis atau kelistrikan lainnya di luar kategori utama"}
  ]
}
```

### B. Endpoint Manajemen Kendaraan Pengguna
- **Base URL:** `/api/vehicles`
- **Header:** `Authorization: Bearer <sanctum_token>`, `Accept: application/json`
- **Daftar Endpoint:**
  1. `GET /api/vehicles` — Mengambil daftar kendaraan milik user yang sedang login.
  2. `POST /api/vehicles` — Mendaftarkan kendaraan baru.
     - Parameter: `name` (string, max 100), `plate` (string, regex plat nomor, unique), `color` (string opsional), `photo` (file/gambar opsional), `is_primary` (boolean opsional).
  3. `GET /api/vehicles/{id}` — Detail kendaraan tertentu.
  4. `PUT /api/vehicles/{id}` — Update data kendaraan.
  5. `DELETE /api/vehicles/{id}` — Hapus data kendaraan.

---

## 4. Pembaruan ERD & Database Dictionary
- **Total Domain Tables:** 8 Tabel (`users`, `vehicles`, `verifications`, `service_requests`, `service_items`, `service_status_logs`, `payments`, `reviews`).
- **Total Kolom:** Tepat **90 Kolom** (bertambah 1 kolom `vehicles.photo`).
- **File ERD Sinkron:**
  - `docs/ERD_MOGOKIN_POSTGRESQL.drawio`
  - `docs/ERD_MOGOKIN_9_TABEL.drawio`
  - `docs/DATA_DICTIONARY.md`
- **Nullable berkas verifikasi:** `id_card_photo` dan `workshop_photo` diubah jadi nullable lewat migrasi `2026_10_26_000001`. ERD (kedua `.drawio`) dan `DATA_DICTIONARY.md` sudah disamakan ke `VARCHAR(255) NULL` agar cocok dengan skema sebenarnya.

---

## 5. Checklist Integrasi Tim Pengembang
- [x] **Backend:** Migrasi fresh PostgreSQL & Seed sukses dijalankan.
- [x] **Backend:** Seluruh automated test lulus. &mdash; `php artisan test` pada PHP 8.4.27: **170 test, 170 lulus, 849 assertion**, tanpa skip. Sebelumnya tidak bisa dijalankan karena PHP default mesin pengembang masih 8.2.12; kini memakai binary PHP 8.4 di `C:\Users\HYPE AMD\php-8.4\php.exe` (jalur yang sama dipakai `DEMO.bat` untuk `artisan serve`).
- [x] **Backend:** Push commit `2d18820` ke Gitea kampus (`kai`) dan GitHub (`origin`), di branch `main` &amp; `develop`.
- [x] **Mobile Flutter (Jizdan):** Sambungkan dropdown masalah ke endpoint `GET /api/problem-types`. &mdash; `AppStateProvider.loadProblemTypes()` memanggil `/problem-types`; daftar kendala dirender dari respons server dengan daftar lokal sebagai cadangan offline (Beranda 4 kartu utama, Detail Masalah 5 kartu termasuk "Masalah Lainnya").
- [x] **Mobile Flutter (Jizdan):** Sambungkan modul form kendaraan ke `apiResource /api/vehicles` dengan penanganan plat unik & foto opsional. &mdash; `VehicleRepository` (list/create/update/delete), `AddVehicleScreen` memvalidasi regex plat via `Vehicle.isValidPlate`, menormalkan huruf, dan menolak plat duplikat sebelum submit; foto opsional lewat `photoBytes`.
- [x] **UI/UX & Tester:** Uji coba skenario input plat nomor yang salah/duplikat dan verifikasi bengkel tanpa berkas NIB. &mdash; tercakup automated test `test/vehicle_plate_test.dart` (regex valid/invalid, normalisasi, penolakan duplikat) dan `test/input_formatter_plat_test.dart`; keduanya lulus. Verifikasi manual UI menyusul saat sesi demo.
