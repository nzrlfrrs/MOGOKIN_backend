<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import ToastStack from '../components/admin/ToastStack.vue';

const props = defineProps({
    title: { type: String, default: 'Admin Dashboard' },
    pageTitle: { type: String, default: 'Dashboard' },
});

const SIDEBAR_COLLAPSE_STORAGE_KEY = 'mogokin_admin_sidebar_collapsed';
const LOGOUT_SYNC_STORAGE_KEY = 'mogokin_admin_logout_at';

const page = usePage();
const sidebarOpen = ref(false);
const sidebarCollapsed = ref(
    typeof window !== 'undefined' && window.localStorage?.getItem(SIDEBAR_COLLAPSE_STORAGE_KEY) === '1'
);
const profileMenuOpen = ref(false);
const profileMenuRef = ref(null);
const sessionExpiredModalOpen = ref(false);
const sessionExpiredReason = ref('logged_out');
const otherTabLoggedOut = ref(false);
const sessionLoginBtnRef = ref(null);
let removeInertiaBeforeListener = null;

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
    {
        label: 'Tarif Panggilan',
        href: '/admin/tarif',
        routePrefix: 'admin.tarif.',
        icon: 'pricing',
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
        label: 'Rilis Aplikasi',
        href: '/admin/app-release',
        routePrefix: 'admin.app-release.',
        icon: 'release',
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
        }, 320);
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

function redirectToAdminLogin() {
    window.location.assign('/admin/login?session_expired=1');
}

function openSessionExpiredModal(reason = 'logged_out') {
    sessionExpiredReason.value = reason === 'expired' ? 'expired' : 'logged_out';
    otherTabLoggedOut.value = true;
    closeSidebar();
    closeProfileMenu();
    if (!sessionExpiredModalOpen.value) {
        sessionExpiredModalOpen.value = true;
        nextTick(() => {
            sessionLoginBtnRef.value?.focus();
        });
    }
}

function onSessionExpiredEvent(event) {
    openSessionExpiredModal(event?.detail?.reason);
}

function onStorageEvent(event) {
    if (event.key === LOGOUT_SYNC_STORAGE_KEY && event.newValue) {
        otherTabLoggedOut.value = true;
    }
}

function handleLogoutSubmit(event) {
    if (otherTabLoggedOut.value || sessionExpiredModalOpen.value) {
        event.preventDefault();
        redirectToAdminLogin();
        return;
    }
    try {
        window.localStorage?.setItem(LOGOUT_SYNC_STORAGE_KEY, String(Date.now()));
    } catch {
        // Abaikan jika storage tidak tersedia
    }
}

watch([sidebarOpen, sessionExpiredModalOpen], ([open, modalOpen]) => {
    if (typeof document !== 'undefined') {
        document.body.style.overflow = open || modalOpen ? 'hidden' : '';
    }
});

watch(currentRoute, () => {
    closeSidebar();
    closeProfileMenu();
});

