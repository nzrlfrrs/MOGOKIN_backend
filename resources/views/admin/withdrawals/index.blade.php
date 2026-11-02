@extends('admin.layouts.app')

@section('title', 'Penarikan Saldo Mitra')
@section('page_title', 'Penarikan Saldo Mitra')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">
    <!-- Filter Status -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
        <form action="{{ route('admin.penarikan.index') }}" method="GET" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;">
            <div>
                <label for="status" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Status Penarikan</label>
                <select id="status" name="status" style="padding: 8px 12px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit; background: white;">
                    <option value="">Semua Status</option>
                    <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Menunggu</option>
                    <option value="processing" {{ $status === 'processing' ? 'selected' : '' }}>Diproses</option>
                    <option value="paid" {{ $status === 'paid' ? 'selected' : '' }}>Sudah Ditransfer</option>
                    <option value="rejected" {{ $status === 'rejected' ? 'selected' : '' }}>Ditolak</option>
                </select>
            </div>

            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-navy" style="padding: 8px 16px;">Terapkan</button>
                @if($status)
                    <a href="{{ route('admin.penarikan.index') }}" class="btn btn-outline" style="padding: 8px 12px;">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <!-- Ringkasan -->
    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px;">
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; letter-spacing: 0.04em;">Menunggu Diproses</div>
            <div style="font-size: 22px; font-weight: 800; color: var(--color-brand-red); margin-top: 6px;">
                {{ $summary['pending_count'] }} <span style="font-size: 14px; font-weight: 500; color: var(--color-neutral-500);">permintaan</span>
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Belum ditindaklanjuti</div>
        </div>

        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; letter-spacing: 0.04em;">Total Nominal Menunggu</div>
            <div style="font-size: 22px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">
                Rp {{ number_format($summary['pending_total'], 0, ',', '.') }}
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Dana yang masih ditahan sistem</div>
        </div>
    </div>

    <!-- Tabel Permintaan Penarikan -->
    <div class="admin-table-container">
        <table class="admin-table">
            <thead>
                <tr>
                    <th style="white-space: nowrap;">Tanggal</th>
                    <th style="min-width: 180px;">Mitra</th>
                    <th style="min-width: 200px;">Rekening Tujuan</th>
                    <th style="white-space: nowrap; text-align: right;">Nominal</th>
                    <th style="white-space: nowrap;">Status</th>
                    <th style="min-width: 180px;">Catatan</th>
                    <th style="white-space: nowrap; text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($withdrawals as $w)
                    <tr>
                        <td style="white-space: nowrap;">
                            <div style="font-weight: 500; color: var(--color-neutral-700);">{{ $w->created_at->format('d/m/Y') }}</div>
                            <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $w->created_at->format('H:i') }} WIB</div>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: var(--color-navy);">{{ $w->user->workshop_name ?? ($w->user->name ?? '-') }}</div>
                            <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $w->user->name ?? '-' }}</div>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: var(--color-navy);">{{ $w->bank_name }}</div>
                            <div style="font-size: 11px; color: var(--color-neutral-500); font-family: monospace;">{{ $w->bank_account_number }}</div>
                            <div style="font-size: 11px; color: var(--color-neutral-500);">a.n. {{ $w->bank_account_holder }}</div>
                        </td>
                        <td style="white-space: nowrap; text-align: right; font-weight: 700; color: var(--color-navy);">
                            Rp {{ number_format($w->amount, 0, ',', '.') }}
                        </td>
                        <td style="white-space: nowrap;">
                            @if($w->status === 'paid')
                                <span class="badge badge-success">Sudah Ditransfer</span>
                            @elseif($w->status === 'processing')
                                <span class="badge badge-warning">Diproses</span>
                            @elseif($w->status === 'rejected')
                                <span class="badge badge-danger">Ditolak</span>
                            @else
                                <span class="badge badge-warning">Menunggu</span>
                            @endif
                            @if($w->processed_at)
                                <div style="font-size: 10px; color: var(--color-neutral-500); margin-top: 4px;">
                                    {{ $w->processed_at->format('d/m/Y H:i') }} WIB
                                </div>
                            @endif
                        </td>
                        <td style="font-size: 12px; color: var(--color-neutral-700);">
                            {{ $w->note ?: '—' }}
                        </td>
                        <td style="white-space: nowrap; text-align: right;">
                            @if(in_array($w->status, ['pending', 'processing']))
                                <div style="display: inline-flex; gap: 6px;">
                                    <form action="{{ route('admin.penarikan.approve', $w->id) }}" method="POST" onsubmit="return confirm('Tandai penarikan ini sudah ditransfer ke rekening mitra?');">
                                        @csrf
                                        <button type="submit" class="btn btn-navy" style="padding: 5px 12px; font-size: 11px;">Setujui</button>
                                    </form>
                                    <button type="button" onclick="document.getElementById('reject-modal-{{ $w->id }}').style.display='flex'" class="btn btn-danger" style="padding: 5px 12px; font-size: 11px;">Tolak</button>
                                </div>
                            @else
                                <span style="font-size: 11px; color: var(--color-neutral-500);">Selesai</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 48px 20px; color: var(--color-neutral-500);">
                            <div style="font-size: 14px; font-weight: 600; margin-bottom: 4px; color: var(--color-neutral-700);">Tidak ada permintaan penarikan</div>
                            <div style="font-size: 12px;">Permintaan penarikan dari mitra akan muncul di sini.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 8px;">
        <div style="font-size: 13px; color: var(--color-neutral-500); font-weight: 500;">
            Menampilkan <strong style="color: var(--color-neutral-700);">{{ $withdrawals->firstItem() ?? 0 }}</strong> - <strong style="color: var(--color-neutral-700);">{{ $withdrawals->lastItem() ?? 0 }}</strong> dari <strong style="color: var(--color-navy);">{{ $withdrawals->total() }}</strong> permintaan
        </div>
        <div>
            {{ $withdrawals->links('admin.layouts.pagination') }}
        </div>
    </div>
