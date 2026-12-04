<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import AdminSelect from '../../../components/admin/AdminSelect.vue';
import EmptyState from '../../../components/admin/EmptyState.vue';
import MetricCard from '../../../components/admin/MetricCard.vue';
import Pagination from '../../../components/admin/Pagination.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';
import TableSkeleton from '../../../components/admin/TableSkeleton.vue';

const props = defineProps({
    users: { type: Object, required: true },
    counts: { type: Object, required: true },
    filters: {
        type: Object,
        default: () => ({ role: '', status: '', search: '' }),
    },
    suspendReasons: { type: Array, required: true },
    suspendReasonsByRole: { type: Object, default: () => ({}) },
});

const roleFilterOptions = [
    { value: '', label: 'Semua Peran' },
    { value: 'user', label: 'Pengendara (User)' },
    { value: 'mitra', label: 'Mitra Bengkel' },
];

const statusFilterOptions = [
    { value: '', label: 'Semua Status' },
    { value: '1', label: 'Aktif' },
    { value: 'suspended', label: 'Suspended' },
];

const page = usePage();
const search = ref(props.filters.search ?? '');
const role = ref(props.filters.role ?? '');
const status = ref(props.filters.status ?? '');
const isLoading = ref(false);
const failedAvatars = ref({});
const firstError = computed(() => Object.values(page.props.errors ?? {})[0] ?? null);

// Modal state untuk Suspend / Aktifkan akun
const targetUser = ref(null);
const selectedReason = ref('');
const suspendNote = ref('');
const modalError = ref('');
const isSubmittingStatus = ref(false);

const isSuspendingTarget = computed(() => Boolean(targetUser.value?.is_active));
const targetRoleLabel = computed(() =>
    targetUser.value?.role === 'mitra' ? 'Mitra Bengkel' : 'Pengendara',
);
const activeSuspendReasonOptions = computed(() => {
    const roleKey = targetUser.value?.role;
    const roleReasons = roleKey && Array.isArray(props.suspendReasonsByRole?.[roleKey])
        ? props.suspendReasonsByRole[roleKey]
        : props.suspendReasons;

    return [
        { value: '', label: 'Pilih alasan suspend' },
        ...roleReasons.map((reason) => ({
            value: reason,
            label: reason === 'Lainnya' ? 'Lainnya (catatan wajib)' : reason,
        })),
    ];
});

function submitFilter() {
    const filters = {
        search: search.value.trim(),
        role: role.value,
        status: status.value,
    };

    router.get(
        '/admin/users',
        Object.fromEntries(Object.entries(filters).filter(([, value]) => value)),
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                isLoading.value = true;
            },
            onFinish: () => {
                isLoading.value = false;
            },
        },
    );
}

