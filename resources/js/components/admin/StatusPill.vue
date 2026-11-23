<script setup>
const props = defineProps({
    label: { type: String, required: true },
    variant: {
        type: String,
        default: 'neutral',
        validator: (v) => ['success', 'emerald', 'warning', 'danger', 'info', 'neutral'].includes(v),
    },
    dot: { type: Boolean, default: false },
});
</script>

<template>
    <span class="badge" :class="`badge-${variant}`">
        <span v-if="dot" class="badge-dot" aria-hidden="true" />
        <span>{{ label }}</span>
    </span>
</template>
