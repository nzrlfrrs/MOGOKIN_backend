@php
    use App\Http\Controllers\Admin\TransactionController;
    $logoFile = public_path('emails/logo_mogokin_red.png');
    $logoSrc = is_file($logoFile)
        ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoFile))
        : asset('emails/logo_mogokin_red.png');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Transaksi - MOGOKIN</title>
    <style>
        :root {
            --navy: #0B1B33;
            --navy-soft: #1E293B;
            --red: #E11D2E;
            --red-bg: #FEF2F2;
            --green: #15803D;
            --green-bg: #F0FDF4;
            --amber: #B45309;
            --amber-bg: #FFFBEB;
            --blue: #1D4ED8;
            --blue-bg: #EFF6FF;
            --slate-50: #F8FAFC;
            --slate-100: #F1F5F9;
            --slate-200: #E2E8F0;
            --slate-300: #CBD5E1;
            --slate-500: #64748B;
            --slate-600: #475569;
            --slate-700: #334155;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        body {
            margin: 0;
            padding: 0;
            background: #EEF2F7;
            color: var(--navy);
            font-family: 'Plus Jakarta Sans', 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
            font-size: 12px;
            line-height: 1.45;
        }

        /* Screen-only Top Toolbar */
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 20;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 12px 24px;
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(8px);
            border-bottom: 1px solid var(--slate-200);
        }

        .toolbar-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .toolbar-meta {
            font-size: 12px;
            color: var(--slate-600);
        }

        .toolbar-meta strong {
            color: var(--navy);
        }

        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .btn-back {
            background: #FFFFFF;
            color: var(--slate-700);
            border-color: var(--slate-300);
        }

        .btn-back:hover {
            background: var(--slate-50);
            color: var(--navy);
        }

        .btn-print {
            background: var(--navy);
            color: #FFFFFF;
        }

        .btn-print:hover {
            background: #162D4F;
        }

        /* A4 Landscape Paper Sheet */
        .sheet {
            max-width: 1180px;
            margin: 24px auto 40px;
            padding: 28px 28px;
            background: #FFFFFF;
            border: 1px solid var(--slate-200);
            border-radius: 12px;
            box-shadow: 0 12px 32px rgba(11, 27, 51, 0.08), 0 2px 6px rgba(11, 27, 51, 0.04);
        }

        /* Letterhead */
        .letterhead {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 24px;
            padding-bottom: 18px;
            border-bottom: 2px solid var(--navy);
            position: relative;
        }

        .letterhead::after {
            content: '';
            position: absolute;
            left: 0;
            bottom: -2px;
            width: 140px;
            height: 2px;
            background: var(--red);
        }

        .brand-block {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .brand-mark {
            width: 54px;
            height: 48px;
            border-radius: 11px;
            background: #FFFFFF;
            border: 1.5px solid var(--slate-200);
            padding: 6px 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .brand-logo {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }

        .brand-name {
            margin: 0;
            font-size: 20px;
            font-weight: 800;
            letter-spacing: 0.04em;
            color: var(--navy);
            line-height: 1.15;
        }

        .brand-name span {
            color: var(--red);
        }

        .brand-tagline {
            margin: 3px 0 0;
            font-size: 11.5px;
            color: var(--slate-600);
        }

        .brand-org {
            margin: 2px 0 0;
            font-size: 10.5px;
            color: var(--slate-500);
        }

        .doc-meta {
            text-align: right;
        }

        .doc-badge {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 999px;
            background: var(--slate-100);
            color: var(--navy);
            font-size: 9.5px;
            font-weight: 700;
            letter-spacing: 0.07em;
            text-transform: uppercase;
            margin-bottom: 6px;
        }

        .doc-title {
            margin: 0;
            font-size: 21px;
            font-weight: 800;
            color: var(--navy);
            letter-spacing: -0.01em;
        }

        .doc-details {
            margin-top: 6px;
            font-size: 11px;
            color: var(--slate-600);
            line-height: 1.55;
            font-variant-numeric: tabular-nums;
        }

        .doc-details strong {
            color: var(--navy);
        }

        /* Active Filter & Audit Strip */
        .meta-strip {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin: 16px 0 18px;
            padding: 10px 14px;
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            border-radius: 8px;
        }

        .filter-list {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }

        .filter-title {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--slate-500);
            margin-right: 4px;
        }

        .filter-chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 9px;
            border-radius: 6px;
            background: #FFFFFF;
            border: 1px solid var(--slate-200);
            font-size: 11px;
            color: var(--slate-700);
        }

        .filter-chip strong {
            color: var(--navy);
            font-weight: 700;
        }

        .audit-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 700;
        }

        .audit-pill--ok {
            background: var(--green-bg);
            color: var(--green);
            border: 1px solid #BBF7D0;
        }

        .audit-pill--warn {
            background: var(--red-bg);
            color: var(--red);
            border: 1px solid #FECACA;
        }

        /* KPI Summary Grid */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }

        .kpi-card {
            padding: 13px 14px;
            border: 1px solid var(--slate-200);
            border-radius: 9px;
            background: #FFFFFF;
            border-left-width: 3.5px;
        }

        .kpi-card--navy { border-left-color: var(--navy); }
        .kpi-card--red { border-left-color: var(--red); }
        .kpi-card--green { border-left-color: var(--green); }
        .kpi-card--slate { border-left-color: var(--slate-500); background: var(--slate-50); }

        .kpi-label {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--slate-500);
            margin-bottom: 5px;
        }

        .kpi-value {
            font-size: 17px;
            font-weight: 800;
            color: var(--navy);
            font-variant-numeric: tabular-nums;
            line-height: 1.2;
        }

        .kpi-card--red .kpi-value { color: var(--red); }
        .kpi-card--green .kpi-value { color: var(--green); }

        .kpi-sub {
            margin-top: 4px;
            font-size: 10.5px;
            color: var(--slate-500);
            font-variant-numeric: tabular-nums;
        }

        .breakdown-lines {
            display: flex;
            flex-direction: column;
            gap: 3px;
            margin-top: 2px;
            font-size: 10.5px;
            color: var(--slate-700);
            font-variant-numeric: tabular-nums;
        }

        .breakdown-row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
        }

        .breakdown-row strong {
            color: var(--navy);
        }

        /* Ledger Table */
        .table-wrap {
            border: 1px solid var(--slate-200);
            border-radius: 9px;
            overflow: hidden;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            display: table-header-group;
        }

        tfoot {
            display: table-row-group;
        }

        tr {
            break-inside: avoid;
        }

        th {
            padding: 8px 7px;
            background: var(--navy);
            color: #FFFFFF;
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            text-align: left;
            white-space: nowrap;
        }

        td {
            padding: 7px 7px;
            border-bottom: 1px solid var(--slate-200);
            font-size: 11px;
            color: var(--slate-700);
            vertical-align: middle;
        }

        tbody tr:nth-child(even) {
            background: var(--slate-50);
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .col-no {
            width: 34px;
            text-align: center;
            color: var(--slate-500);
            font-variant-numeric: tabular-nums;
        }

        .col-code {
            font-family: 'JetBrains Mono', 'Consolas', 'Courier New', monospace;
            font-size: 11px;
            font-weight: 700;
            color: var(--navy);
            white-space: nowrap;
        }

        .col-date {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
            color: var(--slate-600);
        }

        .col-strong {
            font-weight: 600;
            color: var(--navy);
        }

        .col-amount, th.col-amount {
            text-align: right;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .amt-total {
            font-weight: 700;
            color: var(--navy);
        }

        .amt-fee {
            font-weight: 600;
            color: var(--red);
        }

        .amt-mitra {
            font-weight: 600;
            color: var(--green);
        }

        /* Badges */
        .method-badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 5px;
            background: var(--slate-100);
            border: 1px solid var(--slate-200);
            color: var(--slate-700);
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-pill--paid {
            background: var(--green-bg);
            color: var(--green);
            border: 1px solid #BBF7D0;
        }

        .status-pill--pending {
            background: var(--amber-bg);
            color: var(--amber);
            border: 1px solid #FDE68A;
        }

        .status-pill--confirm {
            background: var(--blue-bg);
            color: var(--blue);
            border: 1px solid #BFDBFE;
        }

        .status-pill--failed {
            background: var(--red-bg);
            color: var(--red);
            border: 1px solid #FECACA;
        }

        /* Grand Total Footer Row */
        tfoot td {
            padding: 9px 7px;
            background: var(--slate-100);
            border-top: 2px solid var(--navy);
            border-bottom: none;
            font-weight: 800;
            color: var(--navy);
            font-size: 11.5px;
        }

        /* Report Footer & Sign-Off */
        .report-footer {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 24px;
            margin-top: 22px;
            padding-top: 14px;
            border-top: 1px dashed var(--slate-300);
        }

        .footer-notes {
            max-width: 68%;
            font-size: 10.5px;
            color: var(--slate-500);
            line-height: 1.55;
        }

        .footer-notes strong {
            color: var(--slate-700);
        }

        .sign-box {
            min-width: 210px;
            text-align: center;
            font-size: 10.5px;
            color: var(--slate-600);
        }

        .sign-line {
            margin: 28px 0 5px;
            border-bottom: 1px solid var(--slate-300);
        }

        .sign-name {
            font-weight: 700;
            color: var(--navy);
            font-size: 11px;
        }

        .empty-cell {
            text-align: center;
            padding: 28px 16px;
            color: var(--slate-500);
        }

        @media print {
            @page {
                size: A4 landscape;
                margin: 10mm;
            }

            body {
                background: #FFFFFF;
                font-size: 10px;
            }

            .no-print {
                display: none !important;
            }

            .sheet {
                max-width: none;
                margin: 0;
                padding: 0;
                border: none;
                border-radius: 0;
                box-shadow: none;
            }

            .summary-grid {
                gap: 8px;
                margin-bottom: 14px;
            }

            .kpi-card {
                padding: 9px 10px;
            }

            .kpi-value {
                font-size: 14px;
            }

            th {
                padding: 6px 7px;
                font-size: 9px;
            }

            td {
                padding: 5.5px 7px;
                font-size: 10px;
            }

            tfoot td {
                padding: 7px 7px;
                font-size: 10.5px;
            }

            .report-footer {
                margin-top: 14px;
                padding-top: 10px;
                break-inside: avoid;
            }
        }

        @media screen and (max-width: 900px) {
            .sheet {
                margin: 12px;
                padding: 18px;
            }

            .letterhead {
                flex-direction: column;
            }

            .doc-meta {
                text-align: left;
            }

            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .table-wrap {
                overflow-x: auto;
            }

            .report-footer {
                flex-direction: column;
                align-items: flex-start;
            }

            .footer-notes {
                max-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <div class="toolbar-left">
            <a href="/admin/transaksi" class="btn btn-back">
                <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M17 10a.75.75 0 01-.75.75H5.612l4.158 3.96a.75.75 0 11-1.04 1.08l-5.5-5.25a.75.75 0 010-1.08l5.5-5.25a.75.75 0 111.04 1.08L5.612 9.25H16.25A.75.75 0 0117 10z" clip-rule="evenodd" />
                </svg>
                Kembali ke Transaksi
            </a>
            <span class="toolbar-meta">
                Pratinjau Cetak A4 Landscape · <strong>{{ $reportNumber ?? 'RKP-MOGOKIN' }}</strong>
            </span>
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-print" onclick="window.print()">
                <svg width="15" height="15" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M5 2.75C5 1.784 5.784 1 6.75 1h6.5c.966 0 1.75.784 1.75 1.75v3.552c.377.046.752.097 1.126.153A2.212 2.212 0 0118 8.653v4.097A2.25 2.25 0 0115.75 15h-.241l.305 1.984A1.75 1.75 0 0114.084 19H5.915a1.75 1.75 0 01-1.73-2.016L4.492 15H4.25A2.25 2.25 0 012 12.75V8.653c0-1.082.775-2.034 1.874-2.198.374-.056.75-.107 1.127-.153L5 2.75zm8.5 3.397a41.533 41.533 0 00-7 0V2.75a.25.25 0 01.25-.25h6.5a.25.25 0 01.25.25v3.397zM6.608 12.5a.25.25 0 00-.247.212l-.693 4.5a.25.25 0 00.247.288h8.17a.25.25 0 00.246-.288l-.692-4.5a.25.25 0 00-.247-.212H6.608z" clip-rule="evenodd" />
                </svg>
                Cetak / Simpan PDF
            </button>
        </div>
    </div>

    <main class="sheet">
        <header class="letterhead">
            <div class="brand-block">
                <div class="brand-mark">
                    <img src="{{ $logoSrc }}" alt="Logo MOGOKIN" class="brand-logo">
                </div>
                <div>
                    <div class="brand-name" style="display:flex;align-items:center;gap:8px;">
                        MOGOKIN
                        <span style="background:var(--red);color:#FFFFFF;font-size:9.5px;font-weight:700;letter-spacing:0.06em;padding:2px 8px;border-radius:999px;line-height:1.3;">ADMIN</span>
                    </div>
                    <div class="brand-tagline">Platform Layanan Darurat Montir Panggilan</div>
                    <div class="brand-org">Unit Operasional &amp; Rekonsiliasi Finansial · PBL-202601-07 Polines</div>
                </div>
            </div>

            <div class="doc-meta">
                <div class="doc-badge">Rekonsiliasi Finansial 10% / 90%</div>
                <h1 class="doc-title">Laporan Transaksi</h1>
                <div class="doc-details">
                    <div>No. Dokumen: <strong>{{ $reportNumber ?? 'RKP-MOGOKIN' }}</strong></div>
                    <div>Dicetak: <strong>{{ $printedAtWib ?? now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' }}</strong> · {{ $totalTransaksi }} transaksi</div>
                    <div>Disiapkan oleh: <strong>{{ $printedBy ?? 'Admin MOGOKIN' }}</strong></div>
                </div>
            </div>
        </header>

        <section class="meta-strip">
            <div class="filter-list">
                <span class="filter-title">Filter Aktif:</span>
                @if(empty($activeFilterBadges))
                    <span class="filter-chip"><strong>Semua Transaksi</strong></span>
                @else
                    @foreach($activeFilterBadges as $badge)
                        <span class="filter-chip">
                            {{ $badge['label'] }}: <strong>{{ $badge['value'] }}</strong>
                        </span>
                    @endforeach
                @endif
            </div>

            @if(($anomalyCount ?? 0) > 0)
                <span class="audit-pill audit-pill--warn">
                    Peringatan Audit: {{ $anomalyCount }} anomali formula
                </span>
            @else
                <span class="audit-pill audit-pill--ok">
                    Rekonsiliasi Presisi · 0 Anomali
                </span>
            @endif
        </section>

        <section class="summary-grid">
            <div class="kpi-card kpi-card--navy">
                <div class="kpi-label">Total Nominal</div>
                <div class="kpi-value">Rp {{ number_format($totalNominal, 0, ',', '.') }}</div>
                <div class="kpi-sub">{{ $totalTransaksi }} transaksi terfilter</div>
            </div>

            <div class="kpi-card kpi-card--red">
                <div class="kpi-label">Komisi Platform 10%</div>
                <div class="kpi-value">Rp {{ number_format($totalPlatformFee, 0, ',', '.') }}</div>
                <div class="kpi-sub">Bagi hasil resmi platform</div>
            </div>

            <div class="kpi-card kpi-card--green">
                <div class="kpi-label">Pendapatan Mitra 90%</div>
                <div class="kpi-value">Rp {{ number_format($totalMitraEarnings, 0, ',', '.') }}</div>
                <div class="kpi-sub">Total hak bersih bengkel mitra</div>
            </div>

            <div class="kpi-card kpi-card--slate">
                <div class="kpi-label">Distribusi Status &amp; Metode</div>
                <div class="breakdown-lines">
                    <div class="breakdown-row">
                        <span>Lunas / Menunggu</span>
                        <strong>{{ $statusBreakdown['paid']['count'] ?? 0 }} / {{ $statusBreakdown['pending']['count'] ?? 0 }}</strong>
                    </div>
                    <div class="breakdown-row">
                        <span>QRIS · Transfer · Tunai</span>
                        <strong>{{ $methodBreakdown['qris']['count'] ?? 0 }} · {{ $methodBreakdown['transfer_bank']['count'] ?? 0 }} · {{ $methodBreakdown['tunai']['count'] ?? 0 }}</strong>
                    </div>
                </div>
            </div>
        </section>

        <section class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th class="col-no">No</th>
                        <th>Kode Order</th>
                        <th>Tanggal WIB</th>
                        <th>Pengendara</th>
                        <th>Bengkel Mitra</th>
                        <th>Metode</th>
                        <th>Status</th>
                        <th class="col-amount">Total Nominal</th>
                        <th class="col-amount">Komisi (10%)</th>
                        <th class="col-amount">Mitra (90%)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $index => $payment)
                        @php
                            $serviceRequest = $payment->serviceRequest;
                            $rider = $serviceRequest?->user;
                            $mitra = $serviceRequest?->mitra;
                            $methodLabel = TransactionController::formatPaymentMethodLabel($payment->payment_method);
                            $statusLabel = TransactionController::formatPaymentStatusLabel($payment->payment_status);
                            $statusClass = match ($payment->payment_status) {
                                'paid' => 'status-pill--paid',
                                'pending_confirmation' => 'status-pill--confirm',
                                'failed' => 'status-pill--failed',
                                default => 'status-pill--pending',
                            };
                        @endphp
                        <tr>
                            <td class="col-no">{{ $index + 1 }}</td>
                            <td class="col-code">{{ $serviceRequest?->service_code ?? '-' }}</td>
                            <td class="col-date">{{ $payment->created_at ? $payment->created_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') : '-' }}</td>
                            <td class="col-strong">{{ $rider?->name ?? '-' }}</td>
                            <td class="col-strong">{{ $mitra?->workshop_name ?: ($mitra?->name ?? '-') }}</td>
                            <td><span class="method-badge">{{ $methodLabel }}</span></td>
                            <td><span class="status-pill {{ $statusClass }}">{{ $statusLabel }}</span></td>
                            <td class="col-amount amt-total">Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</td>
                            <td class="col-amount amt-fee">Rp {{ number_format((float) $payment->platform_fee, 0, ',', '.') }}</td>
                            <td class="col-amount amt-mitra">Rp {{ number_format((float) $payment->mitra_earnings, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="empty-cell">Tidak ada transaksi yang cocok dengan filter yang diterapkan.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if($payments->isNotEmpty())
                    <tfoot>
                        <tr>
                            <td colspan="7">Total Keseluruhan ({{ $totalTransaksi }} transaksi)</td>
                            <td class="col-amount">Rp {{ number_format($totalNominal, 0, ',', '.') }}</td>
                            <td class="col-amount amt-fee">Rp {{ number_format($totalPlatformFee, 0, ',', '.') }}</td>
                            <td class="col-amount amt-mitra">Rp {{ number_format($totalMitraEarnings, 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </section>

        <footer class="report-footer">
            <div class="footer-notes">
                <div><strong>Catatan Rekonsiliasi:</strong> Pembagian pendapatan dihitung otomatis dengan rasio resmi 10% Komisi Platform MOGOKIN dan 90% Hak Bersih Mitra Bengkel.</div>
                <div>Seluruh waktu transaksi dicatat dalam zona waktu WIB (Asia/Jakarta). Dokumen ini dihasilkan secara otomatis oleh Dashboard Admin MOGOKIN dan sah digunakan untuk keperluan audit internal.</div>
            </div>
            <div class="sign-box">
                <div>Semarang, {{ now('Asia/Jakarta')->format('d/m/Y') }}</div>
                <div>Diverifikasi oleh,</div>
                <div class="sign-line"></div>
                <div class="sign-name">{{ $printedBy ?? 'Admin MOGOKIN' }}</div>
                <div>Administrator Sistem MOGOKIN</div>
            </div>
        </footer>
    </main>
</body>
</html>
