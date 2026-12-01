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
- **Tujuan:** Mengambil biodata akun aktif beserta reputasi rating dan status verifikasi legalitas mitra.
- **Header:** `Authorization: Bearer <token>`
- **Response Sukses Mitra (200 OK):**
  ```json
  {
    "success": true,
    "message": "Profil berhasil dimuat.",
    "data": {
      "id": 4,
      "name": "Budi Santoso",
      "email": "mitra@mogokin.id",
      "phone": "081298765432",
      "role": "mitra",
      "is_active": true,
      "workshop_name": "Bengkel Sinar Jaya",
      "workshop_address": "Jl. Pandanaran No. 58, Semarang",
      "is_online": true,
      "rating": 4.8,
      "rating_count": 5,
      "verification_status": "approved",
      "rejection_reason": null,
      "description": "Bengkel spesialis servis darurat motor mogok.",
      "bank_name": "BCA",
      "bank_account_number": "1234567890",
      "bank_account_holder": "Budi Santoso",
      "operational_hours": {
        "senin": { "open": "08:00", "close": "17:00", "is_open": true },
        "minggu": { "open": null, "close": null, "is_open": false }
      },
      "emergency_24h": true
    }
  }
  ```
  *(Catatan: Untuk role `user`, field bengkel tidak disertakan, serta `rating: null` dan `rating_count: 0`).*

#### D. `PUT /api/profile`
- **Tujuan:** Memperbarui data profil pengguna atau informasi bengkel mitra.
- **Header:** `Authorization: Bearer <token>`
- **Request Body (parsial didukung):**
  ```json
  {
    "name": "Budi Santoso S.T.",
    "phone": "081298765432",
    "workshop_name": "Bengkel Sinar Jaya Sentosa",
    "workshop_address": "Jl. Pandanaran No. 58, Semarang",
    "description": "Melayani tambal tubeless press silikon dan ganti aki panggilan."
  }
  ```
  *(Catatan: Jika role `user` mengirim atribut bengkel, request ditolak `403 Forbidden`).*
- **Response Sukses (200 OK):** Bentuk respons data identik dengan `GET /api/profile`.

