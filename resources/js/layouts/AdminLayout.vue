<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';

const props = defineProps({
    title: { type: String, default: 'Admin Dashboard' },
    pageTitle: { type: String, default: 'Dashboard' },
});

const page = usePage();
const sidebarOpen = ref(false);

const user = computed(() => page.props.auth?.user ?? null);
const flash = computed(() => page.props.flash ?? {});
const csrfToken = computed(() => page.props.csrfToken ?? '');
const currentRoute = computed(() => page.props.currentRoute ?? '');

const userInitial = computed(() => {
    const name = user.value?.name?.trim();
    return name ? name.charAt(0).toUpperCase() : 'A';
});

// Ubah `spa: true` per menu saat halaman tersebut selesai dimigrasi ke Inertia di Fase 2.
const primaryNav = [
    {
        label: 'Ringkasan',
        href: '/admin/overview',
        routePrefix: 'admin.overview',
        icon: 'overview',
        spa: true,
    },
    {
        label: 'Data Bengkel',
        href: '/admin/bengkel',
        routePrefix: 'admin.bengkel.',
        icon: 'bengkel',
        spa: true,
    },
    {
        label: 'Transaksi',
        href: '/admin/transaksi',
        routePrefix: 'admin.transaksi.',
        icon: 'transaksi',
        spa: true,
    },
    {
        label: 'Notifikasi',
        href: '/admin/notifikasi',
        routePrefix: 'admin.notifikasi.',
        icon: 'notifications',
        spa: true,
    },
];

const accountNav = [
    {
        label: 'Data Pengguna',
        href: '/admin/users',
        routePrefix: 'admin.users.',
        icon: 'users',
        spa: true,
    },
    {
        label: 'Administrator',
        href: '/admin/administrators',
        routePrefix: 'admin.administrators.',
        icon: 'administrators',
        spa: true,
    },
];

function isActive(prefix) {
    if (!currentRoute.value) return false;
    if (prefix === 'admin.transaksi.' && currentRoute.value.startsWith('admin.orders.')) {
        return true;
    }
    return prefix.endsWith('.')
        ? currentRoute.value.startsWith(prefix)
        : currentRoute.value === prefix;
}

function openSidebar() {
    sidebarOpen.value = true;
}

function closeSidebar() {
    sidebarOpen.value = false;
}

function toggleSidebar() {
    sidebarOpen.value = !sidebarOpen.value;
}

watch(sidebarOpen, (open) => {
    if (typeof document !== 'undefined') {
        document.body.style.overflow = open ? 'hidden' : '';
    }
});

function onKeydown(e) {
    if (e.key === 'Escape' && sidebarOpen.value) {
        closeSidebar();
    }
}

function onResize() {
    if (window.innerWidth > 1024 && sidebarOpen.value) {
        closeSidebar();
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    window.addEventListener('resize', onResize);
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    window.removeEventListener('resize', onResize);
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
});
</script>

