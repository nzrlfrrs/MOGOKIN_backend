@extends('admin.layouts.app')

@section('title', 'Detail Berkas — ' . ($verification->user->workshop_name ?? 'Bengkel Mitra'))
@section('page_title', 'Detail Data Bengkel')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">
    <!-- Top Action Bar -->
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <a href="{{ route('admin.bengkel.index') }}" class="btn btn-outline" style="padding: 8px 14px;">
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
    @else
        <!-- Banner SLA Countdown Peninjauan Berkas (Target Demo & Standar Operasional Cepat) -->
        <div id="sla-countdown-banner" style="background: linear-gradient(135deg, #FFFBEB 0%, #FEF3C7 100%); border: 1px solid #FCD34D; border-radius: 14px; padding: 18px 24px; color: #92400E; display: flex; flex-direction: column; gap: 10px; box-shadow: 0 2px 4px rgba(217, 119, 6, 0.06);">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 38px; height: 38px; border-radius: 10px; background: rgba(217, 119, 6, 0.15); display: flex; align-items: center; justify-content: center; color: #B45309; flex-shrink: 0;">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 16 14"></polyline>
                        </svg>
                    </div>
                    <div>
                        <div style="font-weight: 700; font-size: 14px; color: #78350F; display: flex; align-items: center; gap: 8px;">
                            <span>Target SLA Peninjauan Berkas:</span>
                            @php
                                $slaDuration = 7 * 86400;
                                $elapsedSeconds = $verification->created_at ? $verification->created_at->diffInSeconds(now()) : 0;
                                $secondsLeft = max(0, $slaDuration - $elapsedSeconds);
                                $daysLeft = floor($secondsLeft / 86400);
                                $hoursLeft = floor(($secondsLeft % 86400) / 3600);
                                $minutesLeft = floor(($secondsLeft % 3600) / 60);
                            @endphp
                            <span id="sla-timer-text" style="font-family: monospace; font-size: 18px; font-weight: 800; color: #B45309; background: #FFFFFF; padding: 2px 10px; border-radius: 6px; border: 1px solid #FDE68A;">
                                @if($secondsLeft > 0)
                                    {{ $daysLeft }} Hari {{ $hoursLeft }} Jam {{ $minutesLeft }} Menit
                                @else
                                    00:00:00 (Kadaluarsa)
                                @endif
                            </span>
                        </div>
                        <div id="sla-subtext" style="font-size: 12px; color: #92400E; margin-top: 2px;">
                            Batas waktu tinjauan berkas mitra baru maksimal 7 hari sejak pengajuan. Sistem akan otomatis menolak jika melewati batas waktu (auto-reject expired).
                        </div>
                    </div>
                </div>
                <div style="display: flex; gap: 8px;">
                    <button type="button" id="btn-reset-sla" onclick="resetSlaTimer()" style="background: #FFFFFF; border: 1px solid #FCD34D; color: #B45309; font-weight: 600; font-size: 12px; padding: 6px 12px; border-radius: 8px; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path>
                        </svg>
                        Reset 7 Hari
                    </button>
                </div>
            </div>
            <!-- Progress Bar Countdown -->
            <div style="width: 100%; height: 6px; background: rgba(217, 119, 6, 0.15); border-radius: 999px; overflow: hidden;">
                <div id="sla-progress-bar" style="width: 100%; height: 100%; background: #D97706; transition: width 1s linear; border-radius: 999px;"></div>
            </div>
        </div>
    @endif

    <!-- Tabs Navigasi Data Bengkel -->
    <div style="display: flex; gap: 8px; border-bottom: 2px solid var(--color-neutral-200); padding-bottom: 0;">
        <button type="button" id="tab-btn-docs" onclick="switchWorkshopTab('docs')" style="padding: 10px 20px; font-weight: 700; font-size: 14px; border: none; background: transparent; cursor: pointer; border-bottom: 3px solid var(--color-brand-red); color: var(--color-brand-red); margin-bottom: -2px; display: flex; align-items: center; gap: 8px;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
            </svg>
            <span>Profil & Berkas Legalitas</span>
        </button>
        <button type="button" id="tab-btn-transactions" onclick="switchWorkshopTab('transactions')" style="padding: 10px 20px; font-weight: 600; font-size: 14px; border: none; background: transparent; cursor: pointer; border-bottom: 3px solid transparent; color: var(--color-neutral-600); margin-bottom: -2px; display: flex; align-items: center; gap: 8px;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                <line x1="2" y1="10" x2="22" y2="10"></line>
            </svg>
            <span>Riwayat Transaksi & Order ({{ $totalOrders }})</span>
        </button>
    </div>

    <!-- TAB 1: Profil & Berkas Verifikasi Legalitas -->
    <div id="tab-content-docs" style="display: block;">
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

                    <div>
                        <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.04em;">Titik Koordinat GPS</div>
                        <div style="color: var(--color-neutral-700); margin-top: 3px; font-family: monospace;">
                            {{ $verification->user->latitude ?? '-' }}, {{ $verification->user->longitude ?? '-' }}
                        </div>
                    </div>
                </div>

                <!-- Panel Eksekusi Aksi Admin -->
                <div style="margin-top: 28px; padding-top: 20px; border-top: 1px solid var(--color-neutral-200); display: flex; flex-direction: column; gap: 12px;">
                    <div style="font-size: 12px; font-weight: 700; color: var(--color-navy); text-transform: uppercase; letter-spacing: 0.04em;">Aksi Administrator</div>
                    
                    <!-- Tombol Setujui -->
                    @if($verification->verification_status !== 'approved')
                        <form action="{{ route('admin.bengkel.approve', $verification->id) }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin MENYETUJUI verifikasi bengkel ini?');">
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

            <!-- Card 2: Empat Dokumen Legalitas (Minimal KTP + Foto Fisik Bengkel) -->
            <div style="display: flex; flex-direction: column; gap: 20px;">
                <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                    <div style="margin-bottom: 16px; padding: 12px 16px; background-color: var(--color-blue-bg); border: 1px solid #BFDBFE; border-radius: 10px; font-size: 12px; color: #1E40AF; line-height: 1.5;">
                        <strong>Ketentuan Verifikasi:</strong> Verifikasi minimal mensyaratkan <strong>KTP Pemilik</strong> dan <strong>Foto Fisik Bengkel</strong>. Berkas NIB/SIUP dan Sertifikat Keahlian bersifat opsional/pelengkap.
                    </div>

                    <h2 style="font-size: 15px; font-weight: 700; color: var(--color-navy); margin-bottom: 20px; border-bottom: 1px solid var(--color-neutral-200); padding-bottom: 12px; display: flex; justify-content: space-between; align-items: center;">
                        <span>Berkas Legalitas Bengkel</span>
                        <span style="font-size: 12px; color: var(--color-neutral-500); font-weight: normal;">Semua berkas terlindungi otentikasi admin</span>
                    </h2>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                        <!-- Dokumen 1: KTP Pemilik (Wajib) -->
                        <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div style="font-weight: 700; font-size: 13px; color: var(--color-navy);">1. KTP Pemilik <span style="color: var(--color-brand-red); font-size: 11px;">(Wajib)</span></div>
                                @if($verification->id_card_photo)
                                    <span class="badge badge-success" style="font-size: 10px;">Tersedia</span>
                                @else
                                    <span class="badge badge-warning" style="font-size: 10px;">Belum Ada</span>
                                @endif
                            </div>
                            <div style="background-color: var(--color-neutral-100); border-radius: 8px; overflow: hidden; height: 180px; display: flex; align-items: center; justify-content: center;">
                                @if($verification->id_card_photo)
                                    <img src="{{ route('admin.bengkel.document', ['id' => $verification->id, 'type' => 'id_card']) }}" alt="KTP Pemilik" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                                @else
                                    <div style="text-align: center; color: var(--color-neutral-500); font-size: 12px; padding: 20px;">
                                        Berkas KTP belum diunggah
                                    </div>
                                @endif
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                                <span style="font-size: 11px; color: var(--color-neutral-500);">NIK: {{ $verification->id_card_number ?? 'Belum diisi' }}</span>
                                @if($verification->id_card_photo)
                                    <a href="{{ route('admin.bengkel.document', ['id' => $verification->id, 'type' => 'id_card']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">Buka Penuh</a>
                                @endif
                            </div>
                        </div>

                        <!-- Dokumen 2: Foto Fisik Bengkel (Wajib) -->
                        <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div style="font-weight: 700; font-size: 13px; color: var(--color-navy);">2. Foto Fisik Bengkel <span style="color: var(--color-brand-red); font-size: 11px;">(Wajib)</span></div>
                                @if($verification->workshop_photo)
                                    <span class="badge badge-success" style="font-size: 10px;">Tersedia</span>
                                @else
                                    <span class="badge badge-warning" style="font-size: 10px;">Belum Ada</span>
                                @endif
                            </div>
                            <div style="background-color: var(--color-neutral-100); border-radius: 8px; overflow: hidden; height: 180px; display: flex; align-items: center; justify-content: center;">
                                @if($verification->workshop_photo)
                                    <img src="{{ route('admin.bengkel.document', ['id' => $verification->id, 'type' => 'workshop_photo']) }}" alt="Foto Fisik Bengkel" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                                @else
                                    <div style="text-align: center; color: var(--color-neutral-500); font-size: 12px; padding: 20px;">
                                        Foto fisik bengkel belum diunggah
                                    </div>
                                @endif
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                                <span style="font-size: 11px; color: var(--color-neutral-500);">Verifikasi Alamat Fisik</span>
                                @if($verification->workshop_photo)
                                    <a href="{{ route('admin.bengkel.document', ['id' => $verification->id, 'type' => 'workshop_photo']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">Buka Penuh</a>
                                @endif
                            </div>
                        </div>

                        <!-- Dokumen 3: NIB / SIUP Usaha (Opsional) -->
                        <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div style="font-weight: 700; font-size: 13px; color: var(--color-navy);">3. NIB / SIUP <span style="color: var(--color-neutral-500); font-size: 11px;">(Opsional)</span></div>
                                @if($verification->business_permit)
                                    <span class="badge badge-success" style="font-size: 10px;">Tersedia</span>
                                @else
                                    <span class="badge badge-warning" style="font-size: 10px;">Belum Ada</span>
                                @endif
                            </div>
                            <div style="background-color: var(--color-neutral-100); border-radius: 8px; overflow: hidden; height: 180px; display: flex; align-items: center; justify-content: center;">
                                @if($verification->business_permit)
                                    <img src="{{ route('admin.bengkel.document', ['id' => $verification->id, 'type' => 'business_permit']) }}" alt="NIB SIUP" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                                @else
                                    <div style="text-align: center; color: var(--color-neutral-500); font-size: 12px; padding: 20px;">
                                        Berkas NIB tidak dilampirkan (Opsional)
                                    </div>
                                @endif
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                                <span style="font-size: 11px; color: var(--color-neutral-500);">Legalitas Usaha</span>
                                @if($verification->business_permit)
                                    <a href="{{ route('admin.bengkel.document', ['id' => $verification->id, 'type' => 'business_permit']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">Buka Penuh</a>
                                @endif
                            </div>
                        </div>

                        <!-- Dokumen 4: Sertifikat Keahlian Mekanik (Opsional) -->
                        <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div style="font-weight: 700; font-size: 13px; color: var(--color-navy);">4. Sertifikat Mekanik <span style="color: var(--color-neutral-500); font-size: 11px;">(Opsional)</span></div>
                                @if($verification->mechanic_certificate)
                                    <span class="badge badge-success" style="font-size: 10px;">Tersedia</span>
                                @else
                                    <span class="badge badge-warning" style="font-size: 10px;">Belum Ada</span>
                                @endif
                            </div>
                            <div style="background-color: var(--color-neutral-100); border-radius: 8px; overflow: hidden; height: 180px; display: flex; align-items: center; justify-content: center;">
                                @if($verification->mechanic_certificate)
                                    <img src="{{ route('admin.bengkel.document', ['id' => $verification->id, 'type' => 'mechanic_certificate']) }}" alt="Sertifikat Keahlian Mekanik" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                                @else
                                    <div style="text-align: center; color: var(--color-neutral-500); font-size: 12px; padding: 20px;">
                                        Sertifikat tidak dilampirkan (Opsional)
                                    </div>
                                @endif
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                                <span style="font-size: 11px; color: var(--color-neutral-500);">Standar Kompetensi</span>
                                @if($verification->mechanic_certificate)
                                    <a href="{{ route('admin.bengkel.document', ['id' => $verification->id, 'type' => 'mechanic_certificate']) }}" target="_blank" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">Buka Penuh</a>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: Riwayat Transaksi & Order Bengkel Ini -->
    <div id="tab-content-transactions" style="display: none; flex-direction: column; gap: 20px;">
        <!-- Metrik Finansial Bengkel Ini -->
        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px;">
            <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
                <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase;">Total Order Diterima</div>
                <div style="font-size: 24px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">{{ $totalOrders }}</div>
                <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Permintaan servis darurat</div>
            </div>

            <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
                <div style="font-size: 11px; font-weight: 700; color: var(--color-green); text-transform: uppercase;">Total Penghasilan Mitra (90%)</div>
                <div style="font-size: 24px; font-weight: 800; color: var(--color-green); margin-top: 6px;">Rp {{ number_format($totalEarnings, 0, ',', '.') }}</div>
                <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Bersih setelah potongan komisi 10%</div>
            </div>

            <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 14px; padding: 18px 20px;">
                <div style="font-size: 11px; font-weight: 700; color: var(--color-amber); text-transform: uppercase;">Rating Rata-Rata Bengkel</div>
                <div style="font-size: 24px; font-weight: 800; color: var(--color-amber); margin-top: 6px; display: flex; align-items: center; gap: 6px;">
                    <svg width="22" height="22" viewBox="0 0 20 20" fill="#D97706"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                    <span>{{ $avgRating > 0 ? $avgRating : 'Belum Ada' }}</span>
                </div>
                <div style="font-size: 11px; color: var(--color-neutral-500); margin-top: 4px;">Berdasarkan ulasan pengendara</div>
            </div>
        </div>

        <!-- Tabel Riwayat Order Bengkel Ini -->
        <div class="admin-table-container">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th style="width: 170px;">Kode Order</th>
                        <th style="width: 180px;">Pengendara</th>
                        <th style="width: 180px;">Masalah & Kendaraan</th>
                        <th style="width: 140px;">Total Biaya</th>
                        <th style="width: 140px;">Hak Mitra (90%)</th>
                        <th style="width: 120px;">Status Bayar</th>
                        <th style="width: 100px;">Ulasan</th>
                        <th style="width: 100px; text-align: right;">Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr>
                            <td>
                                <div style="font-weight: 700; color: var(--color-navy); font-family: monospace;">{{ $order->service_code }}</div>
                                <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $order->created_at->format('d/m/Y H:i') }} WIB</div>
                            </td>
                            <td>
                                <div style="font-weight: 600; color: var(--color-neutral-700);">{{ $order->user->name ?? 'User #' . $order->user_id }}</div>
                                <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $order->user->phone ?? '-' }}</div>
                            </td>
                            <td>
                                <div style="font-weight: 600; color: var(--color-neutral-700); text-transform: capitalize;">{{ str_replace('_', ' ', $order->problem_type) }}</div>
                                <div style="font-size: 11px; color: var(--color-neutral-500);">{{ $order->vehicle?->plate ?? '-' }}</div>
                            </td>
                            <td>
                                @if($order->payment)
                                    <div style="font-weight: 700; color: var(--color-navy);">Rp {{ number_format($order->payment->amount, 0, ',', '.') }}</div>
                                    <div style="font-size: 11px; color: var(--color-neutral-500); text-transform: uppercase;">{{ $order->payment->payment_method }}</div>
                                @else
                                    <span style="color: var(--color-neutral-400); font-size: 12px;">-</span>
                                @endif
                            </td>
                            <td>
                                @if($order->payment)
                                    <div style="font-weight: 700; color: var(--color-green);">Rp {{ number_format($order->payment->mitra_earnings, 0, ',', '.') }}</div>
                                @else
                                    <span style="color: var(--color-neutral-400); font-size: 12px;">-</span>
                                @endif
                            </td>
                            <td>
                                @if($order->payment && $order->payment->payment_status === 'paid')
                                    <span class="badge badge-success" style="font-size: 10px;">Lunas</span>
                                @elseif($order->payment && $order->payment->payment_status === 'failed')
                                    <span class="badge badge-danger" style="font-size: 10px;">Gagal</span>
                                @elseif($order->payment)
                                    <span class="badge badge-warning" style="font-size: 10px;">Menunggu</span>
                                @else
                                    <span style="font-size: 11px; color: var(--color-neutral-400);">Belum Ditagih</span>
                                @endif
                            </td>
                            <td>
                                @if($order->review)
                                    <span style="font-weight: 700; color: #D97706; font-size: 12px; display: inline-flex; align-items: center; gap: 3px;">
                                        <svg width="13" height="13" viewBox="0 0 20 20" fill="#D97706"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                                        {{ $order->review->rating }}/5
                                    </span>
                                @else
                                    <span style="font-size: 11px; color: var(--color-neutral-400);">Belum ada</span>
                                @endif
                            </td>
                            <td style="text-align: right;">
                                <a href="{{ route('admin.orders.show', $order->id) }}" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">
                                    Buka
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 36px 20px; color: var(--color-neutral-500);">
                                <div style="font-weight: 600; color: var(--color-neutral-700);">Belum Ada Transaksi</div>
                                <div style="font-size: 12px; margin-top: 4px;">Bengkel ini belum memiliki riwayat pesanan servis darurat yang selesai.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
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

        <form action="{{ route('admin.bengkel.reject', $verification->id) }}" method="POST">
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

