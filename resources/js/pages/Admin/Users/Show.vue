<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import AdminConfirmModal from '../../../components/admin/AdminConfirmModal.vue';
import AdminSelect from '../../../components/admin/AdminSelect.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';

const props = defineProps({
    user: { type: Object, required: true },
    suspendReasons: { type: Array, required: true },
    suspendReasonsByRole: { type: Object, default: () => ({}) },
});

const page = usePage();
const errors = computed(() => page.props.errors ?? {});
const initials = computed(() => {
    const parts = String(props.user.name ?? '').trim().split(/\s+/).filter(Boolean);
    if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
    return String(props.user.name ?? '').trim().slice(0, 2).toUpperCase() || 'MG';
});
const roleLabel = computed(() => (props.user.role === 'mitra' ? 'Mitra Bengkel' : 'Pengendara'));
const statusLabel = computed(() => (props.user.is_active ? 'Aktif' : 'Suspended'));

// Modal states
const suspendModalOpen = ref(false);
const activateModalOpen = ref(false);
const deleteModalOpen = ref(false);
const qrisPreviewOpen = ref(false);
const avatarLoadError = ref(false);
const isSubmitting = ref(false);

const selectedSuspendReason = ref('');
const suspendNote = ref('');
const formError = ref('');

const operationalHours = computed(() => {
    const hours = props.user.operational_hours;
    if (!hours) return 'Belum diatur';
    if (typeof hours === 'string') return hours;
    if (typeof hours === 'object' && !Array.isArray(hours)) {
        const dayOrder = [
            ['senin', 'Senin'],
            ['selasa', 'Selasa'],
            ['rabu', 'Rabu'],
            ['kamis', 'Kamis'],
            ['jumat', 'Jumat'],
            ['sabtu', 'Sabtu'],
            ['minggu', 'Minggu'],
        ];
        const groups = [];
        for (const [key, label] of dayOrder) {
            const entry = hours[key];
            if (!entry || typeof entry !== 'object') continue;
            const slot = entry.is_open === false
                ? 'Tutup'
                : (entry.open && entry.close ? `${entry.open}-${entry.close}` : 'Buka');
            const prev = groups[groups.length - 1];
            if (prev && prev.slot === slot) {
                prev.end = label;
            } else {
                groups.push({ start: label, end: label, slot });
            }
        }
        if (groups.length > 0) {
            return groups
                .map((g) => (g.start === g.end ? `${g.start} ${g.slot}` : `${g.start}-${g.end} ${g.slot}`))
                .join(', ');
        }
    }
    return JSON.stringify(hours);
});

const bankAccountText = computed(() => {
    if (!props.user.bank_name) return 'Belum diatur';
    return `${props.user.bank_name} • ${props.user.bank_account_number} a.n. ${props.user.bank_account_holder}`;
});

const hasOrderHistory = computed(
    () =>
        Number(props.user.service_requests_as_user_count || 0) > 0 ||
        Number(props.user.service_requests_as_mitra_count || 0) > 0
);

const roleSuspendReasonOptions = computed(() => {
    const roleReasons = Array.isArray(props.suspendReasonsByRole?.[props.user.role])
        ? props.suspendReasonsByRole[props.user.role]
        : props.suspendReasons;

    return [
        { value: '', label: 'Pilih alasan suspend' },
        ...roleReasons.map((reason) => ({
            value: reason,
            label: reason === 'Lainnya' ? 'Lainnya (catatan wajib)' : reason,
        })),
    ];
});

function openSuspendModal() {
    selectedSuspendReason.value = '';
    suspendNote.value = '';
    formError.value = '';
    suspendModalOpen.value = true;
}

