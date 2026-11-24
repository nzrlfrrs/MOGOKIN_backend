@extends('admin.layouts.app')

@section('title', 'Data Pengguna - Admin MOGOKIN')
@section('page_title', 'Manajemen Data Pengguna')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">

    <!-- Flash Message Alert -->
    @if(session('success'))
        <div style="background: #ECFDF5; border: 1px solid #A7F3D0; color: #065F46; padding: 14px 18px; border-radius: 12px; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 10px;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div style="background: #FEF2F2; border: 1px solid #FECACA; color: #991B1B; padding: 14px 18px; border-radius: 12px; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 10px;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div style="background: #FEF2F2; border: 1px solid #FECACA; color: #991B1B; padding: 14px 18px; border-radius: 12px; font-size: 13px; font-weight: 600;">
            {{ $errors->first() }}
        </div>
    @endif

    <!-- 1. Statistik / Metrik Pengguna -->
    <div style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px;">
        <!-- Total -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; letter-spacing: 0.04em;">Total Pengguna</div>
            <div style="font-size: 24px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">{{ number_format($counts['all'] ?? 0) }}</div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">User &amp; Mitra terdaftar</div>
        </div>
        <!-- User/Pengendara -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: #1D4ED8; text-transform: uppercase; letter-spacing: 0.04em;">Pengendara (User)</div>
            <div style="font-size: 24px; font-weight: 800; color: #1D4ED8; margin-top: 6px;">{{ number_format($counts['user'] ?? 0) }}</div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Akun pengendara reguler</div>
        </div>
        <!-- Mitra Bengkel -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: #C2410C; text-transform: uppercase; letter-spacing: 0.04em;">Mitra Bengkel</div>
            <div style="font-size: 24px; font-weight: 800; color: #C2410C; margin-top: 6px;">{{ number_format($counts['mitra'] ?? 0) }}</div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Pemilik bengkel resmi</div>
        </div>
        <!-- Nonaktif -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: #B91C1C; text-transform: uppercase; letter-spacing: 0.04em;">Akun Dinonaktifkan</div>
            <div style="font-size: 24px; font-weight: 800; color: #B91C1C; margin-top: 6px;">{{ number_format($counts['inactive'] ?? 0) }}</div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Akses diblokir sementara</div>
        </div>
        <!-- Suspended -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: #B91C1C; text-transform: uppercase; letter-spacing: 0.04em;">Suspended</div>
            <div style="font-size: 24px; font-weight: 800; color: #B91C1C; margin-top: 6px;">{{ number_format($counts['suspended'] ?? 0) }}</div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Tersuspend dengan alasan</div>
        </div>
    </div>

    <!-- 2. Filter & Pencarian Bar -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
        <form action="{{ route('admin.users.index') }}" method="GET" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;">
            
            <!-- Pencarian Kata Kunci -->
            <div style="flex: 1; min-width: 240px;">
                <label for="search" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Pencarian</label>
                <input type="text" id="search" name="search" value="{{ $search ?? '' }}" placeholder="Cari nama, email, no HP, atau bengkel..." style="width: 100%; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit;">
            </div>

            <!-- Filter Peran / Role -->
            <div style="min-width: 160px;">
                <label for="role" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Peran (Role)</label>
                <select id="role" name="role" style="width: 100%; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit; background-color: var(--color-neutral-0);">
                    <option value="">Semua Peran</option>
                    <option value="user" {{ ($currentRole ?? '') === 'user' ? 'selected' : '' }}>User (Pengendara)</option>
                    <option value="mitra" {{ ($currentRole ?? '') === 'mitra' ? 'selected' : '' }}>Mitra Bengkel</option>
                </select>
            </div>

            <!-- Filter Status -->
            <div style="min-width: 150px;">
                <label for="status" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Status Akun</label>
                <select id="status" name="status" style="width: 100%; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none; font-family: inherit; background-color: var(--color-neutral-0);">
                    <option value="">Semua Status</option>
                    <option value="1" {{ ($currentStatus ?? '') === '1' ? 'selected' : '' }}>Aktif</option>
                    <option value="0" {{ ($currentStatus ?? '') === '0' ? 'selected' : '' }}>Nonaktif</option>
                    <option value="suspended" {{ ($currentStatus ?? '') === 'suspended' ? 'selected' : '' }}>Suspended</option>
                </select>
            </div>

            <!-- Tombol Aksi -->
            <div style="display: flex; gap: 8px;">
                <button type="submit" style="padding: 9px 18px; border-radius: 10px; background: var(--color-navy); color: white; border: none; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    Filter
                </button>
                @if(($search ?? '') || ($currentRole ?? '') || ($currentStatus ?? '') !== null)
                    <a href="{{ route('admin.users.index') }}" style="padding: 9px 14px; border-radius: 10px; background: var(--color-neutral-100, #F3F4F6); color: var(--color-neutral-500); text-decoration: none; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center;">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <!-- 3. Tabel Data Pengguna -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                <thead>
                    <tr style="background: #F9FAFB; border-bottom: 1px solid var(--color-neutral-200); color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em;">
                        <th style="padding: 14px 20px; font-weight: 700;">Pengguna</th>
                        <th style="padding: 14px 20px; font-weight: 700;">Email & Kontak</th>
                        <th style="padding: 14px 20px; font-weight: 700;">Peran</th>
                        <th style="padding: 14px 20px; font-weight: 700;">Status</th>
                        <th style="padding: 14px 20px; font-weight: 700;">Bergabung</th>
                        <th style="padding: 14px 20px; font-weight: 700; text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        <tr style="border-bottom: 1px solid var(--color-neutral-200); transition: background 0.15s ease;">
                            <!-- Nama & Avatar -->
                            <td style="padding: 16px 20px;">
                                <div style="display: flex; align-items: center; gap: 12px;">
                                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #E5E7EB; color: #374151; font-weight: 700; font-size: 13px; display: flex; align-items: center; justify-content: center; text-transform: uppercase;">
                                        {{ strtoupper(substr($user->name, 0, 2)) }}
                                    </div>
                                    <div>
                                        <div style="font-weight: 700; color: var(--color-navy);">{{ $user->name }}</div>
                                        @if($user->role === 'mitra' && $user->workshop_name)
                                            <div style="font-size: 11px; color: #C2410C; font-weight: 600;">🏪 {{ $user->workshop_name }}</div>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            <!-- Email & No HP -->
                            <td style="padding: 16px 20px;">
                                <div style="color: var(--color-navy); font-weight: 500;">{{ $user->email }}</div>
                                <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $user->phone ?? '-' }}</div>
                            </td>

                            <!-- Role Badge -->
                            <td style="padding: 16px 20px;">
                                @if($user->role === 'user')
                                    <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #EFF6FF; color: #1D4ED8;">User</span>
                                @elseif($user->role === 'mitra')
                                    <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #FFF7ED; color: #C2410C;">Mitra Bengkel</span>
                                @elseif($user->role === 'admin')
                                    <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #FEF2F2; color: #B91C1C;">Admin</span>
                                @else
                                    <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #F3F4F6; color: #4B5563;">{{ ucfirst($user->role) }}</span>
                                @endif
                            </td>

                            <!-- Status Badge -->
                            <td style="padding: 16px 20px;">
                                @if($user->is_active)
                                    <span style="display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #DCFCE7; color: #15803D;">
                                        <span style="width: 6px; height: 6px; border-radius: 50%; background: #15803D;"></span>
                                        Aktif
                                    </span>
                                @elseif(!$user->is_active && $user->suspend_reason)
                                    <span style="display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #FEE2E2; color: #B91C1C;" title="{{ $user->suspend_reason }}">
                                        <span style="width: 6px; height: 6px; border-radius: 50%; background: #B91C1C;"></span>
                                        Suspended
                                    </span>
                                @else
                                    <span style="display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #FEE2E2; color: #B91C1C;">
                                        <span style="width: 6px; height: 6px; border-radius: 50%; background: #B91C1C;"></span>
                                        Nonaktif
                                    </span>
                                @endif
                            </td>

                            <!-- Tanggal Bergabung -->
                            <td style="padding: 16px 20px; color: var(--color-neutral-500); font-size: 12px;">
                                {{ $user->created_at ? $user->created_at->format('d M Y, H:i') : '-' }}
                            </td>

                            <!-- Aksi -->
                            <td style="padding: 16px 20px; text-align: right;">
                                <div style="display: inline-flex; gap: 8px; align-items: center; justify-content: flex-end;">
                                    <!-- Detail User -->
                                    <a href="{{ route('admin.users.show', $user->id) }}" style="padding: 6px 12px; border-radius: 8px; border: 1px solid var(--color-neutral-200); background: var(--color-neutral-0); color: var(--color-navy); text-decoration: none; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;" title="Lihat Profil Lengkap">
                                        Detail
                                    </a>

                                    <!-- Toggle Status Aktif / Nonaktif -->
                                    <form action="{{ route('admin.users.toggle-status', $user->id) }}" method="POST" style="display: inline-flex; align-items: center; gap: 4px;" onsubmit="return confirm('Apakah Anda yakin ingin {{ $user->is_active ? 'menonaktifkan' : 'mengaktifkan kembali' }} akun {{ $user->name }}?');">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_active" value="{{ $user->is_active ? '0' : '1' }}">
                                        @if($user->is_active)
                                            <select name="suspend_reason" aria-label="Alasan suspend" required style="max-width: 190px; padding: 5px 8px; border-radius: 6px; border: 1px solid var(--color-neutral-200); font-size: 11px; outline: none;">
                                                <option value="">Pilih alasan suspend</option>
                                                @foreach(config('suspend.reasons') as $reason)
                                                    <option value="{{ $reason }}">{{ $reason === 'Lainnya' ? 'Lainnya (catatan wajib)' : $reason }}</option>
                                                @endforeach
                                            </select>
                                            <input type="text" name="suspend_note" placeholder="Catatan (wajib untuk Lainnya)" aria-label="Catatan suspend" maxlength="500" style="width: 160px; padding: 5px 8px; border-radius: 6px; border: 1px solid var(--color-neutral-200); font-size: 11px; outline: none;">
                                        @endif
                                        <button type="submit" style="padding: 6px 10px; border-radius: 8px; border: 1px solid {{ $user->is_active ? '#FECACA' : '#BBF7D0' }}; background: {{ $user->is_active ? '#FFF5F5' : '#F0FDF4' }}; color: {{ $user->is_active ? '#B91C1C' : '#15803D' }}; font-size: 12px; font-weight: 600; cursor: pointer; white-space: nowrap;" title="{{ $user->is_active ? 'Suspend Akun' : 'Aktifkan Akun' }}">
                                            {{ $user->is_active ? 'Suspend' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="padding: 40px; text-align: center; color: var(--color-neutral-500);">
                                <div style="font-size: 32px; margin-bottom: 8px;">👤</div>
                                <div style="font-weight: 700; color: var(--color-navy);">Tidak ada pengguna yang cocok</div>
                                <div style="font-size: 12px; margin-top: 4px;">Coba sesuaikan kata kunci pencarian atau filter peran yang dipilih.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($users->hasPages())
            <div style="padding: 16px 20px; border-top: 1px solid var(--color-neutral-200); background: #F9FAFB;">
                {{ $users->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
