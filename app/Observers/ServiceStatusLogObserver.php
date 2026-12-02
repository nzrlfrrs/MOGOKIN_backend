<?php

namespace App\Observers;

use App\Models\ServiceStatusLog;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class ServiceStatusLogObserver implements ShouldHandleEventsAfterCommit
{
    public function created(ServiceStatusLog $serviceStatusLog): void
    {
        $serviceStatusLog->sendStatusNotification();
    }
}
