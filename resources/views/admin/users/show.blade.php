@extends('admin.layouts.app')

@section('title', 'Detail Pengguna — ' . $user->name)
@section('page_title', 'Detail Pengguna')

@section('content')
<div style="display: flex; flex-direction: column; gap: 20px; max-width: 900px;">
    <div>
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline" style="padding: 8px 14px;">Kembali ke Daftar Pengguna</a>
    </div>

    <section style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 24px;">
        <h2 style="font-size: 18px; margin-bottom: 18px;">Informasi Pengguna</h2>
        <dl style="display: grid; grid-template-columns: 180px 1fr; gap: 14px 20px;">
            <dt style="color: var(--color-neutral-500);">Nama</dt>
            <dd style="font-weight: 600;">{{ $user->name }}</dd>
            <dt style="color: var(--color-neutral-500);">Email</dt>
            <dd>{{ $user->email }}</dd>
            <dt style="color: var(--color-neutral-500);">Nomor telepon</dt>
            <dd>{{ $user->phone ?: '-' }}</dd>
            <dt style="color: var(--color-neutral-500);">Jenis akun</dt>
            <dd>{{ $user->role === 'mitra' ? 'Mitra' : 'Pengguna' }}</dd>
            <dt style="color: var(--color-neutral-500);">Status</dt>
            <dd>
                @if($user->is_active)
                    <span class="badge badge-success">Aktif</span>
                @else
                    <span class="badge badge-danger">Suspended</span>
                @endif
            </dd>
        </dl>
    </section>

    <section style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 24px;">
        <h2 style="font-size: 18px; margin-bottom: 8px;">Status Akun</h2>
        @if($user->is_active)
            <p style="color: var(--color-neutral-500); margin-bottom: 18px;">Akun saat ini aktif. Isi alasan sebelum menonaktifkannya.</p>
        @else
            <div class="alert" style="background: var(--color-amber-bg); border: 1px solid #FDE68A; color: var(--color-neutral-700); border-radius: 10px; padding: 14px; margin: 14px 0 18px;">
                <strong>Alasan Suspend:</strong> {{ $user->suspend_reason }}<br>
                <small>Oleh: {{ $user->suspended_by ?: '-' }} — {{ $user->suspended_at?->format('d M Y H:i') ?: '-' }}</small>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.users.toggle', $user) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="is_active" value="{{ $user->is_active ? 0 : 1 }}">
            <div style="margin-bottom: 16px;">
                <label for="suspend_reason" style="display: block; font-weight: 600; margin-bottom: 8px;">Alasan Suspend</label>
                <textarea id="suspend_reason" name="suspend_reason" rows="3" maxlength="500"
                    style="display: block; width: 100%; padding: 12px; border: 1px solid var(--color-neutral-200); border-radius: 8px; font: inherit;"
                    placeholder="Isi alasan suspend (wajib diisi saat menonaktifkan akun)"
                    {{ $user->is_active ? '' : 'disabled' }}>{{ old('suspend_reason') }}</textarea>
                @error('suspend_reason')
                    <div style="color: var(--color-brand-red); margin-top: 6px;">{{ $message }}</div>
                @enderror
                @error('is_active')
                    <div style="color: var(--color-brand-red); margin-top: 6px;">{{ $message }}</div>
                @enderror
            </div>
            <button type="submit" class="btn {{ $user->is_active ? 'btn-danger' : 'btn-navy' }}">
                {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan Kembali' }}
            </button>
        </form>
    </section>
</div>
@endsection
