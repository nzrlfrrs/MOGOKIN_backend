<script setup>
import { computed, onMounted, onUnmounted, watch } from 'vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    description: { type: String, default: '' },
    variant: {
        type: String,
        default: 'info',
        validator: (val) => ['success', 'danger', 'warning', 'info'].includes(val),
    },
    confirmLabel: { type: String, default: 'Konfirmasi' },
    cancelLabel: { type: String, default: 'Batal' },
    loading: { type: Boolean, default: false },
    confirmDisabled: { type: Boolean, default: false },
    maxWidth: { type: String, default: '460px' },
});

const emit = defineEmits(['close', 'confirm']);

const tone = computed(() => {
    switch (props.variant) {
        case 'success':
            return {
                iconBg: '#DCFCE7',
                iconColor: '#15803D',
                iconRing: '#BBF7D0',
                btnBg: '#16A34A',
                btnHover: '#15803D',
                btnColor: '#FFFFFF',
            };
        case 'danger':
            return {
                iconBg: '#FEE2E2',
                iconColor: '#DC2626',
                iconRing: '#FECACA',
                btnBg: '#DC2626',
                btnHover: '#B91C1C',
                btnColor: '#FFFFFF',
            };
        case 'warning':
            return {
                iconBg: '#FEF3C7',
                iconColor: '#B45309',
                iconRing: '#FDE68A',
                btnBg: '#D97706',
                btnHover: '#B45309',
                btnColor: '#FFFFFF',
            };
        default:
            return {
                iconBg: '#DBEAFE',
                iconColor: '#1D4ED8',
                iconRing: '#BFDBFE',
                btnBg: '#0B1B33',
                btnHover: '#162D50',
                btnColor: '#FFFFFF',
            };
    }
});

function handleClose() {
    if (props.loading) return;
    emit('close');
}

function handleKeydown(event) {
    if (event.key === 'Escape' && props.open && !props.loading) {
        emit('close');
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (typeof document !== 'undefined') {
            document.body.style.overflow = isOpen ? 'hidden' : '';
        }
    }
);

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition name="admin-modal">
            <div
                v-if="open"
                class="admin-modal-backdrop"
                role="dialog"
                aria-modal="true"
                :aria-label="title"
                @click.self="handleClose"
            >
                <div class="admin-modal-card" :style="{ maxWidth }">
                    <div class="admin-modal-header">
                        <div class="admin-modal-heading">
                            <div
                                class="admin-modal-icon"
                                :style="{
                                    backgroundColor: tone.iconBg,
                                    color: tone.iconColor,
                                    boxShadow: `0 0 0 4px ${tone.iconRing}`,
                                }"
                                aria-hidden="true"
                            >
                                <!-- Success icon -->
                                <svg v-if="variant === 'success'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                                    <polyline points="22 4 12 14.01 9 11.01" />
                                </svg>
                                <!-- Danger icon -->
                                <svg v-else-if="variant === 'danger'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                                    <line x1="12" y1="9" x2="12" y2="13" />
                                    <line x1="12" y1="17" x2="12.01" y2="17" />
                                </svg>
                                <!-- Warning icon -->
                                <svg v-else-if="variant === 'warning'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10" />
                                    <line x1="12" y1="8" x2="12" y2="12" />
                                    <line x1="12" y1="16" x2="12.01" y2="16" />
                                </svg>
                                <!-- Info icon -->
                                <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10" />
                                    <line x1="12" y1="16" x2="12" y2="12" />
                                    <line x1="12" y1="8" x2="12.01" y2="8" />
                                </svg>
                            </div>
                            <div class="admin-modal-title-wrap">
                                <h3 class="admin-modal-title">{{ title }}</h3>
                                <p v-if="description" class="admin-modal-desc">{{ description }}</p>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="admin-modal-close"
                            aria-label="Tutup dialog"
                            :disabled="loading"
                            @click="handleClose"
                        >
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                                <line x1="18" y1="6" x2="6" y2="18" />
                                <line x1="6" y1="6" x2="18" y2="18" />
                            </svg>
                        </button>
                    </div>

                    <div v-if="$slots.default" class="admin-modal-body">
                        <slot />
                    </div>

                    <div class="admin-modal-footer">
                        <button
                            type="button"
                            class="admin-modal-btn-cancel"
                            :disabled="loading"
                            @click="handleClose"
                        >
                            {{ cancelLabel }}
                        </button>
                        <button
                            type="button"
                            class="admin-modal-btn-confirm"
                            :style="{
                                '--btn-bg': tone.btnBg,
                                '--btn-hover': tone.btnHover,
                                '--btn-color': tone.btnColor,
                            }"
                            :disabled="loading || confirmDisabled"
                            @click="emit('confirm')"
                        >
                            <span v-if="loading" class="admin-modal-spinner" aria-hidden="true" />
                            <span>{{ confirmLabel }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.admin-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(11, 27, 51, 0.56);
    backdrop-filter: blur(4px);
}

