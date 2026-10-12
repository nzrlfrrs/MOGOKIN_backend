# MOGOKIN - Roadside Assistance Platform

Repositori resmi proyek **MOGOKIN** (Project Based Learning D3 Teknik Informatika Politeknik Negeri Semarang).

## Struktur Repositori (Monorepo)

- 📁 **`backend/`** : REST API Backend berbasis **Laravel 11 + Sanctum** dan database **MySQL 8.3**.
- 📁 **`frontend/`** : Aplikasi Mobile berbasis **Flutter** (User & Mitra). *(Dikerjakan oleh tim Frontend)*
- 📁 **`docs/`** : Dokumentasi API, panduan integrasi, dan Postman Collection.

---

## Panduan Cepat Menjalankan Backend

1. Masuk ke folder backend:
   ```bash
   cd backend
   ```
2. Install dependensi:
   ```bash
   composer install
   ```
3. Atur database di file `.env` (`DB_DATABASE=mogokin_db`).
4. Jalankan migrasi dan seeder:
   ```bash
   php artisan migrate:fresh --seed
   ```
5. Jalankan server:
   ```bash
   php artisan serve --host=0.0.0.0 --port=8000
   ```
