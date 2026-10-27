# CHEAT SHEET & CATATAN PENTING DEVELOPER — SISTEM MOGOKIN
**D3 Teknik Informatika POLINES — PBL-202601-07**  
**Role:** Backend Lead (Kai / Raskha)

---

## 1. Akun Login & Kredensial Demo (Semua Password Sama)
> **Password Default Semua Akun Demo:** `Password123!`

| Role / Akses | Email | Password | Keterangan / Status |
|:---|:---|:---|:---|
| **Admin Web Dashboard** | `admin@mogokin.id` | `Password123!` | Akses penuh dashboard `/admin` |
| **User Pengendara 1** | `user@mogokin.id` | `Password123!` | Akun pengendara motor (Jizdan Fahrezi) |
| **User Pengendara 2** | `user2@mogokin.id` | `Password123!` | Akun pengendara motor (Siti Aminah) |
| **Mitra Bengkel 1** | `mitra@mogokin.id` | `Password123!` | Bengkel Sinar Jaya (Status: **Approved**) |
| **Mitra Bengkel 2** | `mitra2@mogokin.id` | `Password123!` | Bengkel Berkah Abadi (Status: **Pending**) |
| **Mitra Bengkel 3** | `mitra3@mogokin.id` | `Password123!` | Bengkel Hendro Jaya (Status: **Rejected**) |

---

## 2. Kredensial Database (PostgreSQL 18.6)
- **Host / IP:** `127.0.0.1` (Port: `5432`)
- **Username:** `postgres`
- **Password:** lihat `DB_PASSWORD` di `.env` laptop masing-masing (tidak lagi ditulis di dokumen ini)
- **Database Utama:** `mogokin_db`
- **Database Testing:** `mogokin_test`

---

## 3. Cara Menjalankan Server & Tunnel di Terminal (2 Tab)

Untuk melihat langsung traffic dan log request secara live di terminalmu sendiri:

### Tab 1: Menjalankan Server Web (Laravel)
Buka PowerShell di folder project:
```powershell
cd "E:\IK-B\SMS 3\PBL\BACKEND\mogokin-api"
php artisan serve
```
Akses di browser lokal:
- **Dashboard Admin:** [http://127.0.0.1:8000/admin/login](http://127.0.0.1:8000/admin/login)
- **Health Check API:** [http://127.0.0.1:8000/api](http://127.0.0.1:8000/api)

### Tab 2: Menjalankan Tunnel Online (Cloudflare Tunnel)
Buka Tab Terminal kedua di PowerShell / VS Code:
```powershell
cloudflared tunnel --url http://127.0.0.1:8000
```
> **Catatan:** Di terminal Tab 2 akan muncul URL publik berwarna hijau seperti:  
> `https://<random-name>.trycloudflare.com`  
> Berikan URL tersebut ke tim Flutter (tambahkan `/api` di ujungnya, misal: `https://<random-name>.trycloudflare.com/api`).

---

### Perintah Maintenance Lainnya:
- **Reset Database & Isi Ulang Data Demo (Seeder):**
  ```powershell
  php artisan migrate:fresh --seed
  ```
- **Test di SQLite (Cepat):**
  ```powershell
  php artisan test
  ```
- **Test di PostgreSQL 18 Asli (Resmi):**
  ```powershell
  powershell -ExecutionPolicy Bypass -File scripts/test-pgsql.ps1
  ```

---

## 4. Cara Melihat Kode OTP Login Mobile
Karena kita menggunakan Email OTP tanpa biaya WA gateway, setiap kali ada request OTP dari aplikasi mobile (`POST /api/otp/request`), kode OTP 6-digit **otomatis dicatat di log Laravel**.

### Perintah Cepat Melihat OTP di PowerShell:
```powershell
Get-Content storage\logs\laravel.log -Tail 20
```
Atau cari baris kode OTP spesifik:
```powershell
Select-String -Path storage\logs\laravel.log -Pattern "OTP Code" | Select-Object -Last 5
```
*Contoh output:*
`[2026-10-19 23:14:00] local.INFO: MOGOKIN OTP Code for [user@mogokin.id]: 849201 (berlaku 5 menit)`

---

## 5. Direktori & File Penting (Path Reference)
- **Root Folder Backend:** `E:\IK-B\SMS 3\PBL\BACKEND\mogokin-api`
- **File Konfigurasi Env:** `.env` dan `.env.testing`
- **File Log Error & OTP:** `storage/logs/laravel.log`
- **Rute Web Admin:** `routes/web.php`
- **Rute API Mobile:** `routes/api.php`
- **Kamus Data Resmi (90 Kolom):** `docs/DATA_DICTIONARY.md`
- **File ERD Draw.io (90 Kolom):** `docs/ERD_MOGOKIN_POSTGRESQL.drawio`
- **Laporan Revisi Demo Dosen:** `docs/LAPORAN_REVISI_DEMO_PBL.md`

---

## 6. Remote Git & Aturan Push
- **`kai` (Gitea Kampus Polines):**
  `https://git.informatikapolines.id/kai/mogokin-web-laravel.git`
- **`origin` (GitHub):**
  `https://github.com/nzrlfrrs/MOGOKIN_backend.git`
- **Perintah Push Manual:**
  ```powershell
  git push kai main
  git push kai develop
  git push origin main
  git push origin develop
  ```
> **Aturan Penting Kai:** Jangan commit/push otomatis per prompt, selalu konfirmasi dan review dulu sebelum push!
