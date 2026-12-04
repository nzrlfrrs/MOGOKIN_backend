import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';

const pages = import.meta.glob('./pages/**/*.vue', { eager: true });

// Hanya bootstrap Inertia jika root mount Inertia memang ada (halaman Blade seperti /admin/login tetap bersih tanpa error).
const inertiaRoot = document.getElementById('app');
const hasInertiaPage = Boolean(
    inertiaRoot && (inertiaRoot.dataset.page || document.querySelector('script[data-page="app"]'))
);

if (hasInertiaPage) {
    // Cegah Inertia menampilkan modal HTML mentah ketika sesi admin berakhir / logout dari tab lain.
    router.on('httpException', (event) => {
        const response = event.detail?.response;
        if (!response) return;

        const status = Number(response.status ?? 0);
        const headers = response.headers ?? {};
        const hasSessionExpiredHeader =
            headers['x-mogokin-session-expired'] === '1' ||
            headers['X-Mogokin-Session-Expired'] === '1' ||
            headers['x-mogokin-auth-page'] === 'login' ||
            headers['X-Mogokin-Auth-Page'] === 'login';
        const bodyText = typeof response.data === 'string' ? response.data : '';
        const isLoginHtml =
            bodyText.includes('Masuk ke Portal Internal') ||
            bodyText.includes('/admin/login');

        if (status === 401 || status === 419 || hasSessionExpiredHeader || isLoginHtml) {
            event.preventDefault();
            window.dispatchEvent(
                new CustomEvent('mogokin:session-expired', {
                    detail: {
                        reason: status === 419 ? 'expired' : 'logged_out',
                    },
                })
            );
        }
    });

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
