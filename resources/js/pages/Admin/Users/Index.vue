<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import MetricCard from '../../../components/admin/MetricCard.vue';
import Pagination from '../../../components/admin/Pagination.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';

const props = defineProps({
    users: { type: Object, required: true },
    counts: { type: Object, required: true },
    filters: {
        type: Object,
        default: () => ({ role: '', status: '', search: '' }),
    },
    suspendReasons: { type: Array, required: true },
});

const page = usePage();
const search = ref(props.filters.search ?? '');
const role = ref(props.filters.role ?? '');
const status = ref(props.filters.status ?? '');
const firstError = computed(() => Object.values(page.props.errors ?? {})[0] ?? null);

function submitFilter() {
    const filters = {
        search: search.value.trim(),
        role: role.value,
        status: status.value,
    };

    router.get(
        '/admin/users',
        Object.fromEntries(Object.entries(filters).filter(([, value]) => value)),
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function resetFilter() {
    search.value = '';
    role.value = '';
    status.value = '';
    router.get('/admin/users', {}, { preserveState: true, replace: true });
}

function initials(name) {
    return String(name ?? '').trim().slice(0, 2).toUpperCase();
}

function toggleStatus(user, event) {
    if (!window.confirm(`Apakah Anda yakin ingin mengubah status akun ${user.name}?`)) {
        return;
    }

    const formData = new FormData(event.currentTarget);
    router.patch(`/admin/users/${user.id}/toggle-status`, Object.fromEntries(formData.entries()), {
        preserveScroll: true,
    });
}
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
                    label="Akun Dinonaktifkan"
                    :value="Number(counts.inactive ?? 0).toLocaleString('id-ID')"
                    subtitle="Akses diblokir sementara"
                    accent="red"
                />
                <MetricCard
                    label="Suspended"
                    :value="Number(counts.suspended ?? 0).toLocaleString('id-ID')"
                    subtitle="Tersuspend dengan alasan"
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
                    <div style="min-width: 160px;">
                        <label for="user-role" class="form-label">Peran (Role)</label>
                        <select id="user-role" v-model="role" class="admin-input">
                            <option value="">Semua Peran</option>
                            <option value="user">User (Pengendara)</option>
                            <option value="mitra">Mitra Bengkel</option>
                        </select>
                    </div>
                    <div style="min-width: 150px;">
                        <label for="user-status" class="form-label">Status Akun</label>
                        <select id="user-status" v-model="status" class="admin-input">
                            <option value="">Semua Status</option>
                            <option value="1">Aktif</option>
                            <option value="0">Nonaktif</option>
                            <option value="suspended">Suspended</option>
                        </select>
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
                                <th>Email & Kontak</th>
                                <th>Peran</th>
                                <th>Status</th>
                                <th>Bergabung</th>
                                <th style="text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="user in users.data" :key="user.id">
                                <td>
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <div class="user-avatar">{{ initials(user.name) }}</div>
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
                                        :label="user.is_active ? 'Aktif' : (user.suspend_reason ? 'Suspended' : 'Nonaktif')"
                                        :variant="user.is_active ? 'success' : 'danger'"
                                        :title="user.suspend_reason || undefined"
                                        dot
                                    />
                                </td>
                                <td style="color: var(--color-neutral-500); font-size: 12px;">
                                    {{ user.created_at_formatted }}
                                </td>
                                <td style="text-align: right;">
                                    <div style="display: flex; gap: 8px; align-items: center; justify-content: flex-end; flex-wrap: wrap;">
                                        <Link
                                            :href="`/admin/users/${user.id}`"
                                            class="btn btn-outline btn-sm"
                                            title="Lihat Profil Lengkap"
                                        >
                                            Detail
                                        </Link>
                                        <form
                                            style="display: flex; gap: 4px; align-items: center; flex-wrap: wrap; justify-content: flex-end;"
                                            @submit.prevent="toggleStatus(user, $event)"
                                        >
                                            <input
                                                type="hidden"
                                                name="is_active"
                                                :value="user.is_active ? '0' : '1'"
                                            >
                                            <template v-if="user.is_active">
                                                <select
                                                    name="suspend_reason"
                                                    class="admin-input"
                                                    aria-label="Alasan Suspend"
                                                    required
                                                    style="width: 190px; font-size: 11px;"
                                                >
                                                    <option value="">Pilih alasan suspend</option>
                                                    <option
                                                        v-for="reason in suspendReasons"
                                                        :key="reason"
                                                        :value="reason"
                                                    >
                                                        {{ reason === 'Lainnya' ? 'Lainnya (catatan wajib)' : reason }}
                                                    </option>
                                                </select>
                                                <input
                                                    class="admin-input"
                                                    name="suspend_note"
                                                    type="text"
                                                    maxlength="500"
                                                    aria-label="Catatan suspend"
                                                    placeholder="Catatan (wajib untuk Lainnya)"
                                                    style="width: 160px; font-size: 11px;"
                                                >
                                            </template>
                                            <button
                                                type="submit"
                                                class="btn btn-sm"
                                                :class="user.is_active ? 'btn-danger' : 'btn-success'"
                                            >
                                                {{ user.is_active ? 'Suspend' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="users.data.length === 0">
                                <td colspan="6" style="padding: 40px; text-align: center; color: var(--color-neutral-500);">
                                    <div style="font-weight: 700; color: var(--color-navy);">
                                        Tidak ada pengguna yang cocok
                                    </div>
                                    <div style="font-size: 12px; margin-top: 4px;">
                                        Coba sesuaikan kata kunci pencarian atau filter peran yang dipilih.
                                    </div>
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
    border-radius: 50%;
    background: #e5e7eb;
    color: #374151;
    font-size: 13px;
    font-weight: 700;
    text-transform: uppercase;
}

.btn-danger {
    border: 1px solid #fecaca;
    background: #fff5f5;
    color: #b91c1c;
}

.btn-success {
    border: 1px solid #bbf7d0;
    background: #f0fdf4;
    color: #15803d;
}
</style>
