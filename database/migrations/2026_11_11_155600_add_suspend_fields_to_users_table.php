<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('suspend_reason')->nullable()->after('is_active');
            $table->string('suspended_by')->nullable()->after('suspend_reason');
            $table->timestamp('suspended_at')->nullable()->after('suspended_by');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['suspend_reason', 'suspended_by', 'suspended_at']);
        });
    }
};
