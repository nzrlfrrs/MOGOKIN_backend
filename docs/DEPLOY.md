# Panduan Deployment Produksi (Production Guide) — MOGOKIN Backend

Dokumen ini memuat panduan lengkap penerapan (*deployment*) aplikasi backend MOGOKIN berbasis kontainer Docker dan orkestrasinya dengan Docker Compose untuk lingkungan *staging* dan *production*.

---

## 1. Arsitektur Layanan Kontainer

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

## 2. Kebutuhan Server (Prerequisites)

- **Sistem Operasi**: Linux (Ubuntu 22.04 LTS / Debian 12 / sejenisnya).
- **Spesifikasi Minimum**:
  - 1 vCPU, 2 GB RAM (disarankan 2 vCPU, 4 GB RAM untuk performa optimal).
  - 20 GB SSD Storage.
- **Perangkat Lunak Terinstal**:
  - Docker Engine ($\ge 24.0$) & Docker Compose Plugin ($\ge 2.20$).
  - Git.
  - Reverse Proxy eksternal / SSL termination (misal: Nginx, Traefik, atau Caddy) untuk sertifikat HTTPS Let's Encrypt.

---

## 3. Langkah-Langkah Deployment

### Langkah 1: Kloning Repositori
```bash
git clone http://git.informatikapolines.id/kai/mogokin-web-laravel.git /var/www/mogokin-backend
cd /var/www/mogokin-backend
git checkout develop # atau main untuk rilis stabil
```

### Langkah 2: Konfigurasi Environment Produksi
Salin template konfigurasi produksi:
```bash
cp .env.production.example .env
```
Sunting file `.env` dan lengkapi nilai variabel penting:
- `APP_KEY`: Kunci enkripsi aplikasi Laravel.
- `APP_URL`: Alamat domain resmi (contoh: `https://api.mogokin.id`).
- `DB_PASSWORD`: Kata sandi kuat untuk pengguna PostgreSQL.
- `MAIL_USERNAME` & `MAIL_PASSWORD`: Kredensial SMTP pengiriman email OTP reset sandi.
- `FIREBASE_CREDENTIALS`: Path berkas JSON kredensial FCM di `storage/app/firebase-credentials.json`.

Jika belum memiliki `APP_KEY`, Anda dapat membuatnya sementara menggunakan Docker:
```bash
docker run --rm -v $(pwd):/app -w /app composer:2 composer install --no-scripts
docker run --rm -v $(pwd):/app -w /app php:8.4-cli-alpine php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

### Langkah 3: Menjalankan Kontainer
Bangun (*build*) dan jalankan seluruh kontainer di latar belakang:
```bash
docker compose up -d --build
```

### Langkah 4: Verifikasi Status Kontainer & Healthcheck
Periksa status kontainer:
```bash
docker compose ps
```
Pastikan kedua kontainer berstatus `Up (healthy)`.

Anda juga dapat menguji endpoint pemeriksaan kesehatan secara langsung:
```bash
curl -I http://127.0.0.1:8000/up
# Respon yang diharapkan: HTTP/1.1 200 OK
```

Untuk melihat log aktivitas kontainer:
```bash
docker compose logs -f app
```

---

## 4. Konfigurasi Reverse Proxy Host (Nginx & SSL Let's Encrypt)

Untuk mengarahkan domain produksi (`https://api.mogokin.id`) ke kontainer Docker di port `8000`, pasang blok konfigurasi Nginx pada host server:

```nginx
server {
    server_name api.mogokin.id;

    client_max_body_size 20M;

    location / {
        proxy_pass http://127.0.0.1:8000;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

Aktifkan sertifikat SSL gratis via Certbot:
```bash
sudo certbot --nginx -d api.mogokin.id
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

## 7. Prosedur Pembaruan Aplikasi (Zero-Downtime Rolling Update)

Saat ada pembaruan kode baru dari branch `develop` / `main`:
```bash
cd /var/www/mogokin-backend
git pull origin develop
docker compose up -d --build
```
Skrip `docker/entrypoint.sh` akan secara otomatis menjalankan `php artisan migrate --force` dan memperbarui cache rute serta konfigurasi tanpa perlu intervensi manual.
