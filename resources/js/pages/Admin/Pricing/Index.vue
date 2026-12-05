<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';

const props = defineProps({
    pricing: { type: Object, required: true },
    previewTable: { type: Array, default: () => [] },
    lastUpdated: { type: Object, default: null },
});

const baseFee = ref(Number(props.pricing?.base_fee ?? 10000));
const baseDistanceKm = ref(Number(props.pricing?.base_distance_km ?? 2));
const perKmRate = ref(Number(props.pricing?.per_km_rate ?? 2500));
const simDistanceKm = ref(3.2);
const formErrors = ref({});
const isSubmitting = ref(false);

watch(
    () => props.pricing,
    (next) => {
        if (!next) return;
        baseFee.value = Number(next.base_fee ?? 10000);
        baseDistanceKm.value = Number(next.base_distance_km ?? 2);
        perKmRate.value = Number(next.per_km_rate ?? 2500);
    },
    { deep: true }
);

function formatRupiah(amount) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(Number(amount ?? 0)));
}

function calcFee(distanceKm) {
    const d = Math.max(0, Number(distanceKm) || 0);
    const bDist = Math.max(0.5, Number(baseDistanceKm.value) || 2);
    const bFee = Math.max(0, Number(baseFee.value) || 0);
    const rate = Math.max(0, Number(perKmRate.value) || 0);
    const extraKm = d <= bDist ? 0 : Math.ceil(d - bDist);
    const total = bFee + extraKm * rate;
    const platformFee = Math.round(total * 0.1);
    const mitraShare = total - platformFee;
    return { d, extraKm, total, platformFee, mitraShare };
}

const simResult = computed(() => calcFee(simDistanceKm.value));

const livePreviewRows = computed(() =>
    [1, 2, 3, 5, 8, 12].map((km) => calcFee(km))
);

function resetDefault() {
    baseFee.value = 10000;
    baseDistanceKm.value = 2;
    perKmRate.value = 2500;
    formErrors.value = {};
}

function submitPricing() {
    isSubmitting.value = true;
    formErrors.value = {};

    router.put(
        '/admin/tarif',
        {
            base_fee: Math.round(Number(baseFee.value) || 0),
            base_distance_km: Number(baseDistanceKm.value) || 2,
            per_km_rate: Math.round(Number(perKmRate.value) || 0),
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                formErrors.value = errors || {};
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        }
    );
}
</script>

