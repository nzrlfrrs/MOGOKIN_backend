@extends('admin.layouts.app')

@section('title', 'Detail Pengguna: ' . $user->name)
@section('page_title', 'Detail Profil Pengguna')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">

    <!-- Tombol Kembali -->
    <div>
        <a href="{{ route('admin.users.index') }}" style="display: inline-flex; align-items: center; gap: 6px; color: var(--color-neutral-500); text-decoration: none; font-size: 13px; font-weight: 600;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
            Kembali ke Daftar Pengguna
        </a>
    </div>

    <!-- Flash Message Alert -->
    @if(session('success'))
        <div style="background: #ECFDF5; border: 1px solid #A7F3D0; color: #065F46; padding: 14px 18px; border-radius: 12px; font-size: 13px; font-weight: 600;">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div style="background: #FEF2F2; border: 1px solid #FECACA; color: #991B1B; padding: 14px 18px; border-radius: 12px; font-size: 13px; font-weight: 600;">
            {{ session('error') }}
        </div>
    @endif

    <!-- Profile Header Card -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
        <div style="display: flex; align-items: center; gap: 18px;">
            <div style="width: 56px; height: 56px; border-radius: 50%; background: #E5E7EB; color: #1F2937; font-size: 20px; font-weight: 800; display: flex; align-items: center; justify-content: center; text-transform: uppercase;">
                {{ strtoupper(substr($user->name, 0, 2)) }}
            </div>
            <div>
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <h2 style="font-size: 20px; font-weight: 800; color: var(--color-navy); margin: 0;">{{ $user->name }}</h2>
                    <!-- Role Badge -->
                    @if($user->role === 'customer')
                        <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #EFF6FF; color: #1D4ED8;">Customer</span>
                    @elseif($user->role === 'mitra')
                        <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #FFF7ED; color: #C2410C;">Mitra Bengkel</span>
                    @elseif($user->role === 'montir')
                        <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #ECFDF5; color: #047857;">Montir</span>
                    @elseif($user->role === 'admin')
                        <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #FEF2F2; color: #B91C1C;">Admin</span>
                    @endif

                    <!-- Status Badge -->
                    @if($user->is_active)
                        <span style="display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #DCFCE7; color: #15803D;">● Aktif</span>
                    @elseif($user->suspend_reason)
                        <span style="display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #FEE2E2; color: #B91C1C;" title="{{ $user->suspend_reason }}">● Suspended</span>
                    @else
                        <span style="display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #FEE2E2; color: #B91C1C;">● Nonaktif</span>
                    @endif
                </div>
                <div style="font-size: 13px; color: var(--color-neutral-500); margin-top: 4px;">User ID #{{ $user->id }} &bull; Bergabung pada {{ $user->created_at ? $user->created_at->format('d F Y, H:i') : '-' }}</div>
            </div>
        </div>

        @if(!$user->is_active && $user->suspend_reason)
        <div style="background: #FEF2F2; border: 1px solid #FECACA; border-radius: 14px; padding: 16px 20px; margin-top: 16px; width: 100%;">
            <div style="font-size: 11px; font-weight: 700; color: #B91C1C; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 6px; display: flex; align-items: center; gap: 6px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                <span>Akun Ini Sedang Dinonaktifkan (Suspended)</span>
            </div>
            <div style="font-size: 13px; color: #991B1B; line-height: 1.5; font-weight: 600;">&ldquo;{{ $user->suspend_reason }}&rdquo;</div>
            <div style="font-size: 11px; color: #B91C1C; margin-top: 8px; opacity: 0.9;">
                Tindakan oleh: <strong>{{ $user->suspended_by ?? 'Admin Sistem' }}</strong> &middot; Waktu: {{ $user->suspended_at ? \Illuminate\Support\Carbon::parse($user->suspended_at)->format('d F Y, H:i') : '-' }} WIB
            </div>
        </div>
        @endif

        <!-- Tombol Aksi Cepat -->
        <div style="display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; align-items: center;">
            @if(auth()->id() !== $user->id)
                <form action="{{ route('admin.users.toggle-status', $user->id) }}" method="POST" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;" onsubmit="return confirm('Yakin ingin mengubah status akun ini?');">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="is_active" value="{{ $user->is_active ? '0' : '1' }}">
                    @if($user->is_active)
                        <select name="suspend_reason" aria-label="Alasan Suspend" required style="padding: 9px 12px; border-radius: 10px; border: 1px solid {{ $errors->has('suspend_reason') ? '#FCA5A5' : 'var(--color-neutral-200)' }}; font-size: 13px; font-family: inherit; background: var(--color-neutral-0);">
                            <option value="">Pilih alasan suspend</option>
                            @foreach(config('suspend.reasons') as $reason)
                                <option value="{{ $reason }}" {{ old('suspend_reason') === $reason ? 'selected' : '' }}>{{ $reason === 'Lainnya' ? 'Lainnya (catatan wajib)' : $reason }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="suspend_note" placeholder="Catatan (wajib untuk Lainnya)" aria-label="Catatan suspend" value="{{ old('suspend_note') }}" maxlength="500"
                            style="padding: 9px 12px; border-radius: 10px; border: 1px solid {{ $errors->has('suspend_note') ? '#FCA5A5' : 'var(--color-neutral-200)' }}; font-size: 13px; width: 220px; font-family: inherit;">
                    @endif
                    <button type="submit" style="padding: 10px 18px; border-radius: 10px; font-size: 13px; font-weight: 700; cursor: pointer; border: 1px solid {{ $user->is_active ? '#FECACA' : '#BBF7D0' }}; background: {{ $user->is_active ? '#FFF5F5' : '#F0FDF4' }}; color: {{ $user->is_active ? '#B91C1C' : '#15803D' }};">
                        {{ $user->is_active ? 'Suspend Akun' : 'Aktifkan Akun' }}
                    </button>
                </form>
                @error('suspend_reason')
                    <div style="width: 100%; text-align: right; font-size: 12px; font-weight: 600; color: #B91C1C;">{{ $message }}</div>
                @enderror
                @error('suspend_note')
                    <div style="width: 100%; text-align: right; font-size: 12px; font-weight: 600; color: #B91C1C;">{{ $message }}</div>
                @enderror

                <form action="{{ route('admin.users.destroy', $user->id) }}" method="POST" onsubmit="return confirm('PERINGATAN: Menghapus pengguna bersifat permanen. Apakah Anda yakin?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" style="padding: 10px 18px; border-radius: 10px; font-size: 13px; font-weight: 700; cursor: pointer; border: 1px solid #FECACA; background: #B91C1C; color: white;">
                        Hapus Akun
                    </button>
                </form>
            @endif
        </div>
    </div>

    <!-- 2 Kolom Konten -->
    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">

        <!-- Kolom Kiri: Rincian Lengkap -->
        <div style="display: flex; flex-direction: column; gap: 20px;">
            
            <!-- Card Data Personal -->
            <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
                <div style="font-size: 14px; font-weight: 700; color: var(--color-navy); margin-bottom: 16px; padding-bottom: 10px; border-bottom: 1px solid var(--color-neutral-200);">
                    📋 Informasi Akun & Kontak
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; font-size: 13px;">
                    <div>
                        <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Nama Lengkap</div>
                        <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $user->name }}</div>
                    </div>
                    <div>
                        <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Alamat Email</div>
                        <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $user->email }}</div>
                    </div>
                    <div>
                        <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Nomor Telepon / WhatsApp</div>
                        <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $user->phone ?? 'Belum dicantumkan' }}</div>
                    </div>
                    <div>
                        <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Status Online</div>
                        <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">
                            {{ $user->is_online ? '🟢 Online Sekarang' : '⚪ Offline' }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card Khusus Mitra Bengkel -->
            @if($user->role === 'mitra')
                <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
                    <div style="font-size: 14px; font-weight: 700; color: #C2410C; margin-bottom: 16px; padding-bottom: 10px; border-bottom: 1px solid var(--color-neutral-200); display: flex; justify-content: space-between; align-items: center;">
                        <span>🏪 Data Usaha Bengkel Mitra</span>
                        @if($user->latestVerification)
                            <a href="{{ route('admin.bengkel.show', $user->latestVerification->id) }}" style="font-size: 12px; font-weight: 600; color: #1D4ED8; text-decoration: none;">Lihat Dokumen Verifikasi &rarr;</a>
                        @endif
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; font-size: 13px;">
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Nama Bengkel</div>
                            <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $user->workshop_name ?? '-' }}</div>
                        </div>
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Layanan Darurat 24 Jam</div>
                            <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $user->emergency_24h ? '✅ Ya, Siaga 24 Jam' : '❌ Tidak' }}</div>
                        </div>
                        <div style="grid-column: span 2;">
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Alamat Bengkel</div>
                            <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $user->workshop_address ?? '-' }}</div>
                        </div>
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Jam Operasional</div>
                            <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">{{ $user->operational_hours ?? '-' }}</div>
                        </div>
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">Rekening Pencairan Bank</div>
                            <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">
                                {{ $user->bank_name ? "{$user->bank_name} - {$user->bank_account_number} a.n {$user->bank_account_holder}" : 'Belum diatur' }}
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Card Kendaraan (Khusus Customer) -->
            @if($user->role === 'customer')
                <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
                    <div style="font-size: 14px; font-weight: 700; color: var(--color-navy); margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid var(--color-neutral-200);">
                        🛵 Kendaraan Terdaftar ({{ $user->vehicles->count() }})
                    </div>
                    @forelse($user->vehicles as $vehicle)
                        <div style="padding: 10px 14px; border-radius: 10px; background: #F9FAFB; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
                            <div>
                                <span style="font-weight: 700; color: var(--color-navy);">{{ $vehicle->brand }} {{ $vehicle->model }}</span>
                                <span style="color: var(--color-neutral-500); font-size: 12px; margin-left: 6px;">({{ $vehicle->year ?? '-' }})</span>
                            </div>
                            <span style="padding: 2px 8px; border-radius: 6px; background: #E5E7EB; font-weight: 700; font-size: 11px; letter-spacing: 0.05em;">{{ $vehicle->license_plate }}</span>
                        </div>
                    @empty
                        <div style="font-size: 12px; color: var(--color-neutral-500); font-style: italic;">Customer belum mendaftarkan data kendaraan.</div>
                    @endforelse
                </div>
            @endif

        </div>

        <!-- Kolom Kanan: Rekap Statistik Pengguna -->
        <div style="display: flex; flex-direction: column; gap: 20px;">
            <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
                <div style="font-size: 14px; font-weight: 700; color: var(--color-navy); margin-bottom: 16px; padding-bottom: 10px; border-bottom: 1px solid var(--color-neutral-200);">
                    📊 Rekap Aktivitas
                </div>
                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
                        <span style="color: var(--color-neutral-500);">Order Servis (Pemesan):</span>
                        <span style="font-weight: 800; color: var(--color-navy);">{{ number_format($user->service_requests_as_user_count) }} kali</span>
                    </div>
                    @if($user->role === 'mitra')
                        <div style="display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
                            <span style="color: var(--color-neutral-500);">Order Diterima (Mitra):</span>
                            <span style="font-weight: 800; color: #C2410C;">{{ number_format($user->service_requests_as_mitra_count) }} order</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
                            <span style="color: var(--color-neutral-500);">Rata-rata Rating Mitra:</span>
                            <span style="font-weight: 800; color: #C2410C;">
                                {{ $averageRating === null ? 'Belum ada ulasan' : number_format((float) $averageRating, 1) . ' / 5' }}
                            </span>
                        </div>
                    @endif
                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
                        <span style="color: var(--color-neutral-500);">Total Ulasan Masuk:</span>
                        <span style="font-weight: 800; color: var(--color-navy);">{{ number_format($user->reviews_count) }} ulasan</span>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>
@endsection
