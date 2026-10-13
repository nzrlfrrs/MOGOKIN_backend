# 🚨 MOGOKIN - On-Demand Roadside Assistance Platform

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-11.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 11" />
  <img src="https://img.shields.io/badge/Flutter-3.x-02569B?style=for-the-badge&logo=flutter&logoColor=white" alt="Flutter" />
  <img src="https://img.shields.io/badge/PostgreSQL-18-4169E1?style=for-the-badge&logo=postgresql&logoColor=white" alt="PostgreSQL" />
  <img src="https://img.shields.io/badge/Auth-Laravel%20Sanctum-orange?style=for-the-badge" alt="Sanctum" />
  <img src="https://img.shields.io/badge/Project-PBL%20Polines-brightgreen?style=for-the-badge" alt="PBL" />
</p>

---

## 📌 Tentang Proyek
**MOGOKIN** adalah platform bantuan darurat kendaraan mogok berbasis lokasi (*on-demand roadside assistance*) yang menghubungkan pengendara motor dengan bengkel dan montir terverifikasi terdekat secara cepat dan transparan.

Proyek ini dikembangkan dalam rangka tugas **Project Based Learning (PBL-202601-07)** - D3 Teknik Informatika, **Politeknik Negeri Semarang (POLINES)**.

---

## 👥 3 Peran Pengguna (Roles)
1. **Pengendara (User):** Memanggil montir terdekat saat motor mogok, melacak posisi montir, menyetujui diagnosa on-site, dan melakukan pembayaran via QRIS.
2. **Mitra (Montir / Bengkel):** Menerima order darurat, navigasi ke lokasi kerusakan, melakukan inspeksi on-site, dan mengelola pendapatan.
3. **Admin:** Memverifikasi dokumen legalitas bengkel (NIB, sertifikat) dan mengelola transaksi sistem via Web Dashboard.

---

## 🛠️ Tech Stack & Arsitektur
- **Mobile Frontend:** Flutter (GoRouter, Dio, State Management)
- **Backend REST API:** Laravel 11 + Laravel Sanctum (Token-Based Authentication)
- **Database:** PostgreSQL 18 (Instruksi Dosen Pengampu)
- **Location Algorithm:** Formula Haversine (Pencarian montir terdekat berbasis GPS)
- **Cloud Notification:** Firebase Cloud Messaging (FCM)

---

## 📁 Struktur Repositori (Monorepo)

```text
MOGOKIN_APP/
├── backend/    # REST API Laravel 11, Database Migrations, & Seeders
├── frontend/   # Mobile App Flutter untuk User & Mitra
└── docs/       # Kontrak API, Dokumentasi Integrasi, & Postman Collection
```

---

## 🚀 Panduan Memulai (Backend Setup)

### Prasyarat
- PHP >= 8.2 (Disarankan PHP 8.4)
- Composer 2.x
- MySQL 8.3

### Langkah Instalasi
```bash
# 1. Masuk ke direktori backend
cd backend

# 2. Pasang dependensi
composer install

# 3. Salin konfigurasi environment
cp .env.example .env
php artisan key:generate

# 4. Atur kredensial database di .env, lalu jalankan migrasi & seeder
php artisan migrate:fresh --seed

# 5. Jalankan server lokal
php artisan serve --host=0.0.0.0 --port=8000
```

---

## 🧪 Koleksi API (Testing)
Koleksi Postman untuk pengujian API tersedia di:
`docs/postman/MOGOKIN_Auth_API.postman_collection.json`
