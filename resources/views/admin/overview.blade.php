@extends('admin.layouts.app')

@section('title', 'Overview & Sebaran Montir Real-time')
@section('page_title', 'Ringkasan & Sebaran Montir')

@push('styles')
<!-- Leaflet OpenStreetMap Stylesheet -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
<style>
    #montir-map {
        height: 520px;
        width: 100%;
        border-radius: 16px;
        z-index: 10;
    }
    .leaflet-popup-content-wrapper {
        border-radius: 12px;
        box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
        padding: 4px;
    }
    .map-popup-title {
        font-weight: 700;
        font-size: 14px;
        color: var(--color-navy);
        margin-bottom: 4px;
    }
    .map-popup-text {
        font-size: 12px;
        color: var(--color-neutral-600);
        margin-bottom: 6px;
    }
</style>
@endpush

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">
    <!-- Top Filter Bar: Period Selector -->
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h1 style="font-size: 20px; font-weight: 800; color: var(--color-navy); margin: 0;">Dashboard Kinerja Layanan</h1>
            <p style="font-size: 13px; color: var(--color-neutral-500); margin: 2px 0 0 0;">
                Memantau armada montir siaga dan aktivitas transaksi secara langsung di area Semarang.
            </p>
        </div>

        <!-- Period Dropdown / Toggle Button -->
        <div style="display: flex; align-items: center; gap: 8px; background: var(--color-neutral-0); padding: 4px; border-radius: 12px; border: 1px solid var(--color-neutral-200);">
            <span style="font-size: 12px; font-weight: 600; color: var(--color-neutral-500); padding-left: 12px;">Periode:</span>
            <a href="{{ route('admin.overview', ['period' => 'today']) }}" 
               style="padding: 6px 14px; border-radius: 8px; font-size: 12px; font-weight: 600; text-decoration: none; transition: all 0.15s ease; {{ $period === 'today' ? 'background-color: var(--color-navy); color: #FFFFFF;' : 'color: var(--color-neutral-600);' }}">
                Hari Ini
            </a>
            <a href="{{ route('admin.overview', ['period' => 'week']) }}" 
               style="padding: 6px 14px; border-radius: 8px; font-size: 12px; font-weight: 600; text-decoration: none; transition: all 0.15s ease; {{ $period === 'week' ? 'background-color: var(--color-navy); color: #FFFFFF;' : 'color: var(--color-neutral-600);' }}">
                7 Hari
            </a>
            <a href="{{ route('admin.overview', ['period' => 'month']) }}" 
               style="padding: 6px 14px; border-radius: 8px; font-size: 12px; font-weight: 600; text-decoration: none; transition: all 0.15s ease; {{ $period === 'month' ? 'background-color: var(--color-navy); color: #FFFFFF;' : 'color: var(--color-neutral-600);' }}">
                Bulan Ini
            </a>
        </div>
    </div>

    <!-- 6 Metric Cards Grid -->
    <div class="metrics-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px;">
        <!-- Card 1: Montir Siaga -->
        <div class="metric-card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="metric-label">Montir Siaga</span>
                <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-green-bg); color: var(--color-green); display: flex; align-items: center; justify-content: center;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <circle cx="12" cy="12" r="3" fill="currentColor"></circle>
                    </svg>
                </span>
            </div>
            <div class="metric-value">{{ $montirAktifCount }}</div>
            <div style="font-size: 12px; color: var(--color-neutral-500); display: flex; align-items: center; gap: 6px;">
                <span style="width: 8px; height: 8px; border-radius: 50%; background-color: var(--color-green); display: inline-block;"></span>
                <span>Sedang online & standby di Semarang</span>
            </div>
        </div>

        <!-- Card 2: Montir Terdaftar -->
        <div class="metric-card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="metric-label">Montir Terdaftar</span>
                <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-blue-bg); color: var(--color-blue); display: flex; align-items: center; justify-content: center;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                </span>
            </div>
            <div class="metric-value">{{ $montirTerdaftarCount ?? \App\Models\User::where('role', 'mitra')->count() }}</div>
            <div style="font-size: 12px; color: var(--color-neutral-500); display: flex; align-items: center; gap: 6px;">
                <span>Total akun mitra bengkel terdaftar</span>
            </div>
        </div>

        <!-- Card 3: Montir Menunggu Acc -->
        <div class="metric-card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="metric-label">Montir Menunggu Acc</span>
                <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-amber-bg); color: var(--color-amber); display: flex; align-items: center; justify-content: center;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="12 6 12 12 16 14"></polyline>
                    </svg>
                </span>
            </div>
            <div class="metric-value">{{ $montirMenungguAccCount ?? \App\Models\User::where('role', 'mitra')->whereHas('verifications', fn($q) => $q->where('verification_status', 'pending'))->count() }}</div>
            <div style="font-size: 12px; color: var(--color-neutral-500); display: flex; align-items: center; gap: 6px;">
                <span>Pengajuan verifikasi berkas pending</span>
            </div>
        </div>

        <!-- Card 4: Permintaan Order -->
        <div class="metric-card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="metric-label">Order ({{ $periodLabel }})</span>
                <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-blue-bg); color: var(--color-blue); display: flex; align-items: center; justify-content: center;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                </span>
            </div>
            <div class="metric-value">{{ $orderCount }}</div>
            <div class="metric-delta" style="{{ $orderDelta >= 0 ? 'color: var(--color-green);' : 'color: var(--color-brand-red);' }}">
                @if($orderDelta >= 0)
                    <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12 7l4 4-1.41 1.41L13 10.83V17h-2v-6.17l-1.59 1.58L8 11l4-4z" clip-rule="evenodd"/></svg>
                    <span>+{{ $orderDelta }} dibanding periode lalu</span>
                @else
                    <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12 13l-4-4 1.41-1.41L11 9.17V3h2v6.17l1.59-1.58L16 9l-4 4z" clip-rule="evenodd"/></svg>
                    <span>{{ $orderDelta }} dibanding periode lalu</span>
                @endif
            </div>
        </div>

        <!-- Card 3: Volume Transaksi -->
        <div class="metric-card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="metric-label">Volume ({{ $periodLabel }})</span>
                <span style="width: 32px; height: 32px; border-radius: 8px; background: #FEF3C7; color: #D97706; display: flex; align-items: center; justify-content: center;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="12" y1="1" x2="12" y2="23"></line>
                        <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                    </svg>
                </span>
            </div>
            <div class="metric-value" style="font-size: 26px;">Rp {{ number_format($volumeTransaksi, 0, ',', '.') }}</div>
            <div class="metric-delta" style="{{ $volumeDelta >= 0 ? 'color: var(--color-green);' : 'color: var(--color-brand-red);' }}">
                <span>Total nilai pembayaran lunas</span>
            </div>
        </div>

        <!-- Card 4: Komisi Platform -->
        <div class="metric-card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="metric-label">Komisi Platform 10%</span>
                <span style="width: 32px; height: 32px; border-radius: 8px; background: rgba(225, 29, 46, 0.1); color: var(--color-brand-red); display: flex; align-items: center; justify-content: center;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                    </svg>
                </span>
            </div>
            <div class="metric-value" style="font-size: 26px; color: var(--color-brand-red);">Rp {{ number_format($feePlatform, 0, ',', '.') }}</div>
            <div style="font-size: 12px; color: var(--color-neutral-500);">
                10% dari total tagihan servis
            </div>
        </div>
    </div>

    <!-- Peta Sebaran Montir Real-time -->
    <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <div>
                <h2 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin: 0 0 4px 0;">Peta Sebaran Montir Siaga (Real-time)</h2>
                <div style="font-size: 12px; color: var(--color-neutral-500);">
                    Diperbarui otomatis setiap 30 detik melalui koordinat GPS armada di Semarang.
                </div>
            </div>

            <!-- Legenda Marker -->
            <div style="display: flex; align-items: center; gap: 16px; font-size: 12px; font-weight: 600;">
                <div style="display: flex; align-items: center; gap: 6px;">
                    <span style="width: 12px; height: 12px; border-radius: 50%; background-color: var(--color-green); display: inline-block; border: 2px solid white; box-shadow: 0 0 0 1px var(--color-green);"></span>
                    <span>Online (Siaga)</span>
                </div>
                <div style="display: flex; align-items: center; gap: 6px;">
                    <span style="width: 12px; height: 12px; border-radius: 50%; background-color: var(--color-neutral-500); display: inline-block; border: 2px solid white; box-shadow: 0 0 0 1px var(--color-neutral-500);"></span>
                    <span>Offline</span>
                </div>
                <div id="polling-indicator" style="font-size: 11px; color: var(--color-green); display: flex; align-items: center; gap: 4px;">
                    <span style="width: 6px; height: 6px; border-radius: 50%; background-color: var(--color-green); animation: pulse 1.5s infinite;"></span>
                    <span>Live Tracking</span>
                </div>
            </div>
        </div>

        <!-- Wadah Elemen Peta -->
        <div id="montir-map"></div>
    </div>