#### E. `POST /api/logout`
- **Tujuan:** Mencabut token Sanctum yang sedang dipakai.
- **Header:** `Authorization: Bearer <token>`
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Berhasil logout."
  }
  ```

#### E. `POST /api/auth/forgot-password`
- **Tujuan:** Permintaan pengiriman kode OTP 6-digit untuk pemulihan kata sandi via email.
- **Akses:** Publik (Rate limit: maksimal 3 permintaan per email per 15 menit).
- **Request Body:**
  ```json
  {
    "email": "user@mogokin.id"
  }
  ```
- **Response Sukses (200 OK):**
  Selalu mengembalikan 200 dengan pesan seragam bahkan jika email tidak terdaftar (anti-enumeration security):
  ```json
  {
    "message": "Jika email terdaftar, kode dikirim."
  }
  ```
- **Response Rate Limit (429 Too Many Requests):**
  ```json
  {
    "message": "Terlalu banyak permintaan OTP. Silakan coba lagi dalam 15 menit.",
    "errors": {
      "email": [
        "Terlalu banyak permintaan OTP. Silakan coba lagi dalam 15 menit."
      ]
    }
  }
  ```

#### F. `POST /api/auth/reset-password`
- **Tujuan:** Mengubah kata sandi pengguna dengan memverifikasi kode OTP yang dikirim ke email.
- **Akses:** Publik.
- **Ketentuan:**
  - OTP berlaku selama 10 menit sejak diterbitkan.
  - OTP bersifat sekali pakai (langsung hangus setelah sandi berhasil diubah).
  - Kata sandi minimal 8 karakter dan konfirmasi sandi harus cocok.
- **Request Body:**
  ```json
  {
    "email": "user@mogokin.id",
    "otp": "123456",
    "password": "passwordBaru123",
    "password_confirmation": "passwordBaru123"
  }
  ```
- **Response Sukses (200 OK):**
  ```json
  {
    "message": "Sandi berhasil diubah."
  }
  ```
- **Response Validasi / OTP Salah / Kedaluwarsa (422 Unprocessable Entity):**
  ```json
  {
    "message": "Kode OTP salah atau sudah kadaluarsa.",
    "errors": {
      "otp": [
        "Kode OTP salah atau sudah kadaluarsa."
      ]
    }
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
  - `type`: `id_card` | `workshop_photo` | `business_permit` | `mechanic_certificate`
  - `file`: berkas gambar `jpg`/`jpeg`/`png`/`webp` (maks **5120 KB / 5 MB**)
  - `id_card_number`: **Wajib jika type = id_card** (Format: 16 digit angka valid, unik). Bila mitra belum punya baris verifikasi dan tipe yang diunggah bukan `id_card`, NIK ini tetap wajib disertakan agar berkas bisa diinisialisasi.
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Dokumen berhasil diunggah.",
    "data": {
      "type": "id_card",
      "path": "verifications/id_card_12_1761470000.jpg",
      "verification_status": "pending"
    }
  }
  ```
- **Response Gagal (422):** `{"success": false, "message": "Validasi berkas gagal.", "errors": { ... }}`, dengan kunci pesan `type.in`, `file.mimes`, `file.max`, `id_card_number.required`, `id_card_number.digits`, `id_card_number.unique`.

---

### 1.4 Notifikasi & OTP

#### A. `PATCH /api/fcm-token`
- **Tujuan:** Mendaftarkan FCM token dari perangkat mobile.
- **Catatan Status:** Saat ini notifikasi push masih merupakan **simulasi log server (`Log::info`)** karena kredensial Firebase Service Account JSON belum dipasang di `.env`.

#### B. `POST /api/otp/request` & `POST /api/otp/verify`
- **Tujuan:** Simulasi kode verifikasi OTP Email (Kode default pengujian: `123456`).

---

### 1.5 Alur Pesanan Servis Darurat Pelanggan

#### A. `POST /api/service-requests` — Pembuatan Pesanan Darurat
- **Tujuan:** Pelanggan membuat order bantuan montir darurat di lokasi mogok.
- **Header:** `Authorization: Bearer <token>`
- **Content-Type:** `multipart/form-data` / `application/json`
- **Request Body:**
  ```json
  {
    "vehicle_id": 1,
    "problem_type": "ban_bocor",
    "problem_description": "Ban belakang bocor kena paku",
    "problem_photo": "(opsional berkas gambar)",
    "pickup_address": "Jl. Pandanaran No. 58, Semarang",
    "pickup_latitude": -6.98970000,
    "pickup_longitude": 110.42290000
  }
  ```
- **Keterangan problem_type:** `ban_bocor`, `aki_mati`, `mesin_mogok`, `overheat`, `lainnya`.
- **Response Sukses (201 Created):**
  ```json
  {
    "success": true,
    "message": "Pesanan servis darurat berhasil dibuat. Mencari montir terdekat...",
    "data": {
      "id": 10,
      "service_code": "MGN-20261025-0001",
      "user_id": 1,
      "vehicle_id": 1,
      "problem_type": "ban_bocor",
      "call_fee": 0,
      "service_fee": 0,
      "total_amount": 0,
      "active_status_log": {
        "status": "mencari_montir",
        "is_active": true
      }
    }
  }
  ```

#### B. `GET /api/service-requests` — Daftar Riwayat Pesanan Pelanggan
- **Tujuan:** Mengambil riwayat pesanan milik pelanggan yang sedang login.
- **Header:** `Authorization: Bearer <token>`
- **Query Params:** `?status=mencari_montir` (opsional filter status aktif).
- **Response Sukses (200 OK):** Mengembalikan daftar array pesanan beserta relasi `vehicle`, `mitra`, dan `activeStatusLog`.

#### C. `GET /api/service-requests/{id}` — Detail Pesanan Lengkap
- **Tujuan:** Mengambil detail lengkap order servis.
- **Header:** `Authorization: Bearer <token>`
- **Otorisasi:** Hanya pemilik pesanan (`user_id`) atau montir penangan (`mitra_id`).
- **Response Sukses (200 OK):** Menyertakan relasi lengkap `user`, `vehicle`, `mitra`, `serviceItems`, `statusLogs`, `payment`, dan `review`.

---

### 1.6 Alur Pesanan Mitra / Montir

#### A. `GET /api/mitra/orders/nearby` — Radar Pesanan Darurat Terdekat
- **Tujuan:** Montir mencari order darurat yang membutuhkan bantuan di sekitarnya.
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Query Params:** `?latitude=-6.9897&longitude=110.4229&radius=15` *(jika latitude/longitude tidak dikirim, fallback ke koordinat profil bengkel mitra)*.
- **Perhitungan Jarak:** Menggunakan Haversine Formula (satuan kilometer).
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Daftar pesanan darurat terdekat berhasil dimuat.",
    "data": [
      {
        "id": 10,
        "service_code": "MGN-20261025-0001",
        "problem_type": "ban_bocor",
        "pickup_address": "Jl. Pandanaran No. 58, Semarang",
        "distance": 0.45,
        "active_status_log": { "status": "mencari_montir" }
      }
    ]
  }
  ```

