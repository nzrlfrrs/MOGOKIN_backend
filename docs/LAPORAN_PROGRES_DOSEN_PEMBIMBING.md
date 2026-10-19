# LAPORAN KEMAJUAN PROYEK BERBASIS MASALAH (PBL)
## SISTEM INFORMASI LAYANAN DARURAT BENGKEL & MONTIR PANGGILAN "MOGOKIN"
### Tim Pengembang Backend API (PBL-202601-07)

---

**Dosen Pembimbing:** Bapak/Ibu Dosen Pembimbing PBL  
**Program Studi:** D3 Teknik Informatika – Politeknik Negeri Semarang  
**Tanggal Pelaporan:** 15 Oktober 2026  
**Disusun Oleh:** Tim Backend Developer MOGOKIN  

---

## 1. Ringkasan Eksekutif (Executive Summary)
Pada siklus pengerjaan sprint awal ini, Tim Backend telah berhasil menyelesaikan **Fondasi Arsitektur Backend API dan Modul Autentikasi & Akun Multi-Peran** yang telah terhubung langsung dengan basis data **PostgreSQL 18** dan telah **terintegrasi secara live** dengan aplikasi mobile (Flutter) yang diuji coba pada perangkat fisik smartphone Android (Redmi Note 9 Pro).

Seluruh kontrak API yang dibangun mengikuti standar industri RESTful API dengan format respons seragam (`success`, `message`, `data`/`errors`), pengamanan token menggunakan **Laravel Sanctum**, serta perlindungan kebocoran informasi server (*security hardening*).

---

## 2. Spesifikasi Teknologi Backend yang Diimplementasikan

| Komponen | Teknologi / Alat | Keterangan & Alasan Penggunaan |
| :--- | :--- | :--- |
| **Framework** | Laravel Framework v13.35.0 (PHP ^8.3) | Menyediakan arsitektur MVC modern, ORM Eloquent, dan performa tinggi. |
| **Database Engine** | **PostgreSQL 18** | Sesuai arahan dosen pembimbing untuk skalabilitas data relasional dan geospatial. |
| **Autentikasi** | Laravel Sanctum | Pengelolaan token akses Bearer stateful yang ringan dan aman untuk Mobile API. |
| **Live Tunneling** | Cloudflare Tunnel (HTTPS) | Ekspos aman server lokal ke perangkat pengembang Frontend secara *real-time*. |
| **Dokumentasi API** | Postman Collection v2.1 | Koleksi pengujian otomatis untuk mempermudah integrasi lintas tim. |
| **Version Control** | Git & GitHub Monorepo | Tracking riwayat kode dan kolaborasi transparan. |

---

## 3. Capaian Pengerjaan Sejauh Ini (Progress Detail)

### A. Perancangan & Implementasi Basis Data (PostgreSQL 18)
1. **Skema Tabel `users` Multi-Role:**
   - Mendukung 3 peran aktor: `user` (pengendara), `mitra` (montir/pemilik bengkel), dan `admin` (pengelola sistem).
   - Menampung atribut profil bengkel (`workshop_name`, `workshop_address`).
   - Menampung koordinat lokasi geospatial awal (`latitude`, `longitude`).
   - Pengendalian status akun (`is_active`, `is_online`).
   - Kolom `fcm_token` untuk kebutuhan push notification darurat Firebase Cloud Messaging.
2. **Database Seeder Otomatis (`DatabaseSeeder.php`):**
   - Menyiapkan data awal (*seed data*) untuk mempermudah pengujian tim:
     - Akun Pengendara: `user@mogokin.id`
     - Akun Mitra Bengkel: `mitra@mogokin.id` (Bengkel Sinar Jaya)
     - Akun Admin: `admin@mogokin.id`

---

### B. Endpoint API yang Telah Selesai & Beroperasi

