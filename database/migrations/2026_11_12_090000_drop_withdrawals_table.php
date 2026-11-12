<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MOGOKIN tidak memakai dompet internal maupun penarikan saldo: bagi hasil
 * mitra 90% langsung tercatat per transaksi di tabel `payments`. Tabel
 * `withdrawals` beserta fitur turunannya dihapus agar skema selaras dengan
 * model bisnis yang berlaku (AGENTS.md 4.1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('withdrawals');
    }

    /**
     * Struktur lama dikembalikan apa adanya bila migrasi dibatalkan.
     */
    public function down(): void
    {
        if (Schema::hasTable('withdrawals')) {
            return;
        }

        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status')->default('pending');
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_holder')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }
};
