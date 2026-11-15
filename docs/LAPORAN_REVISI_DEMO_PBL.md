# LAPORAN PENYELESAIAN REVISI & FEEDBACK DEMO PBL
**Proyek:** MOGOKIN (Sistem Layanan Darurat Pengendara Motor Mogok)  
**ID Tim / Kelas:** PBL-202601-07 / D3 Teknik Informatika POLINES  
**Tanggal Rilis:** 19 Oktober 2026 &mdash; **diperbarui 13 November 2026**  
**Commit Hash:** `d4eefa5` (rilis di `kai/main`, tag `vUTS-final`; `kai/develop` menyusul pembaruan dokumen)  
**Penanggung Jawab Backend:** Jizdan &amp; Ifa (setelah tukar peran 12&ndash;13 Nov); sebelumnya Raskha / Kai  
**Ditujukan Kepada:** Seluruh Anggota Tim (Mobile Lead: Jizdan, UI/UX Designer, QA Tester, & Dosen Pengampu)

---

## 1. Ringkasan Eksekutif
Berdasarkan sesi demo bersama dosen pengampu, terdapat **7 butir feedback & revisi** yang mencakup Dashboard Web Admin, Aplikasi Pengguna (Mobile User), Verifikasi Mitra Bengkel, dan Autentikasi. Seluruh perubahan pada layer backend (Database Migrasi, Model Eloquent, Controller, Routing, Kamus Data, ERD, dan Automated Tests) telah diselesaikan 100%.

Selain itu, **revisi UTS 4 poin dari Pak Suko** juga sudah ter-merge: (1) simulasi penerimaan order oleh mitra, (2) distribusi commit yang merata di semua anggota, (3) pemilihan montir oleh pengguna, dan (4) suspend pengguna di Web Admin. Setelah revisi selesai, **peran anggota ditukar** agar jejak commit tiap orang tersebar di kedua repo (backend & mobile): Jizdan & Ifa menggarap backend, Raskha & Rangga menggarap mobile.

- **Jumlah test:** 158 test lulus (779 assertion), 0 skip, dijalankan pada PHP 8.4.27 (`C:\Users\HYPE AMD\php-8.4\php.exe`).
- **Perubahan backend terakhir:** fitur **penarikan saldo dihapus total** (rute, controller, view, model, dan tabel `withdrawals`) sesuai model bisnis tanpa dompet internal; `POST /api/mitra/orders/{id}/decline` menerima `reason`; rute toggle pengguna disatukan agar aturan "alasan wajib saat suspend" konsisten.
- **Catatan:** angka 158 turun dari 170 sebelumnya karena seluruh test penarikan saldo ikut dihapus bersama fiturnya, bukan karena ada test yang gagal.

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

## 5. Revisi UTS 4 Poin, 7 Poin Dosen &amp; Tukar Peran Anggota

