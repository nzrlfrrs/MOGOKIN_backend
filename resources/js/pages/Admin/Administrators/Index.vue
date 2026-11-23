<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import MetricCard from '../../../components/admin/MetricCard.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';
import Pagination from '../../../components/admin/Pagination.vue';

const props = defineProps({
    admins: { type: Object, required: true },
    filters: { type: Object, default: () => ({ search: '' }) },
    totalAdmin: { type: Number, default: 0 },
});

const search = ref(props.filters?.search ?? '');

function submitFilter() {
    router.get(
        '/admin/administrators',
        search.value.trim() ? { search: search.value.trim() } : {},
        { preserveState: true, replace: true }
    );
}

function resetFilter() {
    search.value = '';
    router.get('/admin/administrators', {}, { preserveState: true, replace: true });
}

function initials(name) {
    return String(name ?? 'AD').trim().slice(0, 2).toUpperCase();
}
</script>

<template>
    <AdminLayout title="Data Administrator" page-title="Manajemen Administrator">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; max-width: 720px;">
                <MetricCard
                    label="Total Administrator"
                    :value="totalAdmin.toLocaleString('id-ID')"
                    subtitle="Staf internal pengelola sistem"
                    accent="emerald"
                />
            </div>

            <div class="admin-card" style="padding: 20px;">
                <form
                    style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;"
                    @submit.prevent="submitFilter"
                >
                    <div style="flex: 1; min-width: 240px;">
                        <label
                            for="search"
                            style="display: block; font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase; margin-bottom: 6px;"
                        >
                            Pencarian Administrator
                        </label>
                        <input
                            id="search"
                            v-model="search"
                            type="text"
                            class="admin-input"
                            placeholder="Cari nama, email, no HP..."
                        >
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="submit" class="btn btn-navy">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8" />
                                <line x1="21" y1="21" x2="16.65" y2="16.65" />
                            </svg>
                            <span>Filter</span>
                        </button>
                        <button
                            v-if="filters?.search || search"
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
                                <th>Administrator</th>
                                <th>Kontak</th>
                                <th>Peran</th>
                                <th>Status</th>
                                <th>Terdaftar</th>
                                <th style="text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in admins.data" :key="item.id">
                                <td>
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <div
                                            style="width: 36px; height: 36px; border-radius: 50%; background: #DCFCE7; color: #047857; font-weight: 700; font-size: 13px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;"
                                        >
                                            {{ initials(item.name) }}
                                        </div>
                                        <div>
                                            <div style="font-weight: 700; color: var(--color-navy);">{{ item.name }}</div>
                                            <div
                                                v-if="item.is_self"
                                                style="font-size: 11px; color: #047857; font-weight: 600;"
                                            >
                                                (Akun Anda)
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div style="color: var(--color-navy); font-weight: 500;">{{ item.email }}</div>
                                    <div style="font-size: 11px; color: var(--color-neutral-500);">{{ item.phone || '-' }}</div>
                                </td>
                                <td>
                                    <StatusPill label="Administrator" variant="emerald" />
                                </td>
                                <td>
                                    <StatusPill
                                        :label="item.is_active ? 'Aktif' : 'Nonaktif'"
                                        :variant="item.is_active ? 'success' : 'danger'"
                                        dot
                                    />
                                </td>
                                <td style="color: var(--color-neutral-500); font-size: 12px;">
                                    {{ item.created_at_formatted }}
                                </td>
                                <td style="text-align: right;">
                                    <Link
                                        :href="`/admin/administrators/${item.id}`"
                                        class="btn btn-outline btn-sm"
                                        title="Lihat Profil Administrator"
                                    >
                                        Detail
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="admins.data.length === 0">
                                <td colspan="6" style="padding: 40px; text-align: center; color: var(--color-neutral-500);">
                                    <div style="font-weight: 700; color: var(--color-navy);">
                                        Tidak ada data administrator
                                    </div>
                                    <div style="font-size: 12px; margin-top: 4px;">
                                        Coba sesuaikan kata kunci pencarian Anda.
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination
                    :links="admins.links || []"
                    :from="admins.from"
                    :to="admins.to"
                    :total="admins.total"
                />
            </div>
        </div>
    </AdminLayout>
</template>
