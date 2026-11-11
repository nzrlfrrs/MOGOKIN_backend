@extends('admin.layouts.app')

@section('title', 'Pengguna')
@section('page_title', 'Pengguna')

@section('content')
<div style="display: flex; flex-direction: column; gap: 20px;">
    <form action="{{ route('admin.users.index') }}" method="GET" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
        <input type="search" name="search" value="{{ $search }}" placeholder="Cari nama, email, atau telepon"
            style="min-width: 260px; padding: 10px 12px; border: 1px solid var(--color-neutral-200); border-radius: 8px; font: inherit;">
        <select name="role" aria-label="Filter jenis akun"
            style="padding: 10px 12px; border: 1px solid var(--color-neutral-200); border-radius: 8px; font: inherit;">
            <option value="">Semua jenis akun</option>
            <option value="user" {{ $role === 'user' ? 'selected' : '' }}>Pengguna</option>
            <option value="mitra" {{ $role === 'mitra' ? 'selected' : '' }}>Mitra</option>
        </select>
        <select name="status" aria-label="Filter status"
            style="padding: 10px 12px; border: 1px solid var(--color-neutral-200); border-radius: 8px; font: inherit;">
            <option value="">Semua status</option>
            <option value="active" {{ $status === 'active' ? 'selected' : '' }}>Aktif</option>
            <option value="suspended" {{ $status === 'suspended' ? 'selected' : '' }}>Suspended</option>
        </select>
        <button type="submit" class="btn btn-navy" style="padding: 10px 16px;">Cari</button>
        @if($search || $role || $status)
            <a href="{{ route('admin.users.index') }}" class="btn btn-outline" style="padding: 10px 14px;">Reset</a>
        @endif
    </form>

    <div class="admin-table-container">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Email & Kontak</th>
                    <th>Jenis Akun</th>
                    <th>Status</th>
                    <th style="text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $user)
                    <tr>
                        <td style="font-weight: 600;">{{ $user->name }}</td>
                        <td>
                            <div>{{ $user->email }}</div>
                            <div style="font-size: 12px; color: var(--color-neutral-500);">{{ $user->phone ?: '-' }}</div>
                        </td>
                        <td>{{ $user->role === 'mitra' ? 'Mitra' : 'Pengguna' }}</td>
                        <td>
                            @if(!$user->is_active && $user->suspend_reason)
                                <span class="badge badge-danger" title="{{ $user->suspend_reason }}">Suspended</span>
                            @elseif(!$user->is_active)
                                <span class="badge badge-warning">Nonaktif</span>
                            @else
                                <span class="badge badge-success">Aktif</span>
                            @endif
                        </td>
                        <td style="text-align: right;">
                            <a href="{{ route('admin.users.show', $user) }}" class="btn btn-navy" style="padding: 7px 14px; font-size: 12px;">
                                Detail
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 40px 20px; color: var(--color-neutral-500);">
                            Tidak ada pengguna yang cocok dengan pencarian atau filter.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center;">
        <div style="font-size: 13px; color: var(--color-neutral-500);">
            Menampilkan {{ $users->firstItem() ?? 0 }} - {{ $users->lastItem() ?? 0 }} dari {{ $users->total() }} pengguna
        </div>
        <div>{{ $users->links() }}</div>
    </div>
</div>
@endsection