function resetFilter() {
    search.value = '';
    role.value = '';
    status.value = '';
    router.get('/admin/users', {}, {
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

function initials(name) {
    return String(name ?? '').trim().slice(0, 2).toUpperCase();
}

function openStatusModal(user) {
    targetUser.value = user;
    selectedReason.value = '';
    suspendNote.value = '';
    modalError.value = '';
}

function closeStatusModal() {
    if (isSubmittingStatus.value) return;
    targetUser.value = null;
    selectedReason.value = '';
    suspendNote.value = '';
    modalError.value = '';
}

function submitStatusChange() {
    if (!targetUser.value) return;
    modalError.value = '';

    const payload = {
        is_active: isSuspendingTarget.value ? '0' : '1',
    };

    if (isSuspendingTarget.value) {
        if (!selectedReason.value) {
            modalError.value = 'Pilih alasan penonaktifan akun terlebih dahulu.';
            return;
        }
        if (selectedReason.value === 'Lainnya' && !suspendNote.value.trim()) {
            modalError.value = 'Catatan wajib diisi ketika memilih alasan Lainnya.';
            return;
        }
        payload.suspend_reason = selectedReason.value;
        if (suspendNote.value.trim()) {
            payload.suspend_note = suspendNote.value.trim();
        }
    }

    router.patch(`/admin/users/${targetUser.value.id}/toggle-status`, payload, {
        preserveScroll: true,
        onStart: () => {
            isSubmittingStatus.value = true;
        },
        onSuccess: () => {
            isSubmittingStatus.value = false;
            closeStatusModal();
        },
        onError: (errors) => {
            modalError.value = Object.values(errors ?? {})[0] || 'Gagal mengubah status akun.';
        },
        onFinish: () => {
            isSubmittingStatus.value = false;
        },
    });
}

function onKeydown(e) {
    if (e.key === 'Escape' && targetUser.value) {
        closeStatusModal();
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <AdminLayout title="Data Pengguna - Admin MOGOKIN" page-title="Manajemen Data Pengguna">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div v-if="firstError" class="flash-alert flash-alert-danger" role="alert">
                {{ firstError }}
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px;">
                <MetricCard
                    label="Total Pengguna"
                    :value="Number(counts.all ?? 0).toLocaleString('id-ID')"
                    subtitle="User & Mitra terdaftar"
                />
                <MetricCard
                    label="Pengendara (User)"
                    :value="Number(counts.user ?? 0).toLocaleString('id-ID')"
                    subtitle="Akun pengendara reguler"
                    accent="blue"
                />
                <MetricCard
                    label="Mitra Bengkel"
                    :value="Number(counts.mitra ?? 0).toLocaleString('id-ID')"
                    subtitle="Pemilik bengkel resmi"
                    accent="amber"
                />
                <MetricCard
                    label="Suspended"
                    :value="Number(counts.suspended ?? 0).toLocaleString('id-ID')"
                    subtitle="Akses akun dibekukan"
                    accent="red"
                />
            </div>

            <div class="admin-card" style="padding: 20px;">
                <form
                    style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;"
                    @submit.prevent="submitFilter"
                >
                    <div style="flex: 1; min-width: 240px;">
                        <label for="user-search" class="form-label">Pencarian</label>
                        <input
                            id="user-search"
                            v-model="search"
                            class="admin-input"
                            type="search"
                            placeholder="Cari nama, email, no HP, atau bengkel..."
                        >
                    </div>
                    <div style="min-width: 175px;">
                        <label for="user-role" class="form-label">Peran (Role)</label>
                        <AdminSelect
                            id="user-role"
                            v-model="role"
                            :options="roleFilterOptions"
                            placeholder="Semua Peran"
                            min-width="175px"
                        />
                    </div>
                    <div style="min-width: 160px;">
                        <label for="user-status" class="form-label">Status Akun</label>
                        <AdminSelect
                            id="user-status"
                            v-model="status"
                            :options="statusFilterOptions"
                            placeholder="Semua Status"
                            min-width="160px"
                        />
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="submit" class="btn btn-navy">Filter</button>
                        <button
                            v-if="filters.search || filters.role || filters.status"
                            type="button"
                            class="btn btn-subtle"
                            @click="resetFilter"
                        >
                            Reset
                        </button>
                    </div>
                </form>
            </div>

            <div class="admin-table-container">
                <div class="admin-table-scroll">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Pengguna</th>
                                <th>Email &amp; Kontak</th>
                                <th>Peran</th>
                                <th>Status</th>
                                <th>Bergabung</th>
                                <th style="text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <TableSkeleton v-if="isLoading" :rows="6" :columns="6" label="Memuat daftar pengguna..." />
                            <template v-else-if="users.data.length > 0">
                                <tr v-for="user in users.data" :key="user.id">
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <div class="user-avatar">
                                                <img
                                                    v-if="user.profile_photo_url && !failedAvatars[user.id]"
                                                    :src="user.profile_photo_url"
                                                    :alt="user.name"
                                                    class="user-avatar-img"
                                                    loading="lazy"
                                                    @error="failedAvatars[user.id] = true"
                                                >
                                                <span v-else>{{ initials(user.name) }}</span>
                                            </div>
                                            <div>
                                                <div style="font-weight: 700; color: var(--color-navy);">{{ user.name }}</div>
                                                <div
                                                    v-if="user.role === 'mitra' && user.workshop_name"
                                                    style="font-size: 11px; color: #C2410C; font-weight: 600;"
                                                >
                                                    {{ user.workshop_name }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="color: var(--color-navy); font-weight: 500;">{{ user.email }}</div>
                                        <div style="font-size: 11px; color: var(--color-neutral-500);">{{ user.phone || '-' }}</div>
                                    </td>
                                    <td>
                                        <StatusPill
                                            :label="user.role === 'mitra' ? 'Mitra Bengkel' : 'User'"
                                            :variant="user.role === 'mitra' ? 'warning' : 'info'"
                                        />
                                    </td>
                                    <td>
                                        <StatusPill
                                            :label="user.is_active ? 'Aktif' : 'Suspended'"
                                            :variant="user.is_active ? 'success' : 'danger'"
                                            :title="user.suspend_reason || undefined"
                                            dot
                                        />
                                    </td>
                                    <td style="color: var(--color-neutral-500); font-size: 12px;">
                                        {{ user.created_at_formatted }}
                                    </td>
                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 8px; align-items: center; justify-content: flex-end;">
                                            <Link
                                                :href="`/admin/users/${user.id}`"
                                                class="btn btn-outline btn-sm"
                                                title="Lihat Profil Lengkap"
                                            >
                                                Detail
                                            </Link>
                                            <button
                                                type="button"
                                                class="btn btn-sm"
                                                :class="user.is_active ? 'btn-danger' : 'btn-success'"
                                                @click="openStatusModal(user)"
                                            >
                                                {{ user.is_active ? 'Suspend' : 'Aktifkan' }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                            <tr v-else>
                                <td colspan="6" style="padding: 0;">
                                    <EmptyState
                                        icon="users"
                                        title="Tidak ada pengguna yang cocok"
                                        description="Coba sesuaikan kata kunci pencarian, peran, atau status akun yang dipilih."
                                        :action-label="filters.search || filters.role || filters.status ? 'Reset Filter' : ''"
                                        @action="resetFilter"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination
                    :links="users.links || []"
                    :from="users.from"
                    :to="users.to"
                    :total="users.total"
                />
            </div>
        </div>

        <!-- Modal Konfirmasi Suspend / Aktifkan Akun -->
        <div
            v-if="targetUser"
            class="status-modal-backdrop"
            role="dialog"
            aria-modal="true"
            :aria-label="isSuspendingTarget ? 'Konfirmasi Suspend Akun' : 'Konfirmasi Aktifkan Akun'"
            @click.self="closeStatusModal"
        >
            <div class="status-modal-card">
                <div class="status-modal-header">
                    <div>
                        <h3 class="status-modal-title">
                            {{ isSuspendingTarget ? `Suspend Akun ${targetRoleLabel}` : 'Aktifkan Kembali Akun' }}
                        </h3>
                        <p class="status-modal-subtitle">
                            {{ targetUser.name }} ({{ targetUser.email }})
                        </p>
                    </div>
                    <button
                        type="button"
                        class="status-modal-close"
                        aria-label="Tutup modal"
                        @click="closeStatusModal"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18" />
                            <line x1="6" y1="6" x2="18" y2="18" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="submitStatusChange">
                    <div class="status-modal-body">
                        <div v-if="modalError" class="flash-alert flash-alert-danger" role="alert" style="margin-bottom: 14px;">
                            {{ modalError }}
                        </div>

                        <template v-if="isSuspendingTarget">
                            <p style="font-size: 13px; color: var(--color-neutral-600); margin: 0 0 14px; line-height: 1.5;">
                                Akun yang disuspend akan langsung dicabut sesi loginnya dan tidak dapat masuk sampai diaktifkan kembali oleh admin.
                            </p>

                            <div style="margin-bottom: 14px;">
                                <label for="modal-suspend-reason" class="form-label">
                                    Alasan Suspend {{ targetRoleLabel }}
                                </label>
                                <AdminSelect
                                    id="modal-suspend-reason"
                                    v-model="selectedReason"
                                    :options="activeSuspendReasonOptions"
                                    placeholder="Pilih alasan suspend"
                                    required
                                    min-width="100%"
                                />
                            </div>

                            <div>
                                <label for="modal-suspend-note" class="form-label">
                                    Catatan Tambahan {{ selectedReason === 'Lainnya' ? '(Wajib)' : '(Opsional)' }}
                                </label>
                                <textarea
                                    id="modal-suspend-note"
                                    v-model="suspendNote"
                                    class="admin-input"
                                    rows="3"
                                    maxlength="500"
                                    style="width: 100%; resize: vertical;"
                                    placeholder="Tuliskan rincian pelanggaran atau alasan penonaktifan..."
                                    :required="selectedReason === 'Lainnya'"
                                />
                            </div>
                        </template>

                        <template v-else>
                            <p style="font-size: 13px; color: var(--color-neutral-600); margin: 0; line-height: 1.5;">
                                Apakah Anda yakin ingin mengaktifkan kembali akun <strong>{{ targetUser.name }}</strong> agar dapat login dan menggunakan layanan MOGOKIN kembali?
                            </p>
                            <div
                                v-if="targetUser.suspend_reason"
                                style="margin-top: 12px; padding: 10px 12px; border-radius: 10px; background: #fef2f2; border: 1px solid #fecaca; font-size: 12px; color: #991b1b;"
                            >
                                <strong>Alasan suspend sebelumnya:</strong> {{ targetUser.suspend_reason }}
                            </div>
                        </template>
                    </div>

                    <div class="status-modal-footer">
                        <button
                            type="button"
                            class="btn btn-outline btn-sm"
                            :disabled="isSubmittingStatus"
                            @click="closeStatusModal"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="btn btn-sm"
                            :class="isSuspendingTarget ? 'btn-danger' : 'btn-success'"
                            :disabled="isSubmittingStatus"
                        >
                            {{ isSubmittingStatus
                                ? 'Menyimpan...'
                                : (isSuspendingTarget ? 'Konfirmasi Suspend' : 'Aktifkan Akun') }}
                        </button>
                    </div>
                </form>
            </div>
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

.user-avatar {
    display: flex;
    width: 36px;
    height: 36px;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border-radius: 50%;
    background: #e5e7eb;
    color: #374151;
    font-size: 13px;
    font-weight: 700;
    text-transform: uppercase;
}

.user-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.btn-danger {
    border: 1px solid #fecaca;
    background: #fff5f5;
    color: #b91c1c;
    cursor: pointer;
}

.btn-success {
    border: 1px solid #bbf7d0;
    background: #f0fdf4;
    color: #15803d;
    cursor: pointer;
}

.status-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 80;
    background: rgba(11, 27, 51, 0.55);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.status-modal-card {
    width: 100%;
    max-width: 460px;
    border-radius: 16px;
    background: var(--color-neutral-0, #ffffff);
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    box-shadow: 0 20px 40px -12px rgba(11, 27, 51, 0.28);
    overflow: hidden;
}

.status-modal-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 18px 22px;
    border-bottom: 1px solid var(--color-neutral-200, #e2e8f0);
}

.status-modal-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: var(--color-navy, #0b1b33);
}

.status-modal-subtitle {
    margin: 3px 0 0;
    font-size: 12px;
    color: var(--color-neutral-500, #64748b);
}

.status-modal-close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    border: none;
    border-radius: 8px;
    background: transparent;
    color: var(--color-neutral-500, #64748b);
    cursor: pointer;
}

.status-modal-close:hover {
    background: var(--color-neutral-100, #f1f5f9);
    color: var(--color-navy, #0b1b33);
}

.status-modal-body {
    padding: 20px 22px;
}

.status-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 14px 22px;
    background: var(--color-neutral-50, #f8fafc);
    border-top: 1px solid var(--color-neutral-200, #e2e8f0);
}
</style>
