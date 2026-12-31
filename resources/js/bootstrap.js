import axios from 'axios';

window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Si una URL generada por Ziggy apunta al mismo host pero con otro esquema
// (p. ej. http en una página https), se usa ruta relativa para que las cookies
// y el token CSRF viajen como petición same-origin.
window.axios.interceptors.request.use((config) => {
    if (config.url && /^https?:\/\//i.test(config.url)) {
        try {
            const target = new URL(config.url, window.location.href);
            if (target.host === window.location.host) {
                config.url = `${target.pathname}${target.search}${target.hash}`;
            }
        } catch (error) {
            // Se conserva la URL original si no se puede parsear.
        }
    }
    return config;
});

const csrfMeta = () => document.querySelector('meta[name="csrf-token"]');

const syncCsrfToken = (token) => {
    if (!token) return;
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token;
    const meta = csrfMeta();
    if (meta) {
        meta.setAttribute('content', token);
    }
};

syncCsrfToken(csrfMeta()?.getAttribute('content'));

const resolveCsrfTokenUrl = () => {
    try {
        return window.route ? window.route('csrf.token') : '/csrf-token';
    } catch (error) {
        return '/csrf-token';
    }
};

let csrfRefreshPromise = null;

const refreshCsrfToken = () => {
    if (!csrfRefreshPromise) {
        csrfRefreshPromise = window.axios
            .get(resolveCsrfTokenUrl(), {
                params: { _: Date.now() },
                __csrfRefresh: true,
            })
            .then(({ data }) => {
                const token = data?.token;
                syncCsrfToken(token);
                return token;
            })
            .finally(() => {
                csrfRefreshPromise = null;
            });
    }

    return csrfRefreshPromise;
};

// Si el token expiró (419), se renueva y se reintenta una sola vez la petición.
window.axios.interceptors.response.use(
    (response) => response,
    async (error) => {
        const { config, response } = error;

        if (response?.status !== 419 || !config || config.__csrfRetried || config.__csrfRefresh) {
            return Promise.reject(error);
        }

        try {
            const token = await refreshCsrfToken();
            if (!token) {
                return Promise.reject(error);
            }

            config.__csrfRetried = true;
            config.headers = config.headers || {};

            if (typeof config.headers.set === 'function') {
                config.headers.set('X-CSRF-TOKEN', token);
                if (typeof config.headers.delete === 'function') {
                    config.headers.delete('X-XSRF-TOKEN');
                }
            } else {
                config.headers['X-CSRF-TOKEN'] = token;
                delete config.headers['X-XSRF-TOKEN'];
            }

            return window.axios.request(config);
        } catch (refreshError) {
            return Promise.reject(error);
        }
    }
);
