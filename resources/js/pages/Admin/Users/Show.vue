<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import AdminSelect from '../../../components/admin/AdminSelect.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';

const props = defineProps({
    user: { type: Object, required: true },
    suspendReasons: { type: Array, required: true },
    suspendReasonsByRole: { type: Object, default: () => ({}) },
});

const page = usePage();
const errors = computed(() => page.props.errors ?? {});
const initials = computed(() => String(props.user.name ?? '').trim().slice(0, 2).toUpperCase());
const roleLabel = computed(() => props.user.role === 'mitra' ? 'Mitra Bengkel' : 'Pengendara');
const statusLabel = computed(() => (props.user.is_active ? 'Aktif' : 'Suspended'));
const selectedSuspendReason = ref('');
const suspendNote = ref('');
const formError = ref('');
const operationalHours = computed(() => {
    const hours = props.user.operational_hours;
    if (!hours) return '-';
    return typeof hours === 'string' ? hours : JSON.stringify(hours);
});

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

function toggleStatus() {
    if (!selectedSuspendReason.value) {
        formError.value = 'Pilih alasan suspend terlebih dahulu.';
        return;
    }
    if (selectedSuspendReason.value === 'Lainnya' && !suspendNote.value.trim()) {
        formError.value = 'Catatan wajib diisi untuk alasan Lainnya.';
        return;
    }
    formError.value = '';
    if (!window.confirm(`Yakin ingin menonaktifkan akun ${roleLabel.value} ini?`)) return;

    const payload = {
        is_active: 0,
        suspend_reason: selectedSuspendReason.value,
    };
    if (suspendNote.value.trim()) {
        payload.suspend_note = suspendNote.value.trim();
    }

    router.patch(`/admin/users/${props.user.id}/toggle-status`, payload, {
        preserveScroll: true,
        onError: (validationErrors) => {
            formError.value = Object.values(validationErrors).flat()[0] ?? 'Periksa kembali data suspend.';
        },
    });
}

function activateUser() {
    if (!window.confirm('Yakin ingin mengaktifkan kembali akun ini?')) return;
    router.patch(`/admin/users/${props.user.id}/toggle-status`, { is_active: 1 }, {
        preserveScroll: true,
    });
}

function deleteUser() {
    if (!window.confirm('PERINGATAN: Menghapus pengguna bersifat permanen. Apakah Anda yakin?')) return;
    router.delete(`/admin/users/${props.user.id}`);
}
</script>

