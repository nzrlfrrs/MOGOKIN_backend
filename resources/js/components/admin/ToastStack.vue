<script setup>
import { onUnmounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const toasts = ref([]);
const timers = new Map();
let nextId = 1;

function removeToast(id) {
    const timer = timers.get(id);
    if (timer) {
        clearTimeout(timer);
        timers.delete(id);
    }
    toasts.value = toasts.value.filter((item) => item.id !== id);
}

function pushToast(type, message) {
    if (!message) return;
    const id = nextId++;
    toasts.value = [...toasts.value, { id, type, message }];
    const timer = setTimeout(() => removeToast(id), 4500);
    timers.set(id, timer);
}

watch(
    () => [page.props.flash?.success, page.props.flash?.error, page.url],
    ([success, error], prev) => {
        const prevSuccess = prev?.[0];
        const prevError = prev?.[1];
        if (success && success !== prevSuccess) {
            pushToast('success', success);
        }
        if (error && error !== prevError) {
            pushToast('error', error);
        }
    },
    { immediate: true },
);

onUnmounted(() => {
    timers.forEach((timer) => clearTimeout(timer));
    timers.clear();
});
</script>

<template>
    <div v-if="toasts.length > 0" class="toast-stack" aria-live="polite">
        <div
            v-for="toast in toasts"
            :key="toast.id"
            class="toast-item"
            :class="toast.type === 'error' ? 'toast-item--error' : 'toast-item--success'"
            :role="toast.type === 'error' ? 'alert' : 'status'"
        >
            <svg
                v-if="toast.type === 'success'"
                width="18"
                height="18"
                viewBox="0 0 20 20"
                fill="currentColor"
                aria-hidden="true"
                class="toast-icon"
            >
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
            </svg>
            <svg
                v-else
                width="18"
                height="18"
                viewBox="0 0 20 20"
                fill="currentColor"
                aria-hidden="true"
                class="toast-icon"
            >
                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
            </svg>
            <span class="toast-message">{{ toast.message }}</span>
            <button
                type="button"
                class="toast-close"
                aria-label="Tutup notifikasi"
                @click="removeToast(toast.id)"
            >
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <line x1="18" y1="6" x2="6" y2="18" />
                    <line x1="6" y1="6" x2="18" y2="18" />
                </svg>
            </button>
        </div>
    </div>
</template>

<style scoped>
.toast-stack {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 90;
    display: flex;
    flex-direction: column;
    gap: 10px;
    width: min(380px, calc(100vw - 32px));
    pointer-events: none;
}

.toast-item {
    pointer-events: auto;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 12px;
    border: 1px solid transparent;
    background: #ffffff;
    box-shadow: 0 14px 30px -10px rgba(11, 27, 51, 0.18), 0 4px 10px -4px rgba(11, 27, 51, 0.08);
    font-size: 13px;
    font-weight: 500;
    line-height: 1.45;
    animation: toast-in 0.18s ease-out;
}

.toast-item--success {
    border-color: #bbf7d0;
    background: #f0fdf4;
    color: #166534;
}

.toast-item--error {
    border-color: #fecaca;
    background: #fef2f2;
    color: #991b1b;
}

.toast-icon {
    flex-shrink: 0;
    margin-top: 1px;
}

.toast-message {
    flex: 1;
    word-break: break-word;
}

.toast-close {
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    opacity: 0.7;
    cursor: pointer;
    transition: opacity 0.12s ease, background-color 0.12s ease;
}

.toast-close:hover {
    opacity: 1;
    background: rgba(15, 23, 42, 0.06);
}

@keyframes toast-in {
    from {
        opacity: 0;
        transform: translateY(-8px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .toast-item {
        animation: none;
    }
}
</style>
