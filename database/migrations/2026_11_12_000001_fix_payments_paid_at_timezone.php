<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `payments.paid_at` dulu bertipe `timestamp with time zone`, berbeda dari
 * kolom waktu lain yang `timestamp without time zone`. Karena PHP menulis
 * waktu UTC tanpa offset, PostgreSQL menafsirkannya memakai zona sesi
 * (+07) sehingga jam pembayaran tampil mundur 7 jam di aplikasi.
 *
 * Migrasi ini menyeragamkan tipe kolom sekaligus membetulkan data lama:
 * `AT TIME ZONE 'Asia/Jakarta'` mengubah instan tersimpan kembali menjadi
 * jam dinding UTC yang seharusnya ditulis sejak awal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            "ALTER TABLE payments ALTER COLUMN paid_at TYPE timestamp(0) without time zone "
            . "USING (paid_at AT TIME ZONE 'Asia/Jakarta')"
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            "ALTER TABLE payments ALTER COLUMN paid_at TYPE timestamp(0) with time zone "
            . "USING (paid_at AT TIME ZONE 'UTC')"
        );
    }
};
