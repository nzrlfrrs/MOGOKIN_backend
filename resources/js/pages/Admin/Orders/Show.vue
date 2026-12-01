<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import AdminLayout from '../../../layouts/AdminLayout.vue';

const props = defineProps({
    order: {
        type: Object,
        required: true,
    },
});

const mapContainer = ref(null);
let map = null;

function formatRupiah(value) {
    return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value || 0));
}

onMounted(() => {
    if (!mapContainer.value) return;

    const lat = props.order.pickup_latitude;
    const lng = props.order.pickup_longitude;

    if (lat && lng) {
        map = L.map(mapContainer.value).setView([lat, lng], 15);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors',
        }).addTo(map);

        const markerIcon = L.divIcon({
            className: 'order-pin-icon',
            html: `<div style="background-color: #E11D2E; width: 24px; height: 24px; border-radius: 50%; border: 3px solid #FFFFFF; box-shadow: 0 2px 6px rgba(0,0,0,0.3); display: flex; align-items: center; justify-content: center; color: white; font-size: 10px; font-weight: bold;">SOS</div>`,
            iconSize: [24, 24],
            iconAnchor: [12, 12],
        });

        const popupContent = document.createElement('div');
        const popupTitle = document.createElement('strong');
        popupTitle.textContent = 'Lokasi Penjemputan';
        popupContent.appendChild(popupTitle);
        popupContent.appendChild(document.createElement('br'));
        popupContent.appendChild(document.createTextNode(props.order.pickup_address || '-'));

        L.marker([lat, lng], { icon: markerIcon })
            .addTo(map)
            .bindPopup(popupContent)
            .openPopup();
    }
});

onUnmounted(() => {
    if (map) {
        map.remove();
        map = null;
    }
});
</script>