| No | Poin Revisi (Pak Suko) | Pelaksana | Implementasi | Status |
|:---|:---|:---|:---|:---|
| 1 | Simulasi penerimaan mitra | Rangga (mobile) | Tombol **Terima**/**Tolak** di layar order masuk, dialog alasan saat menolak, dan navigasi otomatis mengikuti status (PR #3). | ✅ merge |
| 2 | Distribusi commit merata | Semua | Empat paket commit tukar peran: **BI** (Ifa, backend), **BJ** (Jizdan, backend), **MR** (Raskha, mobile), **MG** (Rangga, mobile). Tiap anggota kini punya commit di kedua repo. | ✅ merge |
| 3 | Pemilihan montir oleh pengguna | Raskha (mobile) | Tombol *Pilih Bengkel Ini*, kartu terpilih di-*highlight*, `mitra_id` dikirim saat membuat order (PR #2). | ✅ merge |
| 4 | Suspend pengguna di admin | Ifa (backend) | Kolom `suspend_reason`/`suspended_by`/`suspended_at`, alasan wajib, badge + filter + kartu metrik (PR #5). | ✅ merge |

**Paket tukar peran (13 Nov):**

- **BJ &mdash; Jizdan (backend, 9 commit, merge `a61f8b2`):** hapus fitur penarikan saldo dari seluruh backend. Rute GET/POST `/mitra/withdrawals` (`routes/api.php`, `Api\WithdrawalController`), 3 rute web penarikan (`routes/web.php`, `Admin\WithdrawalController`, view `admin/withdrawals/index.blade.php`), model `Withdrawal`, dan migrasi `2026_11_12_090000_drop_withdrawals_table.php` (`7285501`) dihapus; tabel `withdrawals` sudah tidak ada. `AdminWithdrawalTest` (`f450570`) yang terlewat juga dihapus. Verifikasi: `route:list | grep -i "withdraw|penarikan"` kosong; suite penuh **158/158**; smoke test `admin/login` 200, `api/problem-types` 200, `api/mitra/withdrawals` 404.
- **BI &mdash; Ifa (backend, 8 commit, merge `1a54485`):** verifikasi berkas & manajemen pengguna di `Admin\UserController` + view, aturan suspend lebih ketat. `routes/` tidak disentuh. Verifikasi: 39 test terkait lulus, `php -l` bersih.
- **MG &mdash; Rangga (mobile, 7 commit, merge `4e390c5`):** `decline(String id, {String? reason})` mengirim alasan ke API (hanya bila tidak kosong), `order_incoming_screen.dart` meneruskan alasan dari dialog, dan pull-to-refresh di beranda & layar order mitra.
- **MR &mdash; Raskha (mobile, PR #4, merge `3abc4ab`):** pemilihan montir dirapikan, widget `EmptyState`/`ErrorState`, aksesibilitas, perbaikan warning `chosen`.

**Verifikasi alasan penolakan order (13 Nov):** `POST /api/mitra/orders/{id}/decline` dengan `{"reason": "Jarak terlalu jauh"}` &rarr; tersimpan di `service_status_logs.notes` dan tampil di halaman `/admin/orders/{id}` sebagai &ldquo;Ditolak mitra Budi Santoso: Jarak terlalu jauh&rdquo;.

---

## 6. Checklist Integrasi Tim Pengembang
- [x] **Backend:** Migrasi fresh PostgreSQL & Seed sukses dijalankan.
- [x] **Backend:** Seluruh automated test lulus. &mdash; `php artisan test` pada PHP 8.4.27: **158 test, 158 lulus**, tanpa skip. (Turun dari 170 karena test penarikan saldo ikut dihapus bersama fiturnya.) Sebelumnya tidak bisa dijalankan karena PHP default mesin pengembang masih 8.2.12; kini memakai binary PHP 8.4 di `C:\Users\HYPE AMD\php-8.4\php.exe` (jalur yang sama dipakai `DEMO.bat` untuk `artisan serve`).
- [x] **Backend:** Push commit ke Gitea kampus (`kai`) dan GitHub (`origin`), di branch `main` &amp; `develop`. `kai/main` = `d4eefa5`; tag `vUTS-final` menunjuk ke `d4eefa5`. `kai/develop` bisa lebih maju untuk pembaruan dokumen saja.
- [x] **Mobile Flutter (Jizdan):** Sambungkan dropdown masalah ke endpoint `GET /api/problem-types`. &mdash; `AppStateProvider.loadProblemTypes()` memanggil `/problem-types`; daftar kendala dirender dari respons server dengan daftar lokal sebagai cadangan offline (Beranda 4 kartu utama, Detail Masalah 5 kartu termasuk "Masalah Lainnya").
- [x] **Mobile Flutter (Jizdan):** Sambungkan modul form kendaraan ke `apiResource /api/vehicles` dengan penanganan plat unik & foto opsional. &mdash; `VehicleRepository` (list/create/update/delete), `AddVehicleScreen` memvalidasi regex plat via `Vehicle.isValidPlate`, menormalkan huruf, dan menolak plat duplikat sebelum submit; foto opsional lewat `photoBytes`.
- [x] **UI/UX & Tester:** Uji coba skenario input plat nomor yang salah/duplikat dan verifikasi bengkel tanpa berkas NIB. &mdash; tercakup automated test `test/vehicle_plate_test.dart` (regex valid/invalid, normalisasi, penolakan duplikat) dan `test/input_formatter_plat_test.dart`; keduanya lulus. Verifikasi manual UI menyusul saat sesi demo.
