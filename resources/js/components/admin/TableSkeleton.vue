<script setup>
defineProps({
    rows: { type: Number, default: 5 },
    columns: { type: Number, default: 6 },
    label: { type: String, default: 'Memuat data tabel...' },
});
</script>

<template>
    <tr v-for="rowIndex in rows" :key="`skeleton-row-${rowIndex}`" class="skeleton-row" :aria-label="rowIndex === 1 ? label : undefined">
        <td v-for="colIndex in columns" :key="`skeleton-col-${colIndex}`">
            <div
                class="skeleton-bar"
                :style="{
                    width: colIndex === 1 ? '75%' : colIndex === columns ? '55%' : '65%',
                    marginLeft: colIndex === columns ? 'auto' : '0',
                }"
            />
        </td>
    </tr>
</template>

<style scoped>
.skeleton-row td {
    padding-top: 16px;
    padding-bottom: 16px;
}

.skeleton-bar {
    height: 14px;
    border-radius: 6px;
    background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
    background-size: 200% 100%;
    animation: admin-skeleton-shimmer 1.2s ease-in-out infinite;
}

@keyframes admin-skeleton-shimmer {
    0% {
        background-position: 200% 0;
    }
    100% {
        background-position: -200% 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .skeleton-bar {
        animation: none;
        background: #e2e8f0;
    }
}
</style>
