<script setup>
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import AdminLayout from '../../layouts/AdminLayout.vue';

const props = defineProps({
    period: { type: String, default: 'today' },
    periodLabel: { type: String, default: 'Hari Ini' },
    montirAktifCount: { type: Number, default: 0 },
    montirTerdaftarCount: { type: Number, default: 0 },
    montirMenungguAccCount: { type: Number, default: 0 },
    orderCount: { type: Number, default: 0 },
    orderDelta: { type: Number, default: 0 },
    volumeTransaksi: { type: Number, default: 0 },
    volumeDelta: { type: Number, default: 0 },
    feePlatform: { type: Number, default: 0 },
    feeDelta: { type: Number, default: 0 },
    montirList: { type: Array, default: () => [] },
});

const mapContainer = ref(null);
let map = null;
let markersLayer = null;
let pollTimer = null;
let pollController = null;

const semarangCenter = [-6.9897, 110.4229];

function formatRupiah(value) {
    return new Intl.NumberFormat('id-ID').format(Math.round(value || 0));
}

function selectPeriod(newPeriod) {
    if (newPeriod === props.period) return;
    router.get('/admin/overview', { period: newPeriod }, {
        preserveState: true,
        preserveScroll: true,
    });
}

const onlineIcon = L.divIcon({
    className: 'custom-div-icon',
    html: `<div style="background-color: #16A34A; width: 22px; height: 22px; border-radius: 50%; border: 3px solid #FFFFFF; box-shadow: 0 2px 6px rgba(0,0,0,0.3); display: flex; align-items: center; justify-content: center;">
             <div style="width: 6px; height: 6px; border-radius: 50%; background-color: #FFFFFF;"></div>
           </div>`,
    iconSize: [22, 22],
    iconAnchor: [11, 11],
});

const offlineIcon = L.divIcon({
    className: 'custom-div-icon',
    html: `<div style="background-color: #64748B; width: 20px; height: 20px; border-radius: 50%; border: 3px solid #FFFFFF; box-shadow: 0 2px 5px rgba(0,0,0,0.25);"></div>`,
    iconSize: [20, 20],
    iconAnchor: [10, 10],
});

function buildMontirPopup(m) {
    const container = document.createElement('div');
    container.style.minWidth = '180px';
    container.style.fontFamily = "'Plus Jakarta Sans', sans-serif";

    const header = document.createElement('div');
    header.style.display = 'flex';
    header.style.justifyContent = 'space-between';
    header.style.alignItems = 'center';
    header.style.marginBottom = '6px';
    header.style.gap = '8px';

    const workshopEl = document.createElement('strong');
    workshopEl.style.fontSize = '13px';
    workshopEl.style.color = '#0B1B33';
    workshopEl.textContent = m.workshop_name || 'Bengkel Mitra';

    const badgeEl = document.createElement('span');
    badgeEl.style.fontSize = '10px';
    badgeEl.style.fontWeight = '700';
    badgeEl.style.padding = '2px 8px';
    badgeEl.style.borderRadius = '9999px';
    if (m.is_online) {
        badgeEl.style.backgroundColor = '#F0FDF4';
        badgeEl.style.color = '#16A34A';
        badgeEl.style.border = '1px solid #BBF7D0';
        badgeEl.textContent = 'ONLINE';
    } else {
        badgeEl.style.backgroundColor = '#F1F5F9';
        badgeEl.style.color = '#64748B';
        badgeEl.style.border = '1px solid #CBD5E1';
        badgeEl.textContent = 'OFFLINE';
    }

    header.appendChild(workshopEl);
    header.appendChild(badgeEl);
    container.appendChild(header);

    const montirRow = document.createElement('div');
    montirRow.style.fontSize = '12px';
    montirRow.style.color = '#475569';
    montirRow.style.marginBottom = '2px';
    montirRow.appendChild(document.createTextNode('Montir: '));
    const montirNameEl = document.createElement('strong');
    montirNameEl.textContent = m.name || '-';
    montirRow.appendChild(montirNameEl);
    container.appendChild(montirRow);

    const phoneRow = document.createElement('div');
    phoneRow.style.fontSize = '11px';
    phoneRow.style.color = '#64748B';
    phoneRow.textContent = `Kontak: ${m.phone || '-'}`;
    container.appendChild(phoneRow);

    return container;
}

