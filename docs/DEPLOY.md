# Panduan Deployment Produksi (Production Guide) — MOGOKIN Backend

Dokumen ini memuat panduan lengkap penerapan (*deployment*) aplikasi backend MOGOKIN berbasis kontainer Docker dan orkestrasinya dengan Dokploy di VPS Azure Jakarta maupun Docker Compose mandiri.

---

## 1. Informasi Lingkungan Produksi Aktif (Live Environment)

Backend MOGOKIN saat ini telah aktif dan berjalan 24 jam dengan sertifikat SSL/HTTPS permanen:

* **Infrastruktur Cloud**: VPS Microsoft Azure (Region: Indonesia Central / Jakarta)
* **Platform Orkestrasi**: Dokploy (PaaS berbasis Docker & Traefik Reverse Proxy)
* **Domain Utama**: `https://mogokin-api.indonesiacentral.cloudapp.azure.com`
* **Web Admin Dashboard**: `https://mogokin-api.indonesiacentral.cloudapp.azure.com/admin/login`
  - *Akun Admin*: `admin@mogokin.id`
  - *Kata Sandi*: `password123`
* **Base URL API**: `https://mogokin-api.indonesiacentral.cloudapp.azure.com/api`
* **Endpoint Pemeriksaan Kesehatan (Healthcheck)**: `https://mogokin-api.indonesiacentral.cloudapp.azure.com/up`

---

## 2. Arsitektur Layanan Kontainer

Sistem backend MOGOKIN dijalankan secara terisolasi menggunakan dua kontainer utama:
1. **`app`**:
   - **Base Image**: PHP 8.4-FPM Alpine.
   - **Web Server**: Nginx tertanam via Supervisor.
   - **Frontend & Assets**: Aset Vite / Inertia Vue pra-bangun (*pre-compiled*).
   - **Entrypoint**: `docker/entrypoint.sh` menangani pembuatan folder penyimpanan, izin berkas (`www-data`), symlink penyimpanan (`storage:link --force`), migrasi database otomatis (`migrate --force`), serta optimasi rute/konfigurasi cache di lingkungan *production*.
   - **Healthcheck**: Terintegrasi memeriksa endpoint bawaan Laravel `/up` secara periodik.
2. **`db`**:
   - **Base Image**: PostgreSQL 16 Alpine.
   - **Penyimpanan Data**: Docker Named Volume `db_data` untuk persistensi data database.
   - **Healthcheck**: `pg_isready` memastikan database siap menerima koneksi sebelum kontainer `app` aktif.

---

## 3. Deployment via Dokploy (PaaS di Azure Jakarta)

Aplikasi diatur untuk deployment otomatis (*auto-deploy*) melalui Dokploy setiap kali ada push/merge ke branch `develop` atau `main`:

### Langkah Konfigurasi Layanan di Dashboard Dokploy:
1. **Buat Application**:
   - Pilih *Source*: Git (repositori Gitea Polines `http://git.informatikapolines.id/kai/mogokin-web-laravel.git`).
   - Pilih *Branch*: `develop` atau `main`.
   - Pilih *Build Type*: **Dockerfile** (menggunakan berkas `Dockerfile` dan `docker/entrypoint.sh` di root).
2. **Environment Variables**:
   - Salin seluruh variabel dari berkas `.env.production.example`.
   - Pastikan `APP_URL=https://mogokin-api.indonesiacentral.cloudapp.azure.com`.
   - Pastikan `APP_KEY` dan kredensial database terisi dengan aman.
3. **Konfigurasi Routing & Domain**:
   - Tambahkan domain: `mogokin-api.indonesiacentral.cloudapp.azure.com`.
   - Container Port: `80`.
   - Aktifkan fitur HTTPS / Certificate (Let's Encrypt ditangani otomatis oleh Traefik Dokploy).
4. **Health Check**:
   - Path: `/up`.
   - Port: `80`.
5. **Persistent Volumes**:
   - Mount Volume untuk storage berkas upload: `/var/www/html/storage` dipetakan ke Docker volume persisten.
6. **Deploy**:
   - Tekan tombol **Deploy**. Dokploy akan otomatis membangun image, menjalankan aset Vite, memicu `entrypoint.sh` untuk `migrate --force` dan `storage:link`, lalu mengaktifkan kontainer dengan zero-downtime.

---

## 4. Deployment Alternatif Mandiri (Docker Compose)

Jika ingin menjalankan aplikasi secara mandiri di server VPS tanpa Dokploy:

### Langkah 1: Kloning Repositori
```bash
git clone http://git.informatikapolines.id/kai/mogokin-web-laravel.git /var/www/mogokin-backend
cd /var/www/mogokin-backend
git checkout develop
```

### Langkah 2: Konfigurasi Environment Produksi
```bash
cp .env.production.example .env
nano .env # Sesuaikan APP_KEY, DB_PASSWORD, SMTP, dsb.
```

### Langkah 3: Menjalankan Kontainer
```bash
docker compose up -d --build
```

### Langkah 4: Verifikasi Status Kontainer & Healthcheck
```bash
docker compose ps
# Pastikan kedua kontainer berstatus Up (healthy)
curl -I http://127.0.0.1:8000/up
# Respon: HTTP/1.1 200 OK
```

---

## 5. Otomasi Pencadangan Database (Backup Routine)

Skrip backup telah disediakan di `scripts/backup.sh`. Skrip ini secara otomatis membuat berkas `.sql.gz` berstempel waktu dan menghapus cadangan yang lebih lama dari masa retensi (default 14 hari).

### Menjalankan Backup Manual
```bash
chmod +x scripts/backup.sh
./scripts/backup.sh
```

### Memasang Penjadwalan Otomatis (Cron Job)
Jalankan pencadangan rutin setiap pukul 02:00 dini hari:
```bash
crontab -e
```
Tambahkan baris berikut:
```cron
0 2 * * * /var/www/mogokin-backend/scripts/backup.sh >> /var/log/mogokin_backup.log 2>&1
```

---

## 6. Prosedur Pemulihan Data (Database Restore)

Jika terjadi insiden dan diperlukan pemulihan data dari berkas cadangan:
```bash
# Contoh pemulihan berkas cadangan ke kontainer database
gunzip < ./backups/mogokin_backup_20261124_020000.sql.gz | docker exec -i mogokin_backend-db-1 psql -U mogokin_user -d mogokin_db
```

---

## 7. Prosedur Pembaruan Aplikasi (Rolling Update)

Saat ada pembaruan kode baru dari branch `develop` / `main`:
- **Di Dokploy**: Cukup lakukan push ke branch `develop`, webhook akan otomatis memicu build dan deploy ulang.
- **Di Docker Compose Manual**:
  ```bash
  cd /var/www/mogokin-backend
  git pull origin develop
  docker compose up -d --build
  ```
Skrip `docker/entrypoint.sh` secara otomatis mengeksekusi `php artisan migrate --force` dan memperbarui cache rute/konfigurasi.
