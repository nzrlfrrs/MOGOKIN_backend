<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import AdminConfirmModal from '../../../components/admin/AdminConfirmModal.vue';
import AdminSelect from '../../../components/admin/AdminSelect.vue';
import EmptyState from '../../../components/admin/EmptyState.vue';
import Pagination from '../../../components/admin/Pagination.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';
import TableSkeleton from '../../../components/admin/TableSkeleton.vue';

const props = defineProps({
    invoices: { type: Object, required: true },
    summary: { type: Object, required: true },
    periods: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});

const selectedStatus = ref(props.filters.status ?? '');
const selectedPeriod = ref(props.filters.period ?? '');
const search = ref(props.filters.search ?? '');
const isLoading = ref(false);
const isRefreshing = ref(false);
const approveModalInvoice = ref(null);
const rejectModalInvoice = ref(null);
const rejectionNote = ref('');
const rejectError = ref('');
const proofPreviewUrl = ref(null);
const isSubmitting = ref(false);
const rejectionValidationMessage = computed(() => {
    if (rejectError.value) return rejectError.value;
    if (rejectionNote.value.length > 0 && rejectionNote.value.trim().length < 5) {
        return 'Alasan penolakan minimal 5 karakter.';
    }
    return '';
});
let refreshTimer = null;
let reloadInProgress = false;

watch(
    () => props.filters,
    (next) => {
        selectedStatus.value = next?.status ?? '';
        selectedPeriod.value = next?.period ?? '';
        search.value = next?.search ?? '';
    },
    { deep: true }
);

watch(rejectionNote, () => {
    rejectError.value = '';
});

const statusOptions = [
    { value: '', label: 'Semua Status' },
    { value: 'unpaid', label: 'Belum Dibayar' },
    { value: 'pending_review', label: 'Menunggu Verifikasi' },
    { value: 'overdue', label: 'Menunggak' },
    { value: 'paid', label: 'Lunas' },
];

const periodOptions = computed(() => [
    { value: '', label: 'Semua Periode' },
    ...props.periods.map((p) => ({ value: p, label: p })),
]);

function formatRupiah(amount) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(amount ?? 0));
}

function variantForStatus(status) {
    if (status === 'paid') return 'success';
    if (status === 'pending_review') return 'info';
    if (status === 'overdue') return 'danger';
    return 'warning';
}

