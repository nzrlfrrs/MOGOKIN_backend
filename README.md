# ⚙️ MOGOKIN - Backend REST API Service

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-11.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 11" />
  <img src="https://img.shields.io/badge/PHP-8.4-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.4" />
  <img src="https://img.shields.io/badge/PostgreSQL-18-4169E1?style=for-the-badge&logo=postgresql&logoColor=white" alt="PostgreSQL 18" />
  <img src="https://img.shields.io/badge/Auth-Laravel%20Sanctum-orange?style=for-the-badge" alt="Sanctum" />
  <img src="https://img.shields.io/badge/Project-PBL%20Polines-brightgreen?style=for-the-badge" alt="PBL" />
</p>

---

## 📖 Pengertian & Peran Backend MOGOKIN

Repositori ini berisi **layanan Backend RESTful API** untuk platform **MOGOKIN** (*On-Demand Roadside Assistance Platform*). 

Backend bertindak sebagai **pusat pengendali logika bisnis (*business logic*)**, pengelola data transaksi, sistem keamanan, dan jembatan pertukaran data secara *real-time* ke aplikasi mobile Flutter (pengendara & mitra montir) serta web dashboard admin.

Proyek ini dikembangkan dalam rangka tugas **Project Based Learning (PBL-202601-07)** - D3 Teknik Informatika, **Politeknik Negeri Semarang (POLINES)**.

### Tanggung Jawab Utama Backend MOGOKIN:
1. **Autentikasi & Otorisasi Terpusat:** Mengelola pendaftaran, login multi-peran (*User*, *Mitra*, *Admin*), dan penerbitan *stateful Bearer Token* menggunakan **Laravel Sanctum**.
2. **Pengelolaan Basis Data Relasional:** Menyimpan dan mengelola data pengguna, profil bengkel, kendaraan, dan riwayat pesanan darurat di **PostgreSQL 18**.
3. **Komputasi Jarak & Geospasial:** Mengolah koordinat GPS (*latitude/longitude*) menggunakan **Formula Haversine** untuk mencarikan montir/bengkel terdekat dari lokasi pengguna yang mogok.
4. **Push Notification Gateway:** Mengintegrasikan **Firebase Cloud Messaging (FCM)** untuk mengirim sinyal notifikasi darurat secara instan ke smartphone montir saat pesanan masuk.
5. **Keamanan & Konsistensi API:** Menjamin seluruh respons API terenkripsi, tersanitasi dari kebocoran struktur direktori server (*exception hardening*), dan memiliki format standar JSON seragam.

---

## 🛠️ Arsitektur & Spesifikasi Teknologi

| Komponen | Spesifikasi / Tool | Keterangan & Alasan Penggunaan |
| :--- | :--- | :--- |
| **Framework** | Laravel 11.x | Framework PHP modern dengan arsitektur MVC, ORM Eloquent, dan performa tinggi. |
| **Bahasa Pemrograman** | PHP 8.4 | Ekstensi aktif: `pdo_pgsql`, `pgsql`, `openssl`, `mbstring`, `curl`, `fileinfo`. |
| **Basis Data** | **PostgreSQL 18** | Engine basis data utama (*database name:* `mogokin_db`) sesuai arahan dosen. |
| **Sistem Autentikasi** | Laravel Sanctum | Pengelolaan token akses mobile yang ringan, aman, dan dapat dicabut (*revocable*). |
| **Format Komunikasi** | JSON (RESTful API) | Struktur respons seragam: `{ success, message, data / errors }`. |
| **Live Testing** | Cloudflare Tunnel | Ekspos aman server lokal ke smartphone pengembang Frontend via HTTPS. |

---

## 👥 Hak Akses & Peran Pengguna (Role-Based Access)

Sistem backend MOGOKIN mengelola 3 peran (*roles*) dengan batasan akses ketat:

1. **`user` (Pengendara):**
   * Masuk melalui aplikasi mobile.
   * Mengelola data kendaraan pribadi, memanggil montir darurat, dan memberikan ulasan.
2. **`mitra` (Bengkel / Montir):**
   * Masuk melalui aplikasi mobile.
   * Wajib memiliki nama bengkel (`workshop_name`) dan alamat fisik (`workshop_address`).
   * Mengatur status siaga order (`is_online`) dan menerima panggilan darurat terdekat.
