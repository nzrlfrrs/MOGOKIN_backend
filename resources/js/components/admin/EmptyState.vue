<script setup>
defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    actionLabel: { type: String, default: '' },
    icon: { type: String, default: 'inbox' },
});

const emit = defineEmits(['action']);
</script>

<template>
    <div class="admin-empty-state">
        <div class="admin-empty-icon" aria-hidden="true">
            <svg v-if="icon === 'search'" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8" />
                <line x1="21" y1="21" x2="16.65" y2="16.65" />
            </svg>
            <svg v-else-if="icon === 'users'" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                <circle cx="9" cy="7" r="4" />
                <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                <path d="M16 3.13a4 4 0 0 1 0 7.75" />
            </svg>
            <svg v-else-if="icon === 'bell'" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                <path d="M10 21h4" />
            </svg>
            <svg v-else-if="icon === 'receipt'" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z" />
                <path d="M9 15l6-6" />
                <circle cx="9.5" cy="9.5" r="0.8" fill="currentColor" />
                <circle cx="14.5" cy="14.5" r="0.8" fill="currentColor" />
            </svg>
            <svg v-else-if="icon === 'shield'" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                <path d="m9 12 2 2 4-4" />
            </svg>
            <svg v-else width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="22 12 16 12 14 15 10 15 8 12 2 12" />
                <path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z" />
            </svg>
        </div>
        <div class="admin-empty-title">{{ title }}</div>
        <p v-if="description" class="admin-empty-desc">{{ description }}</p>
        <button
            v-if="actionLabel"
            type="button"
            class="btn btn-outline btn-sm"
            style="margin-top: 12px;"
            @click="emit('action')"
        >
            {{ actionLabel }}
        </button>
    </div>
</template>

<style scoped>
.admin-empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 36px 20px;
}

.admin-empty-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: var(--color-neutral-100, #f1f5f9);
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    color: var(--color-neutral-500, #64748b);
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 12px;
}

.admin-empty-title {
    font-size: 14px;
    font-weight: 700;
    color: var(--color-navy, #0b1b33);
}

.admin-empty-desc {
    margin: 4px 0 0;
    max-width: 380px;
    font-size: 12px;
    color: var(--color-neutral-500, #64748b);
    line-height: 1.5;
}
</style>
