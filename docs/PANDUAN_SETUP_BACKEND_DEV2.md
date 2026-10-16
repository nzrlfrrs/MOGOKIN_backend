# PANDUAN SETUP ENVIRONMENT BACKEND MOGOKIN
### Untuk Rekan Pengembang Backend (Dev 2)

Panduan ini disusun langkah demi langkah agar kamu bisa meng-kloning, mengonfigurasi, dan menjalankan backend API MOGOKIN secara lokal di laptopmu tanpa kendala.

---

## 1. Prasyarat Software di Laptop
Pastikan software berikut sudah terpasang di laptopmu:
1. **Git** ([Download Git](https://git-scm.com/))
2. **PHP minimal versi 8.2, 8.3, atau 8.4**
3. **Composer** ([Download Composer](https://getcomposer.org/))
4. **PostgreSQL (Direkomendasikan versi 16-18)** beserta **pgAdmin 4** ([Download PostgreSQL](https://www.postgresql.org/download/))

---

## 2. Pastikan Driver PostgreSQL di PHP Sudah Aktif (PENTING!)
Sebelum menjalankan Laravel, PHP di laptopmu harus sudah mengaktifkan driver PostgreSQL agar tidak terjadi error *"could not find driver pgsql"*.

**Langkah aktivasi driver di PHP:**
1. Cek lokasi file `php.ini` kamu dengan menjalankan perintah di terminal:
   ```powershell
   php --ini
   ```
   *(Lihat path di baris "Loaded Configuration File").*
2. Buka file `php.ini` tersebut menggunakan Notepad atau VS Code.
3. Cari dua baris berikut (gunakan fitur Ctrl + F):
   ```ini
   ;extension=pdo_pgsql
   ;extension=pgsql
   ```
4. Hilangkan tanda titik koma (`;`) di depan kedua baris tersebut sehingga menjadi:
   ```ini
   extension=pdo_pgsql
   extension=pgsql
   ```
5. Simpan file `php.ini`.
6. Cek kembali di terminal apakah driver sudah terbaca:
   ```powershell
   php -m | findstr -i pgsql
   ```
   *(Harus muncul tulisan `pdo_pgsql` dan `pgsql`).*

---

## 3. Langkah Instalasi Proyek

### Langkah 1: Tarik Kode Terbaru dari GitHub
Buka terminal di folder tempat kamu biasa menyimpan proyek kuliah, lalu clone atau pull repo:
```powershell
git clone https://github.com/nzrlfrrs/MOGOKIN_backend.git
cd MOGOKIN_backend
git checkout main
git pull origin main
```

### Langkah 2: Masuk ke Direktori Backend
```powershell
cd backend
```

### Langkah 3: Install Dependensi PHP (Composer)
```powershell
composer install
```

### Langkah 4: Buat File Konfigurasi `.env`
Salin file contoh konfigurasi bawaan proyek:
```powershell
copy .env.example .env
```

### Langkah 5: Sesuaikan Konfigurasi Database di `.env`
Buka file `.env` di text editor, lalu cari baris koneksi database dan sesuaikan dengan password PostgreSQL di laptopmu:
```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=mogokin_db
DB_USERNAME=postgres
DB_PASSWORD=masukkan_password_postgres_laptopmu
```

### Langkah 6: Generate Application Key
```powershell
php artisan key:generate
```

---

## 4. Persiapan Database PostgreSQL

1. Buka aplikasi **pgAdmin 4** di laptopmu (atau lewat terminal `psql`).
2. Buat database baru dengan nama: **`mogokin_db`**.
   *(Di pgAdmin: Klik kanan menu Databases -> Create -> Database -> isi Database Name: `mogokin_db` -> Save).*
3. Kembali ke terminal backend di VS Code, jalankan migrasi tabel dan data seeder:
   ```powershell
   php artisan migrate:fresh --seed
   ```
   *(Perintah ini akan otomatis membuat tabel `users`, relasi token Sanctum, dan mengisi 3 akun uji coba default).*

---

## 5. Menjalankan Server & Uji Coba

Jalankan server lokal Laravel:
```powershell
php artisan serve
```
*(Server akan berjalan di `http://127.0.0.1:8000`).*

### Cara Pengujian Cepat:
1. **Tes via Browser:**
   Buka URL: `http://127.0.0.1:8000/api`
   Jika muncul JSON `{"success": true, "message": "MOGOKIN API is running successfully!"}`, berarti backend-mu sudah 100% normal.
2. **Tes Akun Login (Pakai Postman):**
   - **Pengendara:** `user@mogokin.id` | Password: `password123`
   - **Mitra Bengkel:** `mitra@mogokin.id` | Password: `password123`
   - **Admin:** `admin@mogokin.id` | Password: `password123`

---

## 6. Troubleshooting (Jika Menemui Kendala)

* **Error: `could not find driver (Connection: pgsql...)`**  
  👉 Driver di `php.ini` belum aktif atau belum disimpan. Pastikan tanda `;` di `extension=pdo_pgsql` sudah dihapus, lalu restart terminal.
* **Error: `database "mogokin_db" does not exist`**  
  👉 Kamu belum membuat database kosongnya di PostgreSQL/pgAdmin.
* **Error: `password authentication failed for user "postgres"`**  
  👉 Password di baris `DB_PASSWORD` pada file `.env` berbeda dengan password master PostgreSQL di laptopmu.
