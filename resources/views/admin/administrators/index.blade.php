@extends('admin.layouts.app')

@section('title', 'Data Administrator - Admin MOGOKIN')
@section('page_title', 'Manajemen Administrator')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">

    <!-- 1. Statistik Singkat Admin -->
    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; max-width: 720px;">
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: #047857; text-transform: uppercase; letter-spacing: 0.04em;">Total Administrator</div>
            <div style="font-size: 24px; font-weight: 800; color: #047857; margin-top: 6px;">{{ number_format($totalAdmin ?? 0) }}</div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Staf internal pengelola sistem</div>
        </div>
    </div>

    <!-- 2. Filter & Pencarian -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
        <form action="{{ route('admin.administrators.index') }}" method="GET" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;">
            <div style="flex: 1; min-width: 240px;">
                <label for="search" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Pencarian Administrator</label>
                <input type="text" id="search" name="search" value="{{ $search ?? '' }}" placeholder="Cari nama, email, no HP..." style="width: 100%; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit;">
            </div>
            <div style="display: flex; gap: 8px;">
                <button type="submit" style="padding: 9px 18px; border-radius: 10px; background: var(--color-navy); color: white; border: none; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    Filter
                </button>
                @if($search)
                    <a href="{{ route('admin.administrators.index') }}" style="padding: 9px 14px; border-radius: 10px; background: var(--color-neutral-100, #F3F4F6); color: var(--color-neutral-500); text-decoration: none; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center;">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <!-- 3. Tabel Administrator -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                <thead>
                    <tr style="border-bottom: 1px solid var(--color-neutral-200); background: #F9FAFB; color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em;">
                        <th style="padding: 14px 20px;">Administrator</th>
                        <th style="padding: 14px 20px;">Kontak</th>
                        <th style="padding: 14px 20px;">Peran</th>
                        <th style="padding: 14px 20px;">Status</th>
                        <th style="padding: 14px 20px;">Terdaftar</th>
                        <th style="padding: 14px 20px; text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($admins as $adminItem)
                        <tr style="border-bottom: 1px solid var(--color-neutral-200); transition: background 0.15s ease;">
                            <!-- Nama & Avatar -->
                            <td style="padding: 16px 20px;">
                                <div style="display: flex; align-items: center; gap: 12px;">
                                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #DCFCE7; color: #047857; font-weight: 700; font-size: 13px; display: flex; align-items: center; justify-content: center; text-transform: uppercase;">
                                        {{ strtoupper(substr($adminItem->name, 0, 2)) }}
                                    </div>
                                    <div>
                                        <div style="font-weight: 700; color: var(--color-navy);">{{ $adminItem->name }}</div>
                                        @if(auth()->id() === $adminItem->id)
                                            <div style="font-size: 11px; color: #047857; font-weight: 600;">(Akun Anda)</div>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            <!-- Email & No HP -->
                            <td style="padding: 16px 20px;">
                                <div style="color: var(--color-navy); font-weight: 500;">{{ $adminItem->email }}</div>
                                <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $adminItem->phone ?? '-' }}</div>
                            </td>

                            <!-- Role -->
                            <td style="padding: 16px 20px;">
                                <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #ECFDF5; color: #047857;">Administrator</span>
                            </td>

                            <!-- Status -->
                            <td style="padding: 16px 20px;">
                                <span style="display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #DCFCE7; color: #15803D;">
                                    <span style="width: 6px; height: 6px; border-radius: 50%; background: #15803D;"></span>
                                    Aktif
                                </span>
                            </td>

                            <!-- Tanggal Bergabung -->
                            <td style="padding: 16px 20px; color: var(--color-neutral-500); font-size: 12px;">
                                {{ $adminItem->created_at ? $adminItem->created_at->format('d M Y, H:i') : '-' }}
                            </td>

                            <!-- Aksi -->
                            <td style="padding: 16px 20px; text-align: right;">
                                <a href="{{ route('admin.administrators.show', $adminItem->id) }}" style="padding: 6px 14px; border-radius: 8px; border: 1px solid var(--color-neutral-200); background: var(--color-neutral-0); color: var(--color-navy); text-decoration: none; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;" title="Lihat Profil Administrator">
                                    Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="padding: 40px; text-align: center; color: var(--color-neutral-500);">
                                <div style="font-size: 32px; margin-bottom: 8px;">🛡️</div>
                                <div style="font-weight: 700; color: var(--color-navy);">Tidak ada data administrator</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($admins->hasPages())
            <div style="padding: 16px 20px; border-top: 1px solid var(--color-neutral-200); background: #F9FAFB;">
                {{ $admins->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
