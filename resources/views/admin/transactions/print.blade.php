<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Transaksi - MOGOKIN</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 32px;
            color: #0B1B33;
            font: 12px Arial, sans-serif;
        }
        h1 { margin: 0 0 6px; font-size: 22px; }
        .subtitle { margin-bottom: 20px; color: #475569; }
        .actions { display: flex; justify-content: flex-end; margin-bottom: 16px; }
        button { padding: 8px 14px; cursor: pointer; }
        .summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }
        .summary-card { padding: 12px; border: 1px solid #CBD5E1; border-radius: 6px; }
        .summary-label { margin-bottom: 6px; color: #475569; font-size: 10px; text-transform: uppercase; }
        .summary-value { font-size: 16px; font-weight: bold; }
        .filters { margin-bottom: 14px; color: #475569; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 7px 8px; border: 1px solid #CBD5E1; text-align: left; }
        th { background: #F1F5F9; }
        td.amount, th.amount { text-align: right; white-space: nowrap; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        @media print {
            @page { size: landscape; margin: 12mm; }
            body { padding: 0; font-size: 10px; }
            .actions { display: none; }
            .summary { gap: 8px; }
            .summary-card { padding: 8px; }
            th, td { padding: 5px 6px; }
        }
        @media screen and (max-width: 700px) {
            body { padding: 16px; }
            .summary { grid-template-columns: 1fr; }
            .table-wrap { overflow-x: auto; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <h1>Laporan Transaksi</h1>
    <div class="subtitle">
        MOGOKIN · Dicetak {{ now('Asia/Jakarta')->format('d/m/Y H:i') }} WIB · {{ $totalTransaksi }} transaksi
    </div>

    <div class="filters">
        Filter aktif:
        @php
            $activeFilters = collect(request()->only(['status', 'method', 'mitra_id', 'start_date', 'end_date', 'search']))
                ->filter(fn ($value) => is_scalar($value) && filled($value));
        @endphp
        @if($activeFilters->isEmpty())
            Semua transaksi
        @else
            {{ $activeFilters->map(fn ($value, $key) => "{$key}: {$value}")->implode(' · ') }}
        @endif
    </div>

    <div class="summary">
        <div class="summary-card">
            <div class="summary-label">Total Nominal</div>
            <div class="summary-value">Rp {{ number_format($totalNominal, 0, ',', '.') }}</div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Platform 10%</div>
            <div class="summary-value">Rp {{ number_format($totalPlatformFee, 0, ',', '.') }}</div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Mitra 90%</div>
            <div class="summary-value">Rp {{ number_format($totalMitraEarnings, 0, ',', '.') }}</div>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Kode Order</th>
                    <th>Tanggal WIB</th>
                    <th>Pengendara</th>
                    <th>Bengkel Mitra</th>
                    <th>Metode</th>
                    <th>Status</th>
                    <th class="amount">Total Nominal</th>
                    <th class="amount">Komisi Platform (10%)</th>
                    <th class="amount">Pendapatan Mitra (90%)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payments as $payment)
                    @php
                        $serviceRequest = $payment->serviceRequest;
                        $rider = $serviceRequest?->user;
                        $mitra = $serviceRequest?->mitra;
                    @endphp
                    <tr>
                        <td>{{ $serviceRequest?->service_code ?? '-' }}</td>
                        <td>{{ $payment->created_at ? $payment->created_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') : '-' }}</td>
                        <td>{{ $rider?->name ?? '-' }}</td>
                        <td>{{ $mitra?->workshop_name ?: ($mitra?->name ?? '-') }}</td>
                        <td>{{ $payment->payment_method }}</td>
                        <td>
                            @switch($payment->payment_status)
                                @case('paid')
                                    Lunas
                                    @break
                                @case('pending_confirmation')
                                    Menunggu Konfirmasi
                                    @break
                                @case('failed')
                                    Gagal
                                    @break
                                @default
                                    Menunggu
                            @endswitch
                        </td>
                        <td class="amount">Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</td>
                        <td class="amount">Rp {{ number_format((float) $payment->platform_fee, 0, ',', '.') }}</td>
                        <td class="amount">Rp {{ number_format((float) $payment->mitra_earnings, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" style="text-align: center;">Tidak ada transaksi yang cocok dengan filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
