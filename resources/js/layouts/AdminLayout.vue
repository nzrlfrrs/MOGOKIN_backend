<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import ToastStack from '../components/admin/ToastStack.vue';

const props = defineProps({
    title: { type: String, default: 'Admin Dashboard' },
    pageTitle: { type: String, default: 'Dashboard' },
});

const SIDEBAR_COLLAPSE_STORAGE_KEY = 'mogokin_admin_sidebar_collapsed';

const page = usePage();
const sidebarOpen = ref(false);
const sidebarCollapsed = ref(
    typeof window !== 'undefined' && window.localStorage?.getItem(SIDEBAR_COLLAPSE_STORAGE_KEY) === '1'
);
const profileMenuOpen = ref(false);
const profileMenuRef = ref(null);

const user = computed(() => page.props.auth?.user ?? null);
const flash = computed(() => page.props.flash ?? {});
const csrfToken = computed(() => page.props.csrfToken ?? '');
const currentRoute = computed(() => page.props.currentRoute ?? '');
const pendingVerificationsCount = computed(() => Number(page.props.pendingVerificationsCount ?? 0));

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
        label: 'Tagihan Komisi',
        href: '/admin/komisi',
        routePrefix: 'admin.komisi.',
        icon: 'komisi',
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
        label: 'Log Aktivitas',
        href: '/admin/aktivitas',
        routePrefix: 'admin.aktivitas.',
        icon: 'audit',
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

function toggleSidebarCollapse() {
    sidebarCollapsed.value = !sidebarCollapsed.value;
    if (typeof window !== 'undefined') {
        try {
            window.localStorage?.setItem(
                SIDEBAR_COLLAPSE_STORAGE_KEY,
                sidebarCollapsed.value ? '1' : '0'
            );
        } catch {
            // Abaikan jika storage tidak tersedia (mis. mode privat)
        }
        window.setTimeout(() => {
            window.dispatchEvent(new Event('resize'));
        }, 260);
    }
}

function closeProfileMenu() {
    profileMenuOpen.value = false;
}

function toggleProfileMenu() {
    profileMenuOpen.value = !profileMenuOpen.value;
}

function onDocumentClick(e) {
    if (profileMenuOpen.value && profileMenuRef.value && !profileMenuRef.value.contains(e.target)) {
        closeProfileMenu();
    }
}

watch(sidebarOpen, (open) => {
    if (typeof document !== 'undefined') {
        document.body.style.overflow = open ? 'hidden' : '';
    }
});

watch(currentRoute, () => {
    closeSidebar();
    closeProfileMenu();
});

function onKeydown(e) {
    if (e.key === 'Escape') {
        if (sidebarOpen.value) {
            closeSidebar();
        }
        if (profileMenuOpen.value) {
            closeProfileMenu();
        }
    }
}

function onResize() {
    if (window.innerWidth > 1024 && sidebarOpen.value) {
        closeSidebar();
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('click', onDocumentClick);
    window.addEventListener('resize', onResize);
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    document.removeEventListener('click', onDocumentClick);
    window.removeEventListener('resize', onResize);
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
});
</script>

