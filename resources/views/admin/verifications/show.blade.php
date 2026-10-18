@extends('admin.layouts.app')

@section('title', 'Detail Berkas — ' . ($verification->user->workshop_name ?? 'Bengkel Mitra'))
@section('page_title', 'Verifikasi Berkas Legalitas Bengkel')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">
    <!-- Top Action Bar -->
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <a href="{{ route('admin.verifikasi.index') }}" class="btn btn-outline" style="padding: 8px 14px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="19" y1="12" x2="5" y2="12"></line>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                <span>Kembali ke Daftar</span>
            </a>
            <div>
                <h1 style="font-size: 20px; font-weight: 800; color: var(--color-navy); margin: 0;">{{ $verification->user->workshop_name ?? 'Bengkel Mitra' }}</h1>
                <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 2px;">
                    Diajukan pada {{ $verification->created_at->format('d F Y, H:i') }} WIB
                </div>
            </div>
        </div>

        <div>
            @if($verification->verification_status === 'approved')
                <span class="badge badge-success" style="font-size: 13px; padding: 6px 16px;">
                    <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                    </svg>
                    Terverifikasi (Disetujui)
                </span>
            @elseif($verification->verification_status === 'rejected')
                <span class="badge badge-danger" style="font-size: 13px; padding: 6px 16px;">
                    <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/>
                    </svg>
                    Pengajuan Ditolak
                </span>
            @else
                <span class="badge badge-warning" style="font-size: 13px; padding: 6px 16px;">
                    <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"/>
                    </svg>
                    Menunggu Verifikasi Admin
                </span>
            @endif
        </div>
    </div>

    <!-- Status Feedback Banner jika Ditolak -->
    @if($verification->verification_status === 'rejected')
        <div style="background-color: #FEF2F2; border: 1px solid #FECACA; border-radius: 14px; padding: 18px 24px; color: #991B1B;">
            <div style="font-weight: 700; font-size: 14px; margin-bottom: 4px; display: flex; align-items: center; gap: 8px;">
                <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                </svg>
                Pengajuan Ini Ditolak pada {{ $verification->verified_at ? $verification->verified_at->format('d M Y, H:i') : '-' }} WIB
            </div>
            <div style="font-size: 13px; margin-top: 4px; line-height: 1.5;">
                <strong>Alasan Penolakan:</strong> {{ $verification->rejection_reason }}
            </div>
        </div>
    @elseif($verification->verification_status === 'approved')
        <div style="background-color: var(--color-green-bg); border: 1px solid #BBF7D0; border-radius: 14px; padding: 18px 24px; color: #166534;">
            <div style="font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: 8px;">
                <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                </svg>
                Pengajuan Telah Disetujui Resmi pada {{ $verification->verified_at ? $verification->verified_at->format('d M Y, H:i') : '-' }} WIB
            </div>
            <div style="font-size: 13px; margin-top: 4px;">
                Bengkel mitra ini aktif dan dapat menerima panggilan darurat dari pengguna MOGOKIN.
            </div>
        </div>
    @endif

    <div style="display: grid; grid-template-columns: 360px 1fr; gap: 24px; align-items: start;">
        <!-- Card 1: Identitas Bengkel & Pemilik -->
        <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
            <h2 style="font-size: 15px; font-weight: 700; color: var(--color-navy); margin-bottom: 20px; border-bottom: 1px solid var(--color-neutral-200); padding-bottom: 12px;">
                Identitas Pemilik & Bengkel
            </h2>

            <div style="display: flex; flex-direction: column; gap: 16px; font-size: 13px;">
                <div>
                    <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.04em;">Nama Bengkel</div>
                    <div style="font-weight: 700; color: var(--color-navy); margin-top: 3px; font-size: 14px;">{{ $verification->user->workshop_name ?? '-' }}</div>
                </div>

                <div>
                    <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.04em;">Nama Pemilik / Penanggung Jawab</div>
                    <div style="font-weight: 600; color: var(--color-neutral-700); margin-top: 3px;">{{ $verification->user->name }}</div>
                </div>

                <div>
                    <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.04em;">Nomor KTP (NIK)</div>
                    <div style="font-family: monospace; font-weight: 600; color: var(--color-navy); margin-top: 3px; font-size: 14px;">{{ $verification->id_card_number }}</div>
                </div>

                <div>
                    <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.04em;">Email Resmi</div>
                    <div style="color: var(--color-neutral-700); margin-top: 3px;">{{ $verification->user->email }}</div>
                </div>

                <div>
                    <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.04em;">Nomor Telepon</div>
                    <div style="color: var(--color-neutral-700); margin-top: 3px;">{{ $verification->user->phone ?? '-' }}</div>
                </div>

                <div>
                    <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.04em;">Alamat Fisik Bengkel</div>
                    <div style="color: var(--color-neutral-700); margin-top: 3px; line-height: 1.5;">{{ $verification->user->workshop_address ?? '-' }}</div>
                </div>
            </div>

            <!-- Panel Eksekusi Aksi Admin -->
            <div style="margin-top: 28px; padding-top: 20px; border-top: 1px solid var(--color-neutral-200); display: flex; flex-direction: column; gap: 12px;">
                <div style="font-size: 12px; font-weight: 700; color: var(--color-navy); text-transform: uppercase; letter-spacing: 0.04em;">Aksi Administrator</div>
                
                <!-- Tombol Setujui -->
                @if($verification->verification_status !== 'approved')
                    <form action="{{ route('admin.verifikasi.approve', $verification->id) }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin MENYETUJUI verifikasi bengkel ini?');">
                        @csrf
                        <button type="submit" class="btn btn-success" style="width: 100%; justify-content: center; padding: 12px;">
                            <svg width="16" height="16" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                            </svg>
                            <span>Setujui Pengajuan</span>
                        </button>
                    </form>
                @endif

                <!-- Tombol Buka Form Tolak -->
                <button type="button" onclick="document.getElementById('reject-form-modal').style.display='block'" class="btn btn-danger" style="width: 100%; justify-content: center; padding: 12px;">
                    <svg width="16" height="16" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/>
                    </svg>
                    <span>Tolak Pengajuan</span>
                </button>
            </div>
        </div>

        <!-- Card 2: Empat Dokumen Legalitas (Grid 2x2) -->
        <div style="display: flex; flex-direction: column; gap: 20px;">
            <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                <h2 style="font-size: 15px; font-weight: 700; color: var(--color-navy); margin-bottom: 20px; border-bottom: 1px solid var(--color-neutral-200); padding-bottom: 12px; display: flex; justify-content: space-between; align-items: center;">
                    <span>Empat Berkas Legalitas Wajib</span>
                    <span style="font-size: 12px; color: var(--color-neutral-500); font-weight: normal;">Semua berkas terlindungi otentikasi admin</span>
                </h2>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <!-- Dokumen 1: KTP Pemilik -->
                    <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div style="font-weight: 700; font-size: 13px; color: var(--color-navy);">1. KTP Pemilik</div>
                            <span class="badge badge-success" style="font-size: 10px;">Tersedia</span>
                        </div>
                        <div style="background-color: var(--color-neutral-100); border-radius: 8px; overflow: hidden; height: 180px; display: flex; align-items: center; justify-content: center;">
                            <img src="{{ route('admin.verifikasi.document', ['id' => $verification->id, 'type' => 'id_card']) }}" alt="KTP Pemilik" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                            <span style="font-size: 11px; color: var(--color-neutral-500);">NIK: {{ $verification->id_card_number }}</span>
                            <a href="{{ route('admin.verifikasi.document', ['id' => $verification->id, 'type' => 'id_card']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">Buka Penuh</a>
                        </div>
                    </div>

                    <!-- Dokumen 2: NIB / SIUP -->
                    <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div style="font-weight: 700; font-size: 13px; color: var(--color-navy);">2. NIB / SIUP Usaha</div>
                            @if($verification->business_permit)
                                <span class="badge badge-success" style="font-size: 10px;">Tersedia</span>
                            @else
                                <span class="badge badge-danger" style="font-size: 10px;">Belum Ada</span>
                            @endif
                        </div>
                        <div style="background-color: var(--color-neutral-100); border-radius: 8px; overflow: hidden; height: 180px; display: flex; align-items: center; justify-content: center;">
                            @if($verification->business_permit)
                                <img src="{{ route('admin.verifikasi.document', ['id' => $verification->id, 'type' => 'business_permit']) }}" alt="NIB SIUP" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                            @else
                                <div style="text-align: center; color: var(--color-neutral-500); font-size: 12px;">
                                    Berkas NIB belum diunggah mitra
                                </div>
                            @endif
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                            <span style="font-size: 11px; color: var(--color-neutral-500);">Legalitas Usaha</span>
                            @if($verification->business_permit)
                                <a href="{{ route('admin.verifikasi.document', ['id' => $verification->id, 'type' => 'business_permit']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">Buka Penuh</a>
                            @endif
                        </div>
                    </div>

                    <!-- Dokumen 3: Foto Fisik Bengkel -->
                    <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div style="font-weight: 700; font-size: 13px; color: var(--color-navy);">3. Foto Fisik Bengkel</div>
                            <span class="badge badge-success" style="font-size: 10px;">Tersedia</span>
                        </div>
                        <div style="background-color: var(--color-neutral-100); border-radius: 8px; overflow: hidden; height: 180px; display: flex; align-items: center; justify-content: center;">
                            <img src="{{ route('admin.verifikasi.document', ['id' => $verification->id, 'type' => 'workshop_photo']) }}" alt="Foto Fisik Bengkel" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                            <span style="font-size: 11px; color: var(--color-neutral-500);">Verifikasi Alamat Fisik</span>
                            <a href="{{ route('admin.verifikasi.document', ['id' => $verification->id, 'type' => 'workshop_photo']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">Buka Penuh</a>
                        </div>
                    </div>

                    <!-- Dokumen 4: Sertifikat Keahlian Mekanik -->
                    <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div style="font-weight: 700; font-size: 13px; color: var(--color-navy);">4. Sertifikat Keahlian Mekanik</div>
                            @if($verification->mechanic_certificate)
                                <span class="badge badge-success" style="font-size: 10px;">Tersedia</span>
                            @else
                                <span class="badge badge-warning" style="font-size: 10px;">Opsional / Belum Ada</span>
                            @endif
                        </div>
                        <div style="background-color: var(--color-neutral-100); border-radius: 8px; overflow: hidden; height: 180px; display: flex; align-items: center; justify-content: center;">
                            @if($verification->mechanic_certificate)
                                <img src="{{ route('admin.verifikasi.document', ['id' => $verification->id, 'type' => 'mechanic_certificate']) }}" alt="Sertifikat Keahlian Mekanik" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                            @else
                                <div style="text-align: center; color: var(--color-neutral-500); font-size: 12px;">
                                    Sertifikat belum diunggah
                                </div>
                            @endif
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                            <span style="font-size: 11px; color: var(--color-neutral-500);">Standar Kompetensi</span>
                            @if($verification->mechanic_certificate)
                                <a href="{{ route('admin.verifikasi.document', ['id' => $verification->id, 'type' => 'mechanic_certificate']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">Buka Penuh</a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Dialog Penolakan Berkas -->
