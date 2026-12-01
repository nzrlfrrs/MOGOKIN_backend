<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import MetricCard from '../../../components/admin/MetricCard.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';

const props = defineProps({
    verification: { type: Object, required: true },
    orders: { type: Array, default: () => [] },
    summary: {
        type: Object,
        default: () => ({ totalOrders: 0, totalEarnings: 0, avgRating: 0 }),
    },
});

const activeTab = ref('docs');
const rejectModalOpen = ref(false);
const approving = ref(false);

const rejectForm = useForm({
    rejection_reason: '',
});

const slaDurationSeconds = 7 * 24 * 60 * 60;
const initialRemaining = () => {
    const createdMs = props.verification.created_at_timestamp_ms ?? Date.now();
    const expiresMs = createdMs + slaDurationSeconds * 1000;
    return Math.max(0, Math.floor((expiresMs - Date.now()) / 1000));
};

const slaRemaining = ref(initialRemaining());
let slaTimer = null;

const slaDisplay = computed(() => {
    if (slaRemaining.value <= 0) return '00:00:00 (Kadaluarsa)';
    const days = Math.floor(slaRemaining.value / 86400);
    const hours = Math.floor((slaRemaining.value % 86400) / 3600);
    const minutes = Math.floor((slaRemaining.value % 3600) / 60);
    const seconds = slaRemaining.value % 60;
    if (days > 0) return `${days} Hari ${hours} Jam ${minutes} Menit`;
    const pad = (n) => (n < 10 ? '0' : '') + n;
    return `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
});

const slaPercent = computed(() =>
    Math.min(100, Math.max(0, (slaRemaining.value / slaDurationSeconds) * 100))
);

const isSlaExpired = computed(() => slaRemaining.value <= 0);

function startSlaTimer() {
    if (props.verification.verification_status !== 'pending') return;
    if (slaTimer) clearInterval(slaTimer);
    slaTimer = setInterval(() => {
        if (slaRemaining.value > 0) {
            slaRemaining.value -= 1;
        } else {
            clearInterval(slaTimer);
        }
    }, 1000);
}

function approveVerification() {
    if (!window.confirm('Apakah Anda yakin ingin MENYETUJUI verifikasi bengkel ini?')) return;
    approving.value = true;
    router.post(
        `/admin/bengkel/${props.verification.id}/approve`,
        {},
        {
            onFinish: () => {
                approving.value = false;
            },
        }
    );
}

function submitReject() {
    rejectForm.post(`/admin/bengkel/${props.verification.id}/reject`, {
        onSuccess: () => {
            rejectModalOpen.value = false;
            rejectForm.reset();
        },
    });
}

function formatRupiah(value) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value || 0));
}

function formatProblemType(raw) {
    return String(raw || '').replace(/_/g, ' ');
}

function statusPillMeta(status) {
    if (status === 'approved') return { label: 'Terverifikasi (Disetujui)', variant: 'success' };
    if (status === 'rejected') return { label: 'Pengajuan Ditolak', variant: 'danger' };
    return { label: 'Menunggu Verifikasi Admin', variant: 'warning' };
}

function paymentStatusMeta(payment) {
    if (!payment) return null;
    if (payment.payment_status === 'paid') return { label: 'Lunas', variant: 'success' };
    if (payment.payment_status === 'pending_confirmation') return { label: 'Menunggu Konfirmasi', variant: 'info' };
    if (payment.payment_status === 'failed') return { label: 'Gagal', variant: 'danger' };
    return { label: 'Menunggu', variant: 'warning' };
}

const documentCards = computed(() => [
    {
        key: 'id_card',
        title: '1. KTP Pemilik',
        required: true,
        emptyText: 'Berkas KTP belum diunggah',
        footerText: `NIK: ${props.verification.id_card_number || 'Belum diisi'}`,
        meta: props.verification.documents.id_card,
    },
    {
        key: 'workshop_photo',
        title: '2. Foto Fisik Bengkel',
        required: true,
        emptyText: 'Foto fisik bengkel belum diunggah',
        footerText: 'Verifikasi Alamat Fisik',
        meta: props.verification.documents.workshop_photo,
    },
    {
        key: 'business_permit',
        title: '3. NIB / SIUP',
        required: false,
        emptyText: 'Berkas NIB tidak dilampirkan (Opsional)',
        footerText: 'Legalitas Usaha',
        meta: props.verification.documents.business_permit,
    },
    {
        key: 'mechanic_certificate',
        title: '4. Sertifikat Mekanik',
        required: false,
        emptyText: 'Sertifikat tidak dilampirkan (Opsional)',
        footerText: 'Standar Kompetensi',
        meta: props.verification.documents.mechanic_certificate,
    },
]);

onMounted(() => {
    startSlaTimer();
});

onUnmounted(() => {
    if (slaTimer) clearInterval(slaTimer);
});
</script>

<template>
    <AdminLayout
        :title="`Detail Berkas — ${verification.user.workshop_name || 'Bengkel Mitra'}`"
        page-title="Detail Data Bengkel"
    >
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px;">
                <div style="display: flex; align-items: center; gap: 16px;">
                    <Link href="/admin/bengkel" class="btn btn-outline" style="padding: 8px 14px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="19" y1="12" x2="5" y2="12" />
                            <polyline points="12 19 5 12 12 5" />
                        </svg>
                        <span>Kembali ke Daftar</span>
                    </Link>
                    <div>
                        <h1 style="font-size: 20px; font-weight: 800; color: var(--color-navy); margin: 0;">
                            {{ verification.user.workshop_name || 'Bengkel Mitra' }}
                        </h1>
                        <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 2px;">
                            Diajukan pada {{ verification.created_at_formatted }} WIB
                        </div>
                    </div>
                </div>

                <StatusPill
                    :label="statusPillMeta(verification.verification_status).label"
                    :variant="statusPillMeta(verification.verification_status).variant"
                    dot
                />
            </div>

            <div
                v-if="verification.verification_status === 'rejected'"
                style="background-color: #FEF2F2; border: 1px solid #FECACA; border-radius: 14px; padding: 18px 24px; color: #991B1B;"
            >
                <div style="font-weight: 700; font-size: 14px; margin-bottom: 4px;">
                    Pengajuan Ini Ditolak pada {{ verification.verified_at_formatted }} WIB
                </div>
                <div style="font-size: 13px; margin-top: 4px; line-height: 1.5;">
                    <strong>Alasan Penolakan:</strong> {{ verification.rejection_reason }}
                </div>
            </div>

            <div
                v-else-if="verification.verification_status === 'approved'"
                style="background-color: var(--color-green-bg); border: 1px solid #BBF7D0; border-radius: 14px; padding: 18px 24px; color: #166534;"
            >
                <div style="font-weight: 700; font-size: 14px;">
                    Pengajuan Telah Disetujui Resmi pada {{ verification.verified_at_formatted }} WIB
                </div>
                <div style="font-size: 13px; margin-top: 4px;">
                    Bengkel mitra ini aktif dan dapat menerima panggilan darurat dari pengguna MOGOKIN.
                </div>
            </div>

            <div
                v-else
                id="sla-countdown-banner"
                style="background: linear-gradient(135deg, #FFFBEB 0%, #FEF3C7 100%); border: 1px solid #FCD34D; border-radius: 14px; padding: 18px 24px; color: #92400E; display: flex; flex-direction: column; gap: 10px;"
            >
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 38px; height: 38px; border-radius: 10px; background: rgba(217, 119, 6, 0.15); display: flex; align-items: center; justify-content: center; color: #B45309; flex-shrink: 0;">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10" />
                                <polyline points="12 6 12 12 16 14" />
                            </svg>
                        </div>
                        <div>
                            <div style="font-weight: 700; font-size: 14px; color: #78350F; display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
                                <span>Target SLA Peninjauan Berkas:</span>
                                <span
                                    id="sla-timer-text"
                                    :style="{
                                        fontFamily: 'monospace',
                                        fontSize: '18px',
                                        fontWeight: 800,
                                        color: isSlaExpired ? 'var(--color-brand-red)' : '#B45309',
                                        background: '#FFFFFF',
                                        padding: '2px 10px',
                                        borderRadius: '6px',
                                        border: isSlaExpired ? '1px solid #FCA5A5' : '1px solid #FDE68A',
                                    }"
                                >
                                    {{ slaDisplay }}
                                </span>
                            </div>
                            <div style="font-size: 12px; color: #92400E; margin-top: 2px;">
                                <template v-if="isSlaExpired">
                                    <strong style="color: var(--color-brand-red);">Batas waktu SLA 7 hari telah kadaluarsa:</strong>
                                    Pengajuan bengkel ini otomatis ditolak oleh sistem (auto-reject expired).
                                </template>
                                <template v-else>
                                    Batas waktu tinjauan berkas mitra baru maksimal 7 hari sejak pengajuan. Sistem akan otomatis menolak jika melewati batas waktu (auto-reject expired).
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
                <div style="width: 100%; height: 6px; background: rgba(217, 119, 6, 0.15); border-radius: 999px; overflow: hidden;">
                    <div
                        id="sla-progress-bar"
                        :style="{
                            width: `${slaPercent}%`,
                            height: '100%',
                            background: isSlaExpired ? 'var(--color-brand-red)' : '#D97706',
                            transition: 'width 1s linear',
                            borderRadius: '999px',
                        }"
                    />
                </div>
            </div>

            <div class="verification-tabs" style="display: flex; gap: 8px; border-bottom: 2px solid var(--color-neutral-200);">
                <button
                    type="button"
                    :style="{
                        padding: '10px 20px',
                        fontWeight: activeTab === 'docs' ? 700 : 600,
                        fontSize: '14px',
                        border: 'none',
                        background: 'transparent',
                        cursor: 'pointer',
                        borderBottom: activeTab === 'docs' ? '3px solid var(--color-brand-red)' : '3px solid transparent',
                        color: activeTab === 'docs' ? 'var(--color-brand-red)' : 'var(--color-neutral-600)',
                        marginBottom: '-2px',
                    }"
                    @click="activeTab = 'docs'"
                >
                    Profil & Berkas Legalitas
                </button>
                <button
                    type="button"
                    :style="{
                        padding: '10px 20px',
                        fontWeight: activeTab === 'transactions' ? 700 : 600,
                        fontSize: '14px',
                        border: 'none',
                        background: 'transparent',
                        cursor: 'pointer',
                        borderBottom: activeTab === 'transactions' ? '3px solid var(--color-brand-red)' : '3px solid transparent',
                        color: activeTab === 'transactions' ? 'var(--color-brand-red)' : 'var(--color-neutral-600)',
                        marginBottom: '-2px',
                    }"
                    @click="activeTab = 'transactions'"
                >
                    Riwayat Transaksi & Order ({{ summary.totalOrders }})
                </button>
            </div>

            <div v-show="activeTab === 'docs'" class="verification-doc-layout" style="display: grid; gap: 24px; align-items: start;">
                <div class="admin-card" style="padding: 24px;">
                    <h2 style="font-size: 15px; font-weight: 700; color: var(--color-navy); margin-bottom: 20px; border-bottom: 1px solid var(--color-neutral-200); padding-bottom: 12px;">
                        Identitas Pemilik & Bengkel
                    </h2>

                    <div style="display: flex; flex-direction: column; gap: 16px; font-size: 13px;">
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600;">Nama Bengkel</div>
                            <div style="font-weight: 700; color: var(--color-navy); margin-top: 3px; font-size: 14px;">{{ verification.user.workshop_name || '-' }}</div>
                        </div>
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600;">Nama Pemilik / Penanggung Jawab</div>
                            <div style="font-weight: 600; color: var(--color-neutral-700); margin-top: 3px;">{{ verification.user.name }}</div>
                        </div>
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600;">Nomor KTP (NIK)</div>
                            <div style="font-family: monospace; font-weight: 600; color: var(--color-navy); margin-top: 3px; font-size: 14px;">{{ verification.id_card_number || '-' }}</div>
                        </div>
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600;">Email Resmi</div>
                            <div style="color: var(--color-neutral-700); margin-top: 3px;">{{ verification.user.email }}</div>
                        </div>
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600;">Nomor Telepon</div>
                            <div style="color: var(--color-neutral-700); margin-top: 3px;">{{ verification.user.phone || '-' }}</div>
                        </div>
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600;">Alamat Fisik Bengkel</div>
                            <div style="color: var(--color-neutral-700); margin-top: 3px; line-height: 1.5;">{{ verification.user.workshop_address || '-' }}</div>
                        </div>
                        <div>
                            <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 600;">Titik Koordinat GPS</div>
                            <div style="color: var(--color-neutral-700); margin-top: 3px; font-family: monospace;">
                                {{ verification.user.latitude ?? '-' }}, {{ verification.user.longitude ?? '-' }}
                            </div>
                        </div>
                    </div>

                    <div style="margin-top: 28px; padding-top: 20px; border-top: 1px solid var(--color-neutral-200); display: flex; flex-direction: column; gap: 12px;">
                        <div style="font-size: 12px; font-weight: 700; color: var(--color-navy); text-transform: uppercase;">Aksi Administrator</div>

                        <button
                            v-if="verification.verification_status !== 'approved'"
                            type="button"
                            class="btn btn-success"
                            style="width: 100%; justify-content: center; padding: 12px;"
                            :disabled="approving"
                            @click="approveVerification"
                        >
                            <span>{{ approving ? 'Memproses...' : 'Setujui Pengajuan' }}</span>
                        </button>

                        <button
                            type="button"
                            class="btn btn-danger"
                            style="width: 100%; justify-content: center; padding: 12px;"
                            @click="rejectModalOpen = true"
                        >
                            <span>Tolak Pengajuan</span>
                        </button>
                    </div>
                </div>

                <div class="admin-card" style="padding: 24px;">
                    <div style="margin-bottom: 16px; padding: 12px 16px; background-color: var(--color-blue-bg); border: 1px solid #BFDBFE; border-radius: 10px; font-size: 12px; color: #1E40AF; line-height: 1.5;">
                        <strong>Ketentuan Verifikasi:</strong> Verifikasi minimal mensyaratkan <strong>KTP Pemilik</strong> dan <strong>Foto Fisik Bengkel</strong>. Berkas NIB/SIUP dan Sertifikat Keahlian bersifat opsional/pelengkap.
                    </div>

                    <h2 style="font-size: 15px; font-weight: 700; color: var(--color-navy); margin-bottom: 20px; border-bottom: 1px solid var(--color-neutral-200); padding-bottom: 12px; display: flex; justify-content: space-between; align-items: center;">
                        <span>Berkas Legalitas Bengkel</span>
                        <span style="font-size: 12px; color: var(--color-neutral-500); font-weight: normal;">Semua berkas terlindungi otentikasi admin</span>
                    </h2>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px;">
                        <div
                            v-for="doc in documentCards"
                            :key="doc.key"
                            style="border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px;"
                        >
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <div style="font-weight: 700; font-size: 13px; color: var(--color-navy);">
                                    {{ doc.title }}
                                    <span :style="{ color: doc.required ? 'var(--color-brand-red)' : 'var(--color-neutral-500)', fontSize: '11px' }">
                                        ({{ doc.required ? 'Wajib' : 'Opsional' }})
                                    </span>
                                </div>
                                <StatusPill
                                    :label="doc.meta.uploaded ? 'Tersedia' : 'Belum Ada'"
                                    :variant="doc.meta.uploaded ? 'success' : 'warning'"
                                />
                            </div>

                            <div style="background-color: var(--color-neutral-100); border-radius: 8px; overflow: hidden; height: 180px; display: flex; align-items: center; justify-content: center;">
                                <img
                                    v-if="doc.meta.uploaded && doc.meta.is_image"
                                    :src="doc.meta.url"
                                    :alt="doc.title"
                                    style="max-width: 100%; max-height: 100%; object-fit: contain;"
                                >
                                <div v-else-if="doc.meta.uploaded" style="text-align: center; padding: 20px;">
                                    <a :href="doc.meta.url" target="_blank" rel="noopener" class="btn btn-outline btn-sm">
                                        Buka tab baru
                                    </a>
                                </div>
                                <div v-else style="text-align: center; color: var(--color-neutral-500); font-size: 12px; padding: 20px;">
                                    {{ doc.emptyText }}
                                </div>
                            </div>

                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                                <span style="font-size: 11px; color: var(--color-neutral-500);">{{ doc.footerText }}</span>
                                <a
                                    v-if="doc.meta.uploaded"
                                    :href="doc.meta.url"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-outline"
                                    style="padding: 4px 10px; font-size: 11px;"
                                >
                                    Buka Penuh
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div v-show="activeTab === 'transactions'" style="display: flex; flex-direction: column; gap: 20px;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
                    <MetricCard
                        label="Total Order Diterima"
                        :value="summary.totalOrders"
                        subtitle="Permintaan servis darurat"
                        accent="navy"
                    />
                    <MetricCard
                        label="Total Penghasilan Mitra (90%)"
                        :value="formatRupiah(summary.totalEarnings)"
                        subtitle="Bersih setelah potongan komisi 10%"
                        accent="emerald"
                    />
                    <MetricCard
                        label="Rating Rata-Rata Bengkel"
                        :value="summary.avgRating > 0 ? summary.avgRating : 'Belum Ada'"
                        subtitle="Berdasarkan ulasan pengendara"
                        accent="amber"
                    />
                </div>

                <div class="admin-table-container">
                    <div class="admin-table-scroll">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Kode Order</th>
                                    <th>Pengendara</th>
                                    <th>Masalah & Kendaraan</th>
                                    <th>Total Biaya</th>
                                    <th>Hak Mitra (90%)</th>
                                    <th>Status Bayar</th>
                                    <th>Ulasan</th>
                                    <th style="text-align: right;">Detail</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="order in orders" :key="order.id">
                                    <td>
                                        <div style="font-weight: 700; color: var(--color-navy); font-family: monospace;">{{ order.service_code }}</div>
                                        <div style="font-size: 11px; color: var(--color-neutral-500);">{{ order.created_at_formatted }} WIB</div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--color-neutral-700);">{{ order.user_name }}</div>
                                        <div style="font-size: 11px; color: var(--color-neutral-500);">{{ order.user_phone }}</div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--color-neutral-700); text-transform: capitalize;">{{ formatProblemType(order.problem_type) }}</div>
                                        <div style="font-size: 11px; color: var(--color-neutral-500);">{{ order.vehicle_plate }}</div>
                                    </td>
                                    <td>
                                        <template v-if="order.payment">
                                            <div style="font-weight: 700; color: var(--color-navy);">{{ formatRupiah(order.payment.amount) }}</div>
                                            <div style="font-size: 11px; color: var(--color-neutral-500); text-transform: uppercase;">{{ order.payment.payment_method }}</div>
                                        </template>

                                        <style scoped>
                                        .verification-doc-layout {
                                            grid-template-columns: minmax(280px, 360px) minmax(0, 1fr);
                                        }

                                        @media (max-width: 1024px) {
                                            .verification-tabs {
                                                flex-wrap: wrap;
                                            }

                                            .verification-doc-layout {
                                                grid-template-columns: minmax(0, 1fr);
                                            }
                                        }
                                        </style>
                                        <span v-else style="color: var(--color-neutral-400); font-size: 12px;">-</span>
                                    </td>
                                    <td>
                                        <div v-if="order.payment" style="font-weight: 700; color: var(--color-green);">
                                            {{ formatRupiah(order.payment.mitra_earnings) }}
                                        </div>
                                        <span v-else style="color: var(--color-neutral-400); font-size: 12px;">-</span>
                                    </td>
                                    <td>
                                        <StatusPill
                                            v-if="paymentStatusMeta(order.payment)"
                                            :label="paymentStatusMeta(order.payment).label"
                                            :variant="paymentStatusMeta(order.payment).variant"
                                        />
                                        <span v-else style="font-size: 11px; color: var(--color-neutral-400);">Belum Ditagih</span>
                                    </td>
                                    <td>
                                        <span v-if="order.review_rating" style="font-weight: 700; color: #D97706; font-size: 12px;">
                                            {{ order.review_rating }}/5
                                        </span>
                                        <span v-else style="font-size: 11px; color: var(--color-neutral-400);">Belum ada</span>
                                    </td>
                                    <td style="text-align: right;">
                                        <Link :href="`/admin/orders/${order.id}`" class="btn btn-outline" style="padding: 4px 10px; font-size: 11px;">
                                            Buka
                                        </Link>
                                    </td>
                                </tr>
                                <tr v-if="orders.length === 0">
                                    <td colspan="8" style="text-align: center; padding: 36px 20px; color: var(--color-neutral-500);">
                                        <div style="font-weight: 600; color: var(--color-neutral-700);">Belum Ada Transaksi</div>
                                        <div style="font-size: 12px; margin-top: 4px;">Bengkel ini belum memiliki riwayat pesanan servis darurat yang selesai.</div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div
            v-if="rejectModalOpen"
            style="position: fixed; inset: 0; background-color: rgba(11, 27, 51, 0.6); z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 20px;"
            @click.self="rejectModalOpen = false"
        >
            <div style="background: #FFFFFF; border-radius: 16px; max-width: 500px; width: 100%; padding: 28px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                    <h3 style="font-size: 16px; font-weight: 700; color: var(--color-navy); margin: 0;">Tolak Pengajuan Bengkel Mitra</h3>
                    <button
                        type="button"
                        style="background: none; border: none; font-size: 20px; cursor: pointer; color: var(--color-neutral-500);"
                        @click="rejectModalOpen = false"
                    >
                        &times;
                    </button>
                </div>
                <p style="font-size: 13px; color: var(--color-neutral-600); margin-bottom: 16px; line-height: 1.5;">
                    Tuliskan alasan penolakan secara jelas agar mitra dapat memperbaiki dokumen berkasnya (misal: foto buram, NIB tidak valid).
                </p>

                <form @submit.prevent="submitReject">
                    <div style="margin-bottom: 20px;">
                        <label for="rejection_reason" style="display: block; font-size: 13px; font-weight: 600; color: var(--color-neutral-700); margin-bottom: 8px;">
                            Alasan Penolakan <span style="color: var(--color-brand-red);">*</span>
                        </label>
                        <textarea
                            id="rejection_reason"
                            v-model="rejectForm.rejection_reason"
                            rows="4"
                            required
                            placeholder="Contoh: Foto KTP dan NIB yang diunggah buram dan tidak terbaca."
                            class="admin-input"
                        />
                        <div v-if="rejectForm.errors.rejection_reason" style="color: var(--color-brand-red); font-size: 12px; margin-top: 6px;">
                            {{ rejectForm.errors.rejection_reason }}
                        </div>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 10px;">
                        <button type="button" class="btn btn-outline" @click="rejectModalOpen = false">Batal</button>
                        <button type="submit" class="btn btn-danger" :disabled="rejectForm.processing">
                            {{ rejectForm.processing ? 'Mengirim...' : 'Kirim Penolakan' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
