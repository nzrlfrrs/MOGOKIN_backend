<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Baris lama menyimpan string 'pending' di kolom berkas, bukan NULL.
     * approve() memakai empty(), dan empty('pending') === false, jadi baris
     * seperti itu masih lolos penjaga. Bersihkan sekali di sini.
     */
    public function up(): void
    {
        foreach (['id_card_photo', 'workshop_photo', 'business_permit', 'mechanic_certificate'] as $column) {
            DB::table('verifications')
                ->where($column, 'pending')
                ->update([$column => null]);
        }
    }

    public function down(): void
    {
        // Tidak bisa dikembalikan: nilai 'pending' adalah data rusak, bukan informasi.
    }
};
