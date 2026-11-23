<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    links: { type: Array, required: true },
    from: { type: Number, default: null },
    to: { type: Number, default: null },
    total: { type: Number, default: 0 },
});

function formatLabel(raw) {
    const label = String(raw ?? '');
    if (label.includes('Previous') || label.includes('&laquo;')) return 'Sebelumnya';
    if (label.includes('Next') || label.includes('&raquo;')) return 'Berikutnya';
    return label;
}
</script>

<template>
    <div v-if="links.length > 3" class="admin-pagination-bar">
        <div style="font-size: 12px; color: var(--color-neutral-500);">
            <template v-if="from !== null && to !== null">
                Menampilkan <strong>{{ from }}</strong> sampai <strong>{{ to }}</strong> dari <strong>{{ total }}</strong> data
            </template>
            <template v-else>
                Total <strong>{{ total }}</strong> data
            </template>
        </div>

        <nav class="admin-pagination" aria-label="Navigasi Halaman">
            <template v-for="(link, idx) in links" :key="idx">
                <span
                    v-if="!link.url"
                    class="pagination-num disabled"
                    aria-disabled="true"
                >
                    {{ formatLabel(link.label) }}
                </span>
                <Link
                    v-else
                    :href="link.url"
                    class="pagination-num"
                    :class="{ active: link.active }"
                    :aria-current="link.active ? 'page' : undefined"
                    preserve-scroll
                >
                    {{ formatLabel(link.label) }}
                </Link>
            </template>
        </nav>
    </div>
</template>