function updateMarkers(data) {
    if (!markersLayer) return;
    markersLayer.clearLayers();

    if (!Array.isArray(data) || data.length === 0) return;

    data.forEach((m) => {
        if (m.latitude && m.longitude) {
            const icon = m.is_online ? onlineIcon : offlineIcon;
            const marker = L.marker([m.latitude, m.longitude], { icon }).bindPopup(buildMontirPopup(m));
            markersLayer.addLayer(marker);
        }
    });
}

function fetchMontirSebaran() {
    if (pollController) {
        pollController.abort();
    }
    pollController = new AbortController();

    fetch('/admin/montir-sebaran', { signal: pollController.signal })
        .then((res) => res.json())
        .then((res) => {
            if (markersLayer && map && res.success && res.data) {
                updateMarkers(res.data);
            }
        })
        .catch((err) => {
            if (err?.name !== 'AbortError') {
                console.error('Gagal memperbarui radar sebaran montir:', err);
            }
        });
}

watch(
    () => props.montirList,
    (nextList) => {
        if (markersLayer && map) {
            updateMarkers(nextList);
        }
    },
    { deep: true }
);

onMounted(() => {
    if (!mapContainer.value) return;

    map = L.map(mapContainer.value).setView(semarangCenter, 13);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors',
    }).addTo(map);

    markersLayer = L.layerGroup().addTo(map);
    updateMarkers(props.montirList);

    // Polling setiap 30 detik
    pollTimer = setInterval(fetchMontirSebaran, 30000);
});

onUnmounted(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    if (pollController) {
        pollController.abort();
        pollController = null;
    }
    markersLayer = null;
    if (map) {
        map.remove();
        map = null;
    }
});
</script>

