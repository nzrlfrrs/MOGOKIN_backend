# Kamus Data (Data Dictionary) MOGOKIN Backend

Sistem Basis Data: **PostgreSQL 18**  
Skema: `public`  
Database: `mogokin_db`  
Status Domain: **8 Tabel Entitas Bisnis Utama** (90 kolom domain; entitas `messages` ditunda ke iterasi modul chat real-time berikutnya) + **8 Tabel Bawaan Laravel Framework** (`cache`, `cache_locks`, `failed_jobs`, `jobs`, `job_batches`, `password_reset_tokens`, `personal_access_tokens`, `sessions`).

---

## 1. Tabel `users` (17 Kolom)
Menyimpan identitas seluruh aktor sistem: Pengendara (`user`), Mitra Montir/Bengkel (`mitra`), dan Administrator (`admin`).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `name` | `VARCHAR(255)` | No | — | Nama lengkap aktor |
| `email` | `VARCHAR(255)` | No | — | Unik (`unique`), identitas login |
| `email_verified_at` | `TIMESTAMP` | Yes | `NULL` | Waktu verifikasi email |
| `password` | `VARCHAR(255)` | No | — | Hash Bcrypt password |
| `role` | `VARCHAR + CHECK` | No | `'user'` | Role aktor: `CHECK (role IN ('user', 'mitra', 'admin'))` |
| `phone` | `VARCHAR(20)` | Yes | `NULL` | Nomor telepon WhatsApp aktif |
| `workshop_name` | `VARCHAR(150)` | Yes | `NULL` | Nama bengkel (khusus mitra) |
| `workshop_address` | `TEXT` | Yes | `NULL` | Alamat fisik bengkel (khusus mitra) |
| `latitude` | `DECIMAL(10,8)` | Yes | `NULL` | Posisi lintang terkini (GPS) armada mitra |
| `longitude` | `DECIMAL(11,8)` | Yes | `NULL` | Posisi bujur terkini (GPS) armada mitra |
| `is_active` | `BOOLEAN` | No | `TRUE` | Status keaktifan akun di platform |
| `is_online` | `BOOLEAN` | No | `FALSE` | Status siaga operasional mitra (Online/Offline) |
| `fcm_token` | `VARCHAR(255)` | Yes | `NULL` | Token Firebase Cloud Messaging perangkat |
| `remember_token` | `VARCHAR(100)` | Yes | `NULL` | Token sesi remember-me Laravel |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu registrasi akun |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembaruan profil terakhir |

---

## 2. Tabel `vehicles` (9 Kolom)
Menyimpan data sepeda motor milik pengendara (`user`).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `user_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `users.id` (ON DELETE CASCADE) |
| `name` | `VARCHAR(100)` | No | — | Nama/Model kendaraan (mis. Honda Vario 160) |
| `plate` | `VARCHAR(20)` | No | — | Unik (`unique`), nomor plat motor berformat Indonesia (mis. H 4821 TGH) |
| `color` | `VARCHAR(50)` | Yes | `NULL` | Warna kendaraan |
| `photo` | `VARCHAR(255)` | Yes | `NULL` | Path file foto fisik kendaraan (opsional) |
| `is_primary` | `BOOLEAN` | No | `FALSE` | Penanda kendaraan utama pengendara |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu kendaraan ditambahkan |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembaruan data kendaraan |

---

## 3. Tabel `verifications` (12 Kolom)
Menyimpan berkas legalitas dan status verifikasi administrasi mitra bengkel/montir oleh admin (Layar A03).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `user_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `users.id` (ON DELETE CASCADE) |
| `id_card_number` | `VARCHAR(50)` | No | — | Unik (`unique`), nomor NIK KTP (16 digit angka) |
| `id_card_photo` | `VARCHAR(255)` | Yes | `NULL` | Path file foto KTP di storage privat (nullable sejak migrasi `2026_10_26_000001`) |
| `workshop_photo` | `VARCHAR(255)` | Yes | `NULL` | Path file foto fisik bengkel di storage privat (nullable sejak migrasi `2026_10_26_000001`) |
| `business_permit` | `VARCHAR(255)` | Yes | `NULL` | Path file NIB / Izin Usaha |
| `mechanic_certificate` | `VARCHAR(255)` | Yes | `NULL` | Path file Sertifikat Keahlian Montir |
| `verification_status` | `VARCHAR(20)` | No | `'pending'` | `CHECK (verification_status IN ('pending', 'approved', 'rejected'))` |
| `rejection_reason` | `TEXT` | Yes | `NULL` | Alasan penolakan berkas oleh admin |
| `verified_at` | `TIMESTAMPTZ` | Yes | `NULL` | Waktu keputusan verifikasi diputuskan |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu unggah berkas |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu perubahan terakhir |

