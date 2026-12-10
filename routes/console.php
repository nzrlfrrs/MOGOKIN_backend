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

Artisan::command('commissions:generate {--month=}', function () {
    $month = $this->option('month') ?: null;
    $count = app(\App\Services\CommissionBillingService::class)->generateForMonth($month);
    $this->info("Berhasil merekap {$count} tagihan komisi bulanan mitra.");
})->purpose('Rekap tagihan komisi 10% bulanan mitra dari transaksi lunas');

Artisan::command('commissions:enforce-overdue', function () {
    $count = app(\App\Services\CommissionBillingService::class)->enforceOverdue();
    $this->info("Berhasil menandai {$count} tagihan menunggak dan menonaktifkan akun terkait.");
})->purpose('Tandai tagihan komisi lewat jatuh tempo sebagai overdue dan nonaktifkan akun mitra');

Artisan::command('mogokin:test-alert {--message=}', function () {
    $customMessage = $this->option('message');
    $result = app(\App\Services\OperationalAlertService::class)->sendTestAlert(
        is_string($customMessage) && trim($customMessage) !== '' ? trim($customMessage) : null
    );

    if (! $result['ok']) {
        $this->error('Gagal mengirim alert uji: ' . ($result['error'] ?? 'Kesalahan tidak diketahui.'));

        return 1;
    }

    $this->info(sprintf(
        'Alert uji terkirim ke %s (HTTP %d).',
        $result['target'],
        $result['status'] ?? 200
    ));

    return 0;
})->purpose('Kirim pesan uji ke webhook alert operasional (Discord/Telegram/Slack/HTTP)');
