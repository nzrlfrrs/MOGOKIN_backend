# HASIL VERIFIKASI MODUL 1 — AUTENTIKASI & MANAJEMEN AKUN
**Proyek:** MOGOKIN (PBL-202601-07)  
**Tanggal Pengujian:** 25 Oktober 2026  
**Target Environment:** PHP 8.4.25, Laravel Framework v13.35.0, PostgreSQL 18.6 (Live Database)  
**Status Pengujian:** **LULUS 100% (75/75 Tests, 338 Assertions PASS)**
**Catatan snapshot:** angka di atas adalah hasil run pada commit `b58b39a` (25 Oktober 2026). Jumlah 75 test-nya benar untuk commit itu; angka assertions-nya keliru — hitungan ulang menghasilkan **244**, bukan 338. Per `fc210e9` suite sudah berkembang jadi **106 method** di 13 berkas.

---

## 1. Rangkuman Status Modul 1

```text
✓ Endpoint register (User & Mitra) — LULUS
✓ Endpoint login (Email + Password) — LULUS
✓ Endpoint OTP (Request & Verify via Email) — LULUS
✓ Endpoint profile & Token Isolation — LULUS
✓ Endpoint logout & Token Revocation — LULUS
✓ Role Otorisasi (User vs Mitra vs Admin) — LULUS
✓ Multi-Device Login (Sanctum Tokens) — LULUS
✓ Rate Limiting OTP (1 req/menit) — LULUS
✓ Admin Web Login & CSRF Session — LULUS
✓ FCM Device Token Handling — LULUS
```

---

## 2. Rincian Hasil Pengujian per Kasus Uji

### A. Endpoint Register (`POST /api/register`)
| No | Skenario Uji | Payload / Kondisi | Status HTTP | Hasil Verifikasi |
|:---|:---|:---|:---:|:---|
| 1 | Registrasi User Biasa Valid | `name`, `email`, `password`, `role: 'user'` | `201 Created` | User tersimpan, token Sanctum terbit, data aman. |
| 2 | Registrasi Mitra Bengkel Valid | `name`, `email`, `password`, `role: 'mitra'`, `workshop_name`, `workshop_address`, `latitude`, `longitude`, `phone` | `201 Created` | Akun mitra & identitas bengkel + koordinat GPS tersimpan. |
| 3 | Validasi Email Duplikat | Email sudah terdaftar sebelumnya | `422 Unprocessable` | Validasi gagal, return `errors.email`. |
| 4 | Validasi Password Lemah | Password kurang dari 8 karakter | `422 Unprocessable` | Validasi gagal, return `errors.password`. |
| 5 | Validasi Field Kosong | Omit field wajib (`name`, `email`, `password`, `role`) | `422 Unprocessable` | Validasi gagal untuk seluruh field wajib. |
| 6 | Validasi Mitra Tanpa Bengkel | `role: 'mitra'` tanpa `workshop_name` / `workshop_address` | `422 Unprocessable` | Validasi gagal khusus field bengkel mitra. |

### B. Endpoint Login (`POST /api/login`)
| No | Skenario Uji | Payload / Kondisi | Status HTTP | Hasil Verifikasi |
|:---|:---|:---|:---:|:---|
| 1 | Login Sukses Pengendara | Email & password benar | `200 OK` | Mengembalikan user data (`role='user'`) dan Bearer token. |
| 2 | Login Sukses Mitra Bengkel | Email & password benar | `200 OK` | Mengembalikan user data (`role='mitra'`), info bengkel, dan Bearer token. |
| 3 | Login Gagal (Password Salah) | Password salah | `401 Unauthorized` | Pesan aman: `"Email atau password salah"` (tidak membocorkan detail). |
| 4 | Login Gagal (Email Tidak Terdaftar)| Email belum terdaftar | `401 Unauthorized` | Pesan konsisten: `"Email atau password salah"`. |
| 5 | Tolak Akses Akun Admin | Email akun admin login via mobile API | `403 Forbidden` | Ditolak tanpa menerbitkan token; admin diarahkan ke dashboard web. |
| 6 | Multi-Device Login | Login dari 2 device berbeda tanpa logout | `200 OK` | Menghasilkan token1 & token2 yang berbeda, keduanya valid mengakses endpoint. |

