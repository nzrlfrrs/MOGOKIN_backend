<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import AdminSelect from '../../../components/admin/AdminSelect.vue';
import EmptyState from '../../../components/admin/EmptyState.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';
import TableSkeleton from '../../../components/admin/TableSkeleton.vue';

const props = defineProps({
    logs: { type: Array, required: true },
    rekap: { type: Array, required: true },
    status: { type: String, default: '' },
    limit: { type: Number, default: 100 },
});

const selectedStatus = ref(props.status ?? '');
const selectedLimit = ref(props.limit ?? 100);
const isLoading = ref(false);

const statusOptions = [
    { value: 'mencari_montir', label: 'Mencari Montir' },
    { value: 'diterima', label: 'Pesanan Diterima' },
    { value: 'menuju_lokasi', label: 'Montir Menuju Lokasi' },
    { value: 'tiba', label: 'Montir Tiba' },
    { value: 'inspeksi', label: 'Pemeriksaan' },
    { value: 'menunggu_pembayaran', label: 'Menunggu Pembayaran' },
    { value: 'selesai', label: 'Selesai' },
    { value: 'dibatalkan', label: 'Dibatalkan' },
];

const statusLabels = Object.fromEntries(statusOptions.map((item) => [item.value, item.label]));
const statusFilterOptions = [{ value: '', label: 'Semua Status' }, ...statusOptions];
const limitOptions = [
    { value: 50, label: '50 riwayat' },
    { value: 100, label: '100 riwayat' },
    { value: 250, label: '250 riwayat' },
    { value: 500, label: '500 riwayat' },
];

function labelFor(statusValue) {
    return statusLabels[statusValue] ?? statusValue;
}

function submitFilter() {
    const query = { limit: selectedLimit.value };
    if (selectedStatus.value) query.status = selectedStatus.value;
    router.get('/admin/notifikasi', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            isLoading.value = true;
        },
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

function resetFilter() {
    selectedStatus.value = '';
    selectedLimit.value = 100;
    router.get('/admin/notifikasi', {}, {
        preserveState: true,
        replace: true,
        onStart: () => {
            isLoading.value = true;
        },
        onFinish: () => {
            isLoading.value = false;
        },
    });
}
</script>

<template>
    <AdminLayout title="Pusat Notifikasi" page-title="Pusat Notifikasi - Alur M4">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div class="admin-card" style="padding: 20px;">
                <form
                    style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;"
                    @submit.prevent="submitFilter"
                >
                    <div>
                        <label for="notification-status" class="form-label">Status Notifikasi</label>
                        <AdminSelect
                            id="notification-status"
                            v-model="selectedStatus"
                            :options="statusFilterOptions"
                            placeholder="Semua Status"
                            min-width="200px"
                        />
                    </div>
                    <div>
                        <label for="notification-limit" class="form-label">Jumlah Riwayat</label>
                        <AdminSelect
                            id="notification-limit"
                            v-model="selectedLimit"
                            :options="limitOptions"
                            placeholder="100 riwayat"
                            min-width="140px"
                        />
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="submit" class="btn btn-outline">Terapkan</button>
                        <button
                            v-if="status || limit !== 100"
                            type="button"
                            class="btn btn-subtle"
                            @click="resetFilter"
                        >
                            Reset
                        </button>
                    </div>
                </form>
            </div>

            <section class="admin-card" style="padding: 20px;">
                <h3 class="section-title">Rekap Notifikasi per Status</h3>
                <p v-if="rekap.length === 0" class="empty-message">
                    Belum ada notifikasi tercatat.
                </p>
                <div v-else style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <span
                        v-for="item in rekap"
                        :key="item.status"
                        class="summary-pill"
                    >
                        {{ labelFor(item.status) }}
                        <strong>{{ Number(item.total).toLocaleString('id-ID') }}</strong>
                    </span>
                </div>
            </section>

            <section class="admin-card" style="padding: 20px;">
                <h3 class="section-title">Riwayat Notifikasi</h3>
                <div class="admin-table-scroll">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Kode Order</th>
                                <th>Status</th>
                                <th>Kepada</th>
                                <th>Bengkel</th>
                                <th>Status Log</th>
                            </tr>
                        </thead>
                        <tbody>
                            <TableSkeleton v-if="isLoading" :rows="6" :columns="6" label="Memuat riwayat notifikasi..." />
                            <template v-else-if="logs.length > 0">
                                <tr v-for="log in logs" :key="log.id">
                                    <td style="white-space: nowrap; color: var(--color-neutral-600);">
                                        {{ log.status_at_formatted }}
                                    </td>
                                    <td style="font-weight: 700; font-family: monospace;">
                                        {{ log.service_code || '-' }}
                                    </td>
                                    <td>
                                        <StatusPill :label="labelFor(log.status)" variant="info" />
                                    </td>
                                    <td style="color: var(--color-neutral-600);">{{ log.user_name || '-' }}</td>
                                    <td style="color: var(--color-neutral-600);">{{ log.mitra_name || '-' }}</td>
                                    <td>
                                        <StatusPill
                                            :label="log.is_active ? 'Terkini' : 'Riwayat'"
                                            :variant="log.is_active ? 'success' : 'neutral'"
                                        />
                                    </td>
                                </tr>
                            </template>
                            <tr v-else>
                                <td colspan="6" style="padding: 0;">
                                    <EmptyState
                                        icon="bell"
                                        title="Tidak ada notifikasi ditemukan"
                                        description="Belum ada log perubahan status yang cocok dengan filter yang dipilih."
                                        :action-label="status || limit !== 100 ? 'Reset Filter' : ''"
                                        @action="resetFilter"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>

<style scoped>
.form-label {
    display: block;
    margin-bottom: 6px;
    color: var(--color-neutral-500);
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
}

.section-title {
    margin: 0 0 14px;
    font-size: 14px;
    font-weight: 700;
}

.empty-message {
    margin: 0;
    color: var(--color-neutral-500);
    font-size: 13px;
}

.summary-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 999px;
    background: var(--color-neutral-100);
    font-size: 12px;
    font-weight: 700;
}

.summary-pill strong {
    color: var(--color-neutral-500);
}
</style>
