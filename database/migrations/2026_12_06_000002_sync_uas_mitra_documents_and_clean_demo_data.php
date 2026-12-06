<?php

use App\Services\UasMitraAssetSyncService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Lengkapi dokumen legalitas semua mitra (tanpa mengubah verification_status)
     * dan bersihkan avatar/data demo yang tidak pantas saat deploy UAS.
     */
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        app(UasMitraAssetSyncService::class)->syncAll();
    }

    public function down(): void
    {
        // Migrasi data idempoten tidak perlu rollback destruktif.
    }
};