### C. Endpoint OTP (`POST /api/otp/request` & `POST /api/otp/verify`)
| No | Skenario Uji | Payload / Kondisi | Status HTTP | Hasil Verifikasi |
|:---|:---|:---|:---:|:---|
| 1 | Request OTP Valid | Email terdaftar | `200 OK` | Kode OTP 6 digit di-generate, dicatat di log server & dikirim ke mailer. |
| 2 | Request OTP Email Tak Terdaftar | Email acak tidak ada di database | `404 Not Found` | Pesan: `"Email tidak terdaftar."` |
| 3 | Verify OTP Sukses | Email + kode benar (dukung `code` atau `otp_code`) | `200 OK` | Login sukses tanpa password, kode di-purge dari Cache, token terbit. |
| 4 | Verify OTP Salah | Kode OTP tidak cocok | `422 Unprocessable` | Pesan: `"Kode OTP salah atau sudah kadaluarsa."` |
| 5 | Verify OTP Kedaluwarsa / Kosong | Kode tidak pernah di-request / > 5 menit | `422 Unprocessable` | Pesan: `"Kode OTP salah atau sudah kadaluarsa."` |
| 6 | Rate Limiting OTP | Request OTP beruntun dalam 60 detik | `429 Too Many Req` | Pesan: `"Mohon tunggu 1 menit sebelum meminta kode verifikasi baru."` |

### D. Endpoint Profile & Logout (`/api/profile` & `/api/logout`)
| No | Skenario Uji | Payload / Kondisi | Status HTTP | Hasil Verifikasi |
|:---|:---|:---|:---:|:---|
| 1 | Get Profile dengan Token Valid | `Authorization: Bearer <token>` | `200 OK` | Mengembalikan profil pengguna yang sedang login. |
| 2 | Get Profile Tanpa Token | Tanpa header Authorization | `401 Unauthorized` | Ditolak middleware Sanctum. |
| 3 | Get Profile Token Invalid | `Authorization: Bearer invalid_xyz` | `401 Unauthorized` | Ditolak middleware Sanctum. |
| 4 | Token Isolation Antar User | Token User A vs Token User B | `200 OK` | User A hanya menerima data User A, User B hanya menerima data User B. Tidak ada data leakage. |
| 5 | Logout Sukses & Revoke Token | `Authorization: Bearer <token>` | `200 OK` | Token dihapus permanen dari tabel `personal_access_tokens`. |
| 6 | Penggunaan Token Pasca-Logout | Akses `/api/profile` dengan token ter-revoke | `401 Unauthorized` | Token sudah tidak berlaku lagi. |

### E. Otorisasi & Pembagian Role
| No | Skenario Uji | Payload / Kondisi | Status HTTP | Hasil Verifikasi |
|:---|:---|:---|:---:|:---|
| 1 | User Akses Endpoint Mitra | User biasa unggah berkas via `/api/mitra/documents` | `403 Forbidden` | Pesan: `"Hanya akun mitra yang dapat mengunggah berkas verifikasi."` |
| 2 | Web Admin Login & Session | Admin login di `/admin/login` | `200 / 302 OK` | Sesi web admin aktif, CSRF token divalidasi, non-admin ditolak (403). |

---

## 3. Catatan Operasional & Rekomendasi Deployment
1. **SMTP vs Log Server:**
   - Di local development & demo kampus, kode OTP tercatat rapi di `storage/logs/laravel.log`.
   - Untuk integrasi email nyata di production, cukup isi `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, dan `MAIL_PASSWORD` di file `.env` (misal menggunakan Mailtrap / Gmail SMTP).
2. **Fleksibilitas Frontend Flutter (Jizdan):**
   - Endpoint `POST /api/otp/verify` mendukung key `code` maupun `otp_code` dari JSON body.
   - Endpoint `POST /api/register` mendukung registrasi instan tanpa mewajibkan `password_confirmation` jika dipanggil via API mobile langsung.

---

## 4. Kesimpulan
Modul 1 (Autentikasi & Manajemen Akun) dinyatakan **STABIL, AMAN, dan 100% LULUS PENGUJIAN** di layer Backend. Fondasi sistem telah siap sepenuhnya untuk melanjutkan pengerjaan **Prompt A (Polish Verifikasi Bengkel)** dan **Prompt B (Alur Order Servis Darurat)**.
