<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->unique()->constrained('service_requests')->cascadeOnDelete();
            $table->string('payment_method', 20);
            $table->string('payment_status', 20)->default('pending');
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('platform_fee', 10, 2)->default(0);
            $table->decimal('mitra_earnings', 10, 2)->default(0);
            $table->timestampTz('paid_at')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (payment_method IN ('qris', 'transfer_bank', 'tunai'))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (payment_status IN ('pending', 'paid', 'failed'))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount >= 0)");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_platform_fee_check CHECK (platform_fee >= 0)");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_mitra_earnings_check CHECK (mitra_earnings >= 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
