# Kamus Data (Data Dictionary) MOGOKIN Backend

Sistem Basis Data: **PostgreSQL 18**  
Skema: `public`  
Database: `mogokin_db`  
Status Domain: **8 Tabel Entitas Bisnis Utama** (Tabel `messages` ditunda ke iterasi modul chat real-time berikutnya) + 4 Tabel Bawaan Laravel (`cache`, `jobs`, `personal_access_tokens`, `sessions`).

---

## 1. Tabel `users`
Menyimpan identitas seluruh aktor sistem: Pengendara (`user`), Mitra Montir/Bengkel (`mitra`), dan Administrator (`admin`).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `name` | `VARCHAR(255)` | No | — | Nama lengkap aktor |
| `email` | `VARCHAR(255)` | No | — | Unik (`unique`), identitas login |
| `password` | `VARCHAR(255)` | No | — | Hash Bcrypt password |
| `phone` | `VARCHAR(20)` | Yes | `NULL` | Nomor telepon WhatsApp aktif |
| `role` | `VARCHAR(20)` | No | `'user'` | Role aktor (`user`, `mitra`, `admin`) |
| `workshop_name` | `VARCHAR(255)` | Yes | `NULL` | Nama bengkel (khusus mitra) |
| `workshop_address` | `TEXT` | Yes | `NULL` | Alamat fisik bengkel (khusus mitra) |
| `latitude` | `DECIMAL(10,8)` | Yes | `NULL` | Posisi lintang terkini (GPS) mitra |
| `longitude` | `DECIMAL(11,8)` | Yes | `NULL` | Posisi bujur terkini (GPS) mitra |
| `is_online` | `BOOLEAN` | No | `FALSE` | Status siaga mitra (Online/Offline) |
| `is_active` | `BOOLEAN` | No | `TRUE` | Status keaktifan akun di platform |
| `fcm_token` | `TEXT` | Yes | `NULL` | Token Firebase Cloud Messaging perangkat |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu registrasi akun |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembaruan profil terakhir |

---

## 2. Tabel `vehicles`
Menyimpan data sepeda motor milik pengendara (`user`).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `user_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `users.id` (ON DELETE CASCADE) |
| `plate` | `VARCHAR(20)` | No | — | Pelat nomor kendaraan (mis. H 4821 TGH) |
| `name` | `VARCHAR(100)` | No | — | Nama/Model kendaraan (mis. Honda Vario 160) |
| `color` | `VARCHAR(50)` | Yes | `NULL` | Warna kendaraan |
| `is_primary` | `BOOLEAN` | No | `FALSE` | Penanda kendaraan utama pengendara |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu ditambahkan |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembaruan terakhir |

---

## 3. Tabel `verifications`
Menyimpan berkas legalitas dan status verifikasi administrasi mitra bengkel/montir oleh admin (Layar A03).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `user_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `users.id` (ON DELETE CASCADE) |
| `id_card_number` | `VARCHAR(50)` | No | — | Unik (`unique`), nomor NIK KTP (16 digit angka) |
| `id_card_photo` | `VARCHAR(255)` | No | — | Path file foto KTP di storage privat |
| `workshop_photo` | `VARCHAR(255)` | No | — | Path file foto fisik bengkel di storage privat |
| `business_permit` | `VARCHAR(255)` | Yes | `NULL` | Path file NIB / Izin Usaha |
| `mechanic_certificate` | `VARCHAR(255)` | Yes | `NULL` | Path file Sertifikat Keahlian Montir |
| `verification_status` | `VARCHAR(20)` | No | `'pending'` | Status: `pending`, `approved`, `rejected` |
| `rejection_reason` | `TEXT` | Yes | `NULL` | Alasan penolakan berkas oleh admin |
| `verified_at` | `TIMESTAMP` | Yes | `NULL` | Waktu keputusan verifikasi diputuskan |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu unggah berkas |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu perubahan terakhir |

---

