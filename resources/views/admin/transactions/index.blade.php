@extends('admin.layouts.app')

@section('title', 'Transaksi & Rekonsiliasi Finansial')
@section('page_title', 'Rekonsiliasi Transaksi')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">
    <!-- Top Filter Form -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
        <form action="{{ route('admin.transaksi.index') }}" method="GET" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;">
            <!-- Rentang Tanggal Mulai -->
            <div>
                <label for="start_date" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Dari Tanggal</label>
                <input type="date" id="start_date" name="start_date" value="{{ $startDate }}" style="padding: 8px 12px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit;">
            </div>

            <!-- Rentang Tanggal Selesai -->
            <div>
                <label for="end_date" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Sampai Tanggal</label>
                <input type="date" id="end_date" name="end_date" value="{{ $endDate }}" style="padding: 8px 12px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit;">
            </div>

            <!-- Status Pembayaran -->
            <div>
                <label for="status" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Status Bayar</label>
                <select id="status" name="status" style="padding: 8px 12px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit; background: white;">
                    <option value="">Semua Status</option>
                    <option value="paid" {{ $status === 'paid' ? 'selected' : '' }}>Lunas</option>
                    <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Menunggu</option>
                    <option value="failed" {{ $status === 'failed' ? 'selected' : '' }}>Gagal</option>
                </select>
            </div>

            <!-- Metode Pembayaran -->
            <div>
                <label for="method" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Metode</label>
                <select id="method" name="method" style="padding: 8px 12px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit; background: white;">
                    <option value="">Semua Metode</option>
                    <option value="qris" {{ $method === 'qris' ? 'selected' : '' }}>QRIS</option>
                    <option value="transfer_bank" {{ $method === 'transfer_bank' ? 'selected' : '' }}>Transfer Bank</option>
                    <option value="tunai" {{ $method === 'tunai' ? 'selected' : '' }}>Tunai</option>
                </select>
            </div>

            <!-- Filter Bengkel Mitra -->
            <div>
                <label for="mitra_id" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Bengkel Mitra</label>
                <select id="mitra_id" name="mitra_id" style="padding: 8px 12px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit; background: white; max-width: 220px;">
                    <option value="">Semua Bengkel</option>
                    @foreach($mitras as $m)
                        <option value="{{ $m->id }}" {{ (string)$mitraId === (string)$m->id ? 'selected' : '' }}>
                            {{ $m->workshop_name ?: $m->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Pencarian Kata Kunci -->
            <div style="flex-grow: 1; min-width: 200px;">
                <label for="search" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Pencarian</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Kode order / pengendara / mitra..." style="width: 100%; padding: 8px 12px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit;">
            </div>

            <!-- Tombol Filter -->
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-navy" style="padding: 8px 16px;">Terapkan</button>
                <a href="{{ route('admin.transaksi.export-csv', request()->query()) }}" class="btn btn-outline" style="padding: 8px 12px;" target="_blank" rel="noopener">Export CSV</a>
                <a href="{{ route('admin.transaksi.print', request()->query()) }}" class="btn btn-outline" style="padding: 8px 12px;" target="_blank" rel="noopener">Cetak / PDF</a>
                @if($status || $method || $mitraId || $startDate || $endDate || $search)
                    <a href="{{ route('admin.transaksi.index') }}" class="btn btn-outline" style="padding: 8px 12px;">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <!-- Baris Ringkasan Rekonsiliasi (Summary Row) -->
    @if(isset($anomalyCount) && $anomalyCount > 0)
        <div style="background-color: #FEF2F2; border: 1px solid #FECACA; color: #991B1B; padding: 12px 18px; border-radius: 12px; font-size: 13px; display: flex; align-items: center; gap: 10px;">
            <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
            </svg>
            <div>
                <strong>Peringatan Rekonsiliasi:</strong> Ditemukan <strong>{{ $anomalyCount }} transaksi dengan anomali formula</strong> (selisih perhitungan komisi platform 10% atau pendapatan mitra 90%). Baris yang mengalami selisih ditandai pada tabel.
            </div>
        </div>
    @endif

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
        <!-- Total Nominal -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; letter-spacing: 0.04em;">Total Transaksi Terfilter</div>
            <div style="font-size: 22px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">
                Rp {{ number_format($totalNominal, 0, ',', '.') }}
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">{{ $totalTransaksi }} transaksi ditemukan</div>
        </div>

        <!-- Total Komisi Platform (10%) -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-brand-red); text-transform: uppercase; letter-spacing: 0.04em;">Total Komisi Platform (10%)</div>
            <div style="font-size: 22px; font-weight: 800; color: var(--color-brand-red); margin-top: 6px;">
                Rp {{ number_format($totalPlatformFee, 0, ',', '.') }}
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Bagi hasil resmi platform</div>
        </div>

        <!-- Total Pendapatan Mitra (90%) -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-green); text-transform: uppercase; letter-spacing: 0.04em;">Total Hak Mitra (90%)</div>
            <div style="font-size: 22px; font-weight: 800; color: var(--color-green); margin-top: 6px;">
                Rp {{ number_format($totalMitraEarnings, 0, ',', '.') }}
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Total hak bengkel mitra</div>
        </div>

        <!-- Jumlah Transaksi -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-blue); text-transform: uppercase; letter-spacing: 0.04em;">Jumlah Order Lolos Filter</div>
            <div style="font-size: 22px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">
                {{ $totalTransaksi }} <span style="font-size: 14px; font-weight: 500; color: var(--color-neutral-500);">Order</span>
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Rekonsiliasi presisi riil</div>
        </div>
    </div>

    <!-- Tabel Data Transaksi -->
    <div class="admin-table-container">
        <table class="admin-table">
            <thead>
                <tr>
                    <th style="white-space: nowrap;">Kode Order</th>
                    <th style="white-space: nowrap;">Tanggal</th>
                    <th style="min-width: 150px;">Pengendara</th>
                    <th style="min-width: 160px;">Mitra Bengkel</th>
                    <th style="white-space: nowrap; text-align: right;">Nominal</th>
                    <th style="white-space: nowrap; text-align: right;">Komisi (10%)</th>
                    <th style="white-space: nowrap; text-align: right;">Mitra (90%)</th>
                    <th style="white-space: nowrap;">Metode</th>
                    <th style="white-space: nowrap;">Status</th>
                    <th style="white-space: nowrap; text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payments as $p)
                    @php
                        // Deteksi anomali formula bila ada ketidakkonsistenan bagi hasil di tabel payments
                        $expectedFee = round($p->amount * 0.10, 2);
                        $expectedEarnings = round($p->amount - $expectedFee, 2);
                        $isAnomaly = (abs($p->platform_fee - $expectedFee) > 0.01) || (abs($p->mitra_earnings - $expectedEarnings) > 0.01);
                    @endphp
                    <tr style="{{ $isAnomaly ? 'background-color: #FEF2F2;' : '' }}">
                        <td style="white-space: nowrap;">
                            <a href="{{ route('admin.orders.show', $p->service_request_id) }}" style="font-family: monospace; font-size: 13px; font-weight: 700; color: var(--color-navy); text-decoration: none;">
                                {{ $p->serviceRequest->service_code ?? '-' }}
                            </a>
                        </td>
                        <td style="white-space: nowrap;">
                            <div style="font-weight: 500; color: var(--color-neutral-700);">{{ $p->created_at->format('d/m/Y') }}</div>
                            <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $p->created_at->format('H:i') }} WIB</div>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: var(--color-navy);">{{ $p->serviceRequest->user->name ?? '-' }}</div>
                            <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $p->serviceRequest->user->phone ?? '-' }}</div>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: var(--color-navy);">{{ $p->serviceRequest->mitra->workshop_name ?? ($p->serviceRequest->mitra->name ?? '-') }}</div>
                            <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $p->serviceRequest->mitra->name ?? '-' }}</div>
                        </td>
                        <td style="white-space: nowrap; text-align: right; font-weight: 700; color: var(--color-navy);">
                            Rp {{ number_format($p->amount, 0, ',', '.') }}
                        </td>
                        <td style="white-space: nowrap; text-align: right; font-weight: 600; color: var(--color-brand-red);">
                            Rp {{ number_format($p->platform_fee, 0, ',', '.') }}
                        </td>
                        <td style="white-space: nowrap; text-align: right; font-weight: 600; color: var(--color-green);">
                            Rp {{ number_format($p->mitra_earnings, 0, ',', '.') }}
                        </td>
                        <td style="white-space: nowrap;">
                            <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; background: var(--color-neutral-100); padding: 3px 8px; border-radius: 6px; color: var(--color-neutral-700);">
                                {{ $p->payment_method }}
                            </span>
                        </td>
                        <td style="white-space: nowrap;">
                            @if($p->payment_status === 'paid')
                                <span class="badge badge-success">Lunas</span>
                            @elseif($p->payment_status === 'failed')
                                <span class="badge badge-danger">Gagal</span>
                            @else
                                <span class="badge badge-warning">Menunggu</span>
                            @endif

                            @if($isAnomaly)
                                <div style="margin-top: 4px;">
                                    <span class="badge badge-danger" style="font-size: 10px; padding: 2px 6px;" title="Selisih anomali formula terdeteksi">Anomali Formula</span>
                                </div>
                            @endif
                        </td>
                        <td style="white-space: nowrap; text-align: right;">
                            <a href="{{ route('admin.orders.show', $p->service_request_id) }}" class="btn btn-outline" style="padding: 5px 10px; font-size: 11px;" title="Lihat Rincian Order">
                                Detail
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" style="text-align: center; padding: 48px 20px; color: var(--color-neutral-500);">
                            <div style="font-size: 14px; font-weight: 600; margin-bottom: 4px; color: var(--color-neutral-700);">Tidak ada transaksi yang cocok</div>
                            <div style="font-size: 12px;">Coba ubah rentang tanggal atau status filter di atas.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 8px;">
        <div style="font-size: 13px; color: var(--color-neutral-500); font-weight: 500;">
            Menampilkan <strong style="color: var(--color-neutral-700);">{{ $payments->firstItem() ?? 0 }}</strong> - <strong style="color: var(--color-neutral-700);">{{ $payments->lastItem() ?? 0 }}</strong> dari <strong style="color: var(--color-navy);">{{ $payments->total() }}</strong> data transaksi
        </div>
        <div>
            {{ $payments->links('admin.layouts.pagination') }}
        </div>
    </div>
</div>
@endsection
