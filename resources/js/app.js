import './bootstrap';
import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

// 1. Importar fuentes (Opcional, pero recomendado para que se vea bien)
import 'vfonts/Lato.css';      // Fuente general
import 'vfonts/FiraCode.css'; // Fuente monoespaciada (útil para IDs o código)

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#1a6bb0',
    },
});

// Mantiene el token CSRF de axios sincronizado tras cada navegación Inertia
// (por ejemplo, después de iniciar sesión se regenera el token).
router.on('success', (event) => {
    const token = event.detail?.page?.props?.csrf_token;
    if (token && window.axios) {
        window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) {
            meta.setAttribute('content', token);
        }
    }
});
