<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'notifications_read_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('notifications_read_at')->nullable()->after('fcm_token');
            });
        }

        if (! Schema::hasColumn('personal_access_tokens', 'fcm_token')) {
            Schema::table('personal_access_tokens', function (Blueprint $table) {
                $table->string('fcm_token', 255)->nullable()->after('abilities');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('personal_access_tokens', 'fcm_token')) {
            Schema::table('personal_access_tokens', function (Blueprint $table) {
                $table->dropColumn('fcm_token');
            });
        }

        if (Schema::hasColumn('users', 'notifications_read_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('notifications_read_at');
            });
        }
    }
};
