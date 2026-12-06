<?php

namespace App\Console\Commands;

use App\Services\UasMitraAssetSyncService;
use Illuminate\Console\Command;

class SyncUasMitraAssetsCommand extends Command
{
    protected $signature = 'mogokin:sync-uas-assets';

    protected $description = 'Sinkronisasi 4 dokumen legalitas seluruh mitra, diversifikasi avatar duplikat/kosong, dan pembersihan data demo UAS.';

    public function handle(UasMitraAssetSyncService $service): int
    {
        $stats = $service->syncAll();

        $this->info(sprintf(
            'Sinkronisasi aset UAS selesai: %d mitra disinkronkan, %d avatar diperbarui, %d order dibersihkan, %d status log dirapikan.',
            $stats['mitras_synced'],
            $stats['avatars_updated'],
            $stats['orders_cleaned'],
            $stats['logs_cleaned']
        ));

        return self::SUCCESS;
    }
}