#### B. `POST /api/mitra/orders/{id}/accept` — Terima Pesanan Darurat
- **Tujuan:** Montir mengambil order darurat yang tersedia.
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Penanganan Balapan (Race Condition):** Menggunakan `lockForUpdate()`. Jika sudah diambil mitra lain, mengembalikan **`409 Conflict`**:
  ```json
  {
    "success": false,
    "message": "Order sudah diambil oleh mitra lain atau tidak tersedia."
  }
  ```
- **Response Sukses (200 OK):** Status berpindah ke `diterima` dan `mitra_id` terpasang ke mitra aktif.

#### C. `POST /api/mitra/orders/{id}/decline` — Tolak Pesanan
- **Tujuan:** Montir menolak pesanan darurat. Pesanan tetap berstatus `mencari_montir` dan tersedia untuk mitra lainnya.
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Response Sukses (200 OK):** Mengembalikan data pesanan tanpa perubahan status.

#### D. `PATCH /api/mitra/orders/{id}/status` — Pembaruan Status Bertahap
- **Tujuan:** Montir memperbarui milestone alur kerja secara bertahap.
- **Header:** `Authorization: Bearer <token>` (Wajib mitra yang ditugaskan)
- **Request Body:**
  ```json
  {
    "status": "menuju_lokasi",
    "notes": "Sedang berangkat menuju lokasi pengendara"
  }
  ```
- **Aturan Alur:**
  - `diterima` $\rightarrow$ `menuju_lokasi` $\rightarrow$ `tiba` $\rightarrow$ `inspeksi`
  - Pembatalan (`dibatalkan`) diizinkan dari status mana pun sebelum order selesai.
  - Lompatan status langsung atau mencoba set `selesai` / `menunggu_pembayaran` ditolak (**422 Unprocessable Entity**).
- **Response Sukses (200 OK):** Data order dengan log status aktif terbaru.

#### E. `POST /api/mitra/orders/{id}/inspection` — Input Hasil Inspeksi & Biaya
- **Tujuan:** Montir menginput diagnosis kerusakan, biaya panggilan, dan rincian jasa/sparepart setelah tiba di lokasi.
- **Header:** `Authorization: Bearer <token>` (Wajib mitra yang ditugaskan, status order harus `inspeksi`)
- **Request Body:**
  ```json
  {
    "diagnosis": "Paku baja menancap pada ban belakang. Velg dalam kondisi baik.",
    "inspection_photo": "(opsional foto bukti)",
    "call_fee": 20000,
    "service_items": [
      {
        "item_name": "Jasa Tambal Ban Tubeless",
        "item_price": 25000,
        "quantity": 1
      },
      {
        "item_name": "Pengisian Angin Nitrogen",
        "item_price": 5000,
        "quantity": 2
      }
    ]
  }
  ```
- **Perhitungan Otomatis:**
  - `service_fee` = sum(item_price * quantity)
  - `total_amount` = `call_fee` + `service_fee`
  - Status pesanan otomatis berpindah ke `menunggu_pembayaran`.
- **Response Sukses (200 OK):** Mengembalikan data order beserta item servis yang tersimpan.

---

### 1.7 Pembayaran, Ulasan, & Pendapatan Mitra