## 4. Tabel `service_requests`
Menyimpan transaksi order panggilan darurat motor mogok dari pengendara ke mitra bengkel (Layar A05).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_code` | `VARCHAR(50)` | No | — | Unik (`unique`), kode order (mis. SRV-20261019-001) |
| `user_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `users.id` (Pengendara) |
| `mitra_id` | `BIGINT` | Yes | `NULL` | Foreign Key $\rightarrow$ `users.id` (Mitra penerima) |
| `vehicle_id` | `BIGINT` | Yes | `NULL` | Foreign Key $\rightarrow$ `vehicles.id` |
| `problem_type` | `VARCHAR(50)` | No | — | Kategori masalah (ban_bocor, aki_mati, overheat, mesin_mogok, dll.) |
| `problem_description` | `TEXT` | Yes | `NULL` | Deskripsi keluhan dari pengendara |
| `problem_photo` | `VARCHAR(255)` | Yes | `NULL` | Foto kondisi kerusakan motor saat order dibuat |
| `diagnosis` | `TEXT` | Yes | `NULL` | Catatan diagnosa montir setelah inspeksi di lokasi |
| `inspection_photo` | `VARCHAR(255)` | Yes | `NULL` | Foto bukti fisik setelah perbaikan / penggantian sparepart |
| `pickup_address` | `TEXT` | No | — | Alamat titik jemput mogok pengendara |
| `pickup_latitude` | `DECIMAL(10,8)` | No | — | Koordinat latitude titik jemput |
| `pickup_longitude` | `DECIMAL(11,8)` | No | — | Koordinat longitude titik jemput |
| `call_fee` | `DECIMAL(10,2)` | No | `0.00` | Biaya panggilan darurat montir |
| `service_fee` | `DECIMAL(10,2)` | No | `0.00` | Biaya total jasa perbaikan & sparepart |
| `total_amount` | `DECIMAL(10,2)` | No | `0.00` | Total tagihan order (`call_fee` + `service_fee`) |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pemesanan dibuat |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembaruan order |

---

## 5. Tabel `service_items`
Rincian komponen biaya jasa dan sparepart pada permintaan servis (Layar A05).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_request_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `service_requests.id` (ON DELETE CASCADE) |
| `item_name` | `VARCHAR(255)` | No | — | Nama jasa atau sparepart |
| `item_price` | `DECIMAL(10,2)` | No | `0.00` | Harga satuan |
| `quantity` | `INTEGER` | No | `1` | Kuantitas item |
| `subtotal` | `DECIMAL(10,2)` | No | `0.00` | Subtotal (`item_price` $\times$ `quantity`) |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu dibuat |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu diperbarui |

---

## 6. Tabel `service_status_logs`
Riwayat kronologis (audit trail) perubahan status perjalanan servis dari pemesanan hingga selesai (Layar A05).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_request_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `service_requests.id` (ON DELETE CASCADE) |
| `status` | `VARCHAR(50)` | No | — | Nilai status: `mencari_montir`, `diterima`, `menuju_lokasi`, `tiba`, `inspeksi`, `menunggu_pembayaran`, `selesai`, `dibatalkan` |
| `is_active` | `BOOLEAN` | No | `FALSE` | True jika merupakan milestone tahapan saat ini |
| `status_at` | `TIMESTAMP` | No | — | Waktu kejadian milestone status |
| `notes` | `TEXT` | Yes | `NULL` | Catatan penjelasan milestone |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pencatatan log |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembaruan log |

---

## 7. Tabel `payments`
Pencatatan transaksi keuangan, pembagian hasil (split settlement), dan rekonsiliasi platform (Layar A04).

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_request_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `service_requests.id` (ON DELETE CASCADE) |
| `payment_method` | `VARCHAR(30)` | No | — | Metode: `qris`, `transfer_bank`, `tunai` |
| `payment_status` | `VARCHAR(20)` | No | `'pending'` | Status: `pending`, `paid`, `failed` |
| `amount` | `DECIMAL(10,2)` | No | `0.00` | Nilai total pembayaran pelanggan |
| `platform_fee` | `DECIMAL(10,2)` | No | `0.00` | Pendapatan platform (Formula: 10% dari `amount`) |
| `mitra_earnings` | `DECIMAL(10,2)` | No | `0.00` | Pendapatan bersih mitra (Formula: 90% dari `amount`) |
| `paid_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pelunasan pembayaran |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu pembuatan invoice pembayaran |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu rekonsiliasi / pembaruan |

---

## 8. Tabel `reviews`
Ulasan dan rating kepuasan pengendara terhadap performa penanganan mitra montir.

| Kolom | Tipe Data PostgreSQL | Nullable | Default | Keterangan & Constraint |
|---|---|---|---|---|
| `id` | `BIGSERIAL` | No | — | Primary Key |
| `service_request_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `service_requests.id` (ON DELETE CASCADE) |
| `user_id` | `BIGINT` | No | — | Foreign Key $\rightarrow$ `users.id` (Pengendara pemberi ulasan) |
| `rating` | `SMALLINT` | No | — | Skala nilai rating 1 sampai 5 |
| `comment` | `TEXT` | Yes | `NULL` | Testimoni pengendara |
| `created_at` | `TIMESTAMP` | Yes | `NULL` | Waktu ulasan dikirim |
| `updated_at` | `TIMESTAMP` | Yes | `NULL` | Waktu ulasan diperbarui |

---

## Catatan Arsitektur Relasi (ERD)
- **Tabel `messages`:** Pada desain awal ERD 9 tabel tercantum entitas `messages`. Implementasinya **ditunda** ke rilis lanjutan bersamaan dengan subsistem WebSockets / SSE chat pengendara-mitra. Sehingga pada fondasi backend rilis saat ini, terdapat **8 tabel entitas domain** yang telah termigrasi, terelasi, dan teruji sepenuhnya di PostgreSQL 18.