</div>
@endsection

@push('scripts')
<!-- Leaflet OpenStreetMap JavaScript -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Inisialisasi Peta Leaflet berpusat di Semarang
        const semarangCenter = [-6.9897, 110.4229];
        const map = L.map('montir-map').setView(semarangCenter, 13);

        // Tile Layer OpenStreetMap (Gratis, Tanpa API Key)
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);

        // Kustom Icon Marker untuk Online dan Offline
        const onlineIcon = L.divIcon({
            className: 'custom-div-icon',
            html: `<div style="background-color: #16A34A; width: 22px; height: 22px; border-radius: 50%; border: 3px solid #FFFFFF; box-shadow: 0 2px 6px rgba(0,0,0,0.3); display: flex; align-items: center; justify-content: center;">
                     <div style="width: 6px; height: 6px; border-radius: 50%; background-color: #FFFFFF;"></div>
                   </div>`,
            iconSize: [22, 22],
            iconAnchor: [11, 11]
        });

        const offlineIcon = L.divIcon({
            className: 'custom-div-icon',
            html: `<div style="background-color: #64748B; width: 20px; height: 20px; border-radius: 50%; border: 3px solid #FFFFFF; box-shadow: 0 2px 5px rgba(0,0,0,0.25);"></div>`,
            iconSize: [20, 20],
            iconAnchor: [10, 10]
        });

        let markersLayer = L.layerGroup().addTo(map);

        // Render data pertama dari sisi server (Blades)
        const initialData = @json($montirList);

        function updateMarkers(data) {
            markersLayer.clearLayers();

            if (!data || data.length === 0) return;

            data.forEach(m => {
                if (m.latitude && m.longitude) {
                    const icon = m.is_online ? onlineIcon : offlineIcon;
                    const statusBadge = m.is_online 
                        ? `<span style="background-color: #F0FDF4; color: #16A34A; border: 1px solid #BBF7D0; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 9999px;">ONLINE</span>`
                        : `<span style="background-color: #F1F5F9; color: #64748B; border: 1px solid #CBD5E1; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 9999px;">OFFLINE</span>`;

                    const popupContent = `
                        <div style="min-width: 180px; font-family: 'Plus Jakarta Sans', sans-serif;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                <strong style="font-size: 13px; color: #0B1B33;">${m.workshop_name}</strong>
                                ${statusBadge}
                            </div>
                            <div style="font-size: 12px; color: #475569; margin-bottom: 2px;">Montir: <strong>${m.name}</strong></div>
                            <div style="font-size: 11px; color: #64748B;">Kontak: ${m.phone}</div>
                        </div>
                    `;

                    const marker = L.marker([m.latitude, m.longitude], { icon: icon }).bindPopup(popupContent);
                    markersLayer.addLayer(marker);
                }
            });
        }

        updateMarkers(initialData);

        // Polling setiap 30 detik untuk memperbarui lokasi sebaran montir secara halus
        setInterval(function () {
            fetch("{{ route('admin.montir-sebaran') }}")
                .then(res => res.json())
                .then(res => {
                    if (res.success && res.data) {
                        updateMarkers(res.data);
                    }
                })
                .catch(err => console.error("Gagal memperbarui radar sebaran montir:", err));
        }, 30000);
    });
</script>
@endpush
