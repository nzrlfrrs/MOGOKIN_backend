<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Rekening Pencairan Mitra (Poin 1)
            $table->string('bank_name', 50)->nullable()->after('workshop_address');
            $table->string('bank_account_number', 30)->nullable()->after('bank_name');
            $table->string('bank_account_holder', 100)->nullable()->after('bank_account_number');

            // Jam Operasional & Layanan Darurat 24 Jam (Poin 2)
            $table->json('operational_hours')->nullable()->after('bank_account_holder');
            $table->boolean('emergency_24h')->default(false)->after('operational_hours');

            // Deskripsi Profil Bengkel (Poin 3)
            $table->text('description')->nullable()->after('emergency_24h');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'bank_name',
                'bank_account_number',
                'bank_account_holder',
                'operational_hours',
                'emergency_24h',
                'description',
            ]);
        });
    }
};
