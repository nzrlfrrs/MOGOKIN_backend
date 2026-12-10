<?php

namespace App\Jobs;

use App\Mail\OtpVerificationMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendOtpMailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 15];

    public int $timeout = 20;

    public function __construct(
        public string $code,
        public string $userName,
        public string $userEmail,
        public string $purpose = 'login',
        public int $ttlMinutes = 5,
    ) {}

    public function handle(): void
    {
        Mail::to($this->userEmail)->send(new OtpVerificationMail(
            $this->code,
            $this->userName,
            $this->userEmail,
            $this->purpose,
            $this->ttlMinutes
        ));
    }

    public function failed(\Throwable $e): void
    {
        Log::error("Gagal mengirim email OTP antrean ({$this->purpose}) untuk [{$this->userEmail}]: " . $e->getMessage());
    }
}