function submitFilter() {
    const query = {};
    if (selectedStatus.value) query.status = selectedStatus.value;
    if (selectedPeriod.value) query.period = selectedPeriod.value;
    if (search.value.trim()) query.search = search.value.trim();

    router.get('/admin/komisi', query, {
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
    selectedPeriod.value = '';
    search.value = '';
    router.get('/admin/komisi', {}, {
        preserveState: true,
        replace: true,
    });
}

function refreshTable(manual = false) {
    if (
        reloadInProgress ||
        isLoading.value ||
        isSubmitting.value ||
        rejectModalInvoice.value ||
        proofPreviewUrl.value
    ) return;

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

function triggerGenerate() {
    isSubmitting.value = true;
    router.post('/admin/komisi/generate', {}, {
        preserveScroll: true,
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
}

function approveInvoice(invoice) {
    approveModalInvoice.value = invoice;
}

function confirmApproveInvoice() {
    if (!approveModalInvoice.value) return;
    isSubmitting.value = true;
    router.post(`/admin/komisi/${approveModalInvoice.value.id}/approve`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            approveModalInvoice.value = null;
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
}

function openRejectModal(invoice) {
    rejectModalInvoice.value = invoice;
    rejectionNote.value = '';
    rejectError.value = '';
}

function closeRejectModal() {
    rejectModalInvoice.value = null;
    rejectionNote.value = '';
    rejectError.value = '';
}

function submitReject() {
    if (!rejectModalInvoice.value) return;
    if (rejectionNote.value.trim().length < 5) {
        rejectError.value = 'Alasan penolakan minimal 5 karakter.';
        return;
    }
    isSubmitting.value = true;
    rejectError.value = '';
    router.post(`/admin/komisi/${rejectModalInvoice.value.id}/reject`, {
        rejection_note: rejectionNote.value.trim(),
    }, {
        preserveScroll: true,
        onSuccess: () => closeRejectModal(),
        onError: (errors) => {
            rejectError.value = errors.rejection_note || 'Gagal menolak bukti setor. Periksa kembali alasan penolakan.';
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
}

function closeProofPreview() {
    proofPreviewUrl.value = null;
}

function handleProofPreviewKeydown(event) {
    if (event.key === 'Escape' && proofPreviewUrl.value) closeProofPreview();
}

onMounted(() => {
    window.addEventListener('keydown', handleProofPreviewKeydown);
    refreshTimer = window.setInterval(() => {
        if (!document.hidden) refreshTable();
    }, 30000);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleProofPreviewKeydown);
    if (refreshTimer) window.clearInterval(refreshTimer);
});
</script>

<template>
    <AdminLayout title="Tagihan Komisi 10%" page-title="Tagihan Komisi 10% Bulanan Mitra">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Menunggu Verifikasi</div>
                    <div style="font-size: 26px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">
                        {{ summary.pending_review_count }}
                    </div>
                </div>
                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Menunggak (Terkunci)</div>
                    <div style="font-size: 26px; font-weight: 800; color: var(--color-brand-red); margin-top: 6px;">
                        {{ summary.overdue_count }}
                    </div>
                </div>
                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Total Komisi Belum Lunas</div>
                    <div style="font-size: 22px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">
                        {{ formatRupiah(summary.total_outstanding) }}
                    </div>
                </div>
                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Total Komisi Lunas</div>
                    <div style="font-size: 22px; font-weight: 800; color: #16A34A; margin-top: 6px;">
                        {{ formatRupiah(summary.total_paid) }}
                    </div>
                </div>
            </div>

            <div class="admin-card" style="padding: 20px;">
                <form
                    style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; justify-content: space-between;"
                    @submit.prevent="submitFilter"
                >
                    <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; flex: 1;">
                        <div>
                            <label for="comm-status" class="form-label">Status</label>
                            <AdminSelect
                                id="comm-status"
                                v-model="selectedStatus"
                                :options="statusOptions"
                                placeholder="Semua Status"
                                min-width="180px"
                            />
                        </div>
                        <div>
                            <label for="comm-period" class="form-label">Periode Bulan</label>
                            <AdminSelect
                                id="comm-period"
                                v-model="selectedPeriod"
                                :options="periodOptions"
                                placeholder="Semua Periode"
                                min-width="160px"
                            />
                        </div>
                        <div style="flex: 1; min-width: 200px;">
                            <label for="comm-search" class="form-label">Cari Mitra / Bengkel</label>
                            <input
                                id="comm-search"
                                v-model="search"
                                type="text"
                                class="admin-input"
                                placeholder="Nama bengkel, pemilik, email..."
                            >
                        </div>
                        <div style="display: flex; gap: 8px;">
                            <button type="submit" class="btn btn-outline">Terapkan</button>
                            <button
                                v-if="selectedStatus || selectedPeriod || search"
                                type="button"
                                class="btn btn-subtle"
                                @click="resetFilter"
                            >
                                Reset
                            </button>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn btn-primary"
                        :disabled="isSubmitting"
                        @click="triggerGenerate"
                    >
                        Sinkron Rekap &amp; Cek Jatuh Tempo
                    </button>
                </form>
            </div>

            <section class="admin-card" style="padding: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px;">
                    <h3 class="section-title" style="margin: 0;">Daftar Tagihan Komisi Bulanan</h3>
                    <button
                        type="button"
                        class="btn btn-outline"
                        :disabled="isRefreshing || isLoading"
                        @click="refreshTable(true)"
                    >
                        {{ isRefreshing ? 'Memuat...' : 'Muat ulang' }}
                    </button>
                </div>
                <div class="admin-table-scroll">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Periode</th>
                                <th>Mitra / Bengkel</th>
                                <th>Omzet &amp; Order</th>
                                <th>Fee 10%</th>
                                <th>Jatuh Tempo</th>
                                <th>Status</th>
                                <th>Bukti Setor</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <TableSkeleton v-if="isLoading" :rows="6" :columns="8" label="Memuat tagihan komisi..." />
                            <template v-else-if="invoices.data && invoices.data.length > 0">
                                <tr v-for="inv in invoices.data" :key="inv.id">
                                    <td style="font-weight: 700; color: var(--color-navy); white-space: nowrap;">
                                        {{ inv.period_label }}
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--color-navy);">
                                            {{ inv.mitra.workshop_name || inv.mitra.name }}
                                        </div>
                                        <div style="font-size: 12px; color: var(--color-neutral-500);">
                                            {{ inv.mitra.name }} • {{ inv.mitra.is_active ? 'Aktif' : 'Terkunci' }}
                                        </div>
                                    </td>
                                    <td>
                                        <div>{{ formatRupiah(inv.total_revenue) }}</div>
                                        <div style="font-size: 12px; color: var(--color-neutral-500);">{{ inv.total_orders }} order</div>
                                    </td>
                                    <td style="font-weight: 700; color: var(--color-navy); white-space: nowrap;">
                                        {{ formatRupiah(inv.commission_amount) }}
                                    </td>
                                    <td style="white-space: nowrap; color: var(--color-neutral-600);">
                                        {{ inv.due_date }}
                                    </td>
                                    <td>
                                        <StatusPill :label="inv.status_label" :variant="variantForStatus(inv.status)" />
                                        <div v-if="inv.rejection_note" style="font-size: 11px; color: var(--color-brand-red); margin-top: 4px; max-width: 180px;">
                                            {{ inv.rejection_note }}
                                        </div>
                                    </td>
                                    <td>
                                        <button
                                            v-if="inv.proof_url"
                                            type="button"
                                            class="btn btn-subtle"
                                            style="padding: 6px 10px; font-size: 12px;"
                                            @click="proofPreviewUrl = inv.proof_url"
                                        >
                                            Lihat Bukti
                                        </button>
                                        <span v-else style="font-size: 12px; color: var(--color-neutral-400);">Belum diunggah</span>
                                    </td>
                                    <td>
                                        <div v-if="inv.status !== 'paid'" style="display: flex; gap: 6px;">
                                            <button
                                                type="button"
                                                class="btn btn-primary"
                                                style="padding: 6px 10px; font-size: 12px;"
                                                :disabled="isSubmitting"
                                                @click="approveInvoice(inv)"
                                            >
                                                Verifikasi Lunas
                                            </button>
                                            <button
                                                v-if="inv.has_payment_proof"
                                                type="button"
                                                class="btn btn-outline"
                                                style="padding: 6px 10px; font-size: 12px; color: var(--color-brand-red); border-color: var(--color-brand-red);"
                                                :disabled="isSubmitting"
                                                @click="openRejectModal(inv)"
                                            >
                                                Tolak
                                            </button>
                                        </div>
                                        <span v-else style="font-size: 12px; color: var(--color-neutral-500);">
                                            Lunas {{ inv.paid_at || '' }}
                                        </span>
                                    </td>
                                </tr>
                            </template>
                            <tr v-else>
                                <td colspan="8" style="padding: 0;">
                                    <EmptyState
                                        icon="receipt"
                                        title="Belum ada tagihan komisi"
                                        description="Klik Sinkron Rekap untuk menghasilkan tagihan fee 10% bulan sebelumnya."
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination
                    v-if="invoices.links && invoices.links.length > 3"
                    :links="invoices.links"
                    :from="invoices.from"
                    :to="invoices.to"
                    :total="invoices.total"
                />
            </section>
        </div>

        <Teleport to="body">
            <Transition name="proof-preview">
                <div
                    v-if="proofPreviewUrl"
                    class="proof-preview-backdrop"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Bukti Setor Komisi"
                    @click.self="closeProofPreview"
                >
                    <div class="admin-card proof-preview-card">
                        <div class="proof-preview-header">
                            <h4>Bukti Setor Komisi</h4>
                            <button type="button" class="btn btn-subtle" @click="closeProofPreview">Tutup</button>
                        </div>
                        <img :src="proofPreviewUrl" alt="Bukti Setor Komisi" class="proof-preview-image">
                    </div>
                </div>
            </Transition>
        </Teleport>

        <AdminConfirmModal
            :open="Boolean(approveModalInvoice)"
            variant="success"
            title="Verifikasi Lunas Tagihan Komisi?"
            :description="
                approveModalInvoice
                    ? `Tagihan periode ${approveModalInvoice.period_label} untuk ${approveModalInvoice.mitra.workshop_name || approveModalInvoice.mitra.name} akan ditandai lunas.`
                    : ''
            "
            :confirm-label="isSubmitting ? 'Memproses...' : 'Ya, Tandai Lunas'"
            :loading="isSubmitting"
            @close="approveModalInvoice = null"
            @confirm="confirmApproveInvoice"
        />

        <AdminConfirmModal
            :open="Boolean(rejectModalInvoice)"
            variant="danger"
            :title="rejectModalInvoice ? `Tolak Bukti Setor (${rejectModalInvoice.period_label})?` : 'Tolak Bukti Setor?'"
            description="Tuliskan alasan penolakan agar mitra dapat mengunggah bukti transfer yang valid."
            :confirm-label="isSubmitting ? 'Mengirim...' : 'Tolak Bukti'"
            :loading="isSubmitting"
            :confirm-disabled="rejectionNote.trim().length < 5"
            @close="closeRejectModal"
            @confirm="submitReject"
        >
            <div class="commission-rejection-form">
                <label for="commission-rejection-note" class="form-label">
                    Alasan Penolakan <span aria-hidden="true">*</span>
                </label>
                <textarea
                    id="commission-rejection-note"
                    v-model="rejectionNote"
                    rows="3"
                    maxlength="500"
                    class="admin-input"
                    placeholder="Contoh: Nominal transfer tidak sesuai atau foto buram..."
                    aria-describedby="commission-rejection-help commission-rejection-error"
                />
                <div class="commission-rejection-meta">
                    <span id="commission-rejection-help">
                        Minimal 5 karakter
                    </span>
                    <span>{{ rejectionNote.length }}/500</span>
                </div>
                <p
                    v-if="rejectionValidationMessage"
                    id="commission-rejection-error"
                    class="commission-rejection-error"
                    role="alert"
                >
                    {{ rejectionValidationMessage }}
                </p>
            </div>
        </AdminConfirmModal>
    </AdminLayout>
</template>

<style scoped>
.proof-preview-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(15, 23, 42, 0.72);
}

.proof-preview-card {
    width: 100%;
    max-width: 560px;
    padding: 20px;
}

.proof-preview-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
}

.proof-preview-header h4 {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: var(--color-navy);
}

.proof-preview-image {
    width: 100%;
    max-height: 70vh;
    object-fit: contain;
    border-radius: 12px;
}

.proof-preview-enter-active,
.proof-preview-leave-active {
    transition: opacity 180ms ease, transform 180ms ease;
}

.proof-preview-enter-from,
.proof-preview-leave-to {
    opacity: 0;
}

.proof-preview-enter-from .proof-preview-card,
.proof-preview-leave-to .proof-preview-card {
    transform: translateY(8px) scale(0.98);
}

.commission-rejection-form {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.commission-rejection-form label span {
    color: var(--color-brand-red);
}

.commission-rejection-form textarea {
    width: 100%;
    resize: vertical;
}

.commission-rejection-meta {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    color: var(--color-neutral-500);
    font-size: 11px;
}

.commission-rejection-error {
    margin: 0;
    color: var(--color-brand-red);
    font-size: 12px;
    font-weight: 600;
}
</style>