<template>
    <AdminLayout title="Overview & Sebaran Montir" pageTitle="Ringkasan & Sebaran Montir">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <!-- Top Filter Bar: Period Selector -->
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                <div>
                    <h1 style="font-size: 20px; font-weight: 800; color: var(--color-navy); margin: 0;">Dashboard Kinerja Layanan</h1>
                    <p style="font-size: 13px; color: var(--color-neutral-500); margin: 2px 0 0 0;">
                        Memantau armada montir siaga dan aktivitas transaksi secara langsung di area Semarang.
                    </p>
                </div>

                <!-- Period Dropdown / Toggle Button -->
                <div style="display: flex; align-items: center; gap: 8px; background: var(--color-neutral-0); padding: 4px; border-radius: 12px; border: 1px solid var(--color-neutral-200);">
                    <span style="font-size: 12px; font-weight: 600; color: var(--color-neutral-500); padding-left: 12px;">Periode:</span>
                    <button
                        type="button"
                        class="period-btn"
                        :class="{ active: period === 'today' }"
                        @click="selectPeriod('today')"
                    >
                        Hari Ini
                    </button>
                    <button
                        type="button"
                        class="period-btn"
                        :class="{ active: period === 'week' }"
                        @click="selectPeriod('week')"
                    >
                        7 Hari
                    </button>
                    <button
                        type="button"
                        class="period-btn"
                        :class="{ active: period === 'month' }"
                        @click="selectPeriod('month')"
                    >
                        Bulan Ini
                    </button>
                </div>
            </div>

            <!-- 6 Metric Cards Grid -->
            <div class="metrics-grid">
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
                    <div class="metric-value">{{ montirAktifCount }}</div>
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
                    <div class="metric-value">{{ montirTerdaftarCount }}</div>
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
                    <div class="metric-value">{{ montirMenungguAccCount }}</div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); display: flex; align-items: center; gap: 6px;">
                        <span>Pengajuan verifikasi berkas pending</span>
                    </div>
                </div>

                <!-- Card 4: Permintaan Order -->
                <div class="metric-card">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="metric-label">Order ({{ periodLabel }})</span>
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-blue-bg); color: var(--color-blue); display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <line x1="16" y1="13" x2="8" y2="13"></line>
                                <line x1="16" y1="17" x2="8" y2="17"></line>
                            </svg>
                        </span>
                    </div>
                    <div class="metric-value">{{ orderCount }}</div>
                    <div class="metric-delta" :style="{ color: orderDelta >= 0 ? 'var(--color-green)' : 'var(--color-brand-red)' }">
                        <svg v-if="orderDelta >= 0" width="14" height="14" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12 7l4 4-1.41 1.41L13 10.83V17h-2v-6.17l-1.59 1.58L8 11l4-4z" clip-rule="evenodd"/></svg>
                        <svg v-else width="14" height="14" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12 13l-4-4 1.41-1.41L11 9.17V3h2v6.17l1.59-1.58L16 9l-4 4z" clip-rule="evenodd"/></svg>
                        <span>{{ orderDelta >= 0 ? `+${orderDelta}` : orderDelta }} dibanding periode lalu</span>
                    </div>
                </div>

                <!-- Card 5: Volume Transaksi -->
                <div class="metric-card">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="metric-label">Volume ({{ periodLabel }})</span>
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: #FEF3C7; color: #D97706; display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <line x1="12" y1="1" x2="12" y2="23"></line>
                                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                            </svg>
                        </span>
                    </div>
                    <div class="metric-value" style="font-size: 26px;">Rp {{ formatRupiah(volumeTransaksi) }}</div>
                    <div class="metric-delta" :style="{ color: volumeDelta >= 0 ? 'var(--color-green)' : 'var(--color-brand-red)' }">
                        <span>Total nilai pembayaran lunas</span>
                    </div>
                </div>

                <!-- Card 6: Komisi Platform -->
                <div class="metric-card">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="metric-label">Komisi Platform 10%</span>
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: rgba(225, 29, 46, 0.1); color: var(--color-brand-red); display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                            </svg>
                        </span>
                    </div>
                    <div class="metric-value" style="font-size: 26px; color: var(--color-brand-red);">Rp {{ formatRupiah(feePlatform) }}</div>
                    <div style="font-size: 12px; color: var(--color-neutral-500);">
                        10% dari total tagihan servis
                    </div>
                </div>
            </div>

            <!-- Peta Sebaran Montir Real-time -->
            <div style="background: var(--color-neutral-0); border: 1px solid var(--color-neutral-200); border-radius: 16px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
                    <div>
                        <h2 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin: 0 0 4px 0;">Peta Sebaran Montir Siaga (Real-time)</h2>
                        <div style="font-size: 12px; color: var(--color-neutral-500);">
                            Diperbarui otomatis setiap 30 detik melalui koordinat GPS armada di Semarang.
                        </div>
                    </div>

                    <!-- Legenda Marker -->
                    <div style="display: flex; align-items: center; gap: 16px; font-size: 12px; font-weight: 600; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 6px;">
                            <span style="width: 12px; height: 12px; border-radius: 50%; background-color: var(--color-green); display: inline-block; border: 2px solid white; box-shadow: 0 0 0 1px var(--color-green);"></span>
                            <span>Online (Siaga)</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 6px;">
                            <span style="width: 12px; height: 12px; border-radius: 50%; background-color: var(--color-neutral-500); display: inline-block; border: 2px solid white; box-shadow: 0 0 0 1px var(--color-neutral-500);"></span>
                            <span>Offline</span>
                        </div>
                        <div style="font-size: 11px; color: var(--color-green); display: flex; align-items: center; gap: 4px;">
                            <span class="live-pulse"></span>
                            <span>Live Tracking</span>
                        </div>
                    </div>
                </div>

                <!-- Wadah Elemen Peta Leaflet -->
                <div id="montir-map" ref="mapContainer"></div>
            </div>
        </div>
    </AdminLayout>
</template>

<style>
#montir-map {
    height: 520px;
    width: 100%;
    border-radius: 16px;
    z-index: 10;
}

.custom-div-icon {
    background: transparent !important;
    border: none !important;
}

.leaflet-popup-content-wrapper {
    border-radius: 12px;
    box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
    padding: 4px;
}

.period-btn {
    padding: 6px 14px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    border: none;
    cursor: pointer;
    background: transparent;
    color: var(--color-neutral-600);
    transition: all 0.15s ease;
}

.period-btn.active {
    background-color: var(--color-navy);
    color: #FFFFFF;
}

.period-btn:hover:not(.active) {
    background-color: var(--color-neutral-100);
    color: var(--color-navy);
}

.live-pulse {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background-color: var(--color-green);
    animation: pulse-ring 1.5s cubic-bezier(0.4, 0, 0.6, 1) infinite;
}

@keyframes pulse-ring {
    0%, 100% {
        opacity: 1;
        transform: scale(1);
    }
    50% {
        opacity: 0.4;
        transform: scale(1.3);
    }
}
</style>
