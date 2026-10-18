# Laporan Perkembangan Backend MOGOKIN untuk Tim Frontend (Jizdan)

**Proyek:** MOGOKIN (Bantuan Darurat Kendaraan Mogok Berbasis Lokasi)  
**ID PBL:** PBL-202601-07 — D3 Teknik Informatika Politeknik Negeri Semarang  
**Tanggal:** 19 Oktober 2026  
**Status Backend:** 100% Selesai & Terverifikasi (43 Feature Tests Passed)  

---

Halo Jizdan, berikut ringkasan teknis perkembangan backend MOGOKIN. Seluruh skema database 9 tabel, proteksi peran admin, endpoint upload dokumen legalitas mitra, serta Dashboard Web Admin (A01–A05) sudah selesai dibangun dan di-push ke repositori Gitea Polines (`origin`) & GitHub.

---

## 1. Kontrak API Mobile (Tidak Berubah & Aman Digunakan)

Seluruh kontrak API yang telah diimplementasikan di aplikasi mobile Flutter **tidak mengalami perubahan struktur**:

| Endpoint | Metode | Keterangan |
|---|---|---|
| `/api/register` | `POST` | Registrasi Pengendara (`role: user`) & Bengkel (`role: mitra`) |
| `/api/login` | `POST` | Login Email + Kata Sandi |
| `/api/profile` | `GET` | Mengambil data profil aktif (Bearer Token Sanctum) |
| `/api/logout` | `POST` | Pencabutan token sesi di server |
| `/api/fcm-token` | `PATCH` | Pembaruan token push notification FCM perangkat |
| `/api/otp/request` | `POST` | Permintaan 6 digit kode OTP ke email |
| `/api/otp/verify` | `POST` | Verifikasi OTP untuk autentikasi Pengendara |

---

## 2. Celah Login Akun Admin di Mobile API Telah Ditutup (Tahap 0)

Sesuai arahan dosen, akun admin **tidak diperbolehkan masuk melalui aplikasi mobile**:
- Jika kredensial `admin@mogokin.id` dikirimkan ke `POST /api/login`, server akan menolak dengan status **`403 Forbidden`** tanpa menerbitkan token:
  ```json
  {
      "success": false,
      "message": "Admin masuk lewat web dashboard",
      "errors": []
  }
  ```
- Pesan galat ini sudah disamakan persis dengan penanganan di Flutter.

---

## 3. Endpoint Baru: Upload Berkas Legalitas Bengkel Mitra (Layar A03)

Untuk menyelesaikan TODO pada modul dokumen mitra (`lib/screens/mitra/mitra_documents_screen.dart`, baris 26), endpoint berikut sudah aktif:

- **URL:** `POST /api/mitra/documents`
- **Header:**
  - `Accept: application/json`
  - `Authorization: Bearer <token_mitra>`
  - `Content-Type: multipart/form-data`
- **Parameter Form-Data:**
  - `type` *(string, wajib)*: salah satu dari `id_card` | `business_permit` | `workshop_photo` | `mechanic_certificate`
  - `file` *(file, wajib)*: berkas gambar (`jpg`, `jpeg`, `png`, `webp`), maksimal 5 MB.
  - `id_card_number` *(string, opsional)*: nomor NIK KTP pemilik jika mengunggah berkas KTP.
- **Contoh Respons Sukses (HTTP 200 OK):**
  ```json
  {
      "success": true,
      "message": "Dokumen berhasil diunggah.",
      "data": {
          "type": "id_card",
          "path": "verifications/id_card_2_1729315800.jpg",
          "verification_status": "pending"
      }
  }
  ```
- Dokumen yang diunggah mitra melalui aplikasi mobile akan langsung masuk ke Dashboard Web Admin untuk diverifikasi (*Approve / Reject*).

---

## 4. Sinkronisasi Skema Database ERD 9 Tabel

Tabel-tabel penopang di PostgreSQL 18 telah dimigrasi dengan aturan relasi yang presisi:

1. **`users`**: Kolom `is_active` (status blokir akun oleh admin) dan `is_online` (toggle siaga online montir).
2. **`vehicles`**: Mendukung banyak kendaraan per user (contoh: Honda Vario 160 plat `H 4821 TGH` milik user `user@mogokin.id`).
3. **`verifications`**: Menampung 4 dokumen legalitas bengkel mitra.
4. **`service_requests`**: Kolom `diagnosis` teks bebas dan `inspection_photo` sudah tersedia. Status order **tidak disimpan di tabel ini**, melainkan mengacu pada baris aktif di `service_status_logs`.
5. **`service_items`**: Rincian jasa penanganan dan suku cadang.
6. **`service_status_logs`**: Riwayat pergerakan montir (audit trail). Penegakan aturan "hanya satu status aktif per order" dijaga dengan *PostgreSQL Partial Unique Index*.
7. **`payments`**: Menghitung bagi hasil: Fee Platform 10% dan Hak Pendapatan Mitra 90%.
8. **`reviews`**: Penilaian rating bintang (1–5) dan komentar ulasan.

---

## 5. Akun Pengujian untuk Demo Dosen

| Peran | Email | Kata Sandi | Data Tambahan / Kendaraan |
|---|---|---|---|
| **Pengendara (User)** | `user@mogokin.id` | `password123` | Jizdan Fahrezi (Honda Vario 160 `H 4821 TGH`) |
| **Mitra 1 (Approved)** | `mitra@mogokin.id` | `password123` | Bengkel Sinar Jaya (Status: Disetujui, Online) |
| **Mitra 2 (Pending)** | `mitra2@mogokin.id` | `password123` | Bengkel Berkah Abadi (Status: Menunggu Verifikasi) |
| **Mitra 3 (Rejected)** | `mitra3@mogokin.id` | `password123` | Bengkel Hendro Jaya (Status: Ditolak) |
| **Admin Web** | `admin@mogokin.id` | `password123` | Akses melalui web browser: `http://127.0.0.1:8000/admin/login` |

---

## 6. Dashboard Web Admin yang Dapat Didemokan

Admin web berjalan menggunakan Laravel Blade + session `web` (bukan Sanctum/Flutter):
- **A01 Login Admin:** `http://127.0.0.1:8000/admin/login`
- **A02 Overview & Radar Montir:** `http://127.0.0.1:8000/admin/overview` (Peta Leaflet OpenStreetMap real-time)
- **A03 Verifikasi Bengkel Mitra:** `http://127.0.0.1:8000/admin/verifikasi`
- **A04 Transaksi & Rekonsiliasi:** `http://127.0.0.1:8000/admin/transaksi`
- **A05 Detail Order & Timeline Audit Trail:** `http://127.0.0.1:8000/admin/orders/1`
