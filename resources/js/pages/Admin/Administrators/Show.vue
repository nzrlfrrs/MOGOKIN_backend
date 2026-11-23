<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';

const props = defineProps({
    admin: { type: Object, required: true },
});

const initials = computed(() => String(props.admin?.name ?? 'AD').trim().slice(0, 2).toUpperCase());
</script>

<template>
    <AdminLayout
        :title="`Detail Administrator: ${admin.name}`"
        page-title="Profil Administrator"
    >
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div>
                <Link
                    href="/admin/administrators"
                    style="display: inline-flex; align-items: center; gap: 6px; color: var(--color-neutral-500); text-decoration: none; font-size: 13px; font-weight: 600;"
                >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="15 18 9 12 15 6" />
                    </svg>
                    <span>Kembali ke Daftar Administrator</span>
                </Link>
            </div>

            <div
                class="admin-card"
                style="padding: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;"
            >
                <div style="display: flex; align-items: center; gap: 18px;">
                    <div
                        style="width: 56px; height: 56px; border-radius: 50%; background: #DCFCE7; color: #047857; font-size: 20px; font-weight: 800; display: flex; align-items: center; justify-content: center; flex-shrink: 0;"
                    >
                        {{ initials }}
                    </div>
                    <div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <h2 style="font-size: 20px; font-weight: 800; color: var(--color-navy); margin: 0;">
                                {{ admin.name }}
                            </h2>
                            <StatusPill label="Administrator" variant="emerald" />
                            <StatusPill
                                :label="admin.is_active ? 'Aktif' : 'Nonaktif'"
                                :variant="admin.is_active ? 'success' : 'danger'"
                                dot
                            />
                        </div>
                        <div style="font-size: 13px; color: var(--color-neutral-500); margin-top: 4px;">
                            Admin ID #{{ admin.id }} &bull; Terdaftar sejak {{ admin.created_at_long }}
                        </div>
                    </div>
                </div>
            </div>

            <div class="admin-card" style="padding: 20px; max-width: 800px;">
                <div
                    style="font-size: 14px; font-weight: 700; color: var(--color-navy); margin-bottom: 16px; padding-bottom: 10px; border-bottom: 1px solid var(--color-neutral-200);"
                >
                    Informasi Akun Staf Admin
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; font-size: 13px;">
                    <div>
                        <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">
                            Nama Lengkap
                        </div>
                        <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">
                            {{ admin.name }}
                        </div>
                    </div>
                    <div>
                        <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">
                            Alamat Email
                        </div>
                        <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">
                            {{ admin.email }}
                        </div>
                    </div>
                    <div>
                        <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">
                            Nomor Telepon
                        </div>
                        <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">
                            {{ admin.phone || 'Belum dicantumkan' }}
                        </div>
                    </div>
                    <div>
                        <div style="color: var(--color-neutral-500); font-size: 11px; text-transform: uppercase; font-weight: 700;">
                            Hak Akses
                        </div>
                        <div style="color: var(--color-navy); font-weight: 600; margin-top: 4px;">
                            Akses Penuh (Super Admin Dashboard)
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