<template>
    <Head :title="title || pageTitle" />

    <div class="admin-shell" :class="{ 'sidebar-collapsed': sidebarCollapsed }">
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
                <div class="sidebar-brand-inner">
                    <img
                        src="/images/logo.png"
                        alt="MOGOKIN Logo"
                        width="28"
                        height="28"
                        style="width: 28px; height: 28px; object-fit: contain; flex-shrink: 0;"
                    >
                    <div class="sidebar-brand-text">
                        <span style="font-size: 18px; font-weight: 800; letter-spacing: -0.02em; color: #FFFFFF;">
                            MOGOKIN
                        </span>
                        <span
                            style="background-color: var(--color-brand-red); color: #FFFFFF; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 9999px;"
                        >
                            ADMIN
                        </span>
                    </div>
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
                        :title="sidebarCollapsed ? item.label : undefined"
                        :aria-label="sidebarCollapsed ? item.label : undefined"
                        @click="closeSidebar"
                    >
                        <svg v-if="item.icon === 'overview'" class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="7" height="7" rx="1.5" />
                            <rect x="14" y="3" width="7" height="7" rx="1.5" />
                            <rect x="14" y="14" width="7" height="7" rx="1.5" />
                            <rect x="3" y="14" width="7" height="7" rx="1.5" />
                        </svg>
                        <svg v-else-if="item.icon === 'bengkel'" class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z" />
                        </svg>
                        <svg v-else-if="item.icon === 'transaksi'" class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M7 10h14l-4-4" />
                            <path d="M17 14H3l4 4" />
                        </svg>
                        <svg v-else-if="item.icon === 'komisi'" class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z" />
                            <path d="M9 15l6-6" />
                            <circle cx="9.5" cy="9.5" r="0.8" fill="currentColor" />
                            <circle cx="14.5" cy="14.5" r="0.8" fill="currentColor" />
                        </svg>
                        <svg v-else class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                            <path d="M10 21h4" />
                        </svg>
                        <span class="nav-label-text" style="flex: 1;">{{ item.label }}</span>
                        <span
                            v-if="item.icon === 'bengkel' && pendingVerificationsCount > 0"
                            class="sidebar-pending-badge"
                            :aria-label="`${pendingVerificationsCount} bengkel menunggu verifikasi`"
                        >
                            {{ pendingVerificationsCount > 99 ? '99+' : pendingVerificationsCount }}
                        </span>
                    </component>
                </template>

                <div class="nav-section-label nav-section-label--divided">Manajemen Akun</div>

                <template v-for="item in accountNav" :key="item.href">
                    <component
                        :is="item.spa ? Link : 'a'"
                        :href="item.href"
                        class="nav-link-item"
                        :class="{ active: isActive(item.routePrefix) }"
                        :title="sidebarCollapsed ? item.label : undefined"
                        :aria-label="sidebarCollapsed ? item.label : undefined"
                        @click="closeSidebar"
                    >
                        <svg v-if="item.icon === 'users'" class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                        <svg v-else class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                            <path d="m9 12 2 2 4-4" />
                        </svg>
                        <span class="nav-label-text">{{ item.label }}</span>
                    </component>
                </template>
            </nav>

            <div class="sidebar-footer">
                <div class="sidebar-footer-full">
                    <div style="font-size: 11px; color: var(--color-neutral-500);">MOGOKIN Admin v1.6.2</div>
                    <div style="font-size: 11px; color: var(--color-neutral-300);">PBL-202601-07 Polines</div>
                </div>
                <div class="sidebar-footer-compact" title="MOGOKIN Admin v1.6.2">v1.6.2</div>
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
                    <button
                        type="button"
                        class="sidebar-collapse-btn"
                        :aria-label="sidebarCollapsed ? 'Perlebar Sidebar' : 'Perkecil Sidebar'"
                        :title="sidebarCollapsed ? 'Perlebar Sidebar' : 'Perkecil Sidebar'"
                        :aria-expanded="sidebarCollapsed ? 'false' : 'true'"
                        aria-controls="admin-sidebar"
                        @click="toggleSidebarCollapse"
                    >
                        <svg v-if="!sidebarCollapsed" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="18" height="18" rx="3" />
                            <line x1="9" y1="3" x2="9" y2="21" />
                            <polyline points="15 9 12 12 15 15" />
                        </svg>
                        <svg v-else width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="18" height="18" rx="3" />
                            <line x1="9" y1="3" x2="9" y2="21" />
                            <polyline points="13 9 16 12 13 15" />
                        </svg>
                    </button>
                    <h2 style="font-size: 18px; font-weight: 700; color: var(--color-navy); margin: 0;">
                        {{ pageTitle }}
                    </h2>
                </div>

                <div ref="profileMenuRef" class="profile-menu">
                    <button
                        type="button"
                        class="profile-trigger"
                        :aria-expanded="profileMenuOpen"
                        aria-haspopup="menu"
                        @click="toggleProfileMenu"
                    >
                        <div class="profile-avatar">
                            {{ userInitial }}
                        </div>
                        <div class="topbar-user-info">
                            <div style="font-weight: 600; font-size: 13px; color: var(--color-navy); text-align: left;">
                                {{ user?.name ?? 'Admin MOGOKIN' }}
                            </div>
                            <div style="font-size: 11px; color: var(--color-neutral-500); text-align: left;">Administrator</div>
                        </div>
                        <svg
                            class="profile-chevron"
                            :class="{ 'profile-chevron--open': profileMenuOpen }"
                            width="16"
                            height="16"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <polyline points="6 9 12 15 18 9" />
                        </svg>
                    </button>

                    <div v-if="profileMenuOpen" class="profile-dropdown" role="menu">
                        <div class="profile-dropdown-header">
                            <div class="profile-dropdown-name">{{ user?.name ?? 'Admin MOGOKIN' }}</div>
                            <div class="profile-dropdown-email">{{ user?.email ?? 'admin@mogokin.id' }}</div>
                        </div>

                        <div class="profile-dropdown-divider" />

                        <Link
                            v-if="user?.id"
                            :href="`/admin/administrators/${user.id}`"
                            class="profile-dropdown-item"
                            role="menuitem"
                            @click="closeProfileMenu"
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                                <circle cx="12" cy="7" r="4" />
                            </svg>
                            <span>Lihat Detail Akun Admin</span>
                        </Link>

                        <div class="profile-dropdown-divider" />

                        <form action="/admin/logout" method="POST">
                            <input type="hidden" name="_token" :value="csrfToken">
                            <button type="submit" class="profile-dropdown-item profile-dropdown-item--danger" role="menuitem">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                                    <polyline points="16 17 21 12 16 7" />
                                    <line x1="21" y1="12" x2="9" y2="12" />
                                </svg>
                                <span>Keluar</span>
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            <main class="admin-content">
                <ToastStack />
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

