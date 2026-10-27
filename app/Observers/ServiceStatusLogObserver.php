<?php

namespace App\Observers;

use App\Models\ServiceStatusLog;

class ServiceStatusLogObserver
{
    /**
     * Tangani event "created" pada model ServiceStatusLog.
     * Dipanggil dari satu titik untuk setiap transisi status.
     */
    public function created(ServiceStatusLog $serviceStatusLog): void
    {
        $serviceStatusLog->sendStatusNotification();
    }
}
