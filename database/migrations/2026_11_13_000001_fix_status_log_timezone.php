<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sama seperti `payments.paid_at` (`2026_11_12_000001`): kolom ini bertipe
 * `timestamp with time zone` padahal PHP menulis jam UTC tanpa offset, jadi
 * PostgreSQL menafsirkannya sebagai +07 dan semua jam tercatat mundur 7 jam.
 *
 * Dampak nyata: aplikasi memakai `status_at` untuk menghitung progres
 * perjalanan montir dari `menuju_lokasi`, sehingga montir langsung tampak
 * tiba. Setelah migrasi, `status_at` seragam dengan kolom waktu lain.
 */
return new class extends Migration
{
    private array $columns = ['service_status_logs.status_at', 'verifications.verified_at'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->columns as $column) {
            [$table, $name] = explode('.', $column);
            DB::statement(
                "ALTER TABLE {$table} ALTER COLUMN {$name} TYPE timestamp(0) without time zone "
                . "USING ({$name} AT TIME ZONE 'Asia/Jakarta')"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->columns as $column) {
            [$table, $name] = explode('.', $column);
            DB::statement(
                "ALTER TABLE {$table} ALTER COLUMN {$name} TYPE timestamp(0) with time zone "
                . "USING ({$name} AT TIME ZONE 'UTC')"
            );
        }
    }
};
