# Spesifikasi Kontrak API & Rute MOGOKIN

Backend Framework: **Laravel 11**  
Database: **PostgreSQL 18**  
Autentikasi Mobile: **Laravel Sanctum (Bearer Token)**  
Autentikasi Dashboard: **Laravel Web Guard (Cookie Session Guard)**  

---

## 1. REST API Mobile (`/api/*`)

Semua endpoint mobile mengembalikan format JSON standar:
```json
{
  "success": true,
  "message": "Pesan deskriptif dalam Bahasa Indonesia",
  "data": { ... }
}
```

### 1.1 Autentikasi Pengendara & Mitra

#### A. `POST /api/login`
- **Tujuan:** Autentikasi akun pengguna aplikasi mobile (pengendara / mitra).
- **Akses:** Publik (Rate limit: 6 percobaan per menit).
- **Request Body:**
  ```json
  {
    "email": "user@mogokin.id",
    "password": "password123"
  }
  ```
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Login berhasil.",
    "data": {
      "user": {
        "id": 1,
        "name": "Jizdan Fahrezi",
        "email": "user@mogokin.id",
        "role": "user",
        "phone": "081234567890",
        "is_active": true
      },
      "token": "1|xxxxxxxxxxxxxxxxxxxxxxxx"
    }
  }
  ```
- **Penolakan Khusus Role Admin (403 Forbidden):**
  Admin diblokir dari login via mobile untuk mencegah penerbitan token API admin:
  ```json
  {
    "success": false,
    "message": "Admin masuk lewat web dashboard",
    "errors": []
  }
  ```

#### B. `POST /api/register`
- **Tujuan:** Pendaftaran akun baru (pengendara `user` atau bengkel `mitra`).
- **Akses:** Publik.
- **Request Body:**
  ```json
  {
    "name": "Nama Pengguna",
    "email": "pengguna.baru@gmail.com",
    "password": "password123",
    "password_confirmation": "password123",
    "phone": "081234567890",
    "role": "user"
  }
  ```
  *(Untuk role `mitra`, sertakan `workshop_name` dan `workshop_address`).*
- **Response Sukses (201 Created):**
  Mengembalikan user data dan Sanctum bearer token.

#### C. `GET /api/profile`
- **Tujuan:** Mengambil biodata akun aktif.
- **Header:** `Authorization: Bearer <token>`
- **Response Sukses (200 OK):** Data profil user aktif.

#### D. `POST /api/logout`
- **Tujuan:** Mencabut token Sanctum yang sedang dipakai.
- **Header:** `Authorization: Bearer <token>`
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Berhasil logout."
  }
  ```

---

### 1.2 Status Siaga & Lokasi GPS Mitra

#### `PATCH /api/mitra/status`
- **Tujuan:** Memperbarui status siaga (online/offline) dan koordinat GPS mitra montir agar tampil di radar peta Leaflet dashboard A02.
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Request Body:**
  ```json
  {
    "is_online": true,
    "latitude": -6.98970000,
    "longitude": 110.42290000
  }
  ```
  *(Catatan: `latitude` dan `longitude` opsional saat mematikan status `is_online: false`).*
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Status siaga mitra berhasil diperbarui.",
    "data": {
      "id": 4,
      "name": "Budi Santoso",
      "workshop_name": "Bengkel Sinar Jaya",
      "is_online": true,
      "latitude": -6.98970000,
      "longitude": 110.42290000,
      "updated_at": "2026-10-19T07:40:00+00:00"
    }
  }
  ```
- **Error (403 Forbidden):** Jika akun bukan mitra.

---

### 1.3 Pengunggahan Berkas Legalitas Mitra

#### `POST /api/mitra/documents`
- **Tujuan:** Mengunggah berkas legalitas untuk proses verifikasi mitra (KTP, bengkel, NIB, sertifikat).
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Content-Type:** `multipart/form-data`
- **Request Parameters:**
  - `type`: `id_card` | `workshop` | `permit` | `certificate`
  - `file`: berkas gambar/PDF (maks 2MB)
  - `id_card_number`: **Wajib jika type = id_card** (Format: 16 digit angka valid, unik)
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Dokumen berhasil diunggah.",
    "data": {
      "type": "id_card",
      "verification_status": "pending"
    }
  }
  ```

---

### 1.4 Notifikasi & OTP

#### A. `PATCH /api/fcm-token`
- **Tujuan:** Mendaftarkan FCM token dari perangkat mobile.
- **Catatan Status:** Saat ini notifikasi push masih merupakan **simulasi log server (`Log::info`)** karena kredensial Firebase Service Account JSON belum dipasang di `.env`.

#### B. `POST /api/otp/request` & `POST /api/otp/verify`
- **Tujuan:** Simulasi kode verifikasi OTP WhatsApp (Kode default pengujian: `123456`).

---

## 2. Dashboard Web Admin (`/admin/*`)

Rute internal dashboard dilindungi session cookie Laravel `web` + middleware `admin` (`App\Http\Middleware\AdminRoleMiddleware`).

### 2.1 Autentikasi Web
- `GET  /admin/login` $\rightarrow$ Halaman form login admin (Frame A01).
- `POST /admin/login` $\rightarrow$ Proses login session `Auth::attempt()`.
- `POST /admin/logout` $\rightarrow$ Invalidation session dan redirect ke login.
- `GET  /admin` $\rightarrow$ Redirect otomatis ke `/admin/overview`.

### 2.2 Overview & Radar Montir (Frame A02)
- `GET /admin/overview` $\rightarrow$ 4 Kartu metrik (Montir Siaga, Order, Volume, Fee Platform 10%) + Peta Leaflet OpenStreetMap.
- `GET /admin/montir-sebaran` $\rightarrow$ API polling (interval 30 detik) mengembalikan koordinat armada montir aktif di Semarang.

### 2.3 Verifikasi Bengkel Mitra (Frame A03)
- `GET  /admin/verifikasi` $\rightarrow$ Tabel antrean verifikasi mitra (Dukungan filter status tab & search nama/bengkel via PostgreSQL `ILIKE`).
- `GET  /admin/verifikasi/{id}` $\rightarrow$ Pratinjau berkas legalitas KTP, foto bengkel, NIB, dan sertifikat montir.
- `GET  /admin/verifikasi/{id}/document/{type}` $\rightarrow$ Stream berkas aman dari storage privat.
- `POST /admin/verifikasi/{id}/approve` $\rightarrow$ Menyetujui pendaftaran mitra.
- `POST /admin/verifikasi/{id}/reject` $\rightarrow$ Menolak pendaftaran mitra (Wajib mengisi alasan penolakan `rejection_reason`).

### 2.4 Transaksi & Rekonsiliasi Keuangan (Frame A04)
- `GET /admin/transaksi` $\rightarrow$ Laporan transaksi keuangan, pembagian hasil (10% platform, 90% mitra), pencarian kode servis / nama, serta **Banner & Badge Deteksi Anomali Formula** otomatis jika terjadi selisih split fee.

### 2.5 Detail Order & Timeline (Frame A05)
- `GET /admin/orders/{id}` $\rightarrow$ Kartu detail servis, peta titik jemput mogok, rincian biaya sparepart, serta timeline audit trail milestone status.