---

## 4. Tabel `service_requests` (19 Kolom)
Menyimpan transaksi order panggilan darurat motor mogok dari pengendara ke mitra bengkel (Layar A05).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_code` | `VARCHAR(50)` | No | — | Unik (`unique`), kode order (mis. MGN-20261019-0001) |
| `user_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `users.id` (Pengendara, ON DELETE CASCADE) |
| `mitra_id` | `BIGINT` | Yes | `NULL` | Foreign Key $\rightarrow$ `users.id` (Mitra penerima, ON DELETE SET NULL) |
| `vehicle_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `vehicles.id` (Kendaraan servis, ON DELETE CASCADE) |
| `problem_type` | `VARCHAR(20)` | No | — | `CHECK (problem_type IN ('ban_bocor', 'aki_mati', 'mesin_mogok', 'overheat', 'lainnya'))` |
| `problem_description` | `TEXT` | Yes | `NULL` | Deskripsi keluhan dari pengendara |
| `problem_photo` | `VARCHAR(255)` | Yes | `NULL` | Foto kondisi kerusakan motor saat order dibuat |
| `diagnosis` | `TEXT` | Yes | `NULL` | Catatan diagnosa montir setelah inspeksi di lokasi |
| `inspection_photo` | `VARCHAR(255)` | Yes | `NULL` | Foto bukti fisik setelah perbaikan / penggantian sparepart |
| `pickup_address` | `TEXT` | No | — | Alamat titik jemput mogok pengendara |
| `pickup_latitude` | `DECIMAL(10,8)` | No | — | Koordinat latitude titik jemput |
| `pickup_longitude` | `DECIMAL(11,8)` | No | — | Koordinat longitude titik jemput |
| `call_fee` | `DECIMAL(10,2)` | No | `0.00` | Biaya panggilan darurat montir (`CHECK (call_fee >= 0)`) |
| `service_fee` | `DECIMAL(10,2)` | No | `0.00` | Biaya total jasa perbaikan & sparepart (`CHECK (service_fee >= 0)`) |
| `total_amount` | `DECIMAL(10,2)` | No | `0.00` | Total tagihan order (`CHECK (total_amount >= 0)`) |
| `cancellation_reason` | `TEXT` | Yes | `NULL` | Alasan pembatalan order oleh pengendara / mitra |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pemesanan dibuat |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembaruan order |

---

## 5. Tabel `service_items` (8 Kolom)
Rincian komponen biaya jasa dan sparepart pada permintaan servis (Layar A05).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_request_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `service_requests.id` (ON DELETE CASCADE) |
| `item_name` | `VARCHAR(150)` | No | — | Nama jasa atau sparepart |
| `item_price` | `DECIMAL(10,2)` | No | `0.00` | Harga satuan (`CHECK (item_price >= 0)`) |
| `quantity` | `INTEGER` | No | `1` | Kuantitas item (`CHECK (quantity >= 1)`) |
| `subtotal` | `DECIMAL(10,2)` | No | `0.00` | Subtotal (`CHECK (subtotal >= 0)`) |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu dibuat |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu diperbarui |

---

## 6. Tabel `service_status_logs` (8 Kolom)
Riwayat kronologis (audit trail) perubahan status perjalanan servis dari pemesanan hingga selesai (Layar A05).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_request_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `service_requests.id` (ON DELETE CASCADE) |
| `status` | `VARCHAR(30)` | No | — | `CHECK (status IN ('mencari_montir', 'diterima', 'menuju_lokasi', 'tiba', 'inspeksi', 'menunggu_pembayaran', 'selesai', 'dibatalkan'))` |
| `is_active` | `BOOLEAN` | No | `TRUE` | Milestone aktif saat ini. Partial Unique Index: `service_status_logs_active_unique` ON (`service_request_id`) WHERE `is_active` |
| `status_at` | `TIMESTAMPTZ` | No | — | Waktu kejadian milestone status |
| `notes` | `TEXT` | Yes | `NULL` | Catatan penjelasan milestone |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pencatatan log |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembaruan log |

---

## 7. Tabel `payments` (10 Kolom)
Pencatatan transaksi keuangan, pembagian hasil (split settlement), dan rekonsiliasi platform (Layar A04).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_request_id` | `BIGINT` | No | — | Unik (`unique`), Foreign Key $\rightarrow$ `service_requests.id` (ON DELETE CASCADE) |
| `payment_method` | `VARCHAR(20)` | No | — | `CHECK (payment_method IN ('qris', 'transfer_bank', 'tunai'))` |
| `payment_status` | `VARCHAR(20)` | No | `'pending'` | `CHECK (payment_status IN ('pending', 'paid', 'failed'))` |
| `amount` | `DECIMAL(10,2)` | No | `0.00` | Nilai total pembayaran pelanggan (`CHECK (amount >= 0)`) |
| `platform_fee` | `DECIMAL(10,2)` | No | `0.00` | Pendapatan platform (10% dari `amount`, `CHECK (platform_fee >= 0)`) |
| `mitra_earnings` | `DECIMAL(10,2)` | No | `0.00` | Hak bersih mitra (90% dari `amount`, `CHECK (mitra_earnings >= 0)`) |
| `paid_at` | `TIMESTAMPTZ` | Yes | `NULL` | Waktu pelunasan pembayaran |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembuatan invoice pembayaran |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu rekonsiliasi / pembaruan |

