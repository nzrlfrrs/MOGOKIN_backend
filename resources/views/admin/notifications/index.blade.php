@extends('admin.layouts.app')

@section('title', 'Pusat Notifikasi')
@section('page_title', 'Pusat Notifikasi — Alur M4')

@php
    $statusLabels = [
        'mencari_montir' => 'Mencari Montir',
        'diterima' => 'Pesanan Diterima',
        'menuju_lokasi' => 'Montir Menuju Lokasi',
        'tiba' => 'Montir Tiba',
        'inspeksi' => 'Pemeriksaan',
        'menunggu_pembayaran' => 'Menunggu Pembayaran',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
    ];
@endphp

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">
    <!-- Filter -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
        <form action="{{ route('admin.notifikasi.index') }}" method="GET" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;">
            <div>
                <label for="status" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Status Notifikasi</label>
                <select id="status" name="status" style="padding: 8px 12px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit; background: white;">
                    <option value="">Semua Status</option>
                    @foreach($statusLabels as $key => $label)
                        <option value="{{ $key }}" {{ $status === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" style="padding: 9px 18px; border-radius: 10px; border: 1px solid var(--color-accent); color: var(--color-accent); font-size: 13px; font-weight: 700; background: transparent; cursor: pointer; font-family: inherit;">Terapkan</button>
        </form>
    </div>

    <!-- Rekap -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
        <h3 style="margin: 0 0 14px; font-size: 14px; font-weight: 700;">Rekap Notifikasi per Status</h3>
        @if($rekap->isEmpty())
            <p style="font-size: 13px; color: var(--color-neutral-500); margin: 0;">Belum ada notifikasi tercatat.</p>
        @else
            <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                @foreach($rekap as $key => $total)
                    <span style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; background: var(--color-neutral-100); font-size: 12px; font-weight: 700;">
                        {{ $statusLabels[$key] ?? $key }} <span style="color: var(--color-neutral-500);">{{ $total }}</span>
                    </span>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Tabel Riwayat -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
        <h3 style="margin: 0 0 14px; font-size: 14px; font-weight: 700;">Riwayat Notifikasi</h3>
        @if($logs->isEmpty())
            <p style="font-size: 13px; color: var(--color-neutral-500); margin: 0;">Tidak ada notifikasi untuk filter ini.</p>
        @else
            <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                <thead>
                    <tr style="text-align: left; color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; border-bottom: 1px solid var(--color-neutral-200);">
                        <th style="padding: 8px 10px;">Waktu</th>
                        <th style="padding: 8px 10px;">Kode Order</th>
                        <th style="padding: 8px 10px;">Status</th>
                        <th style="padding: 8px 10px;">Kepada</th>
                        <th style="padding: 8px 10px;">Bengkel</th>
                        <th style="padding: 8px 10px;">Aktif</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($logs as $log)
                        @php($order = $log->serviceRequest)
                        <tr style="border-bottom: 1px solid var(--color-neutral-100);">
                            <td style="padding: 10px; white-space: nowrap; color: var(--color-neutral-600);">{{ $log->status_at?->format('d M H:i') }}</td>
                            <td style="padding: 10px; font-weight: 700; font-family: monospace;">{{ $order?->service_code ?? '-' }}</td>
                            <td style="padding: 10px;">
                                <span style="padding: 3px 9px; border-radius: 999px; background: var(--color-neutral-100); font-size: 11px; font-weight: 700;">{{ $statusLabels[$log->status] ?? $log->status }}</span>
                            </td>
                            <td style="padding: 10px; color: var(--color-neutral-600);">{{ $order?->user?->name ?? '-' }}</td>
                            <td style="padding: 10px; color: var(--color-neutral-600);">{{ $order?->mitra?->workshop_name ?? $order?->mitra?->name ?? '-' }}</td>
                            <td style="padding: 10px;">
                                <span style="font-size: 11px; font-weight: 700; color: {{ $log->is_active ? 'var(--color-success)' : 'var(--color-neutral-400)' }}">{{ $log->is_active ? 'Ya' : 'Sejarah' }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
@endsection
