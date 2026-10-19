# Laporan Tindak Lanjut Review Backend untuk Jizdan (Frontend Lead)

Halo Jizdan,  
Berikut laporan tindak lanjut resmi atas 7 poin tinjauan kamu (commit `8781258`) menjelang demo dosen:

---

## 1. Status Siaga Montir (`is_online`) & Pembaruan Koordinat GPS Runtime
- **Endpoint Baru:** `PATCH /api/mitra/status`
- **Autentikasi:** Bearer Token Sanctum (Khusus akun `role: mitra`).
- **Body Request:**
  ```json
  {
    "is_online": true,
    "latitude": -6.98970000,
    "longitude": 110.42290000
  }
  ```
- **Keterangan:**
  - Mitra dapat mengubah status siaga secara runtime dari aplikasi mobile.
  - Kartu "Montir Siaga" di A02 dan marker warna (hijau online / abu-abu offline) di peta Leaflet kini merespons data dinamis.
  - **Catatan Demo Dosen:** Real-time di dashboard web saat ini menggunakan mekanisme **HTTP Polling berkala (30 detik)** ke `/admin/montir-sebaran`, bukan WebSockets.

---

## 2. Status Notifikasi Push (FCM)
- Rute `PATCH /api/fcm-token` berfungsi menyimpan token perangkat di database.
- **Transparansi Demo:** Di seluruh dokumentasi telah ditegaskan bahwa push notifikasi saat ini masih berstatus **simulasi server log (`Log::info`)**, karena kredensial Firebase Service Account JSON belum dipasang pada `.env`.

---

## 3. Deteksi Anomali Formula di A04 (Rekonsiliasi Finansial)
- **Implementasi:** Di `app/Http/Controllers/Admin/TransactionController.php`, setiap baris transaksi diperiksa kesesuaian nilai pembagian hasilnya (`platform_fee == 10% * amount` dan `mitra_earnings == 90% * amount`).
- **Tampilan View (A04):**
  - Jika terdeteksi selisih formula, header tabel memunculkan **Banner Peringatan Rekonsiliasi** berwarna merah lembut:  
    `Peringatan Rekonsiliasi: Ditemukan X transaksi dengan anomali formula...`
  - Baris transaksi yang bermasalah ditandai dengan badge merah `<span class="badge badge-danger">Anomali Formula</span>`.

---

## 4. Pengujian PostgreSQL 18 Nyata & Query Driver-Adaptive
- **Driver-Adaptive Search:** Operator pencarian di controller verifikasi (A03) dan transaksi (A04) dibuat adaptif:
  ```php
  $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
  ```
  Pencarian *case-insensitive* berjalan optimal baik di PostgreSQL 18 (`ILIKE`) maupun saat running test suite SQLite (`LIKE`).
- **Hasil Pengujian di PostgreSQL 18.6 Nyata (`mogokin_test`):**
  - **51 tests passed, 232 assertions, 0 failed** (durasi ~20 detik).
  - CHECK constraints, trigger, partial unique index, dan foreign keys PostgreSQL 18 terbukti 100% valid.

---

## 5. Penghapusan Dummy Test & Unit Test Baru
- File bawaan Laravel `tests/Unit/ExampleTest.php` yang hanya berisi `assertTrue(true)` telah dihapus.
- Digantikan oleh unit test nyata: [`tests/Unit/FinancialCalculationTest.php`](file:///e:/IK-B/SMS%203/PBL/BACKEND/mogokin-api/tests/Unit/FinancialCalculationTest.php) yang menguji ketelitian formula split fee 10% platform dan 90% mitra terhadap berbagai variasi nominal transaksi.

---

## 6. Penjelasan Placeholder Dokumen & Validasi NIK KTP 16 Digit
- **Placeholder SVG:** Pada data seeder di mana file fisik belum diunggah, teks SVG placeholder diganti menjadi:  
  `[Pratinjau Data Sampel Demo — Dokumen Fisik Asli Belum Diunggah]`  
  sehingga tidak ada kerancuan saat demo kepada dosen penguji.
- **Validasi NIK KTP:** Di `app/Http/Controllers/Api/MitraDocumentController.php`, pengunggahan berkas KTP mewajibkan field `id_card_number` dengan aturan validasi ketat: `required_if:type,id_card|string|digits:16|unique:verifications,id_card_number`. Tidak ada lagi generasi string dummy otomatis.

---

## 7. Penyelarasan Dokumen & Migration (Kamus Data, Kontrak API, dan IP LAN)
- **Kamus Data Resmi:** Telah dibuat file [`docs/DATA_DICTIONARY.md`](file:///e:/IK-B/SMS%203/PBL/BACKEND/mogokin-api/docs/DATA_DICTIONARY.md) di repo backend, mencakup 8 tabel domain (`users`, `vehicles`, `verifications`, `service_requests`, `service_items`, `service_status_logs`, `payments`, `reviews`) beserta kolom `is_online`, `mechanic_certificate`, `diagnosis`, dan `inspection_photo`.
- **Klarifikasi Tabel Messages:** Tabel `messages` dari rancangan awal ERD 9 tabel dicatat **ditunda (deferred)** untuk iterasi fitur chat real-time.
- **Kontrak API Resmi:** Telah dibuat file [`docs/API_CONTRACT.md`](file:///e:/IK-B/SMS%203/PBL/BACKEND/mogokin-api/docs/API_CONTRACT.md) yang merinci seluruh endpoint mobile dan web admin.
- **Pembersihan IP LAN:** File `PANDUAN_INTEGRASI_FRONTEND_JIZDAN.md` telah dibersihkan dari IP hardcoded `172.16.161.175` dan diganti dengan placeholder dinamis `<IP_LAN_SERVER_BACKEND>` sesuai aturan `PROJECT_HANDOFF.md §10`, serta spesifikasi database diseragamkan ke PostgreSQL 18.