<style scoped>
.profile-menu {
    position: relative;
}

.profile-trigger {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 10px;
    border-radius: 10px;
    border: 1px solid transparent;
    background: transparent;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}

.profile-trigger:hover,
.profile-trigger[aria-expanded='true'] {
    background-color: var(--color-neutral-100, #f3f4f6);
    border-color: var(--color-neutral-200, #e5e7eb);
}

.profile-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background-color: var(--color-neutral-200, #e5e7eb);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    color: var(--color-navy);
    font-size: 14px;
    flex-shrink: 0;
}

.profile-chevron {
    color: var(--color-neutral-500);
    transition: transform 0.15s ease;
    flex-shrink: 0;
}

.profile-chevron--open {
    transform: rotate(180deg);
}

.profile-dropdown {
    position: absolute;
    top: calc(100% + 8px);
    right: 0;
    width: 240px;
    background: #ffffff;
    border: 1px solid var(--color-neutral-200, #e5e7eb);
    border-radius: 12px;
    box-shadow: 0 12px 28px rgba(15, 23, 42, 0.12);
    padding: 6px;
    z-index: 60;
}

.profile-dropdown-header {
    padding: 10px 12px;
}

.profile-dropdown-name {
    font-size: 13px;
    font-weight: 600;
    color: var(--color-navy);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.profile-dropdown-email {
    font-size: 12px;
    color: var(--color-neutral-500);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin-top: 2px;
}

.profile-dropdown-divider {
    height: 1px;
    background-color: var(--color-neutral-200, #e5e7eb);
    margin: 4px 0;
}

.profile-dropdown-item {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 500;
    color: var(--color-navy);
    text-decoration: none;
    background: transparent;
    border: none;
    cursor: pointer;
    text-align: left;
    transition: background-color 0.12s ease;
}

.profile-dropdown-item:hover {
    background-color: var(--color-neutral-100, #f3f4f6);
}

.profile-dropdown-item--danger {
    color: #dc2626;
}

.profile-dropdown-item--danger:hover {
    background-color: #fef2f2;
}

.sidebar-pending-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    border-radius: 9999px;
    background-color: var(--color-brand-red, #e11d2e);
    color: #ffffff;
    font-size: 11px;
    font-weight: 700;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}
</style>
