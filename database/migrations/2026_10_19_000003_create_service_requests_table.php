<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_requests', function (Blueprint $table) {
            $table->id();
            $table->string('service_code', 50)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('mitra_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->string('problem_type', 20);
            $table->text('problem_description')->nullable();
            $table->string('problem_photo', 255)->nullable();
            $table->text('diagnosis')->nullable();
            $table->string('inspection_photo', 255)->nullable();
            $table->text('pickup_address');
            $table->decimal('pickup_latitude', 10, 8);
            $table->decimal('pickup_longitude', 11, 8);
            $table->decimal('call_fee', 10, 2)->default(0);
            $table->decimal('service_fee', 10, 2)->default(0);
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_problem_type_check CHECK (problem_type IN ('ban_bocor', 'aki_mati', 'mesin_mogok', 'overheat', 'lainnya'))");
            DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_call_fee_check CHECK (call_fee >= 0)");
            DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_service_fee_check CHECK (service_fee >= 0)");
            DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_total_amount_check CHECK (total_amount >= 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_requests');
    }
};
