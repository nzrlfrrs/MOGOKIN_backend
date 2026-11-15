<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('verifications:auto-reject', function () {
    $count = \App\Models\Verification::autoRejectExpired();
    $this->info("Berhasil menolak otomatis {$count} pengajuan verifikasi yang melewati SLA 7 hari.");
})->purpose('Auto-reject verifikasi berkas mitra yang telah melewati batas SLA 7 hari');
