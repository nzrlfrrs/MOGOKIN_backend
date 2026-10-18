<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->string('status', 30);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('status_at');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_status_logs ADD CONSTRAINT service_status_logs_status_check CHECK (status IN ('mencari_montir', 'diterima', 'menuju_lokasi', 'tiba', 'inspeksi', 'menunggu_pembayaran', 'selesai', 'dibatalkan'))");
            DB::statement("CREATE UNIQUE INDEX service_status_logs_active_unique ON service_status_logs (service_request_id) WHERE is_active");
        } else {
            DB::statement("CREATE UNIQUE INDEX service_status_logs_active_unique ON service_status_logs (service_request_id) WHERE is_active = 1");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_status_logs');
    }
};
