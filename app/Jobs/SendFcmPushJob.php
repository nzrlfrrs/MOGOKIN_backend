<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\FcmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendFcmPushJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [3, 10];

    public int $timeout = 15;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public int $userId,
        public string $title,
        public string $body,
        public array $data = [],
        public bool $dataOnly = false,
    ) {}

    public function handle(FcmService $fcmService): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        if ($this->dataOnly) {
            $fcmService->deliverNowDataOnlyToUser($user, $this->data);

            return;
        }

        $fcmService->deliverNowToUser($user, $this->title, $this->body, $this->data);
    }
}