<template>
    <AdminLayout
        :title="`Detail Pengguna: ${user.name}`"
        page-title="Detail Profil Pengguna"
    >
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div>
                <Link
                    href="/admin/users"
                    style="display: inline-flex; align-items: center; gap: 6px; color: var(--color-neutral-500); text-decoration: none; font-size: 13px; font-weight: 600;"
                >
                    <span aria-hidden="true">&larr;</span>
                    Kembali ke Daftar Pengguna
                </Link>
            </div>

            <div
                v-if="!user.is_active"
                class="flash-alert flash-alert-danger"
                role="status"
                style="display: block;"
            >
                <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; margin-bottom: 6px;">
                    Akun Ini Sedang Suspended
                </div>
                <div style="font-size: 13px; line-height: 1.5; font-weight: 600;">
                    “{{ user.suspend_reason || 'Akun dibekukan oleh administrator.' }}”
                </div>
                <div style="font-size: 11px; margin-top: 8px;">
                    Tindakan oleh: <strong>{{ user.suspended_by || 'Admin Sistem' }}</strong>
                    &middot; Waktu: {{ user.suspended_at_formatted || '-' }} WIB
                </div>
            </div>

            <div class="admin-card" style="padding: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                <div style="display: flex; align-items: center; gap: 18px;">
                    <div class="profile-avatar">{{ initials }}</div>
                    <div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <h2 style="font-size: 20px; font-weight: 800; color: var(--color-navy); margin: 0;">
                                {{ user.name }}
                            </h2>
                            <StatusPill :label="roleLabel" :variant="user.role === 'mitra' ? 'warning' : 'info'" />
                            <StatusPill
                                :label="statusLabel"
                                :variant="user.is_active ? 'success' : 'danger'"
                                dot
                            />
                        </div>
                        <div style="font-size: 13px; color: var(--color-neutral-500); margin-top: 4px;">
                            User ID #{{ user.id }} &bull; Bergabung pada {{ user.created_at_formatted }}
                        </div>
                    </div>
                </div>

                <div v-if="!user.is_active" style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" class="btn btn-success" @click="activateUser">
                        Aktifkan Akun
                    </button>
                </div>

                <form
                    v-else
                    style="display: flex; gap: 8px; align-items: flex-start; flex-wrap: wrap;"
                    @submit.prevent="toggleStatus"
                >
                    <input type="hidden" name="is_active" value="0">
                    <div style="display: flex; flex-direction: column; gap: 6px; min-width: 240px;">
                        <AdminSelect
                            v-model="selectedSuspendReason"
                            @update:model-value="formError = ''"
                            name="suspend_reason"
                            aria-label="Alasan Suspend"
                            :options="roleSuspendReasonOptions"
                            placeholder="Pilih alasan suspend"
                            required
                            min-width="240px"
                        />
                        <span v-if="errors.suspend_reason" class="field-error">
                            {{ errors.suspend_reason }}
                        </span>
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        <input
                            v-model="suspendNote"
                            class="admin-input"
                            name="suspend_note"
                            type="text"
                            maxlength="500"
                            aria-label="Catatan Suspend"
                            :placeholder="selectedSuspendReason === 'Lainnya' ? 'Catatan wajib diisi...' : 'Catatan (wajib untuk Lainnya)'"
                            @input="formError = ''"
                        >
                        <span v-if="errors.suspend_note" class="field-error">
                            {{ errors.suspend_note }}
                        </span>
                    </div>
                    <button type="submit" class="btn btn-danger">Suspend Akun</button>
                    <span v-if="formError" class="field-error" role="alert" style="flex-basis: 100%;">
                        {{ formError }}
                    </span>
                </form>

                <button type="button" class="btn btn-danger" @click="deleteUser">
                    Hapus Akun
                </button>
            </div>

            <div style="display: grid; grid-template-columns: minmax(0, 2fr) minmax(260px, 1fr); gap: 24px;">
                <div style="display: flex; flex-direction: column; gap: 20px;">
                    <section class="admin-card" style="padding: 20px;">
                        <h3 class="section-title">Informasi Akun & Kontak</h3>
                        <div class="details-grid">
                            <div>
                                <div class="detail-label">Nama Lengkap</div>
                                <div class="detail-value">{{ user.name }}</div>
                            </div>
                            <div>
                                <div class="detail-label">Alamat Email</div>
                                <div class="detail-value">{{ user.email }}</div>
                            </div>
                            <div>
                                <div class="detail-label">Nomor Telepon / WhatsApp</div>
                                <div class="detail-value">{{ user.phone || 'Belum dicantumkan' }}</div>
                            </div>
                            <div>
                                <div class="detail-label">Status Online</div>
                                <div class="detail-value">{{ user.is_online ? 'Online Sekarang' : 'Offline' }}</div>
                            </div>
                        </div>
                    </section>

                    <section v-if="user.role === 'mitra'" class="admin-card" style="padding: 20px;">
                        <div class="section-heading">
                            <h3 class="section-title" style="margin: 0;">Data Usaha Bengkel Mitra</h3>
                            <Link
                                v-if="user.latest_verification_id"
                                :href="`/admin/bengkel/${user.latest_verification_id}`"
                                class="btn btn-outline btn-sm"
                            >
                                Lihat Dokumen Verifikasi
                            </Link>
                        </div>
                        <div class="details-grid">
                            <div>
                                <div class="detail-label">Nama Bengkel</div>
                                <div class="detail-value">{{ user.workshop_name || '-' }}</div>
                            </div>
                            <div>
                                <div class="detail-label">Layanan Darurat 24 Jam</div>
                                <div class="detail-value">{{ user.emergency_24h ? 'Ya, Siaga 24 Jam' : 'Tidak' }}</div>
                            </div>
                            <div class="detail-span">
                                <div class="detail-label">Alamat Bengkel</div>
                                <div class="detail-value">{{ user.workshop_address || '-' }}</div>
                            </div>
                            <div>
                                <div class="detail-label">Jam Operasional</div>
                                <div class="detail-value">{{ operationalHours }}</div>
                            </div>
                            <div>
                                <div class="detail-label">Rekening Pencairan Bank</div>
                                <div class="detail-value">
                                    {{ user.bank_name ? `${user.bank_name} - ${user.bank_account_number} a.n ${user.bank_account_holder}` : 'Belum diatur' }}
                                </div>
                            </div>
                        </div>
                    </section>

                    <section v-if="user.role === 'user'" class="admin-card" style="padding: 20px;">
                        <h3 class="section-title">Kendaraan Terdaftar ({{ user.vehicles.length }})</h3>
                        <div v-if="user.vehicles.length" style="display: flex; flex-direction: column; gap: 8px;">
                            <div
                                v-for="vehicle in user.vehicles"
                                :key="vehicle.id"
                                class="vehicle-row"
                            >
                                <div>
                                    <div style="font-weight: 700; color: var(--color-navy);">
                                        {{ vehicle.name }}
                                        <span v-if="vehicle.is_primary" class="primary-label">Utama</span>
                                    </div>
                                    <div style="font-size: 12px; color: var(--color-neutral-500);">
                                        {{ vehicle.color || 'Warna belum dicantumkan' }}
                                    </div>
                                </div>
                                <span class="vehicle-plate">{{ vehicle.plate }}</span>
                            </div>
                        </div>
                        <div v-else class="empty-message">
                            Pengguna belum mendaftarkan data kendaraan.
                        </div>
                    </section>
                </div>

                <section class="admin-card" style="padding: 20px; align-self: start;">
                    <h3 class="section-title">Rekap Aktivitas</h3>
                    <div class="activity-list">
                        <div class="activity-row">
                            <span>Order Servis (Pemesan):</span>
                            <strong>{{ Number(user.service_requests_as_user_count).toLocaleString('id-ID') }} kali</strong>
                        </div>
                        <div v-if="user.role === 'mitra'" class="activity-row">
                            <span>Order Diterima (Mitra):</span>
                            <strong>{{ Number(user.service_requests_as_mitra_count).toLocaleString('id-ID') }} order</strong>
                        </div>
                        <div v-if="user.role === 'mitra'" class="activity-row">
                            <span>Rata-rata Rating Mitra:</span>
                            <strong>
                                {{ user.average_rating === null ? 'Belum ada ulasan' : `${Number(user.average_rating).toFixed(1)} / 5` }}
                            </strong>
                        </div>
                        <div class="activity-row">
                            <span>Total Ulasan Masuk:</span>
                            <strong>{{ Number(user.reviews_count).toLocaleString('id-ID') }} ulasan</strong>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AdminLayout>
