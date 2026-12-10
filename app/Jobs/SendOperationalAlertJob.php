<?php

namespace App\Jobs;

use App\Services\OperationalAlertService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendOperationalAlertJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    /**
     * @var list<int>
     */
    public array $backoff = [5];

    public int $timeout = 10;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $webhookUrl,
        public string $title,
        public array $context,
    ) {}

    public function handle(OperationalAlertService $alertService): void
    {
        $alertService->deliverWebhookNow($this->webhookUrl, $this->title, $this->context);
    }
}