function confirmSuspend() {
    if (!selectedSuspendReason.value) {
        formError.value = 'Pilih alasan suspend terlebih dahulu.';
        return;
    }
    if (selectedSuspendReason.value === 'Lainnya' && !suspendNote.value.trim()) {
        formError.value = 'Catatan wajib diisi untuk alasan Lainnya.';
        return;
    }
    formError.value = '';
    isSubmitting.value = true;

    const payload = {
        is_active: 0,
        suspend_reason: selectedSuspendReason.value,
    };
    if (suspendNote.value.trim()) {
        payload.suspend_note = suspendNote.value.trim();
    }

    router.patch(`/admin/users/${props.user.id}/toggle-status`, payload, {
        preserveScroll: true,
        onSuccess: () => {
            suspendModalOpen.value = false;
            selectedSuspendReason.value = '';
            suspendNote.value = '';
        },
        onError: (validationErrors) => {
            formError.value = Object.values(validationErrors).flat()[0] ?? 'Periksa kembali data suspend.';
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
}

function confirmActivate() {
    isSubmitting.value = true;
    router.patch(
        `/admin/users/${props.user.id}/toggle-status`,
        { is_active: 1 },
        {
            preserveScroll: true,
            onSuccess: () => {
                activateModalOpen.value = false;
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        }
    );
}

function confirmDelete() {
    isSubmitting.value = true;
    router.delete(`/admin/users/${props.user.id}`, {
        onFinish: () => {
            isSubmitting.value = false;
            deleteModalOpen.value = false;
        },
    });
}
</script>

<template>
    <AdminLayout
        :title="`Detail Pengguna: ${user.name}`"
        page-title="Detail Profil Pengguna"
    >
        <div class="user-detail-stack">
            <!-- Top Navigation Bar -->
            <div class="top-nav-row">
                <Link href="/admin/users" class="btn btn-outline back-link-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="19" y1="12" x2="5" y2="12" />
                        <polyline points="12 19 5 12 12 5" />
                    </svg>
                    <span>Kembali ke Daftar Pengguna</span>
                </Link>
                <span class="user-id-chip">ID #{{ user.id }}</span>
            </div>

            <!-- Suspended Alert Banner -->
            <div
                v-if="!user.is_active"
                class="suspend-banner"
                role="status"
            >
                <div class="suspend-banner-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10" />
                        <line x1="4.93" y1="4.93" x2="19.07" y2="19.07" />
                    </svg>
                </div>
                <div class="suspend-banner-content">
                    <div class="suspend-banner-kicker">Akun Sedang Dinonaktifkan (Suspended)</div>
                    <div class="suspend-banner-reason">
                        “{{ user.suspend_reason || 'Akun dibekukan oleh administrator.' }}”
                    </div>
                    <div class="suspend-banner-meta">
                        Tindakan oleh <strong>{{ user.suspended_by || 'Admin Sistem' }}</strong>
                        &middot; {{ user.suspended_at_formatted || '-' }} WIB
                    </div>
                </div>
            </div>

            <!-- Hero Profile Card -->
            <section class="admin-card hero-profile-card">
                <div class="hero-identity">
                    <div
                        class="profile-avatar"
                        :class="user.role === 'mitra' ? 'avatar-mitra' : 'avatar-user'"
                    >
                        <img
                            v-if="user.profile_photo_url && !avatarLoadError"
                            :src="user.profile_photo_url"
                            :alt="user.name"
                            class="profile-avatar-img"
                            @error="avatarLoadError = true"
                        >
                        <span v-else>{{ initials }}</span>
                    </div>
                    <div class="hero-text">
                        <div class="hero-title-row">
                            <h1 class="hero-name">{{ user.name }}</h1>
                            <StatusPill :label="roleLabel" :variant="user.role === 'mitra' ? 'warning' : 'info'" />
                            <StatusPill
                                :label="statusLabel"
                                :variant="user.is_active ? 'success' : 'danger'"
                                dot
                            />
                            <StatusPill
                                :label="user.is_online ? 'Online' : 'Offline'"
                                :variant="user.is_online ? 'success' : 'neutral'"
                            />
                        </div>
                        <div class="hero-meta-row">
                            <span class="hero-meta-item">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" />
                                    <polyline points="22,6 12,13 2,6" />
                                </svg>
                                {{ user.email }}
                            </span>
                            <span class="meta-dot" aria-hidden="true">&bull;</span>
                            <span class="hero-meta-item">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
                                    <line x1="16" y1="2" x2="16" y2="6" />
                                    <line x1="8" y1="2" x2="8" y2="6" />
                                    <line x1="3" y1="10" x2="21" y2="10" />
                                </svg>
                                Bergabung {{ user.created_at_formatted }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="hero-actions">
                    <button
                        v-if="!user.is_active"
                        type="button"
                        class="action-btn action-btn-success"
                        @click="activateModalOpen = true"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                            <polyline points="22 4 12 14.01 9 11.01" />
                        </svg>
                        <span>Aktifkan Akun</span>
                    </button>

                    <button
                        v-else
                        type="button"
                        class="action-btn action-btn-warning"
                        @click="openSuspendModal"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10" />
                            <line x1="4.93" y1="4.93" x2="19.07" y2="19.07" />
                        </svg>
                        <span>Suspend Akun</span>
                    </button>

                    <button
                        type="button"
                        class="action-btn action-btn-danger"
                        @click="deleteModalOpen = true"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="3 6 5 6 21 6" />
                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                            <path d="M10 11v6" />
                            <path d="M14 11v6" />
                            <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
                        </svg>
                        <span>Hapus Akun</span>
                    </button>
                </div>
            </section>

            <!-- Main Two-Column Content -->
            <div class="detail-layout">
                <div class="detail-main-col">
                    <!-- Contact & Account Information -->
                    <section class="admin-card info-card">
                        <div class="card-header">
                            <div class="card-header-title">
                                <span class="card-icon icon-navy" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                                        <circle cx="12" cy="7" r="4" />
                                    </svg>
                                </span>
                                <h3>Informasi Akun & Kontak</h3>
                            </div>
                        </div>
                        <div class="info-tiles-grid">
                            <div class="info-tile">
                                <span class="detail-label">Nama Lengkap</span>
                                <span class="detail-value">{{ user.name }}</span>
                            </div>
                            <div class="info-tile">
                                <span class="detail-label">Alamat Email</span>
                                <a :href="`mailto:${user.email}`" class="detail-value detail-link">{{ user.email }}</a>
                            </div>
                            <div class="info-tile">
                                <span class="detail-label">Nomor Telepon / WhatsApp</span>
                                <a v-if="user.phone" :href="`tel:${user.phone}`" class="detail-value detail-link">{{ user.phone }}</a>
                                <span v-else class="detail-value is-muted">Belum dicantumkan</span>
                            </div>
                            <div class="info-tile">
                                <span class="detail-label">Ketersediaan Aplikasi</span>
                                <span class="detail-value">
                                    <span class="online-indicator" :class="{ 'is-online': user.is_online }" />
                                    {{ user.is_online ? 'Online Sekarang' : 'Offline' }}
                                </span>
                            </div>
                        </div>
                    </section>

                    <!-- Workshop Details (Mitra) -->
                    <section v-if="user.role === 'mitra'" class="admin-card info-card">
                        <div class="card-header">
                            <div class="card-header-title">
                                <span class="card-icon icon-amber" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                        <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z" />
                                    </svg>
                                </span>
                                <h3>Data Usaha Bengkel Mitra</h3>
                            </div>
                            <Link
                                v-if="user.latest_verification_id"
                                :href="`/admin/bengkel/${user.latest_verification_id}`"
                                class="btn btn-outline btn-sm"
                            >
                                Lihat Dokumen Verifikasi
                            </Link>
                        </div>
                        <div class="info-tiles-grid">
                            <div class="info-tile">
                                <span class="detail-label">Nama Bengkel</span>
                                <span class="detail-value">{{ user.workshop_name || 'Belum diisi' }}</span>
                            </div>
                            <div class="info-tile">
                                <span class="detail-label">Layanan Darurat 24 Jam</span>
                                <span class="detail-value">
                                    <StatusPill
                                        :label="user.emergency_24h ? 'Siaga 24 Jam' : 'Jam Operasional Reguler'"
                                        :variant="user.emergency_24h ? 'success' : 'neutral'"
                                    />
                                </span>
                            </div>
                            <div class="info-tile detail-span">
                                <span class="detail-label">Alamat Fisik Bengkel</span>
                                <span class="detail-value">{{ user.workshop_address || 'Belum dicantumkan' }}</span>
                            </div>
                            <div class="info-tile">
                                <span class="detail-label">Jam Operasional</span>
                                <span class="detail-value" :class="{ 'is-muted': !user.operational_hours }">
                                    {{ operationalHours }}
                                </span>
                            </div>
                            <div class="info-tile">
                                <span class="detail-label">Rekening Pencairan Bank</span>
                                <span class="detail-value" :class="{ 'is-muted': !user.bank_name }">
                                    {{ bankAccountText }}
                                </span>
                            </div>
                            <div class="info-tile detail-span">
                                <span class="detail-label">QRIS Statis Bengkel</span>
                                <div v-if="user.qris_image_url" class="qris-inline-row">
                                    <button
                                        type="button"
                                        class="qris-thumb-btn"
                                        title="Perbesar gambar QRIS bengkel"
                                        @click="qrisPreviewOpen = true"
                                    >
                                        <img
                                            :src="user.qris_image_url"
                                            :alt="`QRIS ${user.workshop_name || user.name}`"
                                            class="qris-thumb-img"
                                        >
                                    </button>
                                    <div class="qris-inline-meta">
                                        <StatusPill label="QRIS Tersedia" variant="success" />
                                        <button
                                            type="button"
                                            class="btn btn-outline btn-sm"
                                            @click="qrisPreviewOpen = true"
                                        >
                                            Lihat QRIS
                                        </button>
                                    </div>
                                </div>
                                <span v-else class="detail-value is-muted">Belum diunggah</span>
                            </div>
                        </div>
                    </section>

                    <Teleport to="body">
                        <div
                            v-if="qrisPreviewOpen && user.qris_image_url"
                            class="qris-lightbox-backdrop"
                            role="dialog"
                            aria-modal="true"
                            aria-label="Preview QRIS Bengkel"
                            @click.self="qrisPreviewOpen = false"
                        >
                            <div class="qris-lightbox-card">
                                <div class="qris-lightbox-head">
                                    <div>
                                        <div class="qris-lightbox-title">QRIS {{ user.workshop_name || user.name }}</div>
                                        <div class="qris-lightbox-sub">{{ user.name }}</div>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-outline btn-sm"
                                        @click="qrisPreviewOpen = false"
                                    >
                                        Tutup
                                    </button>
                                </div>
                                <div class="qris-lightbox-body">
                                    <img
                                        :src="user.qris_image_url"
                                        :alt="`QRIS ${user.workshop_name || user.name}`"
                                        class="qris-lightbox-img"
                                    >
                                </div>
                            </div>
                        </div>
                    </Teleport>

                    <!-- Registered Vehicles (User) -->
                    <section v-if="user.role === 'user'" class="admin-card info-card">
                        <div class="card-header">
                            <div class="card-header-title">
                                <span class="card-icon icon-blue" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                        <circle cx="5.5" cy="17.5" r="3.5" />
                                        <circle cx="18.5" cy="17.5" r="3.5" />
                                        <path d="M15 6a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm-3 11.5V14l-3-3 4-3 2 3h2" />
                                    </svg>
                                </span>
                                <h3>Kendaraan Terdaftar ({{ user.vehicles.length }})</h3>
                            </div>
                        </div>
                        <div v-if="user.vehicles.length" class="vehicles-list">
                            <div
                                v-for="vehicle in user.vehicles"
                                :key="vehicle.id"
                                class="vehicle-row"
                            >
                                <div>
                                    <div class="vehicle-name">
                                        {{ vehicle.name }}
                                        <span v-if="vehicle.is_primary" class="primary-label">Utama</span>
                                    </div>
                                    <div class="vehicle-color">
                                        {{ vehicle.color || 'Warna belum dicantumkan' }}
                                    </div>
                                </div>
                                <span class="vehicle-plate">{{ vehicle.plate }}</span>
                            </div>
                        </div>
                        <div v-else class="empty-box">
                            Pengguna belum mendaftarkan data kendaraan di aplikasi.
                        </div>
                    </section>
                </div>

                <!-- Right Column: Activity Metrics & Account Control Info -->
                <aside class="detail-side-col">
                    <section class="admin-card info-card">
                        <div class="card-header">
                            <div class="card-header-title">
                                <span class="card-icon icon-emerald" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
                                    </svg>
                                </span>
                                <h3>Rekap Aktivitas</h3>
                            </div>
                        </div>

                        <div class="kpi-mini-grid">
                            <div class="kpi-mini-tile">
                                <span class="kpi-mini-label">Order Pemesan</span>
                                <strong class="kpi-mini-value">
                                    {{ Number(user.service_requests_as_user_count).toLocaleString('id-ID') }}
                                </strong>
                                <span class="kpi-mini-sub">panggilan darurat</span>
                            </div>

                            <div v-if="user.role === 'mitra'" class="kpi-mini-tile">
                                <span class="kpi-mini-label">Order Diterima</span>
                                <strong class="kpi-mini-value">
                                    {{ Number(user.service_requests_as_mitra_count).toLocaleString('id-ID') }}
                                </strong>
                                <span class="kpi-mini-sub">servis ditangani</span>
                            </div>

                            <div v-if="user.role === 'mitra'" class="kpi-mini-tile kpi-mini-amber">
                                <span class="kpi-mini-label">Rating Bengkel</span>
                                <strong class="kpi-mini-value">
                                    {{ user.average_rating === null ? '-' : `${Number(user.average_rating).toFixed(1)}` }}
                                    <span v-if="user.average_rating !== null" class="kpi-mini-denom">/ 5</span>
                                </strong>
                                <span class="kpi-mini-sub">
                                    {{ user.average_rating === null ? 'Belum ada ulasan' : 'rata-rata kepuasan' }}
                                </span>
                            </div>

                            <div class="kpi-mini-tile">
                                <span class="kpi-mini-label">Total Ulasan</span>
                                <strong class="kpi-mini-value">
                                    {{ Number(user.reviews_count).toLocaleString('id-ID') }}
                                </strong>
                                <span class="kpi-mini-sub">
                                    {{ user.role === 'mitra' ? 'ulasan masuk' : 'ulasan diberikan' }}
                                </span>
                            </div>
                        </div>
                    </section>

                    <section class="admin-card info-card">
                        <div class="card-header">
                            <div class="card-header-title">
                                <span class="card-icon icon-slate" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                                    </svg>
                                </span>
                                <h3>Keamanan & Moderasi</h3>
                            </div>
                        </div>
                        <div class="moderation-notes">
                            <div class="moderation-row">
                                <span>Status Akses</span>
                                <strong>{{ user.is_active ? 'Diizinkan masuk' : 'Diblokir sementara' }}</strong>
                            </div>
                            <div class="moderation-row">
                                <span>Riwayat Transaksi</span>
                                <strong>{{ hasOrderHistory ? 'Tercatat di sistem' : 'Belum ada transaksi' }}</strong>
                            </div>
                            <p class="moderation-hint">
                                {{
                                    hasOrderHistory
                                        ? 'Akun yang sudah memiliki riwayat order dilindungi dari penghapusan permanen. Gunakan Suspend Akun untuk mencabut akses.'
                                        : 'Akun tanpa riwayat transaksi dapat dinonaktifkan sementara atau dihapus permanen.'
                                }}
                            </p>
                        </div>
                    </section>
                </aside>
            </div>
        </div>

        <!-- Modal: Suspend Akun -->
        <AdminConfirmModal
            :open="suspendModalOpen"
            variant="warning"
            :title="`Suspend Akun ${roleLabel}`"
            :description="`Sesi login ${user.name} akan dicabut seketika dan notifikasi alasan suspend akan dikirim ke perangkat pengguna.`"
            :confirm-label="isSubmitting ? 'Memproses...' : 'Konfirmasi Suspend'"
            :loading="isSubmitting"
            max-width="480px"
            @close="suspendModalOpen = false"
            @confirm="confirmSuspend"
        >
            <div class="modal-form-stack">
                <div class="modal-field">
                    <label class="modal-label">
                        Alasan Suspend <span class="required-mark">*</span>
                    </label>
                    <AdminSelect
                        v-model="selectedSuspendReason"
                        name="suspend_reason"
                        aria-label="Alasan Suspend"
                        :options="roleSuspendReasonOptions"
                        placeholder="Pilih alasan suspend"
                        min-width="100%"
                        @update:model-value="formError = ''"
                    />
                    <span v-if="errors.suspend_reason" class="field-error">
                        {{ errors.suspend_reason }}
                    </span>
                </div>

                <div class="modal-field">
                    <label for="suspend_note_modal" class="modal-label">
                        Catatan Tambahan
                        <span v-if="selectedSuspendReason === 'Lainnya'" class="required-mark">*</span>
                        <span v-else class="optional-mark">(Opsional)</span>
                    </label>
                    <textarea
                        id="suspend_note_modal"
                        v-model="suspendNote"
                        class="admin-input"
                        rows="3"
                        maxlength="500"
                        :placeholder="
                            selectedSuspendReason === 'Lainnya'
                                ? 'Jelaskan alasan suspend secara rinci (wajib diisi)...'
                                : 'Tambahkan detail pendukung jika diperlukan...'
                        "
                        @input="formError = ''"
                    />
                    <span v-if="errors.suspend_note" class="field-error">
                        {{ errors.suspend_note }}
                    </span>
                </div>

                <div v-if="formError" class="modal-inline-error" role="alert">
                    {{ formError }}
                </div>
            </div>
        </AdminConfirmModal>

        <!-- Modal: Aktifkan Akun -->
        <AdminConfirmModal
            :open="activateModalOpen"
            variant="success"
            title="Aktifkan Kembali Akun?"
            :description="`Akun ${user.name} (${user.email}) akan diaktifkan kembali dan dapat menggunakan layanan MOGOKIN seperti biasa.`"
            :confirm-label="isSubmitting ? 'Mengaktifkan...' : 'Ya, Aktifkan Akun'"
            :loading="isSubmitting"
            @close="activateModalOpen = false"
            @confirm="confirmActivate"
        />

        <!-- Modal: Hapus Akun -->
        <AdminConfirmModal
            :open="deleteModalOpen"
            variant="danger"
            title="Hapus Akun Secara Permanen?"
            :description="`Tindakan ini tidak dapat dibatalkan. Data akun ${user.name} akan dihapus dari sistem.`"
            :confirm-label="isSubmitting ? 'Menghapus...' : 'Ya, Hapus Permanen'"
            :loading="isSubmitting"
            @close="deleteModalOpen = false"
            @confirm="confirmDelete"
        >
            <div class="delete-warning-box">
                <strong>Perhatian:</strong>
                {{
                    hasOrderHistory
                        ? 'Pengguna ini tercatat memiliki riwayat transaksi, sehingga sistem akan menolak penghapusan permanen untuk menjaga integritas audit.'
                        : 'Pastikan Anda benar-benar ingin menghapus akun ini. Jika hanya ingin mencabut akses sementara, gunakan fitur Suspend Akun.'
                }}
            </div>
        </AdminConfirmModal>
    </AdminLayout>
</template>

<style scoped>
.user-detail-stack {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.top-nav-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.back-link-btn {
    padding: 8px 14px;
    font-size: 13px;
}

.user-id-chip {
    font-family: monospace;
    font-size: 12px;
    font-weight: 700;
    color: var(--color-neutral-600);
    background: var(--color-neutral-100);
    border: 1px solid var(--color-neutral-200);
    border-radius: 999px;
    padding: 4px 12px;
}

.suspend-banner {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 16px 20px;
    border-radius: 14px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
}

.suspend-banner-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: #fee2e2;
    color: #dc2626;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.suspend-banner-kicker {
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #b91c1c;
}

.suspend-banner-reason {
    margin-top: 4px;
    font-size: 14px;
    font-weight: 600;
    line-height: 1.5;
    color: #7f1d1d;
}

.suspend-banner-meta {
    margin-top: 6px;
    font-size: 12px;
    color: #991b1b;
}

.hero-profile-card {
    padding: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
}

.hero-identity {
    display: flex;
    align-items: center;
    gap: 18px;
    min-width: 0;
}

.profile-avatar {
    display: flex;
    width: 62px;
    height: 62px;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border-radius: 18px;
    font-size: 21px;
    font-weight: 800;
    letter-spacing: 0.02em;
}

.profile-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.qris-inline-row {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-top: 6px;
}

.qris-thumb-btn {
    padding: 0;
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    border-radius: 10px;
    overflow: hidden;
    background: #ffffff;
    cursor: pointer;
    width: 58px;
    height: 72px;
    flex-shrink: 0;
}

.qris-thumb-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.qris-inline-meta {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.qris-lightbox-backdrop {
    position: fixed;
    inset: 0;
    z-index: 10060;
    background: rgba(11, 27, 51, 0.65);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.qris-lightbox-card {
    width: 100%;
    max-width: 440px;
    background: #ffffff;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 20px 45px rgba(11, 27, 51, 0.3);
}

.qris-lightbox-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 18px;
    border-bottom: 1px solid #e2e8f0;
}

.qris-lightbox-title {
    font-size: 14px;
    font-weight: 700;
    color: #0b1b33;
}

.qris-lightbox-sub {
    font-size: 12px;
    color: #64748b;
}

.qris-lightbox-body {
    padding: 16px;
    background: #f8fafc;
    display: flex;
    justify-content: center;
}

.qris-lightbox-img {
    max-width: 100%;
    max-height: 70vh;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
}

.avatar-mitra {
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fde68a;
}

.avatar-user {
    background: #dbeafe;
    color: #1e40af;
    border: 1px solid #bfdbfe;
}

.hero-text {
    min-width: 0;
}

.hero-title-row {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.hero-name {
    font-size: 20px;
    font-weight: 800;
    color: var(--color-navy);
    margin: 0;
}

.hero-meta-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 6px;
    font-size: 13px;
    color: var(--color-neutral-500);
}

.hero-meta-item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.meta-dot {
    color: var(--color-neutral-300);
}

.hero-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 16px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: background-color 150ms ease-out, border-color 150ms ease-out, transform 150ms ease-out;
}

.action-btn:active {
    transform: scale(0.96);
}

.action-btn-success {
    border: 1px solid #86efac;
    background: #f0fdf4;
    color: #15803d;
}

.action-btn-success:hover {
    background: #dcfce7;
}

.action-btn-warning {
    border: 1px solid #fcd34d;
    background: #fffbeb;
    color: #b45309;
}

.action-btn-warning:hover {
    background: #fef3c7;
}

.action-btn-danger {
    border: 1px solid #fecaca;
    background: #fef2f2;
    color: #b91c1c;
}

.action-btn-danger:hover {
    background: #fee2e2;
}

.detail-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.85fr) minmax(290px, 1fr);
    gap: 20px;
    align-items: start;
}

.detail-main-col,
.detail-side-col {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.info-card {
    padding: 22px;
}

.card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--color-neutral-200);
}

.card-header-title {
    display: flex;
    align-items: center;
    gap: 10px;
}

.card-header-title h3 {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: var(--color-navy);
}

.card-icon {
    width: 32px;
    height: 32px;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.icon-navy {
    background: #eef2ff;
    color: var(--color-navy);
}

.icon-amber {
    background: #fef3c7;
    color: #b45309;
}

.icon-blue {
    background: #dbeafe;
    color: #1d4ed8;
}

.icon-emerald {
    background: #dcfce7;
    color: #15803d;
}

.icon-slate {
    background: #f1f5f9;
    color: #475569;
}

.info-tiles-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.info-tile {
    display: flex;
    flex-direction: column;
    gap: 5px;
    padding: 12px 14px;
    border-radius: 12px;
    background: #f8fafc;
    border: 1px solid #eef2f6;
}

.detail-span {
    grid-column: 1 / -1;
}

.detail-label {
    color: var(--color-neutral-500);
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.detail-value {
    color: var(--color-navy);
    font-size: 13px;
    font-weight: 600;
    line-height: 1.45;
    overflow-wrap: anywhere;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.detail-value.is-muted {
    color: var(--color-neutral-400);
    font-weight: 500;
}

.detail-link {
    text-decoration: none;
    color: #1d4ed8;
}

.detail-link:hover {
    text-decoration: underline;
}

.online-indicator {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #94a3b8;
    flex-shrink: 0;
}

.online-indicator.is-online {
    background: #16a34a;
}

.vehicles-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.vehicle-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 12px;
    background: #f8fafc;
    border: 1px solid #eef2f6;
}

.vehicle-name {
    font-weight: 700;
    font-size: 13px;
    color: var(--color-navy);
}

.vehicle-color {
    font-size: 12px;
    color: var(--color-neutral-500);
    margin-top: 2px;
}

.vehicle-plate {
    padding: 4px 10px;
    border-radius: 8px;
    background: var(--color-navy);
    color: #ffffff;
    font-family: monospace;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.05em;
    white-space: nowrap;
}

.primary-label {
    margin-left: 6px;
    padding: 2px 7px;
    border-radius: 999px;
    background: #dcfce7;
    color: #15803d;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
}

.empty-box {
    padding: 18px;
    border-radius: 12px;
    border: 1px dashed var(--color-neutral-300);
    text-align: center;
    color: var(--color-neutral-500);
    font-size: 13px;
}

.kpi-mini-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.kpi-mini-tile {
    padding: 14px;
    border-radius: 12px;
    background: #f8fafc;
    border: 1px solid #eef2f6;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.kpi-mini-amber {
    background: #fffbeb;
    border-color: #fde68a;
}

.kpi-mini-label {
    font-size: 11px;
    font-weight: 700;
    color: var(--color-neutral-500);
    text-transform: uppercase;
    letter-spacing: 0.02em;
}

.kpi-mini-value {
    font-size: 22px;
    font-weight: 800;
    color: var(--color-navy);
    line-height: 1.15;
}

.kpi-mini-denom {
    font-size: 13px;
    font-weight: 600;
    color: var(--color-neutral-500);
}

.kpi-mini-sub {
    font-size: 11px;
    color: var(--color-neutral-500);
}

.moderation-notes {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.moderation-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    font-size: 13px;
    padding-bottom: 10px;
    border-bottom: 1px solid #f1f5f9;
}

.moderation-row span {
    color: var(--color-neutral-500);
}

.moderation-row strong {
    color: var(--color-navy);
}

.moderation-hint {
    margin: 2px 0 0;
    font-size: 12px;
    line-height: 1.55;
    color: var(--color-neutral-500);
}

.modal-form-stack {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.modal-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.modal-label {
    font-size: 13px;
    font-weight: 600;
    color: var(--color-navy);
}

.required-mark {
    color: var(--color-brand-red, #dc2626);
}

.optional-mark {
    font-weight: 500;
    color: var(--color-neutral-400);
    font-size: 12px;
}

.modal-inline-error {
    padding: 10px 12px;
    border-radius: 10px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #b91c1c;
    font-size: 12px;
    font-weight: 600;
}

.delete-warning-box {
    padding: 12px 14px;
    border-radius: 12px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
    font-size: 12.5px;
    line-height: 1.55;
}

.field-error {
    color: var(--color-danger, #dc2626);
    font-size: 12px;
}

@media (max-width: 1024px) {
    .detail-layout {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 640px) {
    .info-tiles-grid,
    .kpi-mini-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .detail-span {
        grid-column: auto;
    }

    .hero-actions {
        width: 100%;
    }

    .action-btn {
        flex: 1 1 auto;
    }
}
</style>