<template>
    <AdminLayout title="Pengaturan Tarif Panggilan" page-title="Tarif Panggilan Otomatis Berbasis Jarak">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px;">
                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Tarif Dasar Minimum</div>
                    <div style="font-size: 24px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">
                        {{ formatRupiah(baseFee) }}
                    </div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 4px;">
                        Mencakup jarak awal 0 - {{ baseDistanceKm }} km
                    </div>
                </div>
                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Tarif Per Km Tambahan</div>
                    <div style="font-size: 24px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">
                        {{ formatRupiah(perKmRate) }}
                    </div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 4px;">
                        Pembulatan ke atas per 1 km (ceil)
                    </div>
                </div>
                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Skema Jam Operasional</div>
                    <div style="margin-top: 8px;">
                        <StatusPill label="Flat 24 Jam (Tanpa Tarif Malam)" variant="info" />
                    </div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 6px;">
                        Dihitung otomatis backend &amp; dikunci di nota montir
                    </div>
                </div>
                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Pembaruan Terakhir</div>
                    <div style="font-size: 15px; font-weight: 700; color: var(--color-navy); margin-top: 8px;">
                        {{ lastUpdated?.updated_at_wib || 'Default Sistem' }}
                    </div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 4px;">
                        Oleh: {{ lastUpdated?.updated_by || 'Sistem Default' }}
                    </div>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; align-items: start;">
                <section class="admin-card" style="padding: 22px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px;">
                        <div>
                            <h3 class="section-title" style="margin: 0;">Konfigurasi Tarif Live</h3>
                            <p style="margin: 4px 0 0; font-size: 13px; color: var(--color-neutral-500);">
                                Perubahan langsung berlaku di endpoint publik /api/mitra, order baru, dan nota inspeksi.
                            </p>
                        </div>
                        <button type="button" class="btn btn-subtle" @click="resetDefault">
                            Reset Default
                        </button>
                    </div>

                    <form style="display: flex; flex-direction: column; gap: 16px;" @submit.prevent="submitPricing">
                        <div>
                            <label for="pricing-base-fee" class="form-label">Tarif Dasar / Base Fare (Rp)</label>
                            <input
                                id="pricing-base-fee"
                                v-model.number="baseFee"
                                type="number"
                                min="0"
                                max="500000"
                                step="500"
                                class="admin-input"
                                required
                            >
                            <div v-if="formErrors.base_fee" style="color: var(--color-brand-red); font-size: 12px; margin-top: 4px;">
                                {{ formErrors.base_fee }}
                            </div>
                        </div>

                        <div>
                            <label for="pricing-base-dist" class="form-label">Jarak Minimum Tarif Dasar (km)</label>
                            <input
                                id="pricing-base-dist"
                                v-model.number="baseDistanceKm"
                                type="number"
                                min="0.5"
                                max="20"
                                step="0.5"
                                class="admin-input"
                                required
                            >
                            <div v-if="formErrors.base_distance_km" style="color: var(--color-brand-red); font-size: 12px; margin-top: 4px;">
                                {{ formErrors.base_distance_km }}
                            </div>
                        </div>

                        <div>
                            <label for="pricing-per-km" class="form-label">Tarif Tambahan per Km Berikutnya (Rp)</label>
                            <input
                                id="pricing-per-km"
                                v-model.number="perKmRate"
                                type="number"
                                min="0"
                                max="100000"
                                step="500"
                                class="admin-input"
                                required
                            >
                            <div v-if="formErrors.per_km_rate" style="color: var(--color-brand-red); font-size: 12px; margin-top: 4px;">
                                {{ formErrors.per_km_rate }}
                            </div>
                        </div>

                        <div style="display: flex; justify-content: flex-end; padding-top: 6px;">
                            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
                                {{ isSubmitting ? 'Menyimpan...' : 'Simpan Pengaturan Tarif' }}
                            </button>
                        </div>
                    </form>
                </section>

                <section class="admin-card" style="padding: 22px;">
                    <h3 class="section-title" style="margin: 0 0 6px;">Simulator Tarif Panggilan Live</h3>
                    <p style="margin: 0 0 14px; font-size: 13px; color: var(--color-neutral-500);">
                        Geser atau masukkan estimasi jarak bengkel ke titik mogok (model Gojek / ShopeeFood).
                    </p>

                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 14px;">
                        <input
                            v-model.number="simDistanceKm"
                            type="range"
                            min="0.5"
                            max="15"
                            step="0.1"
                            style="flex: 1; accent-color: var(--color-brand-red);"
                        >
                        <input
                            v-model.number="simDistanceKm"
                            type="number"
                            min="0"
                            max="50"
                            step="0.1"
                            class="admin-input"
                            style="width: 90px; text-align: right;"
                        >
                        <span style="font-size: 13px; font-weight: 600; color: var(--color-neutral-600);">km</span>
                    </div>

                    <div style="background: var(--color-neutral-50); border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 14px; margin-bottom: 16px;">
                        <div style="display: flex; justify-content: space-between; align-items: baseline;">
                            <span style="font-size: 13px; color: var(--color-neutral-600);">
                                Biaya Panggilan ({{ simResult.d.toFixed(1) }} km, +{{ simResult.extraKm }} km ekstra)
                            </span>
                            <strong style="font-size: 20px; color: var(--color-brand-red);">
                                {{ formatRupiah(simResult.total) }}
                            </strong>
                        </div>
                        <div style="display: flex; gap: 16px; margin-top: 8px; font-size: 12px; color: var(--color-neutral-500);">
                            <span>Komisi Platform (10%): <strong style="color: var(--color-navy);">{{ formatRupiah(simResult.platformFee) }}</strong></span>
                            <span>Pendapatan Mitra (90%): <strong style="color: #16A34A;">{{ formatRupiah(simResult.mitraShare) }}</strong></span>
                        </div>
                    </div>

                    <div class="admin-table-scroll">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Jarak</th>
                                    <th>Km Ekstra</th>
                                    <th>Biaya Panggilan</th>
                                    <th>Hak Mitra (90%)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in livePreviewRows" :key="row.d">
                                    <td style="font-weight: 700;">{{ row.d }} km</td>
                                    <td>{{ row.extraKm }} km</td>
                                    <td style="font-weight: 700; color: var(--color-navy);">{{ formatRupiah(row.total) }}</td>
                                    <td style="color: #16A34A; font-weight: 600;">{{ formatRupiah(row.mitraShare) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </AdminLayout>
</template>
