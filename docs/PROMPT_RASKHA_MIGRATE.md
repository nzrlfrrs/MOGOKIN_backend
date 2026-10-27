# Prompt untuk Raskha — Jalankan Migrasi Verifikasi

Tempel blok di bawah ini ke sesi Claude/Raskha di repo `mogokin_backend`.

---

Halo, tolong jalankan dua migrasi backend yang belum pernah dieksekusi di database PostgreSQL. Saya tidak bisa menjalankannya dari mesin saya (PHP 8.2.12 tanpa ekstensi `pgsql`, Composer/vendor tidak terpasang), jadi bagian ini belum bisa diverifikasi sama sekali dari sini.

**Commit acuan:** `f6703f4` — `kai/main`, `kai/develop`, dan `origin/main` sudah sama.

## 1. Cek status dulu

```bash
git pull
php artisan migrate:status
```

Dua migrasi ini harus muncul dengan status `Pending`:

- `2026_10_26_000001_make_id_card_and_workshop_photo_nullable_in_verifications_table`
- `2026_10_26_000002_bersihkan_nilai_pending_lama_pada_kolom_berkas_verifikasi`

Kalau salah satunya sudah `Ran`, **berhenti dan kabari saya** — jangan lanjut, karena urutannya penting (lihat poin 3).

## 2. Backup dulu

```bash
pg_dump -Fc "$DB_DATABASE" > backup_sebelum_migrasi_$(date +%Y%m%d_%H%M).dump
```

Migrasi kedua menghapus data secara permanen. Isinya memang data rusak, tapi backup tetap perlu sebelum menyentuh kredensial warga (kolom `id_card_number` ada di tabel yang sama).

## 3. Jalankan

```bash
php artisan migrate
```

Yang terjadi, berurutan:

1. **`..._000001`** — `verifications.id_card_photo` dan `verifications.workshop_photo` diubah dari `NOT NULL` menjadi `nullable`. Hanya skema, tidak menyentuh baris.
2. **`..._000002`** — untuk empat kolom (`id_card_photo`, `workshop_photo`, `business_permit`, `mechanic_certificate`), semua nilai string `'pending'` diganti `NULL`.

Alasan: baris lama menyimpan teks `'pending'` di kolom berkas, bukan `NULL`. `Admin\VerificationController@approve()` (`app/Http/Controllers/Admin/VerificationController.php:87`) memakai `empty()` untuk menolak approve tanpa berkas, dan `empty('pending') === false`, sehingga baris seperti itu tetap lolos penjaga dan bengkel bisa di-approve tanpa KTP. Migrasi `000001` harus jalan lebih dulu — tanpa itu kolom masih `NOT NULL` dan `UPDATE ... SET NULL` akan gagal.

`down()` pada `..._000002` sengaja kosong: nilai `'pending'` adalah data rusak, bukan informasi yang layak dikembalikan.

## 4. Verifikasi setelah migrasi

```bash
php artisan migrate:status
```

Lalu di `psql`:

```sql
SELECT COUNT(*) FROM verifications WHERE 'pending' IN (id_card_photo, workshop_photo, business_permit, mechanic_certificate);
```

Harus `0`.

```sql
\d verifications
```

`id_card_photo` dan `workshop_photo` harus tampil tanpa `not null`.

## 5. Kabari hasilnya

Kirimkan ke saya: keluaran `migrate:status` sebelum dan sesudah, dua angka dari poin 4, dan kalau ada error, teks lengkapnya.

## Catatan tambahan

- Saya juga sudah membetulkan `docs/API_CONTRACT.md` pada commit yang sama: nilai `type` yang benar adalah `id_card | workshop_photo | business_permit | mechanic_certificate` (bukan `workshop`/`permit`/`certificate`), batas berkas **5120 KB / 5 MB** (bukan 2 MB), hanya `jpg/jpeg/png/webp` (PDF ditolak), dan respons sukses ikut menyertakan `path`. Kontrak itu sekarang sesuai `MitraDocumentController@upload`.
- Belum dijalankan dari mesin saya: migrasi ini, maupun suite test backend. Angka "106 method di 13 berkas" berasal dari dokumen, bukan dari run yang saya saksikan sendiri — tolong sekalian jalankan `php artisan test` setelah migrasi supaya angka itu terkonfirmasi.