#### A. `POST /api/service-requests/{id}/payment` — Pembayaran Pesanan
- **Tujuan:** Pelanggan menyelesaikan tagihan pesanan servis.
- **Header:** `Authorization: Bearer <token>` (Wajib pemilik pesanan)
- **Request Body:**
  ```json
  {
    "payment_method": "cash"
  }
  ```
  *(Pilihan: `cash` / `tunai`, `qris`, `transfer_bank`).*
- **Kalkulasi Bagi Hasil (`FinancialService::splitPayment`):**
  - Komisi Platform: 10%
  - Pendapatan Bersih Mitra: 90%
  - Status order otomatis berpindah ke `selesai`.
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Pembayaran berhasil diproses. Pesanan servis telah selesai.",
    "data": {
      "service_request_id": 10,
      "payment_method": "tunai",
      "payment_status": "paid",
      "amount": 55000,
      "platform_fee": 5500,
      "mitra_earnings": 49500,
      "paid_at": "2026-10-25T23:58:00Z"
    }
  }
  ```

#### B. `POST /api/service-requests/{id}/review` — Pemberian Ulasan & Rating
- **Tujuan:** Pelanggan memberikan ulasan atas layanan montir setelah pesanan selesai.
- **Header:** `Authorization: Bearer <token>` (Wajib pemilik pesanan)
- **Request Body:**
  ```json
  {
    "rating": 5,
    "comment": "Montir ramah, penanganan cepat dan motor kembali normal."
  }
  ```
- **Aturan:** Hanya boleh untuk pesanan berstatus `selesai`, maksimal 1 ulasan per pesanan, dan hanya dalam 24 jam sejak waktu status `selesai`.
- **Response Batas Waktu Terlewati (422 Unprocessable Entity):**
  ```json
  {
    "success": false,
    "message": "Batas waktu ulasan adalah 24 jam setelah pesanan selesai."
  }
  ```
- **Response Sukses (201 Created):** Data ulasan tersimpan.

#### C. `GET /api/mitra/earnings` — Ringkasan Pendapatan Mitra
- **Tujuan:** Montir melihat total penghasilan dan riwayat 10 transaksi order selesai terakhir.
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Ringkasan pendapatan mitra berhasil dimuat.",
    "data": {
      "transaction_count": 8,
      "total_earnings": 720000,
      "recent_transactions": [
        {
          "service_code": "MGN-20261025-0001",
          "service_fee": 35000,
          "call_fee": 20000,
          "total_amount": 55000,
          "mitra_earnings": 49500,
          "payment_method": "tunai",
          "paid_at": "2026-10-25T23:58:00Z"
        }
      ]
    }
  }
  ```

---

### 1.8 Rekening, Jam Operasional, & Penarikan Saldo Mitra

#### A. `PUT /api/mitra/bank-account` — Atur Rekening Pencairan Mitra
- **Tujuan:** Mitra mendaftarkan atau memperbarui rekening bank resmi untuk pencairan dana.
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Request Body:**
  ```json
  {
    "bank_name": "Bank BCA",
    "bank_account_number": "1234567890",
    "bank_account_holder": "Budi Santoso"
  }
  ```
- **Aturan Validasi:** `bank_name` (max 50), `bank_account_number` (angka 8–20 digit), `bank_account_holder` (max 100).
- **Response Sukses (200 OK):**
  ```json
  {
    "success": true,
    "message": "Rekening pencairan berhasil disimpan.",
    "data": {
      "bank_name": "Bank BCA",
      "bank_account_number": "1234567890",
      "bank_account_holder": "Budi Santoso"
    }
  }
  ```

#### B. `PUT /api/mitra/operating-hours` — Atur Jam Operasional Bengkel
- **Tujuan:** Mengatur jam buka/tutup harian dan status siaga darurat 24 jam.
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Request Body:**
  ```json
  {
    "emergency_24h": true,
    "operational_hours": {
      "senin":  { "open": "08:00", "close": "17:00", "is_open": true },
      "selasa": { "open": "08:00", "close": "17:00", "is_open": true },
      "rabu":   { "open": "08:00", "close": "17:00", "is_open": true },
      "kamis":  { "open": "08:00", "close": "17:00", "is_open": true },
      "jumat":  { "open": "08:00", "close": "17:00", "is_open": true },
      "sabtu":  { "open": "09:00", "close": "15:00", "is_open": true },
      "minggu": { "open": null,    "close": null,    "is_open": false }
    }
  }
  ```