@push('scripts')
<script>
    function switchWorkshopTab(tab) {
        const docsTab = document.getElementById('tab-content-docs');
        const txTab = document.getElementById('tab-content-transactions');
        const btnDocs = document.getElementById('tab-btn-docs');
        const btnTx = document.getElementById('tab-btn-transactions');

        if (tab === 'docs') {
            docsTab.style.display = 'block';
            txTab.style.display = 'none';

            btnDocs.style.borderBottom = '3px solid var(--color-brand-red)';
            btnDocs.style.color = 'var(--color-brand-red)';
            btnDocs.style.fontWeight = '700';

            btnTx.style.borderBottom = '3px solid transparent';
            btnTx.style.color = 'var(--color-neutral-600)';
            btnTx.style.fontWeight = '600';
        } else {
            docsTab.style.display = 'none';
            txTab.style.display = 'flex';

            btnTx.style.borderBottom = '3px solid var(--color-brand-red)';
            btnTx.style.color = 'var(--color-brand-red)';
            btnTx.style.fontWeight = '700';

            btnDocs.style.borderBottom = '3px solid transparent';
            btnDocs.style.color = 'var(--color-neutral-600)';
            btnDocs.style.fontWeight = '600';
        }
    }

    // Countdown SLA Peninjauan Berkas 7 Hari (Auto-reject Expired)
    const slaDurationSeconds = 7 * 24 * 60 * 60;
    const createdAtTimestamp = {{ $verification->created_at ? $verification->created_at->timestamp * 1000 : 'Date.now()' }};
    const expiresAtTimestamp = createdAtTimestamp + (slaDurationSeconds * 1000);

    let slaRemaining = Math.max(0, Math.floor((expiresAtTimestamp - Date.now()) / 1000));
    let slaInterval = null;
    const slaTimerText = document.getElementById('sla-timer-text');
    const slaProgressBar = document.getElementById('sla-progress-bar');
    const slaSubtext = document.getElementById('sla-subtext');

    function formatSlaDisplay(totalSeconds) {
        if (totalSeconds <= 0) return "00:00:00 (Kadaluarsa)";
        const days = Math.floor(totalSeconds / 86400);
        const hours = Math.floor((totalSeconds % 86400) / 3600);
        const minutes = Math.floor((totalSeconds % 3600) / 60);
        const seconds = totalSeconds % 60;

        if (days > 0) {
            return `${days} Hari ${hours} Jam ${minutes} Menit`;
        }
        const pad = (n) => (n < 10 ? '0' : '') + n;
        return `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
    }

    function startSlaTimer() {
        if (!slaTimerText) return;
        if (slaInterval) clearInterval(slaInterval);

        function updateUI() {
            if (slaRemaining <= 0) {
                if (slaInterval) clearInterval(slaInterval);
                slaTimerText.textContent = "00:00:00 (Kadaluarsa)";
                if (slaProgressBar) {
                    slaProgressBar.style.width = "0%";
                    slaProgressBar.style.background = "var(--color-brand-red)";
                }
                slaTimerText.style.color = "var(--color-brand-red)";
                slaTimerText.style.borderColor = "#FCA5A5";
                if (slaSubtext) {
                    slaSubtext.innerHTML = "<strong style='color: var(--color-brand-red);'>⚠️ Batas waktu SLA 7 hari telah kadaluarsa:</strong> Pengajuan bengkel ini otomatis ditolak oleh sistem (auto-reject expired).";
                }
            } else {
                slaTimerText.textContent = formatSlaDisplay(slaRemaining);
                if (slaProgressBar) {
                    const percent = Math.min(100, Math.max(0, (slaRemaining / slaDurationSeconds) * 100));
                    slaProgressBar.style.width = percent + "%";
                }
            }
        }

        updateUI();

        slaInterval = setInterval(function() {
            slaRemaining--;
            updateUI();
        }, 1000);
    }

    function resetSlaTimer() {
        slaRemaining = slaDurationSeconds;
        if (slaTimerText) {
            slaTimerText.textContent = "7 Hari 0 Jam 0 Menit";
            slaTimerText.style.color = "#B45309";
            slaTimerText.style.borderColor = "#FDE68A";
        }
        if (slaProgressBar) {
            slaProgressBar.style.width = "100%";
            slaProgressBar.style.background = "#D97706";
        }
        if (slaSubtext) {
            slaSubtext.textContent = "Batas waktu tinjauan berkas mitra baru maksimal 7 hari sejak pengajuan. Sistem akan otomatis menolak jika melewati batas waktu (auto-reject expired).";
        }
        startSlaTimer();
    }

    document.addEventListener('DOMContentLoaded', function() {
        startSlaTimer();
    });
</script>
@endpush
@endsection