3. **`admin` (Administrator Sistem):**
   * **Ditolak pada API mobile (HTTP 403 Forbidden).**
   * Mengakses sistem khusus melalui Web Dashboard untuk verifikasi legalitas bengkel dan monitoring transaksi.

---

## 🛣️ Daftar Endpoint API (Milestone 1 - Aktif & Teruji)

Seluruh route API terdaftar di bawah prefix `/api` dengan header `Accept: application/json`.

| Metode | Endpoint | Akses | Deskripsi & Aturan Bisnis |
| :---: | :--- | :---: | :--- |
| `GET` | `/api` | Publik | Health-check status server dan timestamp aktif. |
| `POST` | `/api/register` | Publik | Registrasi akun baru (User/Mitra). Mitra wajib isi data bengkel fisik. |
| `POST` | `/api/login` | Publik | Login email & password. Menolak role admin dan akun non-aktif (`is_active=false`). |
| `POST` | `/api/otp/request` | Publik | Permintaan 6-digit kode OTP ke email (berlaku 5 menit, rate limit 1 menit). |
| `POST` | `/api/otp/verify` | Publik | Verifikasi kode OTP dan langsung terbitkan token sesi Bearer. |
| `GET` | `/api/profile` | Auth (Sanctum) | Memuat profil lengkap pengguna yang sedang login. |
| `PATCH` | `/api/fcm-token` | Auth (Sanctum) | Update token push notifikasi FCM perangkat atau set `null` saat logout. |
| `POST` | `/api/logout` | Auth (Sanctum) | Mencabut token akses sesi aktif secara aman dan idempoten. |

---

## 🚀 Panduan Menjalankan Backend di Komputer Lokal

### 1. Prasyarat
- **PHP >= 8.2 (Disarankan PHP 8.4)** dengan ekstensi `pdo_pgsql` dan `pgsql` aktif di `php.ini`.
- **Composer 2.x**
- **PostgreSQL 18** (beserta **pgAdmin 4**)

### 2. Langkah Instalasi

```bash
# 1. Pasang dependensi PHP
composer install

# 2. Buat file environment lokal
copy .env.example .env
php artisan key:generate

# 3. Buka .env dan sesuaikan kredensial PostgreSQL Anda:
# DB_CONNECTION=pgsql
# DB_HOST=127.0.0.1
# DB_PORT=5432
# DB_DATABASE=mogokin_db
# DB_USERNAME=postgres
# DB_PASSWORD=password_postgres_anda

# 4. Buat database "mogokin_db" di pgAdmin 4, lalu jalankan migrasi & seeder
php artisan migrate:fresh --seed

# 5. Jalankan server lokal
php artisan serve --host=0.0.0.0 --port=8000
```

---

## 🧪 Akun Uji Coba Default (Seeder)

Setelah menjalankan `php artisan migrate:fresh --seed`, gunakan akun berikut untuk pengujian:

| Peran (Role) | Email | Password | Keterangan |
| :--- | :--- | :--- | :--- |
| **Pengendara** | `user@mogokin.id` | `password123` | Akses penuh fitur mobile pengendara. |
| **Mitra Bengkel** | `mitra@mogokin.id` | `password123` | Bengkel Sinar Jaya (Status `is_online: true`). |
| **Admin** | `admin@mogokin.id` | `password123` | Akses khusus Web Dashboard (Ditolak di mobile). |

---

## 📚 Dokumentasi Terkait
- **Koleksi Postman:** [`docs/postman/MOGOKIN_Auth_API.postman_collection.json`](docs/postman/MOGOKIN_Auth_API.postman_collection.json)
- **Panduan Setup untuk Rekan Backend 2:** [`docs/PANDUAN_SETUP_BACKEND_DEV2.md`](docs/PANDUAN_SETUP_BACKEND_DEV2.md)
- **Panduan Integrasi Tim Frontend (Flutter):** [`docs/PANDUAN_INTEGRASI_FRONTEND_JIZDAN.md`](docs/PANDUAN_INTEGRASI_FRONTEND_JIZDAN.md)
- **Laporan Resmi untuk Dosen Pembimbing:** [`docs/LAPORAN_PROGRES_DOSEN_PEMBIMBING.md`](docs/LAPORAN_PROGRES_DOSEN_PEMBIMBING.md)
