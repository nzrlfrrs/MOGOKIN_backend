<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('id_card_number', 50)->unique();
            $table->string('id_card_photo', 255);
            $table->string('workshop_photo', 255);
            $table->string('business_permit', 255)->nullable();
            $table->string('mechanic_certificate', 255)->nullable();
            $table->string('verification_status', 20)->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE verifications ADD CONSTRAINT verifications_status_check CHECK (verification_status IN ('pending', 'approved', 'rejected'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('verifications');
    }
};