</div>

<!-- Modal Penolakan -->
@foreach($withdrawals as $w)
    @if(in_array($w->status, ['pending', 'processing']))
        <div id="reject-modal-{{ $w->id }}" style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background-color: rgba(11, 27, 51, 0.6); z-index: 100; align-items: center; justify-content: center;">
            <div style="background: var(--color-neutral-0); border-radius: 16px; padding: 28px; width: 100%; max-width: 480px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                    <h3 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin: 0;">Tolak Penarikan Saldo</h3>
                    <button type="button" onclick="document.getElementById('reject-modal-{{ $w->id }}').style.display='none'" style="background: none; border: none; font-size: 20px; cursor: pointer; color: var(--color-neutral-500);">&times;</button>
                </div>
                <form action="{{ route('admin.penarikan.reject', $w->id) }}" method="POST">
                    @csrf
                    <p style="font-size: 13px; color: var(--color-neutral-600); margin-top: 0;">
                        Penarikan <strong>Rp {{ number_format($w->amount, 0, ',', '.') }}</strong> oleh
                        <strong>{{ $w->user->workshop_name ?? ($w->user->name ?? '-') }}</strong> akan ditolak.
                        Nominal akan kembali tersedia pada saldo mitra.
                    </p>
                    <label for="note-{{ $w->id }}" style="display: block; font-size: 13px; font-weight: 600; color: var(--color-neutral-700); margin-bottom: 8px;">
                        Alasan Penolakan <span style="color: var(--color-brand-red);">*</span>
                    </label>
                    <textarea id="note-{{ $w->id }}" name="note" rows="4" required minlength="5" placeholder="Contoh: Rekening tujuan tidak valid atau atas nama pihak lain." style="width: 100%; border: 1px solid var(--color-neutral-200); border-radius: 10px; padding: 12px; font-size: 13px; font-family: inherit; outline: none;"></textarea>
                    <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px;">
                        <button type="button" onclick="document.getElementById('reject-modal-{{ $w->id }}').style.display='none'" class="btn btn-outline">Batal</button>
                        <button type="submit" class="btn btn-danger">Tolak Penarikan</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endforeach
@endsection
