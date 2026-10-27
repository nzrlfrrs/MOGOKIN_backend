# Prompt untuk Raskha — Lima Endpoint Profil Mitra yang Masih Kosong

Tempel blok di bawah ini ke sesi Claude/Raskha di repo `mogokin_backend`.

---

Halo, tolong tambahkan lima endpoint backend yang saat ini belum ada di `routes/api.php`. Sisi mobile sudah menyiapkan layarnya, tapi tiga di antaranya berhenti di `TODO(backend)` dan hanya menampilkan snackbar "belum tersedia" karena tidak ada endpoint yang bisa dipanggil.

Saya tidak bisa mengecek hasilnya dari mesin saya (PHP 8.2.12 tanpa ekstensi `pgsql`, Composer/vendor tidak terpasang), jadi tolong verifikasi sendiri lewat Postman atau `php artisan test` dan laporkan hasil apa adanya.

**Repo acuan:** `mogokin_backend`, branch `main`.
**Kontrak API:** `docs/API_CONTRACT.md` — tolong tambahkan kelima endpoint ini ke dokumen itu di akhir pekerjaan, sekalian ikut di-postman collection kalau formatnya memungkinkan.

## Aturan umum untuk kelima endpoint

Semua mengikuti pola yang sudah dipakai `app/Http/Controllers/Api/MitraStatusController.php` — tolong baca file itu dulu dan tiru bentuknya:

- Guard role di awal method: kalau `$request->user()->role !== 'mitra'` → `403` dengan `{success: false, message: '...'}`.
- Validasi pakai `Validator::make()` dengan pesan Bahasa Indonesia per aturan (bukan `FormRequest` baru, kecuali kamu punya alasan kuat).
- Gagal validasi → `422` dengan `{success: false, message: 'Validasi gagal.', errors: {...}}`.
- Sukses → `200` (atau `201` kalau memang membuat baris baru) dengan amplop `{success, message, data}`.
- `message` Bahasa Indonesia, deskriptif, bukan "OK".
- Balasan `data` mengembalikan nilai yang sudah tersimpan (baca ulang dari model), bukan echo dari `$request`. Mobile memakai balasan ini untuk memperbarui state tanpa request tambahan.

Endpoint yang butuh kolom baru wajib lewat migrasi baru (`php artisan make:migration`), jangan edit migrasi lama yang sudah `Ran`. Untuk `PATCH`/`PUT` parsial, field yang tidak dikirim jangan diubah nilainya.

---

## 1. `PUT /api/mitra/bank-account` — rekening pencairan

**Terblokir di:** `lib/screens/mitra/mitra_bank_account_screen.dart` (komentar `TODO(backend)` di baris 9) dan `lib/screens/mitra/order_complete_screen.dart` baris 322 ("Belum ada rekening pencairan terdaftar.").

**Yang dibutuhkan:** tiga kolom baru di tabel `users`:

| Kolom | Tipe | Aturan |
|---|---|---|
| `bank_name` | `string(50)`, nullable | wajib saat request |
| `bank_account_number` | `string(30)`, nullable | wajib, hanya angka, 8–20 digit |
| `bank_account_holder` | `string(100)`, nullable | wajib, huruf dan spasi |

**Kesalahan yang bisa ditebak:** nomor rekening dua mitra bisa sama, dan nomor rekening adalah data pribadi — tolong jangan log isinya.

- Validasi: `bank_name` `required|string|max:50`; `bank_account_number` `required|string|regex:/^[0-9]{8,20}$/`; `bank_account_holder` `required|string|max:100`.
- Kalau `bank_name` tidak masuk daftar bank yang kamu kenal, **terima saja** — jangan bikin whitelist bank, itu akan menolak bank daerah yang sah.
- Balasan `data`: ketiga field itu (`bank_account_number` boleh dikembalikan penuh, karena hanya pemiliknya yang bisa memanggil endpoint ini).
- Ikutkan ketiganya di `GET /api/profile` kalau pemanggilnya mitra (lihat poin 5).

## 2. `PUT /api/mitra/operating-hours` — jam operasional

**Terblokir di:** `lib/screens/mitra/mitra_operating_hours_screen.dart` (komentar `TODO(backend)` di baris 11).

**Yang dibutuhkan:** dua kolom baru di tabel `users`:

| Kolom | Tipe | Catatan |
|---|---|---|
| `operational_hours` | `jsonb`, nullable | jadwal per hari |
| `emergency_24h` | `boolean`, default `false` | layanan darurat 24 jam |

**Bentuk `operational_hours`** — objek dengan tujuh kunci hari, masing-masing `{open, close, is_open}`:

```json
{
  "senin":  { "open": "08:00", "close": "17:00", "is_open": true },
  "selasa": { "open": "08:00", "close": "17:00", "is_open": true },
  "rabu":   { "open": "08:00", "close": "17:00", "is_open": true },
  "kamis":  { "open": "08:00", "close": "17:00", "is_open": true },
  "jumat":  { "open": "08:00", "close": "17:00", "is_open": true },
  "sabtu":  { "open": "09:00", "close": "15:00", "is_open": true },
  "minggu": { "open": null,    "close": null,    "is_open": false }
}
```

- Validasi: `operational_hours` `required|array`, tiap kunci `in:senin,selasa,rabu,kamis,jumat,sabtu,minggu`; `open`/`close` `nullable|date_format:H:i`; `is_open` `required|boolean`. `emergency_24h` `required|boolean`.
- Kalau `is_open` bernilai `false`, `open` dan `close` boleh `null` — jangan paksa diisi.
- Jam tutup lebih kecil dari jam buka (tutup lewat tengah malam) tidak perlu ditolak di tahap ini, cukup disimpan apa adanya.
- Balasan `data`: `operational_hours` dan `emergency_24h` setelah tersimpan.

## 3. `PUT /api/profile` — perbarui profil bengkel

**Terblokir di:** `lib/screens/mitra/mitra_edit_profile_screen.dart` (komentar `TODO(backend)` di baris 41 dan 56). Layar ini menyimpan nama bengkel, nama pemilik, telepon, alamat, dan deskripsi — **tidak satu pun bisa disimpan sekarang**, jadi ini bukan cuma soal `description`.

**Yang dibutuhkan:** satu kolom baru, `description` (`text`, nullable) di tabel `users`.

- Validasi: `name` `sometimes|string|max:100`; `phone` `sometimes|string|max:20`; `workshop_name` `sometimes|string|max:150`; `workshop_address` `sometimes|string`; `description` `sometimes|nullable|string|max:1000`.
- Pakai `sometimes` supaya layar yang hanya mengirim sebagian field tidak menghapus sisanya.
- Role `user` juga boleh memanggil endpoint ini, tapi hanya `name` dan `phone` yang berlaku untuk mereka; kalau `user` mengirim `workshop_*` atau `description`, tolak `403`, jangan diam-diam abaikan.
- Balasan `data`: sama persis dengan bentuk `GET /api/profile` di poin 5, supaya mobile bisa langsung mengganti `AppUser` di memori.
- Jangan sentuh `email` di endpoint ini — ubah email butuh alur verifikasi sendiri, belum ada sekarang.

## 4. `POST /api/mitra/withdrawals` — tarik saldo

**Terblokir di:** `lib/screens/mitra/mitra_earnings_screen.dart` baris 113 (tombol "Tarik Saldo") dan `lib/screens/mitra/order_complete_screen.dart` baris 315.

Ada satu janji di UI yang belum ada endpoint-nya sama sekali: `lib/screens/mitra/mitra_help_center_screen.dart` baris 29 berbunyi "Pencairan diproses otomatis setiap hari Senin pukul 09.00 WIB ke rekening terdaftar." Kalau endpoint ini dibuat manual, tolong ubah kalimat itu jadi menyebut pencairan diajukan mitra sendiri — jangan biarkan UI menjanjikan otomatis ke pengguna kalau backend-nya tidak begitu.

**Yang dibutuhkan:** tabel baru `withdrawals`:

| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigserial | |
| `user_id` | FK `users` | pemilik saldo |
| `amount` | numeric(12,2) | |
| `bank_name` / `bank_account_number` / `bank_account_holder` | snapshot teks | disalin saat pengajuan |
| `status` | string(20) | CHECK `pending` / `processing` / `paid` / `rejected`, default `pending` |
| `note` | text nullable | alasan penolakan |
| `processed_at` | timestamp nullable | |
| timestamps | | |

