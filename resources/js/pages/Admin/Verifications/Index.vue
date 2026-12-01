<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/admin/EmptyState.vue';
import MetricCard from '../../../components/admin/MetricCard.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';
import Pagination from '../../../components/admin/Pagination.vue';
import TableSkeleton from '../../../components/admin/TableSkeleton.vue';

const props = defineProps({
    verifications: { type: Object, required: true },
    filters: { type: Object, default: () => ({ status: '', search: '' }) },
    counts: { type: Object, default: () => ({ all: 0, pending: 0, approved: 0, rejected: 0 }) },
    totalMitraUsers: { type: Number, default: 0 },
});

const search = ref(props.filters?.search ?? '');
const previewItem = ref(null);
const isLoading = ref(false);
const isRefreshing = ref(false);
let refreshTimer = null;
let reloadInProgress = false;

function visitWithParams(params) {
    const clean = {};
    if (params.status) clean.status = params.status;
    if (params.search && params.search.trim()) clean.search = params.search.trim();
    router.get('/admin/bengkel', clean, {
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

function selectStatus(status) {
    visitWithParams({ status, search: search.value });
}

function submitSearch() {
    visitWithParams({ status: props.filters?.status ?? '', search: search.value });
}

function resetSearch() {
    search.value = '';
    visitWithParams({ status: props.filters?.status ?? '', search: '' });
}

function refreshTable(manual = false) {
    if (reloadInProgress || isLoading.value || previewItem.value) return;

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

function truncate(text, max = 45) {
    if (!text) return 'Alamat belum diatur';
    return text.length > max ? text.slice(0, max) + '...' : text;
}

function statusBadge(status) {
    if (status === 'approved') return { label: 'Disetujui', variant: 'success' };
    if (status === 'rejected') return { label: 'Ditolak', variant: 'danger' };
    return { label: 'Menunggu', variant: 'warning' };
}

function openPreview(item) {
    previewItem.value = item;
}

function closePreview() {
    previewItem.value = null;
}

function onKeydown(e) {
    if (e.key === 'Escape' && previewItem.value) {
        closePreview();
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    refreshTimer = window.setInterval(() => {
        if (!document.hidden) refreshTable();
    }, 30000);
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    if (refreshTimer) window.clearInterval(refreshTimer);
});
</script>

<template>
    <AdminLayout title="Data Bengkel Mitra" page-title="Data Bengkel Mitra">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px;">
                <MetricCard
                    label="Total Bengkel Terdaftar"
                    :value="totalMitraUsers ?? counts.all"
                    subtitle="Akun mitra bengkel di database"
                    accent="navy"
                />
                <MetricCard
                    label="Terverifikasi & Aktif"
                    :value="counts.approved"
                    subtitle="Siap menerima order mogok"
                    accent="emerald"
                />
                <MetricCard
                    label="Menunggu Verifikasi"
                    :value="counts.pending"
                    subtitle="Perlu review berkas legalitas"
                    accent="amber"
                />
                <MetricCard
                    label="Pengajuan Ditolak"
                    :value="counts.rejected"
                    subtitle="Berkas belum memenuhi syarat"
                    accent="red"
                />
            </div>

            <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px;">
                <div style="display: flex; flex-wrap: wrap; gap: 8px; background-color: var(--color-neutral-0); padding: 4px; border-radius: 12px; border: 1px solid var(--color-neutral-200);">
                    <button
                        type="button"
                        :style="{
                            padding: '8px 16px',
                            borderRadius: '8px',
                            border: 'none',
                            cursor: 'pointer',
                            fontSize: '13px',
                            fontWeight: 600,
                            display: 'flex',
                            alignItems: 'center',
                            gap: '8px',
                            backgroundColor: !filters.status ? 'var(--color-navy)' : 'transparent',
                            color: !filters.status ? '#FFFFFF' : 'var(--color-neutral-600)',
                        }"
                        @click="selectStatus('')"
                    >
                        <span>Semua Bengkel</span>
                        <span
                            :style="{
                                padding: '2px 8px',
                                borderRadius: '9999px',
                                fontSize: '11px',
                                backgroundColor: !filters.status ? 'rgba(255,255,255,0.2)' : 'var(--color-neutral-100)',
                                color: !filters.status ? '#FFFFFF' : 'var(--color-neutral-600)',
                            }"
                        >
                            {{ counts.all }}
                        </span>
                    </button>

                    <button
                        type="button"
                        :style="{
                            padding: '8px 16px',
                            borderRadius: '8px',
                            border: 'none',
                            cursor: 'pointer',
                            fontSize: '13px',
                            fontWeight: 600,
                            display: 'flex',
                            alignItems: 'center',
                            gap: '8px',
                            backgroundColor: filters.status === 'pending' ? 'var(--color-navy)' : 'transparent',
                            color: filters.status === 'pending' ? '#FFFFFF' : 'var(--color-neutral-600)',
                        }"
                        @click="selectStatus('pending')"
                    >
                        <span>Menunggu</span>
                        <span
                            :style="{
                                padding: '2px 8px',
                                borderRadius: '9999px',
                                fontSize: '11px',
                                backgroundColor: filters.status === 'pending' ? 'rgba(255,255,255,0.2)' : 'var(--color-amber-bg)',
                                color: filters.status === 'pending' ? '#FFFFFF' : 'var(--color-amber)',
                                border: filters.status === 'pending' ? 'none' : '1px solid #FDE68A',
                            }"
                        >
                            {{ counts.pending }}
                        </span>
                    </button>

                    <button
                        type="button"
                        :style="{
                            padding: '8px 16px',
                            borderRadius: '8px',
                            border: 'none',
                            cursor: 'pointer',
                            fontSize: '13px',
                            fontWeight: 600,
                            display: 'flex',
                            alignItems: 'center',
                            gap: '8px',
                            backgroundColor: filters.status === 'approved' ? 'var(--color-navy)' : 'transparent',
                            color: filters.status === 'approved' ? '#FFFFFF' : 'var(--color-neutral-600)',
                        }"
                        @click="selectStatus('approved')"
                    >
                        <span>Disetujui</span>
                        <span
                            :style="{
                                padding: '2px 8px',
                                borderRadius: '9999px',
                                fontSize: '11px',
                                backgroundColor: filters.status === 'approved' ? 'rgba(255,255,255,0.2)' : 'var(--color-green-bg)',
                                color: filters.status === 'approved' ? '#FFFFFF' : 'var(--color-green)',
                                border: filters.status === 'approved' ? 'none' : '1px solid #BBF7D0',
                            }"
                        >
                            {{ counts.approved }}
                        </span>
                    </button>

                    <button
                        type="button"
                        :style="{
                            padding: '8px 16px',
                            borderRadius: '8px',
                            border: 'none',
                            cursor: 'pointer',
                            fontSize: '13px',
                            fontWeight: 600,
                            display: 'flex',
                            alignItems: 'center',
                            gap: '8px',
                            backgroundColor: filters.status === 'rejected' ? 'var(--color-navy)' : 'transparent',
                            color: filters.status === 'rejected' ? '#FFFFFF' : 'var(--color-neutral-600)',
                        }"
                        @click="selectStatus('rejected')"
                    >
                        <span>Ditolak</span>
                        <span
                            :style="{
                                padding: '2px 8px',
                                borderRadius: '9999px',
                                fontSize: '11px',
                                backgroundColor: filters.status === 'rejected' ? 'rgba(255,255,255,0.2)' : '#FEF2F2',
                                color: filters.status === 'rejected' ? '#FFFFFF' : 'var(--color-brand-red)',
                                border: filters.status === 'rejected' ? 'none' : '1px solid #FECACA',
                            }"
                        >
                            {{ counts.rejected }}
                        </span>
                    </button>
                </div>

                <form style="display: flex; gap: 8px;" @submit.prevent="submitSearch">
                    <div style="position: relative; width: 280px;">
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Cari nama bengkel / pemilik..."
                            class="admin-input"
                            style="padding-left: 36px;"
                        >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="2" style="position: absolute; left: 12px; top: 12px;">
                            <circle cx="11" cy="11" r="8" />
                            <line x1="21" y1="21" x2="16.65" y2="16.65" />
                        </svg>
                    </div>
                    <button type="submit" class="btn btn-navy" style="padding: 8px 16px;">Cari</button>
                    <button
                        v-if="filters.search || search"
                        type="button"
                        class="btn btn-outline"
                        style="padding: 8px 12px;"
                        @click="resetSearch"
                    >
                        Reset
                    </button>
                </form>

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
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th style="width: 250px;">Nama Bengkel</th>
                                <th style="width: 180px;">Pemilik</th>
                                <th style="width: 220px;">Email & Kontak</th>
                                <th style="width: 150px;">Tanggal Daftar</th>
                                <th style="width: 130px;">Status</th>
                                <th style="width: 150px; text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <TableSkeleton v-if="isLoading" :rows="5" :columns="6" label="Memuat data bengkel..." />
                            <template v-else-if="verifications.data.length > 0">
                                <tr v-for="v in verifications.data" :key="v.id">
                                    <td>
                                        <div style="font-weight: 700; color: var(--color-navy); font-size: 14px;">
                                            {{ v.user.workshop_name || 'Bengkel Tanpa Nama' }}
                                        </div>
                                        <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 2px;">
                                            {{ truncate(v.user.workshop_address) }}
                                        </div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--color-neutral-700);">{{ v.user.name }}</div>
                                        <div style="font-size: 11px; color: var(--color-neutral-500); font-family: monospace;">
                                            KTP: {{ v.id_card_number || '-' }}
                                        </div>
                                    </td>
                                    <td>
                                        <div style="color: var(--color-neutral-700);">{{ v.user.email }}</div>
                                        <div style="font-size: 12px; color: var(--color-neutral-500);">{{ v.user.phone || '-' }}</div>
                                    </td>
                                    <td>
                                        <div style="color: var(--color-neutral-700); font-weight: 500;">{{ v.created_at_date }}</div>
                                        <div style="font-size: 11px; color: var(--color-neutral-500);">{{ v.created_at_time }} WIB</div>
                                    </td>
                                    <td>
                                        <StatusPill
                                            :label="statusBadge(v.verification_status).label"
                                            :variant="statusBadge(v.verification_status).variant"
                                            dot
                                        />
                                    </td>
                                    <td style="text-align: right;">
                                        <button
                                            type="button"
                                            class="btn btn-navy"
                                            style="padding: 7px 14px; font-size: 12px;"
                                            @click="openPreview(v)"
                                        >
                                            Pratinjau Berkas
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr v-else>
                                <td colspan="6" style="padding: 0;">
                                    <EmptyState
                                        icon="search"
                                        title="Tidak ada pengajuan verifikasi ditemukan"
                                        description="Gunakan filter status lain atau ubah kata kunci pencarian bengkel."
                                        :action-label="filters.status || filters.search ? 'Tampilkan Semua Bengkel' : ''"
                                        @action="visitWithParams({ status: '', search: '' })"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination
                    :links="verifications.links || []"
                    :from="verifications.from"
                    :to="verifications.to"
                    :total="verifications.total"
                />
            </div>
        </div>

        <div
            v-if="previewItem"
            style="position: fixed; inset: 0; background-color: rgba(11, 27, 51, 0.55); z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 20px;"
            @click.self="closePreview"
        >
            <div style="background: var(--color-neutral-0); border-radius: 16px; max-width: 540px; width: 100%; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2); overflow: hidden; text-align: left;">
                <div style="display: flex; justify-content: space-between; align-items: center; padding: 18px 24px; border-bottom: 1px solid var(--color-neutral-200);">
                    <div>
                        <h3 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin: 0;">Pratinjau Berkas Mitra</h3>
                        <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 2px;">
                            {{ previewItem.user.workshop_name || previewItem.user.name }}
                        </div>
                    </div>
                    <button
                        type="button"
                        style="background: transparent; border: none; font-size: 24px; line-height: 1; cursor: pointer; color: var(--color-neutral-400); padding: 4px;"
                        @click="closePreview"
                    >
                        &times;
                    </button>
                </div>

                <div style="padding: 24px; display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 14px; display: flex; flex-direction: column; align-items: center; gap: 10px;">
                        <div style="font-size: 12px; font-weight: 700; color: var(--color-navy); text-align: center;">KTP Pemilik</div>

                        <div
                            v-if="!previewItem.documents.id_card.uploaded"
                            style="width: 120px; height: 120px; border-radius: 8px; background: var(--color-neutral-100); border: 1px dashed var(--color-neutral-300); display: flex; align-items: center; justify-content: center; font-size: 12px; color: var(--color-neutral-500); text-align: center; padding: 8px;"
                        >
                            Belum diunggah
                        </div>
                        <div
                            v-else-if="previewItem.documents.id_card.is_image"
                            style="width: 120px; height: 120px; border-radius: 8px; overflow: hidden; border: 1px solid var(--color-neutral-200); background: #000000; display: flex; align-items: center; justify-content: center;"
                        >
                            <a :href="previewItem.documents.id_card.url" target="_blank" rel="noopener" title="Buka tab baru" style="display: block; width: 120px; height: 120px;">
                                <img :src="previewItem.documents.id_card.url" alt="KTP Pemilik" style="width: 120px; height: 120px; object-fit: cover;">
                            </a>
                        </div>
                        <div
                            v-else
                            style="width: 120px; height: 120px; border-radius: 8px; background: var(--color-neutral-100); border: 1px solid var(--color-neutral-200); display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; padding: 8px; text-align: center;"
                        >
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--color-navy);">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                <polyline points="14 2 14 8 20 8" />
                            </svg>
                            <a :href="previewItem.documents.id_card.url" target="_blank" rel="noopener" class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; width: 100%; justify-content: center;">
                                Buka tab baru
                            </a>
                        </div>

                        <div style="font-size: 11px; color: var(--color-neutral-500); font-family: monospace;">
                            NIK: {{ previewItem.id_card_number || '-' }}
                        </div>
                    </div>

                    <div style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 14px; display: flex; flex-direction: column; align-items: center; gap: 10px;">
                        <div style="font-size: 12px; font-weight: 700; color: var(--color-navy); text-align: center;">Foto Fisik Bengkel</div>

                        <div
                            v-if="!previewItem.documents.workshop_photo.uploaded"
                            style="width: 120px; height: 120px; border-radius: 8px; background: var(--color-neutral-100); border: 1px dashed var(--color-neutral-300); display: flex; align-items: center; justify-content: center; font-size: 12px; color: var(--color-neutral-500); text-align: center; padding: 8px;"
                        >
                            Belum diunggah
                        </div>
                        <div
                            v-else-if="previewItem.documents.workshop_photo.is_image"
                            style="width: 120px; height: 120px; border-radius: 8px; overflow: hidden; border: 1px solid var(--color-neutral-200); background: #000000; display: flex; align-items: center; justify-content: center;"
                        >
                            <a :href="previewItem.documents.workshop_photo.url" target="_blank" rel="noopener" title="Buka tab baru" style="display: block; width: 120px; height: 120px;">
                                <img :src="previewItem.documents.workshop_photo.url" alt="Foto Bengkel" style="width: 120px; height: 120px; object-fit: cover;">
                            </a>
                        </div>
                        <div
                            v-else
                            style="width: 120px; height: 120px; border-radius: 8px; background: var(--color-neutral-100); border: 1px solid var(--color-neutral-200); display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; padding: 8px; text-align: center;"
                        >
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--color-navy);">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                <polyline points="14 2 14 8 20 8" />
                            </svg>
                            <a :href="previewItem.documents.workshop_photo.url" target="_blank" rel="noopener" class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; width: 100%; justify-content: center;">
                                Buka tab baru
                            </a>
                        </div>

                        <div style="font-size: 11px; color: var(--color-neutral-500);">Dokumen Fisik Bengkel</div>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; padding: 14px 24px; background: var(--color-neutral-50); border-top: 1px solid var(--color-neutral-200);">
                    <Link
                        :href="`/admin/bengkel/${previewItem.id}`"
                        class="btn btn-navy"
                        style="font-size: 12px; padding: 6px 14px;"
                        @click="closePreview"
                    >
                        Lihat Detail Lengkap &raquo;
                    </Link>
                    <button type="button" class="btn btn-outline" style="font-size: 12px; padding: 6px 14px;" @click="closePreview">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
