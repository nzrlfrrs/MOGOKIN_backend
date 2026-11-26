<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mitra_commission_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mitra_id')->constrained('users')->cascadeOnDelete();
            $table->string('period_month', 7)->index();
            $table->unsignedInteger('total_orders')->default(0);
            $table->decimal('total_revenue', 12, 2)->default(0);
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->date('due_date')->index();
            $table->string('status', 32)->default('unpaid')->index();
            $table->string('payment_proof', 255)->nullable();
            $table->timestamp('proof_uploaded_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->text('rejection_note')->nullable();
            $table->timestamps();

            $table->unique(['mitra_id', 'period_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_commission_invoices');
    }
};