<template>
    <AdminLayout :title="`Detail Order #${order.service_code}`" pageTitle="Rincian Order & Audit Trail">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <!-- Top Bar: Back & Order Info Header -->
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                    <Link href="/admin/transaksi" class="btn btn-outline" style="padding: 8px 14px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="19" y1="12" x2="5" y2="12"></line>
                            <polyline points="12 19 5 12 12 5"></polyline>
                        </svg>
                        <span>Kembali ke Transaksi</span>
                    </Link>
                    <div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <h1 style="font-size: 22px; font-weight: 800; font-family: monospace; color: var(--color-navy); margin: 0;">
                                {{ order.service_code }}
                            </h1>
                            <span :class="`badge badge-${order.status_badge?.variant || 'info'}`" style="font-size: 13px; padding: 4px 12px;">
                                {{ order.status_badge?.label || order.active_status }}
                            </span>
                        </div>
                        <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 3px;">
                            Dibuat pada {{ order.created_at_formatted }} &bull; ID Database #{{ order.id }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tiga Kartu Entitas Terkait -->
            <div class="entity-cards-grid">
                <!-- Kartu 1: Pengendara -->
                <div class="info-card">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 14px;">
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: var(--color-blue-bg); color: var(--color-blue); display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                        </span>
                        <span style="font-size: 12px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; letter-spacing: 0.04em;">Pengendara (User)</span>
                    </div>
                    <div style="font-size: 15px; font-weight: 700; color: var(--color-navy);">{{ order.user?.name || '-' }}</div>
                    <div style="font-size: 13px; color: var(--color-neutral-700); margin-top: 4px;">{{ order.user?.phone || '-' }}</div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 2px;">{{ order.user?.email || '-' }}</div>
                </div>

                <!-- Kartu 2: Mitra Bengkel -->
                <div class="info-card">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 14px;">
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: #FEF3C7; color: #D97706; display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                            </svg>
                        </span>
                        <span style="font-size: 12px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; letter-spacing: 0.04em;">Mitra Penolong</span>
                    </div>
                    <template v-if="order.mitra">
                        <div style="font-size: 15px; font-weight: 700; color: var(--color-navy);">{{ order.mitra.workshop_name || 'Bengkel Mitra' }}</div>
                        <div style="font-size: 13px; color: var(--color-neutral-700); margin-top: 4px;">Montir: <strong>{{ order.mitra.name }}</strong></div>
                        <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 2px;">{{ order.mitra.phone || '-' }}</div>
                    </template>
                    <div v-else style="font-size: 14px; font-weight: 600; color: var(--color-neutral-500);">
                        Belum Ditugaskan / Mencari
                    </div>
                </div>

                <!-- Kartu 3: Kendaraan -->
                <div class="info-card">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 14px;">
                        <span style="width: 32px; height: 32px; border-radius: 8px; background: rgba(225, 29, 46, 0.1); color: var(--color-brand-red); display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="5.5" cy="17.5" r="3.5"></circle>
                                <circle cx="18.5" cy="17.5" r="3.5"></circle>
                                <path d="M15 6h-5l-3 7h11l-3-7z"></path>
                            </svg>
                        </span>
                        <span style="font-size: 12px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; letter-spacing: 0.04em;">Kendaraan Terdaftar</span>
                    </div>
                    <div style="font-size: 15px; font-weight: 700; color: var(--color-navy);">{{ order.vehicle?.name || 'Motor Pengendara' }}</div>
                    <div style="font-family: monospace; font-size: 14px; font-weight: 700; color: var(--color-brand-red); margin-top: 4px;">
                        {{ order.vehicle?.plate || '-' }}
                    </div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 2px;">Warna: {{ order.vehicle?.color || 'Standar' }}</div>
                </div>
            </div>

            <!-- Main Detail Grid -->
            <div class="order-detail-grid">
                <!-- Left Column: Problem, Diagnosis, Breakdown Biaya & Pembayaran -->
                <div style="display: flex; flex-direction: column; gap: 24px;">
                    <!-- Masalah & Diagnosa -->
                    <div class="info-card">
                        <h2 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin-bottom: 18px; border-bottom: 1px solid var(--color-neutral-200); padding-bottom: 12px;">
                            Masalah & Hasil Diagnosa On-Site
                        </h2>

                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            <div>
                                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                                    <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--color-neutral-500);">Kategori Masalah:</span>
                                    <span class="badge badge-danger" style="font-size: 12px;">
                                        {{ order.problem_type_label }}
                                    </span>
                                </div>
                                <div style="font-size: 14px; color: var(--color-neutral-700); background-color: var(--color-neutral-50); padding: 12px 16px; border-radius: 10px; border: 1px solid var(--color-neutral-200); line-height: 1.5;">
                                    <strong>Keluhan Pengendara:</strong> {{ order.problem_description || 'Tidak ada catatan keluhan tambahan.' }}
                                </div>
                            </div>

                            <div>
                                <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--color-neutral-500); margin-bottom: 6px;">
                                    Hasil Diagnosa Mitra (Teks Bebas):
                                </div>
                                <div style="font-size: 14px; color: var(--color-navy); background-color: #F0FDF4; padding: 12px 16px; border-radius: 10px; border: 1px solid #BBF7D0; line-height: 1.5;">
                                    {{ order.diagnosis || 'Montir belum mencatat diagnosa final.' }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Rincian Biaya Servis & Suku Cadang -->
                    <div class="info-card">
                        <h2 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin-bottom: 18px; border-bottom: 1px solid var(--color-neutral-200); padding-bottom: 12px;">
                            Rincian Biaya Servis & Suku Cadang
                        </h2>

                        <!-- Tabel Item -->
                        <div style="overflow-x: auto;">
                            <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 13px;">
                                <thead>
                                    <tr style="border-bottom: 1px solid var(--color-neutral-200); color: var(--color-neutral-500); text-align: left;">
                                        <th style="padding: 8px 0; font-weight: 600;">Nama Komponen / Jasa</th>
                                        <th style="padding: 8px 12px; text-align: right; font-weight: 600;">Harga Satuan</th>
                                        <th style="padding: 8px 12px; text-align: center; font-weight: 600;">Qty</th>
                                        <th style="padding: 8px 0; text-align: right; font-weight: 600;">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="item in order.service_items" :key="item.id" style="border-bottom: 1px solid var(--color-neutral-100);">
                                        <td style="padding: 12px 0; font-weight: 600; color: var(--color-navy);">{{ item.item_name }}</td>
                                        <td style="padding: 12px; text-align: right; color: var(--color-neutral-700);">Rp {{ formatRupiah(item.item_price) }}</td>
                                        <td style="padding: 12px; text-align: center; color: var(--color-neutral-700);">{{ item.quantity }}</td>
                                        <td style="padding: 12px 0; text-align: right; font-weight: 700; color: var(--color-navy);">Rp {{ formatRupiah(item.subtotal) }}</td>
                                    </tr>
                                    <tr v-if="!order.service_items || order.service_items.length === 0">
                                        <td colspan="4" style="padding: 16px 0; text-align: center; color: var(--color-neutral-500);">
                                            Tidak ada suku cadang tambahan yang ditagihkan.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Summary Breakdown Biaya -->
                        <div style="background-color: var(--color-neutral-50); border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 18px; display: flex; flex-direction: column; gap: 10px; font-size: 13px;">
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: var(--color-neutral-600);">Ongkos Panggilan Datang:</span>
                                <span style="font-weight: 600; color: var(--color-navy);">Rp {{ formatRupiah(order.call_fee) }}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: var(--color-neutral-600);">Total Jasa &amp; Suku Cadang:</span>
                                <span style="font-weight: 600; color: var(--color-navy);">Rp {{ formatRupiah(order.service_fee) }}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; border-top: 1px dashed var(--color-neutral-300); padding-top: 10px; font-size: 15px; font-weight: 800;">
                                <span style="color: var(--color-navy);">Total Tagihan Konsumen:</span>
                                <span style="color: var(--color-navy);">Rp {{ formatRupiah(order.total_amount) }}</span>
                            </div>
                            <template v-if="order.payment">
                                <div style="display: flex; justify-content: space-between; font-size: 12px; color: var(--color-brand-red); border-top: 1px solid var(--color-neutral-200); padding-top: 10px;">
                                    <span>Komisi Platform MOGOKIN (10%):</span>
                                    <span style="font-weight: 700;">- Rp {{ formatRupiah(order.payment.platform_fee) }}</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; color: var(--color-green);">
                                    <span>Pendapatan Bersih Diterima Mitra (90%):</span>
                                    <span>Rp {{ formatRupiah(order.payment.mitra_earnings) }}</span>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Status Pembayaran & Ulasan -->
                    <div class="info-card">
                        <h2 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin-bottom: 18px; border-bottom: 1px solid var(--color-neutral-200); padding-bottom: 12px;">
                            Pembayaran & Ulasan Konsumen
                        </h2>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px;">
                            <!-- Info Pembayaran -->
                            <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px;">
                                <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 8px;">Transaksi Keuangan</div>
                                <template v-if="order.payment">
                                    <div style="font-size: 13px; color: var(--color-neutral-700); margin-bottom: 4px;">
                                        Metode: <strong style="text-transform: uppercase;">{{ order.payment.payment_method }}</strong>
                                    </div>
                                    <div style="font-size: 13px; color: var(--color-neutral-700); margin-bottom: 4px;">
                                        Status:
                                        <span v-if="order.payment.payment_status === 'paid'" class="badge badge-success">Lunas</span>
                                        <span v-else-if="order.payment.payment_status === 'pending_confirmation'" class="badge badge-warning">Menunggu Konfirmasi</span>
                                        <span v-else-if="order.payment.payment_status === 'failed'" class="badge badge-danger">Gagal</span>
                                        <span v-else class="badge badge-warning">Menunggu</span>
                                    </div>
                                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 6px;">
                                        Jam Bayar: {{ order.payment.paid_at_formatted }}
                                    </div>
                                    <div v-if="order.payment.payment_proof_url" style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed var(--color-neutral-200);">
                                        <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">
                                            Bukti Pembayaran
                                        </div>
                                        <a
                                            :href="order.payment.payment_proof_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            style="display: inline-block; border-radius: 8px; overflow: hidden; border: 1px solid var(--color-neutral-200);"
                                        >
                                            <img
                                                :src="order.payment.payment_proof_url"
                                                alt="Bukti Pembayaran"
                                                style="width: 140px; height: 100px; object-fit: cover; display: block;"
                                            >
                                        </a>
                                    </div>
                                </template>
                                <div v-else style="font-size: 13px; color: var(--color-neutral-500);">
                                    Belum ada catatan pembayaran.
                                </div>
                            </div>

                            <!-- Ulasan & Rating -->
                            <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px;">
                                <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 8px;">Ulasan Konsumen</div>
                                <template v-if="order.review">
                                    <div style="display: flex; align-items: center; gap: 6px; margin-bottom: 6px;">
                                        <svg v-for="i in 5" :key="i" width="18" height="18" viewBox="0 0 20 20" :fill="i <= order.review.rating ? '#F59E0B' : '#E2E8F0'">
                                            <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                        </svg>
                                        <span style="font-weight: 700; font-size: 13px; color: var(--color-navy); margin-left: 4px;">{{ order.review.rating }}/5</span>
                                    </div>
                                    <div style="font-size: 13px; color: var(--color-neutral-700); font-style: italic; line-height: 1.4;">
                                        "{{ order.review.comment }}"
                                    </div>
                                </template>
                                <div v-else style="font-size: 13px; color: var(--color-neutral-500);">
                                    Belum ada ulasan yang ditinggalkan pengendara.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Lokasi Peta & Timeline Audit Trail -->
                <div style="display: flex; flex-direction: column; gap: 24px;">
                    <!-- Peta Lokasi Penjemputan -->
                    <div class="info-card">
                        <div style="font-size: 13px; font-weight: 700; color: var(--color-navy); margin-bottom: 10px;">
                            Lokasi Penjemputan Darurat
                        </div>
                        <div style="font-size: 12px; color: var(--color-neutral-600); margin-bottom: 14px; line-height: 1.4;">
                            {{ order.pickup_address }}
                        </div>
                        <div id="order-map" ref="mapContainer"></div>
                        <div style="font-size: 11px; color: var(--color-neutral-500); font-family: monospace; margin-top: 8px;">
                            Koordinat: {{ order.pickup_latitude }}, {{ order.pickup_longitude }}
                        </div>
                    </div>

                    <!-- Timeline Riwayat Status (Audit Trail Lengkap) -->
                    <div class="info-card">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid var(--color-neutral-200); padding-bottom: 12px;">
                            <div style="font-size: 14px; font-weight: 700; color: var(--color-navy);">Timeline Audit Trail</div>
                            <span style="font-size: 11px; color: var(--color-neutral-500);">{{ order.status_logs?.length || 0 }} Langkah</span>
                        </div>

                        <div class="timeline-container">
                            <div
                                v-for="log in order.status_logs"
                                :key="log.id"
                                class="timeline-step"
                                :class="{ active: log.is_active, history: !log.is_active }"
                            >
                                <div class="timeline-node">
                                    <template v-if="log.is_active">✓</template>
                                    <template v-else>{{ log.step }}</template>
                                </div>
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
                                    <div style="font-size: 13px; font-weight: 700;" :style="{ color: log.is_active ? 'var(--color-navy)' : 'var(--color-neutral-700)' }">
                                        {{ log.status_label }}
                                    </div>
                                    <div style="font-size: 11px; color: var(--color-neutral-500); font-family: monospace; white-space: nowrap;">
                                        {{ log.status_at_formatted }}
                                    </div>
                                </div>
                                <div v-if="log.is_active" style="margin-top: 2px;">
                                    <span class="badge badge-success" style="font-size: 10px; padding: 2px 6px;">Status Terkini</span>
                                </div>
                                <div v-if="log.is_rejected_by_mitra" class="alert alert-warning" style="font-size: 12px; margin-top: 8px; margin-bottom: 0;">
                                    {{ log.notes }}
                                </div>
                                <div v-else-if="log.notes" style="font-size: 12px; color: var(--color-neutral-600); margin-top: 4px; line-height: 1.4;">
                                    {{ log.notes }}
                                </div>
                                <div style="font-size: 10px; color: var(--color-neutral-400); margin-top: 2px;">
                                    Tanggal: {{ log.date_formatted }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>

<style>
.info-card {
    background: var(--color-neutral-0);
    border: 1px solid var(--color-neutral-200);
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
}

.entity-cards-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

@media (max-width: 900px) {
    .entity-cards-grid {
        grid-template-columns: 1fr;
    }
}

.order-detail-grid {
    display: grid;
    grid-template-columns: 1fr 380px;
    gap: 24px;
    align-items: start;
}

@media (max-width: 1024px) {
    .order-detail-grid {
        grid-template-columns: 1fr;
    }
}

#order-map {
    height: 240px;
    width: 100%;
    border-radius: 12px;
    z-index: 10;
}

.order-pin-icon {
    background: transparent !important;
    border: none !important;
}

.timeline-container {
    position: relative;
    padding-left: 28px;
}

.timeline-container::before {
    content: '';
    position: absolute;
    left: 11px;
    top: 8px;
    bottom: 8px;
    width: 2px;
    background-color: var(--color-neutral-200);
}

.timeline-step {
    position: relative;
    margin-bottom: 24px;
}

.timeline-step:last-child {
    margin-bottom: 0;
}

.timeline-node {
    position: absolute;
    left: -28px;
    top: 2px;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: var(--color-neutral-200);
    color: var(--color-neutral-600);
    font-size: 11px;
    font-weight: 700;
    z-index: 2;
    border: 2px solid #FFFFFF;
}

.timeline-step.active .timeline-node {
    background-color: var(--color-green);
    color: #FFFFFF;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.2);
}

.timeline-step.history .timeline-node {
    background-color: #E2E8F0;
    color: #475569;
}
</style>