</template>

<style scoped>
.profile-avatar {
    display: flex;
    width: 56px;
    height: 56px;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #e5e7eb;
    color: #1f2937;
    font-size: 20px;
    font-weight: 800;
}

.btn-success {
    border: 1px solid #bbf7d0;
    background: #f0fdf4;
    color: #15803d;
}

.btn-danger {
    border: 1px solid #fecaca;
    background: #fff5f5;
    color: #b91c1c;
}

.section-title {
    margin: 0 0 16px;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--color-neutral-200);
    color: var(--color-navy);
    font-size: 14px;
    font-weight: 700;
}

.section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    font-size: 13px;
}

.detail-span {
    grid-column: 1 / -1;
}

.detail-label {
    color: var(--color-neutral-500);
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
}

.detail-value {
    margin-top: 4px;
    color: var(--color-navy);
    font-weight: 600;
    overflow-wrap: anywhere;
}

.activity-list {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.activity-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    font-size: 13px;
}

.activity-row span {
    color: var(--color-neutral-500);
}

.activity-row strong {
    text-align: right;
    color: var(--color-navy);
}

.vehicle-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 14px;
    border-radius: 10px;
    background: var(--color-neutral-50);
}

.vehicle-plate {
    padding: 2px 8px;
    border-radius: 6px;
    background: var(--color-neutral-200);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.05em;
    white-space: nowrap;
}

.primary-label {
    margin-left: 6px;
    color: var(--color-success);
    font-size: 10px;
    text-transform: uppercase;
}

.empty-message {
    color: var(--color-neutral-500);
    font-size: 12px;
    font-style: italic;
}

.field-error {
    color: var(--color-danger);
    font-size: 12px;
}

@media (max-width: 760px) {
    .section-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .detail-span {
        grid-column: auto;
    }
}
</style>
