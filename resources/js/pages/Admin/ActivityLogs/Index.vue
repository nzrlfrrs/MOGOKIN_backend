<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/admin/EmptyState.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';
import TableSkeleton from '../../../components/admin/TableSkeleton.vue';

const props = defineProps({
    logs: { type: Object, required: true },
    summary: { type: Array, default: () => [] },
    actionOptions: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});

const selectedAction = ref(props.filters.action ?? '');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');
const search = ref(props.filters.search ?? '');
const isLoading = ref(false);

function variantForAction(action) {
    if (action === 'verification.approved' || action === 'user.activated') return 'success';
    if (action === 'verification.rejected' || action === 'user.suspended' || action === 'user.deleted') return 'danger';
    return 'info';
}

function formatDetail(metadata) {
    if (!metadata || typeof metadata !== 'object') return '-';
    if (metadata.reason) return metadata.reason;
    if (metadata.workshop_name) return `Bengkel: ${metadata.workshop_name}`;
    if (metadata.role) return `Peran: ${metadata.role}`;
    return '-';
}

function submitFilter() {
    const query = {};
    if (selectedAction.value) query.action = selectedAction.value;
    if (dateFrom.value) query.date_from = dateFrom.value;
    if (dateTo.value) query.date_to = dateTo.value;
    if (search.value.trim()) query.search = search.value.trim();

    router.get('/admin/aktivitas', query, {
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
    selectedAction.value = '';
    dateFrom.value = '';
    dateTo.value = '';
    search.value = '';
    router.get('/admin/aktivitas', {}, {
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

const hasActiveFilters = () =>
    Boolean(selectedAction.value || dateFrom.value || dateTo.value || search.value.trim());
</script>

<template>
    <AdminLayout title="Log Aktivitas Admin" page-title="Log Aktivitas Admin (Audit Trail)">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div class="admin-card" style="padding: 20px;">
                <form
                    style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;"
                    @submit.prevent="submitFilter"
                >
                    <div style="min-width: 210px;">
                        <label for="audit-action" class="form-label">Jenis Aksi</label>
                        <select id="audit-action" v-model="selectedAction" class="admin-input">
                            <option value="">Semua Aksi</option>
                            <option
                                v-for="item in actionOptions"
                                :key="item.value"
                                :value="item.value"
                            >
                                {{ item.label }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="audit-date-from" class="form-label">Dari Tanggal</label>
                        <input id="audit-date-from" v-model="dateFrom" type="date" class="admin-input">
                    </div>
                    <div>
                        <label for="audit-date-to" class="form-label">Sampai Tanggal</label>
                        <input id="audit-date-to" v-model="dateTo" type="date" class="admin-input">
                    </div>
                    <div style="flex: 1; min-width: 200px;">
                        <label for="audit-search" class="form-label">Cari Admin / Target / IP</label>
                        <input
                            id="audit-search"
                            v-model="search"
                            type="text"
                            class="admin-input"
                            placeholder="Nama admin, bengkel, email..."
                        >
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="submit" class="btn btn-outline">Terapkan</button>
                        <button
                            v-if="hasActiveFilters()"
                            type="button"
                            class="btn btn-subtle"
                            @click="resetFilter"
                        >
                            Reset
                        </button>
                    </div>
                </form>
            </div>

            <section v-if="summary.length > 0" class="admin-card" style="padding: 20px;">
                <h3 class="section-title">Rekap Aksi Administrator</h3>
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <span
                        v-for="item in summary"
                        :key="item.action"
                        class="summary-pill"
                    >
                        {{ item.label }}
                        <strong>{{ Number(item.total).toLocaleString('id-ID') }}</strong>
                    </span>
                </div>
            </section>

            <section class="admin-card" style="padding: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px;">
                    <h3 class="section-title" style="margin: 0;">Riwayat Aktivitas (Read-Only)</h3>
                    <span style="font-size: 12px; color: var(--color-neutral-500);">
                        Tercatat permanen untuk integritas audit
                    </span>
                </div>

                <div class="admin-table-scroll">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Waktu (WIB)</th>
                                <th>Administrator</th>
                                <th>Aksi</th>
                                <th>Target</th>
                                <th>Catatan / Alasan</th>
                                <th>IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <TableSkeleton v-if="isLoading" :rows="6" :columns="6" label="Memuat log aktivitas..." />
                            <template v-else-if="logs.data && logs.data.length > 0">
                                <tr v-for="log in logs.data" :key="log.id">
                                    <td style="white-space: nowrap; color: var(--color-neutral-600);">
                                        {{ log.created_at_formatted }}
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--color-navy);">{{ log.admin_name }}</div>
                                        <div style="font-size: 12px; color: var(--color-neutral-500);">{{ log.admin_email }}</div>
                                    </td>
                                    <td>
                                        <StatusPill :label="log.action_label" :variant="variantForAction(log.action)" />
                                    </td>
                                    <td style="font-weight: 600; color: var(--color-navy);">
                                        {{ log.target_label }}
                                    </td>
                                    <td style="color: var(--color-neutral-600); max-width: 280px;">
                                        {{ formatDetail(log.metadata) }}
                                    </td>
                                    <td style="font-family: monospace; font-size: 12px; color: var(--color-neutral-500);">
                                        {{ log.ip_address }}
                                    </td>
                                </tr>
                            </template>
                            <tr v-else>
                                <td colspan="6" style="padding: 0;">
                                    <EmptyState
                                        icon="shield"
                                        title="Belum ada log aktivitas"
                                        description="Tindakan verifikasi bengkel dan manajemen akun oleh admin akan tercatat otomatis di sini."
                                        :action-label="hasActiveFilters() ? 'Reset Filter' : ''"
                                        @action="resetFilter"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="logs.links && logs.links.length > 3"
                    style="display: flex; justify-content: space-between; align-items: center; margin-top: 16px; flex-wrap: wrap; gap: 12px;"
                >
                    <span style="font-size: 13px; color: var(--color-neutral-500);">
                        Menampilkan {{ logs.from ?? 0 }}–{{ logs.to ?? 0 }} dari {{ logs.total ?? 0 }} catatan
                    </span>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <template v-for="(link, idx) in logs.links" :key="idx">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                preserve-scroll
                                class="btn btn-subtle"
                                :style="link.active ? 'background: var(--color-navy); color: #fff; border-color: var(--color-navy);' : ''"
                                v-html="link.label"
                            />
                            <span
                                v-else
                                class="btn btn-subtle"
                                style="opacity: 0.45; pointer-events: none;"
                                v-html="link.label"
                            />
                        </template>
                    </div>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>
