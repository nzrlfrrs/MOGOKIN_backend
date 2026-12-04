<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import AdminSelect from '../../../components/admin/AdminSelect.vue';
import EmptyState from '../../../components/admin/EmptyState.vue';
import MetricCard from '../../../components/admin/MetricCard.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';
import Pagination from '../../../components/admin/Pagination.vue';
import TableSkeleton from '../../../components/admin/TableSkeleton.vue';

const props = defineProps({
    payments: { type: Object, required: true },
    mitras: { type: Array, default: () => [] },
    filters: {
        type: Object,
        default: () => ({
            status: '',
            method: '',
            mitra_id: '',
            start_date: '',
            end_date: '',
            search: '',
        }),
    },
    summary: {
        type: Object,
        default: () => ({
            totalNominal: 0,
            totalPlatformFee: 0,
            totalMitraEarnings: 0,
            totalTransaksi: 0,
            anomalyCount: 0,
        }),
    },
});

const form = reactive({
    start_date: props.filters?.start_date ?? '',
    end_date: props.filters?.end_date ?? '',
    status: props.filters?.status ?? '',
    method: props.filters?.method ?? '',
    mitra_id: props.filters?.mitra_id ?? '',
    search: props.filters?.search ?? '',
});

watch(
    () => props.filters,
    (next) => {
        form.start_date = next?.start_date ?? '';
        form.end_date = next?.end_date ?? '';
        form.status = next?.status ?? '';
        form.method = next?.method ?? '';
        form.mitra_id = next?.mitra_id ?? '';
        form.search = next?.search ?? '';
    },
    { deep: true }
);

const hasActiveFilter = computed(() =>
    Boolean(form.start_date || form.end_date || form.status || form.method || form.mitra_id || form.search)
);

const paymentStatusOptions = [
    { value: '', label: 'Semua Status' },
    { value: 'paid', label: 'Lunas' },
    { value: 'pending_confirmation', label: 'Menunggu Konfirmasi' },
    { value: 'pending', label: 'Menunggu' },
    { value: 'failed', label: 'Gagal' },
];

const paymentMethodOptions = [
    { value: '', label: 'Semua Metode' },
    { value: 'qris', label: 'QRIS' },
    { value: 'transfer_bank', label: 'Transfer Bank' },
    { value: 'tunai', label: 'Tunai' },
];

const mitraOptions = computed(() => [
    { value: '', label: 'Semua Bengkel' },
    ...props.mitras.map((m) => ({ value: String(m.id), label: m.label })),
]);

function buildQueryParams() {
    const params = {};
    if (form.start_date) params.start_date = form.start_date;
    if (form.end_date) params.end_date = form.end_date;
    if (form.status) params.status = form.status;
    if (form.method) params.method = form.method;
    if (form.mitra_id) params.mitra_id = form.mitra_id;
    if (form.search && form.search.trim()) params.search = form.search.trim();
    return params;
}

// Gunakan filter terapan server (`props.filters`) agar Export CSV/PDF selalu konsisten dengan tabel tampil
const exportQueryString = computed(() => {
    const params = {};
    if (props.filters?.start_date) params.start_date = props.filters.start_date;
    if (props.filters?.end_date) params.end_date = props.filters.end_date;
    if (props.filters?.status) params.status = props.filters.status;
    if (props.filters?.method) params.method = props.filters.method;
    if (props.filters?.mitra_id) params.mitra_id = props.filters.mitra_id;
    if (props.filters?.search) params.search = props.filters.search;
    const qs = new URLSearchParams(params).toString();
    return qs ? `?${qs}` : '';
});

const isLoading = ref(false);
const isRefreshing = ref(false);
let refreshTimer = null;
let reloadInProgress = false;