<div id="reject-form-modal" style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background-color: rgba(11, 27, 51, 0.6); z-index: 100; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 16px; max-width: 500px; width: 90%; margin: 100px auto; padding: 28px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin: 0;">Tolak Pengajuan Bengkel Mitra</h3>
            <button type="button" onclick="document.getElementById('reject-form-modal').style.display='none'" style="background: none; border: none; font-size: 20px; cursor: pointer; color: var(--color-neutral-500);">&times;</button>
        </div>
        <p style="font-size: 13px; color: var(--color-neutral-600); margin-bottom: 16px; line-height: 1.5;">
            Tuliskan alasan penolakan secara jelas agar mitra dapat memperbaiki dokumen berkasnya (misal: foto buram, NIB tidak valid).
        </p>

        <form action="{{ route('admin.verifikasi.reject', $verification->id) }}" method="POST">
            @csrf
            <div style="margin-bottom: 20px;">
                <label for="rejection_reason" style="display: block; font-size: 13px; font-weight: 600; color: var(--color-neutral-700); margin-bottom: 8px;">
                    Alasan Penolakan <span style="color: var(--color-brand-red);">*</span>
                </label>
                <textarea id="rejection_reason" name="rejection_reason" rows="4" required placeholder="Contoh: Foto KTP dan NIB yang diunggah buram dan tidak terbaca." style="width: 100%; border: 1px solid var(--color-neutral-200); border-radius: 10px; padding: 12px; font-size: 13px; font-family: inherit; outline: none;"></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="document.getElementById('reject-form-modal').style.display='none'" class="btn btn-outline">Batal</button>
                <button type="submit" class="btn btn-danger">Kirim Penolakan</button>
            </div>
        </form>
    </div>
</div>
@endsection
