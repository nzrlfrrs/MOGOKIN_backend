# Panduan Integrasi Frontend MOGOKIN (Modul Autentikasi)

Dokumen ini ditujukan untuk **Jizdan (Frontend)** agar dapat menghubungkan aplikasi mobile Flutter `mogokin_app` ke Backend REST API Laravel 11.

---

## 1. Informasi Server & Base URL

- **Status Backend:** Laravel 11 + Laravel Sanctum (Aktif & Teruji)
- **Database:** PostgreSQL 18 (`mogokin_db`)
- **Base URL API:**
  ```text
  http://<IP_LAN_SERVER_BACKEND>:8000/api
  # Catatan: Jika menggunakan Android Emulator lokal, gunakan:
  # http://10.0.2.2:8000/api
  ```
  *(Catatan: Pastikan laptop backend dan HP/laptop pengembang Flutter terhubung ke jaringan Wi-Fi yang sama).*

---

## 2. Akun Dummy untuk Uji Coba (Seeder Database)

Gunakan akun di bawah ini untuk menguji login:

| Peran (Role) | Email | Password | Layar Tujuan Setelah Login |
|---|---|---|---|
| **User (Pengendara)** | `user@mogokin.id` | `password123` | `/home` |
| **Mitra (Montir/Bengkel)** | `mitra@mogokin.id` | `password123` | `/mitra/dashboard` |
| **Admin** | `admin@mogokin.id` | `password123` | Akses ditolak di mobile (khusus web admin) |

---

## 3. Langkah Pengaturan di Kodingan Flutter

### Langkah A: Tes Koneksi Jaringan Dulu (Sanity Check)
Buka browser di HP/laptop pengembang Flutter dan akses:
```text
http://<IP_LAN_SERVER_BACKEND>:8000/api
```
Jika muncul pesan sukses JSON berikut, artinya koneksi jaringan aman:
```json
{
  "success": true,
  "message": "MOGOKIN API is running successfully!",
  "version": "1.0.0"
}
```

### Langkah B: Konfigurasi Base URL Dio
Pada file konfigurasi Dio / API Client Flutter:
- Ubah `baseUrl` menjadi: `http://<IP_LAN_SERVER_BACKEND>:8000/api` (atau `http://10.0.2.2:8000/api` untuk emulator)
- Pastikan request header membawa:
  ```dart
  headers: {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
  }
  ```

### Langkah C: Aktifkan Real API
Buka implementasi `AuthRepository`:
- Ubah flag `useMock` menjadi `false`:
  ```dart
  bool useMock = false;
  ```

---

## 4. Kontrak Spesifikasi Endpoint

### 1. `POST /login`
- **Request Body:**
  ```json
  {
    "email": "user@mogokin.id",
    "password": "password123"
  }
  ```
- **Response Sukses (Status 200 OK):**
  ```json
  {
    "success": true,
    "message": "Login berhasil.",
    "data": {
      "user": {
        "id": 1,
        "name": "Jizdan Fahrezi",
        "email": "user@mogokin.id",
        "phone": "081234567890",
        "role": "user",
        "workshop_name": null,
        "workshop_address": null,
        "is_active": true
      },
      "token": "1|xxxxxxxxxxxxxxxxxxxxxxxxx"
    }
  }
  ```
  *(Simpan `token` di SharedPreferences untuk Authorization Bearer request berikutnya).*

- **Response Gagal (Status 401 Unauthorized):**
  ```json
  {
    "success": false,
    "message": "Email atau password salah"
  }
  ```

---

### 2. `POST /register`
- **Request Body:**
  ```json
  {
    "name": "Nama Pengguna",
    "email": "email.baru@example.com",
    "password": "password123",
    "password_confirmation": "password123",
    "role": "user",
    "phone": "081234567890"
  }
  ```
- **Response Sukses (Status 201 Created):**
  ```json
  {
    "success": true,
    "message": "Pendaftaran berhasil.",
    "data": {
      "user": {
        "id": 4,
        "name": "Nama Pengguna",
        "email": "email.baru@example.com",
        "phone": "081234567890",
        "role": "user"
      },
      "token": "2|xxxxxxxxxxxxxxxxxxxxxxxxx"
    }
  }
  ```

---

### 3. `GET /profile` (Perlu Token)
- **Header:**
  ```text
  Authorization: Bearer <token_dari_login>
  ```
- **Response Sukses (Status 200 OK):**
  Mengembalikan data user aktif. 
  *(Catatan Revisi Dosen Versi 2: Profil tidak membawa data kendaraan karena motor akan diakses melalui modul kendaraan terpisah).*

---

### 4. `POST /logout` (Perlu Token)
- **Header:**
  ```text
  Authorization: Bearer <token_dari_login>
  ```
- **Response Sukses (Status 200 OK):**
  ```json
  {
    "success": true,
    "message": "Berhasil keluar"
  }
  ```

---

## 5. Checklist Pengujian Frontend

1. [ ] Coba login akun `user@mogokin.id` $\rightarrow$ berhasil dan aplikasi masuk ke halaman Beranda (`/home`).
2. [ ] Coba login akun `mitra@mogokin.id` $\rightarrow$ berhasil dan aplikasi masuk ke Dashboard Mitra (`/mitra/dashboard`).
3. [ ] Coba masukkan password salah $\rightarrow$ muncul pesan error *"Email atau password salah"*.
4. [ ] Coba tombol keluar (logout) $\rightarrow$ token dihapus dan kembali ke layar login.

---

## 6. Troubleshooting
- **Koneksi Timeout / Connection Refused:**
  1. Cek apakah HP/laptop frontend dan laptop backend berada di Wi-Fi yang sama.
  2. Pastikan di laptop backend perintah ini sedang berjalan:
     ```bash
     php artisan serve --host=0.0.0.0 --port=8000
     ```
  3. Jika masih ditolak, cek Windows Firewall di laptop backend untuk port 8000.
