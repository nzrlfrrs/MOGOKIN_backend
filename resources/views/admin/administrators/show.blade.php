@extends('admin.layouts.app')

@section('title', 'Detail Administrator: ' . $admin->name)
@section('page_title', 'Profil Administrator')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">

    <!-- Tombol Kembali -->
    <div>
        <a href="{{ route('admin.administrators.index') }}" style="display: inline-flex; align-items: center; gap: 6px; color: var(--color-neutral-500); text-decoration: none; font-size: 13px; font-weight: 600;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
            Kembali ke Daftar Administrator
        </a>
    </div>

    <!-- Profile Header Card -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
        <div style="display: flex; align-items: center; gap: 18px;">
            <div style="width: 56px; height: 56px; border-radius: 50%; background: #DCFCE7; color: #047857; font-size: 20px; font-weight: 800; display: flex; align-items: center; justify-content: center; text-transform: uppercase;">
                {{ strtoupper(substr($admin->name, 0, 2)) }}
            </div>
            <div>
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <h2 style="font-size: 20px; font-weight: 800; color: var(--color-navy); margin: 0;">{{ $admin->name }}</h2>
                    <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #ECFDF5; color: #047857;">Administrator</span>
                    <span style="display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #DCFCE7; color: #15803D;">● Aktif</span>
                </div>
                <div style="font-size: 13px; color: var(--color-neutral-500); margin-top: 4px;">Admin ID #{{ $admin->id }} &bull; Terdaftar sejak {{ $admin->created_at ? $admin->created_at->format('d F Y, H:i') : '-' }}</div>
            </div>
        </div>
    </div>

    <!-- Detail Info Card -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.03); max-width: 800px;">
        <div style="font-size: 14px; font-weight: 700; color: var(--color-navy); margin-bottom: 16px; padding-bottom: 10px; border-bottom: 1px solid var(--color-neutral-200);">
            🛡️ Informasi Akun Staf Admin
        </div>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; font-size: 13px;">
            <div>
                <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Nama Lengkap</div>
                <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $admin->name }}</div>
            </div>
            <div>
                <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Alamat Email</div>
                <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $admin->email }}</div>
            </div>
            <div>
                <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Nomor Telepon</div>
                <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $admin->phone ?? 'Belum dicantumkan' }}</div>
            </div>
            <div>
                <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Hak Akses</div>
                <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">Akses Penuh (Super Admin Dashboard)</div>
            </div>
        </div>
    </div>

</div>
@endsection