---

## 8. Tabel `reviews` (7 Kolom)
Ulasan dan rating kepuasan pengendara terhadap performa penanganan mitra montir.

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_request_id` | `BIGINT` | No | — | Unik (`unique`), Foreign Key $\rightarrow$ `service_requests.id` (ON DELETE CASCADE) |
| `user_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `users.id` (Pengendara pemberi ulasan, ON DELETE CASCADE) |
| `rating` | `SMALLINT` | No | — | `CHECK (rating >= 1 AND rating <= 5)` |
| `comment` | `TEXT` | Yes | `NULL` | Testimoni pengendara |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu ulasan dikirim |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu ulasan diperbarui |

---

## 9. Tabel Infrastruktur Bawaan Laravel (8 Tabel)
1. `password_reset_tokens`: Menyimpan token reset password via email (`email`, `token`, `created_at`).
2. `sessions`: Menyimpan sesi autentikasi web guard (`id`, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity`).
3. `cache`: Menyimpan key-value cache aplikasi (`key`, `value`, `expiration`).
4. `cache_locks`: Mekanisme atomic lock cache (`key`, `owner`, `expiration`).
5. `jobs`: Antrean antartugas background worker (`id`, `queue`, `payload`, `attempts`, `reserved_at`, `available_at`, `created_at`).
6. `job_batches`: Manajemen batch job queue (`id`, `name`, `total_jobs`, `pending_jobs`, `failed_jobs`, `failed_job_ids`, `options`, `cancelled_at`, `created_at`, `finished_at`).
7. `failed_jobs`: Pencatatan job queue yang gagal diproses (`id`, `uuid`, `connection`, `queue`, `payload`, `exception`, `failed_at`).
8. `personal_access_tokens`: Token Bearer API Laravel Sanctum (`id`, `tokenable_type`, `tokenable_id`, `name`, `token`, `abilities`, `last_used_at`, `expires_at`, `created_at`, `updated_at`).

---

## Catatan Arsitektur Relasi (ERD)
- **Tabel `messages`:** Pada desain awal tercantum entitas `messages`. Implementasinya **resmi ditunda** ke iterasi rilis lanjutan bersamaan dengan subsistem WebSockets / SSE chat pengendara-mitra.
- Sehingga total tabel database sistem MOGOKIN saat ini adalah **16 tabel** (8 tabel domain bisnis utama dengan 89 kolom + 8 tabel infrastruktur Laravel Framework).
