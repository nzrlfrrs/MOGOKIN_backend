@extends('admin.layouts.app')

@section('title', 'Data Bengkel Mitra')
@section('page_title', 'Data Bengkel Mitra')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">
    <!-- Dashboard Metrik Jumlah Bengkel Terdaftar -->
    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px;">
        <!-- Card 1: Total Bengkel Terdaftar -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; letter-spacing: 0.04em;">Total Bengkel Terdaftar</div>
            <div style="font-size: 24px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">
                {{ $totalMitraUsers ?? $counts['all'] }}
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Akun mitra bengkel di database</div>
        </div>

        <!-- Card 2: Terverifikasi & Aktif -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-green); text-transform: uppercase; letter-spacing: 0.04em;">Terverifikasi & Aktif</div>
            <div style="font-size: 24px; font-weight: 800; color: var(--color-green); margin-top: 6px;">
                {{ $counts['approved'] }}
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Siap menerima order mogok</div>
        </div>

        <!-- Card 3: Menunggu Verifikasi -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-amber); text-transform: uppercase; letter-spacing: 0.04em;">Menunggu Verifikasi</div>
            <div style="font-size: 24px; font-weight: 800; color: var(--color-amber); margin-top: 6px;">
                {{ $counts['pending'] }}
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Perlu review berkas legalitas</div>
        </div>

        <!-- Card 4: Ditolak / Perlu Revisi -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-brand-red); text-transform: uppercase; letter-spacing: 0.04em;">Pengajuan Ditolak</div>
            <div style="font-size: 24px; font-weight: 800; color: var(--color-brand-red); margin-top: 6px;">
                {{ $counts['rejected'] }}
            </div>
            <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Berkas belum memenuhi syarat</div>
        </div>
    </div>

    <!-- Header & Filter Bar -->
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px;">
        <!-- Status Tabs -->
        <div style="display: flex; gap: 8px; background-color: var(--color-neutral-0); padding: 4px; border-radius: 12px; border: 1px solid var(--color-neutral-200);">
            <a href="{{ route('admin.bengkel.index', ['search' => $search]) }}" 
               style="padding: 8px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 8px; transition: all 0.15s ease; {{ empty($status) ? 'background-color: var(--color-navy); color: #FFFFFF;' : 'color: var(--color-neutral-600);' }}">
                <span>Semua Bengkel</span>
                <span style="padding: 2px 8px; border-radius: 9999px; font-size: 11px; {{ empty($status) ? 'background-color: rgba(255,255,255,0.2); color: white;' : 'background-color: var(--color-neutral-100); color: var(--color-neutral-600);' }}">{{ $counts['all'] }}</span>
            </a>
            <a href="{{ route('admin.bengkel.index', ['status' => 'pending', 'search' => $search]) }}" 
               style="padding: 8px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 8px; transition: all 0.15s ease; {{ $status === 'pending' ? 'background-color: var(--color-navy); color: #FFFFFF;' : 'color: var(--color-neutral-600);' }}">
                <span>Menunggu</span>
                <span style="padding: 2px 8px; border-radius: 9999px; font-size: 11px; {{ $status === 'pending' ? 'background-color: rgba(255,255,255,0.2); color: white;' : 'background-color: var(--color-amber-bg); color: var(--color-amber); border: 1px solid #FDE68A;' }}">{{ $counts['pending'] }}</span>
            </a>
            <a href="{{ route('admin.bengkel.index', ['status' => 'approved', 'search' => $search]) }}" 
               style="padding: 8px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 8px; transition: all 0.15s ease; {{ $status === 'approved' ? 'background-color: var(--color-navy); color: #FFFFFF;' : 'color: var(--color-neutral-600);' }}">
                <span>Disetujui</span>
                <span style="padding: 2px 8px; border-radius: 9999px; font-size: 11px; {{ $status === 'approved' ? 'background-color: rgba(255,255,255,0.2); color: white;' : 'background-color: var(--color-green-bg); color: var(--color-green); border: 1px solid #BBF7D0;' }}">{{ $counts['approved'] }}</span>
            </a>
            <a href="{{ route('admin.bengkel.index', ['status' => 'rejected', 'search' => $search]) }}" 
               style="padding: 8px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 8px; transition: all 0.15s ease; {{ $status === 'rejected' ? 'background-color: var(--color-navy); color: #FFFFFF;' : 'color: var(--color-neutral-600);' }}">
                <span>Ditolak</span>
                <span style="padding: 2px 8px; border-radius: 9999px; font-size: 11px; {{ $status === 'rejected' ? 'background-color: rgba(255,255,255,0.2); color: white;' : 'background-color: #FEF2F2; color: var(--color-brand-red); border: 1px solid #FECACA;' }}">{{ $counts['rejected'] }}</span>
            </a>
        </div>

        <!-- Search Form -->
        <form action="{{ route('admin.bengkel.index') }}" method="GET" style="display: flex; gap: 8px;">
            @if($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <div style="position: relative; width: 280px;">
                <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama bengkel / pemilik..." 
                       style="width: 100%; padding: 10px 14px 10px 36px; border-radius: 10px; border: 1px solid var(--color-neutral-200); font-size: 13px; outline: none;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="2" style="position: absolute; left: 12px; top: 12px;">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
            </div>
            <button type="submit" class="btn btn-navy" style="padding: 8px 16px;">Cari</button>
            @if($search)
                <a href="{{ route('admin.bengkel.index', ['status' => $status]) }}" class="btn btn-outline" style="padding: 8px 12px;">Reset</a>
            @endif
        </form>
    </div>

    <!-- Table Container -->
    <div class="admin-table-container">
        <table class="admin-table">
            <thead>
                <tr>
                    <th style="width: 250px;">Nama Bengkel</th>
                    <th style="width: 180px;">Pemilik</th>
                    <th style="width: 220px;">Email & Kontak</th>
                    <th style="width: 150px;">Tanggal Daftar</th>
                    <th style="width: 130px;">Status</th>
                    <th style="width: 150px; text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($verifications as $v)
                    <tr>
                        <td>
                            <div style="font-weight: 700; color: var(--color-navy); font-size: 14px;">{{ $v->user->workshop_name ?? 'Bengkel Tanpa Nama' }}</div>
                            <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 2px;">{{ Str::limit($v->user->workshop_address ?? 'Alamat belum diatur', 45) }}</div>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: var(--color-neutral-700);">{{ $v->user->name }}</div>
                            <div style="font-size: 11px; color: var(--color-neutral-500); font-family: monospace;">KTP: {{ $v->id_card_number }}</div>
                        </td>
                        <td>
                            <div style="color: var(--color-neutral-700);">{{ $v->user->email }}</div>
                            <div style="font-size: 12px; color: var(--color-neutral-500);">{{ $v->user->phone ?? '-' }}</div>
                        </td>
                        <td>
                            <div style="color: var(--color-neutral-700); font-weight: 500;">{{ $v->created_at->format('d M Y') }}</div>
                            <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $v->created_at->format('H:i') }} WIB</div>
                        </td>
                        <td>
                            @if($v->verification_status === 'approved')
                                <span class="badge badge-success">
                                    <svg width="12" height="12" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                    </svg>
                                    Disetujui
                                </span>
                            @elseif($v->verification_status === 'rejected')
                                <span class="badge badge-danger">
                                    <svg width="12" height="12" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/>
                                    </svg>
                                    Ditolak
                                </span>
                            @else
                                <span class="badge badge-warning">
                                    <svg width="12" height="12" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"/>
                                    </svg>
                                    Menunggu
                                </span>
                            @endif
                        </td>
                        <td style="text-align: right;">
                            <!-- Tombol Pratinjau Inline -->
                            <button type="button" class="btn btn-navy" style="padding: 7px 14px; font-size: 12px;" onclick="openPreviewModal('modal-preview-{{ $v->id }}')">
                                Pratinjau Berkas
                            </button>

                            <!-- Modal Pratinjau Inline Dokumen -->
                            <div id="modal-preview-{{ $v->id }}" class="modal-preview-backdrop" style="display: none; position: fixed; inset: 0; background-color: rgba(11, 27, 51, 0.55); z-index: 9999; align-items: center; justify-content: center; padding: 20px;" onclick="if(event.target === this) closePreviewModal('modal-preview-{{ $v->id }}')">
                                <div style="background: var(--color-neutral-0); border-radius: 16px; max-width: 540px; width: 100%; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2); overflow: hidden; text-align: left;">
                                    <!-- Modal Header -->
                                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 18px 24px; border-bottom: 1px solid var(--color-neutral-200);">
                                        <div>
                                            <h3 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin: 0;">Pratinjau Berkas Mitra</h3>
                                            <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 2px;">{{ $v->user->workshop_name ?? $v->user->name }}</div>
                                        </div>
                                        <button type="button" onclick="closePreviewModal('modal-preview-{{ $v->id }}')" style="background: transparent; border: none; font-size: 24px; line-height: 1; cursor: pointer; color: var(--color-neutral-400); padding: 4px;">&times;</button>
                                    </div>

                                    <!-- Modal Content: Thumbnail Berkas 120px -->
                                    <div style="padding: 24px; display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                                        <!-- Berkas 1: KTP Pemilik -->
                                        <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 14px; display: flex; flex-direction: column; align-items: center; gap: 10px;">
                                            <div style="font-size: 12px; font-weight: 700; color: var(--color-navy); text-align: center;">KTP Pemilik</div>

                                            @php
                                                $ktpPath = $v->id_card_photo;
                                                $isKtpEmpty = empty($ktpPath) || $ktpPath === 'pending';
                                                $isKtpImage = !$isKtpEmpty && preg_match('/\.(jpg|jpeg|png|webp|gif|svg)$/i', $ktpPath);
                                            @endphp

                                            @if($isKtpEmpty)
                                                <div style="width: 120px; height: 120px; border-radius: 8px; background: var(--color-neutral-100); border: 1px dashed var(--color-neutral-300); display: flex; align-items: center; justify-content: center; font-size: 12px; color: var(--color-neutral-500); text-align: center; padding: 8px;">
                                                    Belum diunggah
                                                </div>
                                            @elseif($isKtpImage)
                                                <div style="width: 120px; height: 120px; border-radius: 8px; overflow: hidden; border: 1px solid var(--color-neutral-200); background: #000000; display: flex; align-items: center; justify-content: center;">
                                                    <a href="{{ route('admin.bengkel.document', ['id' => $v->id, 'type' => 'id_card']) }}" target="_blank" title="Buka tab baru" style="display: block; width: 120px; height: 120px;">
                                                        <img src="{{ route('admin.bengkel.document', ['id' => $v->id, 'type' => 'id_card']) }}" alt="KTP Pemilik" style="width: 120px; height: 120px; object-fit: cover;">
                                                    </a>
                                                </div>
                                            @else
                                                <div style="width: 120px; height: 120px; border-radius: 8px; background: var(--color-neutral-100); border: 1px solid var(--color-neutral-200); display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; padding: 8px; text-align: center;">
                                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--color-navy);">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                                        <polyline points="14 2 14 8 20 8"></polyline>
                                                    </svg>
                                                    <a href="{{ route('admin.bengkel.document', ['id' => $v->id, 'type' => 'id_card']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; width: 100%; justify-content: center;">
                                                        Buka tab baru
                                                    </a>
                                                </div>
                                            @endif
                                            <div style="font-size: 11px; color: var(--color-neutral-500); font-family: monospace;">NIK: {{ $v->id_card_number }}</div>
                                        </div>

                                        <!-- Berkas 2: Foto Fisik Bengkel -->
                                        <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 14px; display: flex; flex-direction: column; align-items: center; gap: 10px;">
                                            <div style="font-size: 12px; font-weight: 700; color: var(--color-navy); text-align: center;">Foto Fisik Bengkel</div>

                                            @php
                                                $wsPath = $v->workshop_photo;
                                                $isWsEmpty = empty($wsPath) || $wsPath === 'pending';
                                                $isWsImage = !$isWsEmpty && preg_match('/\.(jpg|jpeg|png|webp|gif|svg)$/i', $wsPath);
                                            @endphp

                                            @if($isWsEmpty)
                                                <div style="width: 120px; height: 120px; border-radius: 8px; background: var(--color-neutral-100); border: 1px dashed var(--color-neutral-300); display: flex; align-items: center; justify-content: center; font-size: 12px; color: var(--color-neutral-500); text-align: center; padding: 8px;">
                                                    Belum diunggah
                                                </div>
                                            @elseif($isWsImage)
                                                <div style="width: 120px; height: 120px; border-radius: 8px; overflow: hidden; border: 1px solid var(--color-neutral-200); background: #000000; display: flex; align-items: center; justify-content: center;">
                                                    <a href="{{ route('admin.bengkel.document', ['id' => $v->id, 'type' => 'workshop_photo']) }}" target="_blank" title="Buka tab baru" style="display: block; width: 120px; height: 120px;">
                                                        <img src="{{ route('admin.bengkel.document', ['id' => $v->id, 'type' => 'workshop_photo']) }}" alt="Foto Bengkel" style="width: 120px; height: 120px; object-fit: cover;">
                                                    </a>
                                                </div>
                                            @else
                                                <div style="width: 120px; height: 120px; border-radius: 8px; background: var(--color-neutral-100); border: 1px solid var(--color-neutral-200); display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; padding: 8px; text-align: center;">
                                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--color-navy);">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                                        <polyline points="14 2 14 8 20 8"></polyline>
                                                    </svg>
                                                    <a href="{{ route('admin.bengkel.document', ['id' => $v->id, 'type' => 'workshop_photo']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; width: 100%; justify-content: center;">
                                                        Buka tab baru
                                                    </a>
                                                </div>
                                            @endif
                                            <div style="font-size: 11px; color: var(--color-neutral-500);">Dokumen Fisik Bengkel</div>
                                        </div>
                                    </div>

                                    <!-- Modal Footer -->
                                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 14px 24px; background: var(--color-neutral-50); border-top: 1px solid var(--color-neutral-200);">
                                        <a href="{{ route('admin.bengkel.show', $v->id) }}" class="btn btn-navy" style="font-size: 12px; padding: 6px 14px;">
                                            Lihat Detail Lengkap &raquo;
                                        </a>
                                        <button type="button" class="btn btn-outline" style="font-size: 12px; padding: 6px 14px;" onclick="closePreviewModal('modal-preview-{{ $v->id }}')">
                                            Tutup
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 48px 20px; color: var(--color-neutral-500);">
                            <div style="font-size: 15px; font-weight: 600; margin-bottom: 6px; color: var(--color-neutral-700);">Tidak ada pengajuan verifikasi ditemukan</div>
                            <div style="font-size: 13px;">Gunakan filter status lain atau ubah kata kunci pencarian.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 8px;">
        <div style="font-size: 13px; color: var(--color-neutral-500); font-weight: 500;">
            Menampilkan <strong style="color: var(--color-neutral-700);">{{ $verifications->firstItem() ?? 0 }}</strong> - <strong style="color: var(--color-neutral-700);">{{ $verifications->lastItem() ?? 0 }}</strong> dari <strong style="color: var(--color-navy);">{{ $verifications->total() }}</strong> pengajuan
        </div>
        <div>
            {{ $verifications->links('admin.layouts.pagination') }}
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function openPreviewModal(modalId) {
        var modal = document.getElementById(modalId);
        if (modal) {
            modal.style.display = 'flex';
        }
    }

    function closePreviewModal(modalId) {
        var modal = document.getElementById(modalId);
        if (modal) {
            modal.style.display = 'none';
        }
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-preview-backdrop').forEach(function (m) {
                m.style.display = 'none';
            });
        }
    });
</script>
@endpush