function submitFilter() {
    router.get('/admin/transaksi', buildQueryParams(), {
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

function refreshTable(manual = false) {
    if (reloadInProgress || isLoading.value) return;

    reloadInProgress = true;
    isRefreshing.value = manual;
    router.reload({
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            reloadInProgress = false;
            isRefreshing.value = false;
        },
    });
}

onMounted(() => {
    refreshTimer = window.setInterval(() => {
        if (!document.hidden) refreshTable();
    }, 30000);
});

onUnmounted(() => {
    if (refreshTimer) window.clearInterval(refreshTimer);
});

function resetFilter() {
    form.start_date = '';
    form.end_date = '';
    form.status = '';
    form.method = '';
    form.mitra_id = '';
    form.search = '';
    router.get('/admin/transaksi', {}, {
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

function formatRupiah(value) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value || 0));
}

function statusMeta(status) {
    if (status === 'paid') return { label: 'Lunas', variant: 'success' };
    if (status === 'pending_confirmation') return { label: 'Menunggu Konfirmasi', variant: 'info' };
    if (status === 'failed') return { label: 'Gagal', variant: 'danger' };
    return { label: 'Menunggu', variant: 'warning' };
}

function methodLabel(method) {
    if (method === 'qris') return 'QRIS';
    if (method === 'transfer_bank') return 'Transfer Bank';
    if (method === 'tunai') return 'Tunai';
    return method ? String(method).replace(/_/g, ' ') : '-';
}
</script>

<template>
    <AdminLayout title="Transaksi & Rekonsiliasi Finansial" page-title="Rekonsiliasi Transaksi">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div class="admin-card" style="padding: 20px;">
                <form style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;" @submit.prevent="submitFilter">
                    <div>
                        <label for="start_date" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Dari Tanggal</label>
                        <input id="start_date" v-model="form.start_date" type="date" class="admin-input">
                    </div>

                    <div>
                        <label for="end_date" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Sampai Tanggal</label>
                        <input id="end_date" v-model="form.end_date" type="date" class="admin-input">
                    </div>

                    <div>
                        <label for="status" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Status Bayar</label>
                        <AdminSelect
                            id="status"
                            v-model="form.status"
                            :options="paymentStatusOptions"
                            placeholder="Semua Status"
                            min-width="175px"
                        />
                    </div>

                    <div>
                        <label for="method" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Metode</label>
                        <AdminSelect
                            id="method"
                            v-model="form.method"
                            :options="paymentMethodOptions"
                            placeholder="Semua Metode"
                            min-width="160px"
                        />
                    </div>

                    <div>
                        <label for="mitra_id" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Bengkel Mitra</label>
                        <AdminSelect
                            id="mitra_id"
                            v-model="form.mitra_id"
                            :options="mitraOptions"
                            placeholder="Semua Bengkel"
                            min-width="190px"
                            max-width="230px"
                        />
                    </div>

                    <div style="flex-grow: 1; min-width: 200px;">
                        <label for="search" style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;">Pencarian</label>
                        <input
                            id="search"
                            v-model="form.search"
                            type="text"
                            placeholder="Kode order / pengendara / mitra..."
                            class="admin-input"
                        >
                    </div>

                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        <button type="submit" class="btn btn-navy" style="padding: 8px 16px;">Terapkan</button>
                        <a
                            :href="`/admin/transaksi/export-csv${exportQueryString}`"
                            class="btn btn-outline"
                            style="padding: 8px 12px;"
                            target="_blank"
                            rel="noopener"
                        >
                            Export CSV
                        </a>
                        <a
                            :href="`/admin/transaksi/print${exportQueryString}`"
                            class="btn btn-outline"
                            style="padding: 8px 12px;"
                            target="_blank"
                            rel="noopener"
                        >
                            Cetak / PDF
                        </a>
                        <button
                            v-if="hasActiveFilter"
                            type="button"
                            class="btn btn-subtle"
                            style="padding: 8px 12px;"
                            @click="resetFilter"
                        >
                            Reset
                        </button>
                    </div>
                </form>
            </div>

            <div
                v-if="summary.anomalyCount > 0"
                style="background-color: #FEF2F2; border: 1px solid #FECACA; color: #991B1B; padding: 12px 18px; border-radius: 12px; font-size: 13px; display: flex; align-items: center; gap: 10px;"
            >
                <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" style="flex-shrink: 0;">
                    <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                </svg>
                <div>
                    <strong>Peringatan Rekonsiliasi:</strong> Ditemukan <strong>{{ summary.anomalyCount }} transaksi dengan anomali formula</strong> (selisih perhitungan komisi platform 10% atau pendapatan mitra 90%). Baris yang mengalami selisih ditandai pada tabel.
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                <MetricCard
                    label="Total Transaksi Terfilter"
                    :value="formatRupiah(summary.totalNominal)"
                    :subtitle="`${summary.totalTransaksi} transaksi ditemukan`"
                    accent="navy"
                />
                <MetricCard
                    label="Total Komisi Platform (10%)"
                    :value="formatRupiah(summary.totalPlatformFee)"
                    subtitle="Bagi hasil resmi platform"
                    accent="red"
                />
                <MetricCard
                    label="Total Hak Mitra (90%)"
                    :value="formatRupiah(summary.totalMitraEarnings)"
                    subtitle="Total hak bengkel mitra"
                    accent="emerald"
                />
                <MetricCard
                    label="Jumlah Order Lolos Filter"
                    :value="`${summary.totalTransaksi} Order`"
                    subtitle="Rekonsiliasi presisi riil"
                    accent="blue"
                />
            </div>

            <div style="display: flex; justify-content: flex-end; margin-bottom: -12px;">
                <button
                    type="button"
                    class="btn btn-outline"
                    :disabled="isRefreshing || isLoading"
                    @click="refreshTable(true)"
                >
                    {{ isRefreshing ? 'Memuat...' : 'Muat ulang' }}
                </button>
            </div>

            <div class="admin-table-container">
                <div class="admin-table-scroll">
                    <table class="admin-table tx-table">
                        <thead>
                            <tr>
                                <th style="white-space: nowrap;">Kode</th>
                                <th style="white-space: nowrap;">Tanggal</th>
                                <th>Pengendara</th>
                                <th>Mitra</th>
                                <th style="white-space: nowrap; text-align: right;">Nominal</th>
                                <th style="white-space: nowrap; text-align: right;">Komisi 10%</th>
                                <th style="white-space: nowrap; text-align: right;">Mitra 90%</th>
                                <th style="white-space: nowrap;">Metode</th>
                                <th style="white-space: nowrap;">Status</th>
                                <th style="white-space: nowrap; text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <TableSkeleton v-if="isLoading" :rows="6" :columns="10" label="Memuat data transaksi..." />
                            <template v-else-if="payments.data.length > 0">
                                <tr
                                    v-for="p in payments.data"
                                    :key="p.id"
                                    :style="p.is_anomaly ? 'background-color: #FEF2F2;' : ''"
                                >
                                    <td style="white-space: nowrap;">
                                        <Link
                                            :href="`/admin/orders/${p.service_request_id}`"
                                            style="font-family: monospace; font-size: 11.5px; font-weight: 700; color: var(--color-navy); text-decoration: none;"
                                        >
                                            {{ p.service_code }}
                                        </Link>
                                    </td>
                                    <td style="white-space: nowrap; font-variant-numeric: tabular-nums;">
                                        <div style="font-weight: 500; color: var(--color-neutral-700);">{{ p.created_at_date }}</div>
                                        <div style="font-size: 11px; color: var(--color-neutral-500);">{{ p.created_at_time }} WIB</div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--color-navy);">{{ p.rider_name }}</div>
                                        <div style="font-size: 11px; color: var(--color-neutral-500);">{{ p.rider_phone }}</div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--color-navy);">{{ p.mitra_workshop_name }}</div>
                                        <div style="font-size: 11px; color: var(--color-neutral-500);">{{ p.mitra_owner_name }}</div>
                                    </td>
                                    <td style="white-space: nowrap; text-align: right; font-weight: 700; color: var(--color-navy); font-variant-numeric: tabular-nums;">
                                        {{ formatRupiah(p.amount) }}
                                    </td>
                                    <td style="white-space: nowrap; text-align: right; font-weight: 600; color: var(--color-brand-red); font-variant-numeric: tabular-nums;">
                                        {{ formatRupiah(p.platform_fee) }}
                                    </td>
                                    <td style="white-space: nowrap; text-align: right; font-weight: 600; color: var(--color-green); font-variant-numeric: tabular-nums;">
                                        {{ formatRupiah(p.mitra_earnings) }}
                                    </td>
                                    <td style="white-space: nowrap;">
                                        <span style="font-size: 11px; font-weight: 700; background: var(--color-neutral-100); border: 1px solid var(--color-neutral-200); padding: 3px 8px; border-radius: 6px; color: var(--color-neutral-700);">
                                            {{ p.payment_method_label || methodLabel(p.payment_method) }}
                                        </span>
                                    </td>
                                    <td style="white-space: nowrap;">
                                        <StatusPill
                                            :label="statusMeta(p.payment_status).label"
                                            :variant="statusMeta(p.payment_status).variant"
                                        />
                                        <div v-if="p.is_anomaly" style="margin-top: 4px;">
                                            <StatusPill label="Anomali Formula" variant="danger" />
                                        </div>
                                    </td>
                                    <td style="white-space: nowrap; text-align: right;">
                                        <Link
                                            :href="`/admin/orders/${p.service_request_id}`"
                                            class="btn btn-outline"
                                            style="padding: 5px 10px; font-size: 11px;"
                                            title="Lihat Rincian Order"
                                        >
                                            Detail
                                        </Link>
                                    </td>
                                </tr>
                            </template>
                            <tr v-else>
                                <td colspan="10" style="padding: 0;">
                                    <EmptyState
                                        icon="inbox"
                                        title="Tidak ada transaksi yang cocok"
                                        description="Coba ubah rentang tanggal, metode pembayaran, atau filter pencarian di atas."
                                        :action-label="hasActiveFilter ? 'Reset Filter' : ''"
                                        @action="resetFilter"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination
                    :links="payments.links || []"
                    :from="payments.from"
                    :to="payments.to"
                    :total="payments.total"
                />
            </div>
        </div>
    </AdminLayout>
</template>

<style scoped>
.tx-table th,
.tx-table td {
    padding: 9px 7px;
    font-size: 12px;
}

.tx-table td:nth-child(3),
.tx-table td:nth-child(4) {
    max-width: 125px;
    word-break: break-word;
}
</style>