| No | Endpoint | Metode | Akses | Fungsi & Aturan Bisnis |
| :---: | :--- | :---: | :---: | :--- |
| 1 | `/api` | `GET` | Publik | Health-check status server dan waktu server. |
| 2 | `/api/register` | `POST` | Publik | Registrasi akun baru. Validasi ketat diterapkan: pendaftar peran `mitra` **wajib** menyertakan nama dan alamat bengkel fisik. |
| 3 | `/api/login` | `POST` | Publik | Autentikasi email dan password. Dilengkapi *Access Control*: akun `admin` ditolak masuk via mobile (diarahkan ke web dashboard), dan akun non-aktif (`is_active=false`) otomatis ditolak (HTTP 403). |
| 4 | `/api/profile` | `GET` | Bearer Token | Mengambil detail profil user yang sedang login. Menolak akses jika token tidak valid (HTTP 401) atau jika akun dinonaktifkan. |
| 5 | `/api/fcm-token` | `PATCH` | Bearer Token | Memperbarui token perangkat FCM untuk push notification, atau mengosongkannya (`null`) saat logout secara idempoten. |
| 6 | `/api/logout` | `POST` | Bearer Token | Mencabut token akses sesi aktif secara aman dan idempoten. |

---

### C. Standardisasi & Keamanan Sistem (*Security & Hardening*)
1. **Format Respons API Konsisten:**
   - Semua respons API dikembalikan dalam format JSON standar:
     ```json
     {
       "success": true/false,
       "message": "Pesan deskriptif berbahasa Indonesia",
       "data": { ... } // atau "errors": { ... } jika validasi gagal
     }
     ```
2. **Penanganan Error Terpusat & Anti-Kebocoran Path Server:**
   - Menyesuaikan penanganan pengecualian pada `bootstrap/app.php`. Respons `401 Unauthorized` dan `404 Not Found` dikembalikan dalam format JSON rapi.
   - Menyeting `APP_DEBUG=false` untuk mencegah kebocoran struktur direktori file server internal (`E:\IK-B\...`).

---

### D. Hasil Pengujian Integrasi Langsung dengan Tim Mobile (Flutter)
- Pengujian langsung dilakukan pada perangkat smartphone fisik **Xiaomi Redmi Note 9 Pro** oleh pengembang frontend (Jizdan) dengan mode aplikasi nyata (`USE_MOCK=false`).
- **Hasil:**
  - Sesi login, register, persistensi sesi saat app ditutup paksa, dan penanganan saat jaringan internet offline berhasil lulus 100%.
  - 5 tiket audit teknis (B1 hingga B5) yang dilaporkan tim frontend telah diselesaikan dan diverifikasi penuh.

---

## 4. Pembagian Tugas Tim Backend (50:50)

| Pengembang | Fokus & Tanggung Jawab Modul | Status |
| :--- | :--- | :---: |
| **Backend Dev 1 (Raskha)** | - Setup Environment (PostgreSQL 18, PHP 8.4, Cloudflare Tunnel)<br>- Modul Autentikasi & Akun (Login, Register, Logout, Profile)<br>- FCM Device Token Endpoint & Penanganan Keamanan Exception | **Selesai (100%)** |
| **Backend Dev 2** | - Modul Kendaraan Pengendara (`vehicles` CRUD)<br>- Modul Permintaan Servis Darurat (`service_requests` & status logs)<br>- Perhitungan Jarak Terdekat Montir (Haversine Formula) | **Tahap Berikutnya** |

---

## 5. Rencana Tahap Selanjutnya (Next Milestones)
1. **Modul Kendaraan Pengendara (`vehicles`):**
   - Pembuatan tabel migrasi dan endpoint CRUD untuk menyimpan data motor/mobil milik pengendara (merk, model, plat nomor, tahun).
   - Fitur pemilihan satu kendaraan utama (*primary vehicle*).
2. **Modul Permintaan Bantuan Darurat (`service_requests`):**
   - Endpoint pemesanan montir darurat dengan koordinat penjemputan (*latitude/longitude*).
   - Implementasi kalkulasi jarak montir/bengkel terdekat menggunakan **Haversine Formula**.
   - Pelacakan riwayat status servis (`service_status_logs`: *pending, accepted, on_the_way, working, completed, cancelled*).
3. **Pengiriman Push Notification (Firebase Cloud Messaging):**
   - Memicu notifikasi ke montir ketika ada order mogok baru di radius terdekat.
