<?php
// MOGOKIN - Reset Riwayat Order Demo
// Mengosongkan data transaksi demo agar bersih untuk presentasi UTS

$backendDir = __DIR__ . '/..';
require $backendDir . '/vendor/autoload.php';
$app = require_once $backendDir . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

try {
    echo "==========================================\n";
    echo "  MOGOKIN - Reset Riwayat Order Demo\n";
    echo "==========================================\n";

    DB::statement('TRUNCATE TABLE reviews, payments, service_items, service_status_logs, service_requests RESTART IDENTITY CASCADE;');

    echo "[OK] Tabel reviews dikosongkan.\n";
    echo "[OK] Tabel payments dikosongkan.\n";
    echo "[OK] Tabel service_items dikosongkan.\n";
    echo "[OK] Tabel service_status_logs dikosongkan.\n";
    echo "[OK] Tabel service_requests dikosongkan (Urutan ID direset ke #1).\n\n";
    echo "SUKSES: Database siap untuk Live Demo dengan kondisi kosongan murni!\n";
    exit(0);
} catch (\Throwable $e) {
    echo "[ERROR] Gagal mereset order: " . $e->getMessage() . "\n";
    exit(1);
}