<template>
    <Head :title="title || pageTitle" />

    <div class="admin-shell">
        <div
            class="sidebar-backdrop"
            :class="{ active: sidebarOpen }"
            aria-hidden="true"
            @click="closeSidebar"
        />

        <aside
            id="admin-sidebar"
            class="admin-sidebar"
            :class="{ open: sidebarOpen }"
            aria-label="Navigasi Utama"
        >
            <div class="sidebar-brand">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <img
                        src="/images/logo.png"
                        alt="MOGOKIN Logo"
                        style="width: 28px; height: 28px; object-fit: contain;"
                    >
                    <span style="font-size: 18px; font-weight: 800; letter-spacing: -0.02em; color: #FFFFFF;">
                        MOGOKIN
                    </span>
                    <span
                        style="background-color: var(--color-brand-red); color: #FFFFFF; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 9999px;"
                    >
                        ADMIN
                    </span>
                </div>
                <button
                    type="button"
                    class="sidebar-close-btn"
                    aria-label="Tutup Menu Navigasi"
                    @click="closeSidebar"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18" />
                        <line x1="6" y1="6" x2="18" y2="18" />
                    </svg>
                </button>
            </div>

            <nav class="sidebar-nav">
                <div class="nav-section-label">Menu Utama</div>

                <template v-for="item in primaryNav" :key="item.href">
                    <component
                        :is="item.spa ? Link : 'a'"
                        :href="item.href"
                        class="nav-link-item"
                        :class="{ active: isActive(item.routePrefix) }"
                        @click="closeSidebar"
                    >
                        <svg v-if="item.icon === 'overview'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="3" width="7" height="7" />
                            <rect x="14" y="3" width="7" height="7" />
                            <rect x="14" y="14" width="7" height="7" />
                            <rect x="3" y="14" width="7" height="7" />
                        </svg>
                        <svg v-else-if="item.icon === 'bengkel'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
                            <polyline points="9 22 9 12 15 12 15 22" />
                        </svg>
                        <svg v-else-if="item.icon === 'transaksi'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="2" y="5" width="20" height="14" rx="2" />
                            <line x1="2" y1="10" x2="22" y2="10" />
                        </svg>
                        <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                            <path d="M10 21h4" />
                        </svg>
                        <span>{{ item.label }}</span>
                    </component>
                </template>

                <div class="nav-section-label nav-section-label--divided">Manajemen Akun</div>

                <template v-for="item in accountNav" :key="item.href">
                    <component
                        :is="item.spa ? Link : 'a'"
                        :href="item.href"
                        class="nav-link-item"
                        :class="{ active: isActive(item.routePrefix) }"
                        @click="closeSidebar"
                    >
                        <svg v-if="item.icon === 'users'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                        <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                        </svg>
                        <span>{{ item.label }}</span>
                    </component>
                </template>
            </nav>

            <div style="padding: 20px; border-top: 1px solid rgba(255, 255, 255, 0.08);">
                <div style="font-size: 11px; color: var(--color-neutral-500);">MOGOKIN Admin v1.2.0</div>
                <div style="font-size: 11px; color: var(--color-neutral-300);">PBL-202601-07 Polines</div>
            </div>
        </aside>

        <div class="admin-main">
            <header class="admin-topbar">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <button
                        type="button"
                        class="sidebar-toggle-btn"
                        aria-label="Buka Menu Navigasi"
                        :aria-expanded="sidebarOpen ? 'true' : 'false'"
                        aria-controls="admin-sidebar"
                        @click="toggleSidebar"
                    >
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="3" y1="12" x2="21" y2="12" />
                            <line x1="3" y1="6" x2="21" y2="6" />
                            <line x1="3" y1="18" x2="21" y2="18" />
                        </svg>
                    </button>
                    <h2 style="font-size: 18px; font-weight: 700; color: var(--color-navy); margin: 0;">
                        {{ pageTitle }}
                    </h2>
                </div>

                <div style="display: flex; align-items: center; gap: 16px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div
                            style="width: 36px; height: 36px; border-radius: 50%; background-color: var(--color-neutral-200); display: flex; align-items: center; justify-content: center; font-weight: 700; color: var(--color-navy); font-size: 14px;"
                        >
                            {{ userInitial }}
                        </div>
                        <div class="topbar-user-info">
                            <div style="font-weight: 600; font-size: 13px; color: var(--color-navy);">
                                {{ user?.name ?? 'Admin MOGOKIN' }}
                            </div>
                            <div style="font-size: 11px; color: var(--color-neutral-500);">Administrator</div>
                        </div>
                    </div>

                    <form action="/admin/logout" method="POST">
                        <input type="hidden" name="_token" :value="csrfToken">
                        <button type="submit" class="btn btn-outline" style="padding: 7px 14px; font-size: 12px;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                                <polyline points="16 17 21 12 16 7" />
                                <line x1="21" y1="12" x2="9" y2="12" />
                            </svg>
                            <span>Keluar</span>
                        </button>
                    </form>
                </div>
            </header>

            <main class="admin-content">
                <div v-if="flash.success" class="flash-alert flash-alert-success" role="status">
                    <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ flash.success }}</span>
                </div>

                <div v-if="flash.error" class="flash-alert flash-alert-danger" role="alert">
                    <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ flash.error }}</span>
                </div>

                <slot />
            </main>
        </div>
    </div>
</template>