- **Response Sukses (200 OK):** Data tersimpan dikembalikan.

#### C. `POST /api/mitra/withdrawals` — Pengajuan Penarikan Saldo
- **Tujuan:** Mitra mencairkan saldo pendapatan servis ke rekening bank terdaftar.
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Request Body:**
  ```json
  {
    "amount": 100000
  }
  ```
- **Aturan Validasi:**
  - Minimal penarikan Rp 50.000 (`min:50000`).
  - Mitra wajib memiliki data rekening lengkap terlebih dahulu.
  - Saldo yang diminta tidak boleh melebihi saldo tersedia (`available_balance`).
  - Eksekusi atomic dengan database locking untuk mencegah konkurensi double-spending.
- **Response Sukses (201 Created):**
  ```json
  {
    "success": true,
    "message": "Permintaan penarikan saldo berhasil diajukan.",
    "data": {
      "id": 1,
      "amount": 100000,
      "status": "pending",
      "bank_name": "Bank BCA",
      "bank_account_number": "1234567890",
      "bank_account_holder": "Budi Santoso",
      "created_at": "2026-10-28T07:15:00+07:00",
      "available_balance": 210500
    }
  }
  ```

#### D. `GET /api/mitra/withdrawals` — Riwayat Penarikan Saldo
- **Tujuan:** Menampilkan daftar riwayat penarikan saldo mitra secara kronologis (terbaru lebih dulu).
- **Header:** `Authorization: Bearer <token>` (Wajib akun `mitra`)
- **Response Sukses (200 OK):** Array riwayat penarikan saldo.

---

## 2. Dashboard Web Admin (`/admin/*`)

Rute internal dashboard dilindungi session cookie Laravel `web` + middleware `admin` (`App\Http\Middleware\AdminRoleMiddleware`).

### 2.1 Autentikasi Web
- `GET  /admin/login` $\rightarrow$ Halaman form login admin (Frame A01).
- `POST /admin/login` $\rightarrow$ Proses login session `Auth::attempt()`.
- `POST /admin/logout` $\rightarrow$ Invalidation session dan redirect ke login.
- `GET  /admin` $\rightarrow$ Redirect otomatis ke `/admin/overview`.

### 2.2 Overview & Radar Montir (Frame A02)
- `GET /admin/overview` $\rightarrow$ 4 Kartu metrik (Montir Siaga, Order, Volume, Komisi Platform 10%) + Peta Leaflet OpenStreetMap.
- `GET /admin/montir-sebaran` $\rightarrow$ API polling (interval 30 detik) mengembalikan koordinat armada montir aktif di Semarang.

### 2.3 Data Bengkel Mitra (Frame A03)
- `GET  /admin/bengkel` $\rightarrow$ Tabel antrean verifikasi mitra (Dukungan filter status tab & search nama/bengkel via PostgreSQL `ILIKE`).
- `GET  /admin/bengkel/{id}` $\rightarrow$ Pratinjau berkas legalitas KTP, foto bengkel, NIB, dan sertifikat montir.
- `GET  /admin/bengkel/{id}/document/{type}` $\rightarrow$ Stream berkas aman dari storage privat.
- `POST /admin/bengkel/{id}/approve` $\rightarrow$ Menyetujui pendaftaran mitra (ditolak otomatis bila KTP Pemilik atau Foto Fisik Bengkel kosong).
- `POST /admin/bengkel/{id}/reject` $\rightarrow$ Menolak pendaftaran mitra (Wajib mengisi alasan penolakan `rejection_reason`).

### 2.4 Transaksi & Rekonsiliasi Keuangan (Frame A04)
- `GET /admin/transaksi` $\rightarrow$ Laporan transaksi keuangan, pembagian hasil (10% platform, 90% mitra), pencarian kode servis / nama, serta **Banner & Badge Deteksi Anomali Formula** otomatis jika terjadi selisih split fee.

### 2.5 Detail Order & Timeline (Frame A05)
- `GET /admin/orders/{id}` $\rightarrow$ Kartu detail servis, peta titik jemput mogok, rincian biaya sparepart, serta timeline audit trail milestone status.
