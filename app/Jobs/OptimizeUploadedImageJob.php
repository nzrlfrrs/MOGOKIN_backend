<?php

namespace App\Jobs;

use App\Services\ImageOptimizerService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class OptimizeUploadedImageJob implements ShouldQueue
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

    public int $timeout = 20;

    public function __construct(
        public string $disk,
        public string $relativePath,
    ) {}

    public function handle(ImageOptimizerService $optimizer): void
    {
        $optimizer->optimizeStoredImage($this->disk, $this->relativePath);
    }
}
