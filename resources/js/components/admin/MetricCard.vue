<script setup>
import { computed } from 'vue';

const props = defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], required: true },
    subtitle: { type: String, default: '' },
    accent: {
        type: String,
        default: 'navy',
        validator: (v) => ['navy', 'emerald', 'blue', 'amber', 'red'].includes(v),
    },
});

const colorMap = {
    navy: 'var(--color-navy)',
    emerald: '#047857',
    blue: '#1D4ED8',
    amber: '#D97706',
    red: '#B91C1C',
};

const accentColor = computed(() => colorMap[props.accent] ?? colorMap.navy);
</script>

<template>
    <div class="metric-card">
        <div class="metric-label" :style="{ color: accentColor }">{{ label }}</div>
        <div class="metric-value" :style="{ color: accentColor }">{{ value }}</div>
        <div v-if="subtitle" class="metric-subtitle">{{ subtitle }}</div>
    </div>
</template>
