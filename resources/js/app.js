import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';

const pages = import.meta.glob('./pages/**/*.vue', { eager: true });

// Hanya bootstrap Inertia jika root mount Inertia memang ada (halaman Blade seperti /admin/login tetap bersih tanpa error).
const inertiaRoot = document.getElementById('app');
const hasInertiaPage = Boolean(
    inertiaRoot && (inertiaRoot.dataset.page || document.querySelector('script[data-page="app"]'))
);

if (hasInertiaPage) {
    createInertiaApp({
        title: (title) => (title ? `${title} - MOGOKIN` : 'Admin Dashboard - MOGOKIN'),
        resolve: (name) => {
            const page = pages[`./pages/${name}.vue`];
            if (!page) {
                throw new Error(`Halaman Inertia tidak ditemukan: ./pages/${name}.vue`);
            }
            return page;
        },
        setup({ el, App, props, plugin }) {
            createApp({ render: () => h(App, props) })
                .use(plugin)
                .mount(el);
        },
        progress: {
            color: '#E11D2E',
            showSpinner: false,
        },
    });
}