**Saldo yang bisa ditarik** dihitung `total_earnings` dari `GET /mitra/earnings` (lihat `MitraOrderController::earnings`, baris 403) dikurangi jumlah semua `withdrawals` berstatus `pending`/`processing`/`paid`. Tolong hitung ulang di dalam `DB::transaction` dengan `lockForUpdate()` pada baris `withdrawals` mitra itu — dua permintaan bersamaan tanpa lock akan meloloskan dua penarikan melebihi saldo.

- Validasi: `amount` `required|numeric|min:50000`.
- Tolak `422` kalau `amount` melebihi saldo tersedia, dengan pesan yang menyebut angka saldonya.
- Tolak `422` kalau mitra belum punya rekening (poin 1) — jangan simpan penarikan tanpa tujuan dana.
- Kalau kolom rekening mitra berubah setelah pengajuan, penarikan lama tetap memakai snapshot-nya.
- Balasan `data`: `id`, `amount`, `status`, `bank_*` snapshot, `created_at`, dan `available_balance` setelah dipotong — mobile memakai ini untuk menyegarkan tampilan saldo.
- Endpoint daftar riwayat (`GET /api/mitra/withdrawals`) sekalian, urut terbaru dulu, supaya layar riwayat tidak perlu endpoint lain lagi.

**Catatan jujur:** menyetujui dan membayar penarikan itu alur admin, dan dashboard admin ada di repo lain (`Raskha`). Di sini cukup buat barisnya berstatus `pending`; jangan bikin endpoint approval di API mobile.

## 5. `GET /api/profile` — tambahkan `rating` dan status verifikasi

**Terblokir di:** `lib/screens/mitra/mitra_account_screen.dart` (baris 17 dan 76 menyebut keduanya belum ada). Sisi mobile juga belum punya tempat menyimpan ketiganya di `AppUser`.

Sekarang `AuthController::profile()` hanya mengembalikan `id, name, email, phone, role, workshop_name, workshop_address, is_active`. Tolong tambahkan:

- **`rating`** — rata-rata `reviews.rating` untuk semua pesanan yang `mitra_id`-nya user ini, dibulatkan 1 desimal, plus `rating_count`. Kalau belum ada ulasan: `rating: null` dan `rating_count: 0` — **jangan kirim `0.0`**, karena di UI itu terbaca "rating nol" padahal artinya "belum ada penilaian". Query-nya lewat `service_requests.mitra_id`, bukan kolom di `users` — jangan denormalisasi rating ke `users`, cukup hitung saat dibaca (jumlah ulasan per mitra masih kecil).
- **`verification_status`** — dari tabel `verifications` (`pending` / `approved` / `rejected`), `null` kalau mitra belum pernah mengunggah dokumen. Ikutkan `rejection_reason` kalau statusnya `rejected`, supaya layar akun bisa menjelaskan kenapa ditolak.
- **`description`, `bank_*`, `operational_hours`, `emergency_24h`** dari poin 1–3 — kirim `null` kalau belum pernah diisi, jangan string kosong.
- **`is_online`** sekalian, sudah ada di kolom dan sudah dipakai mobile.

Untuk role `user`, cukup kirim field lama + `rating`/`rating_count` sebagai `null`/`0`. Jangan kirim field bengkel untuk non-mitra.

---

## Verifikasi yang saya minta

1. `php artisan migrate` di database dev, lalu `php artisan migrate:status` — semua `Ran`, tidak ada yang gagal.
2. Uji tiap endpoint lewat Postman atau `php artisan test` minimal untuk kasus: sukses, `403` saat role `user`, dan `422` saat field wajib kosong. Paling penting untuk poin 4: coba tarik saldo dua kali berturut-turut melebihi `total_earnings` dan pastikan yang kedua ditolak.
3. Tempel contoh respons `GET /api/profile` untuk satu mitra yang sudah punya minimal satu ulasan — saya perlu melihat bentuk `rating` dan `rating_count` yang sebenarnya, karena sisi mobile akan memetakannya langsung dari situ.
4. Laporkan commit hash-nya di akhir, dan kabari kalau ada bagian yang kamu putuskan berbeda dari instruksi di atas.

Kalau ada yang menurutmu tidak masuk akal atau terlalu ribet untuk skala tugas ini — misalnya tabel `withdrawals` menurutmu berlebihan — **berhenti dan kabari saya dulu**, jangan diam-diam disederhanakan. Saya lebih suka tahu alasannya.