function onKeydown(e) {
    if (sessionExpiredModalOpen.value) {
        if (e.key === 'Escape' || e.key === 'Enter') {
            e.preventDefault();
            redirectToAdminLogin();
        }
        return;
    }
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
    window.addEventListener('storage', onStorageEvent);
    window.addEventListener('mogokin:session-expired', onSessionExpiredEvent);
    removeInertiaBeforeListener = router.on('before', () => {
        if (otherTabLoggedOut.value) {
            openSessionExpiredModal('logged_out');
            return false;
        }
    });
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    document.removeEventListener('click', onDocumentClick);
    window.removeEventListener('resize', onResize);
    window.removeEventListener('storage', onStorageEvent);
    window.removeEventListener('mogokin:session-expired', onSessionExpiredEvent);
    if (typeof removeInertiaBeforeListener === 'function') {
        removeInertiaBeforeListener();
        removeInertiaBeforeListener = null;
    }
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
                        <svg v-else-if="item.icon === 'pricing'" class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 2v20" />
                            <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" />
                        </svg>
                        <svg v-else class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                            <path d="M10 21h4" />
                        </svg>
                        <span class="nav-label-text">{{ item.label }}</span>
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
                        <svg v-else-if="item.icon === 'pricing'" class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 2v20" />
                            <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" />
                        </svg>
                        <svg v-else-if="item.icon === 'release'" class="nav-link-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="6" y="2" width="12" height="20" rx="2.5" />
                            <path d="M12 7v7" />
                            <path d="m9.5 11.5 2.5 2.5 2.5-2.5" />
                            <path d="M10 18h4" />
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
                    <div style="font-size: 11px; color: var(--color-neutral-500);">MOGOKIN Admin v1.6.28</div>
                    <div style="font-size: 11px; color: var(--color-neutral-300);">PBL-202601-07 Polines</div>
                </div>
                <div class="sidebar-footer-compact" title="MOGOKIN Admin v1.6.28">v1.6.28</div>
            </div>
        </aside>

        <!-- Tombol ciut/lebarkan sidebar di layer luar tepat pada tepi sidebar -->
        <button
            type="button"
            class="sidebar-collapse-btn"
            :aria-label="sidebarCollapsed ? 'Perlebar Sidebar' : 'Perkecil Sidebar'"
            :title="sidebarCollapsed ? 'Perlebar Sidebar' : 'Perkecil Sidebar'"
            :aria-expanded="sidebarCollapsed ? 'false' : 'true'"
            aria-controls="admin-sidebar"
            @click="toggleSidebarCollapse"
        >
            <svg
                class="sidebar-collapse-icon"
                width="15"
                height="15"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2.4"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <polyline points="15 18 9 12 15 6" />
            </svg>
        </button>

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

                    <Transition name="profile-pop">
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

                            <form action="/admin/logout" method="POST" @submit="handleLogoutSubmit">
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
                    </Transition>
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

    <!-- Modal Sesi Berakhir / Logout dari Tab Lain -->
    <Teleport to="body">
        <div
            v-if="sessionExpiredModalOpen"
            class="session-expired-backdrop"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="session-expired-title"
            aria-describedby="session-expired-desc"
        >
            <div class="session-expired-dialog">
                <div class="session-expired-icon" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                        <polyline points="16 17 21 12 16 7" />
                        <line x1="21" y1="12" x2="9" y2="12" />
                    </svg>
                </div>
                <h2 id="session-expired-title" class="session-expired-title">
                    Anda Telah Keluar
                </h2>
                <p id="session-expired-desc" class="session-expired-desc">
                    {{
                        sessionExpiredReason === 'expired'
                            ? 'Masa sesi administrator Anda telah habis. Silakan masuk kembali melalui halaman login untuk melanjutkan.'
                            : 'Sesi administrator Anda telah berakhir karena keluar dari tab atau jendela lain. Silakan masuk kembali untuk melanjutkan.'
                    }}
                </p>
                <div class="session-expired-actions">
                    <button
                        ref="sessionLoginBtnRef"
                        type="button"
                        class="session-expired-btn"
                        @click="redirectToAdminLogin"
                    >
                        Ke Halaman Login
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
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
    transition: background-color 0.15s ease, border-color 0.15s ease, transform 150ms cubic-bezier(0.2, 0, 0, 1);
}

.profile-trigger:active:not(:disabled) {
    transform: scale(0.97);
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
    transform-origin: top right;
}

.profile-pop-enter-active {
    transform-origin: top right;
    transition: opacity 180ms cubic-bezier(0.2, 0, 0, 1), transform 180ms cubic-bezier(0.2, 0, 0, 1);
}

.profile-pop-leave-active {
    transform-origin: top right;
    transition: opacity 120ms ease-out, transform 120ms ease-out;
}

.profile-pop-enter-from,
.profile-pop-leave-to {
    opacity: 0;
    transform: translateY(-6px) scale(0.96);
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

.session-expired-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(11, 27, 51, 0.58);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    overscroll-behavior: contain;
}

.session-expired-dialog {
    width: 100%;
    max-width: 420px;
    background: #ffffff;
    border-radius: 20px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 24px 48px -12px rgba(11, 27, 51, 0.28);
    padding: 28px 26px 24px;
    text-align: center;
    animation: sessionModalIn 0.18s cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes sessionModalIn {
    from {
        opacity: 0;
        transform: translateY(8px) scale(0.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.session-expired-icon {
    width: 56px;
    height: 56px;
    margin: 0 auto 16px;
    border-radius: 16px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #dc2626;
    display: flex;
    align-items: center;
    justify-content: center;
}

.session-expired-title {
    margin: 0 0 8px;
    font-size: 20px;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: #0b1b33;
}

.session-expired-desc {
    margin: 0 0 22px;
    font-size: 14px;
    line-height: 1.55;
    color: #475569;
    text-wrap: pretty;
}

.session-expired-actions {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.session-expired-btn {
    width: 100%;
    min-height: 46px;
    padding: 12px 20px;
    border: none;
    border-radius: 12px;
    background: #0b1b33;
    color: #ffffff;
    font-size: 14px;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    transition: background-color 0.15s ease, transform 150ms cubic-bezier(0.2, 0, 0, 1);
}

.session-expired-btn:hover {
    background: #142b52;
}

.session-expired-btn:active:not(:disabled) {
    transform: scale(0.96);
}

.session-expired-btn:focus-visible {
    outline: 2px solid #e11d2e;
    outline-offset: 2px;
}

@media (prefers-reduced-motion: reduce) {
    .session-expired-dialog {
        animation: none;
    }

    .profile-pop-enter-active,
    .profile-pop-leave-active {
        transition: opacity 100ms ease-out;
    }

    .profile-pop-enter-from,
    .profile-pop-leave-to,
    .profile-trigger:active,
    .session-expired-btn:active {
        transform: none;
    }
}
</style>