.admin-modal-card {
    width: 100%;
    background: #ffffff;
    border-radius: 18px;
    border: 1px solid rgba(226, 232, 240, 0.9);
    box-shadow: 0 24px 48px -12px rgba(11, 27, 51, 0.28);
    overflow: hidden;
}

.admin-modal-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    padding: 22px 24px 0;
}

.admin-modal-heading {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    min-width: 0;
}

.admin-modal-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    margin-top: 2px;
}

.admin-modal-title-wrap {
    min-width: 0;
}

.admin-modal-title {
    margin: 0;
    font-size: 16px;
    font-weight: 800;
    color: var(--color-navy, #0b1b33);
    line-height: 1.3;
}

.admin-modal-desc {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--color-neutral-600, #475569);
    line-height: 1.55;
}

.admin-modal-close {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    border: none;
    background: transparent;
    color: var(--color-neutral-400, #94a3b8);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: background-color 150ms ease-out, color 150ms ease-out;
}

.admin-modal-close:hover:not(:disabled) {
    background: var(--color-neutral-100, #f1f5f9);
    color: var(--color-navy, #0b1b33);
}

.admin-modal-close:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

.admin-modal-body {
    padding: 18px 24px 0;
}

.admin-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 20px 24px 22px;
    margin-top: 18px;
    background: #f8fafc;
    border-top: 1px solid #eef2f6;
}

.admin-modal-btn-cancel {
    padding: 9px 16px;
    border-radius: 10px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #334155;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 150ms ease-out, border-color 150ms ease-out, transform 150ms ease-out;
}

.admin-modal-btn-cancel:hover:not(:disabled) {
    background: #f1f5f9;
    border-color: #94a3b8;
}

.admin-modal-btn-cancel:active:not(:disabled) {
    transform: scale(0.96);
}

.admin-modal-btn-cancel:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.admin-modal-btn-confirm {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 9px 18px;
    border-radius: 10px;
    border: none;
    background: var(--btn-bg);
    color: var(--btn-color);
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: background-color 150ms ease-out, transform 150ms ease-out, opacity 150ms ease-out;
}

.admin-modal-btn-confirm:hover:not(:disabled) {
    background: var(--btn-hover);
}

.admin-modal-btn-confirm:active:not(:disabled) {
    transform: scale(0.96);
}

.admin-modal-btn-confirm:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.admin-modal-spinner {
    width: 14px;
    height: 14px;
    border-radius: 50%;
    border: 2px solid rgba(255, 255, 255, 0.35);
    border-top-color: #ffffff;
    animation: admin-modal-spin 0.7s linear infinite;
}

@keyframes admin-modal-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Lightweight entrance/exit transitions (better-motion: 260ms enter / 150ms exit, scale 0.98 -> 1) */
.admin-modal-enter-active {
    transition: opacity 220ms ease-out;
}
.admin-modal-leave-active {
    transition: opacity 150ms ease-out;
}
.admin-modal-enter-from,
.admin-modal-leave-to {
    opacity: 0;
}

.admin-modal-enter-active .admin-modal-card {
    transition: transform 260ms cubic-bezier(0.2, 0, 0, 1), opacity 220ms ease-out;
}
.admin-modal-leave-active .admin-modal-card {
    transition: transform 150ms ease-out, opacity 150ms ease-out;
}
.admin-modal-enter-from .admin-modal-card {
    opacity: 0;
    transform: translateY(10px) scale(0.98);
}
.admin-modal-leave-to .admin-modal-card {
    opacity: 0;
    transform: translateY(-6px) scale(0.99);
}

@media (prefers-reduced-motion: reduce) {
    .admin-modal-enter-active .admin-modal-card,
    .admin-modal-leave-active .admin-modal-card {
        transition: opacity 150ms ease-out;
    }
    .admin-modal-enter-from .admin-modal-card,
    .admin-modal-leave-to .admin-modal-card {
        transform: none;
    }
}
</style>
