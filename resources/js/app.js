/**
 * Точка входа SPA: Vue + vue-router, загрузка «страницы» через GET /api/spa/bootstrap и Pages/*.vue.
 * setSpaRouter(inertiaShim) — совместимость с кодом, рассчитанным на Inertia (visit, usePage).
 */
import './bootstrap';
import axios from 'axios';
import { createApp, h, provide, ref } from 'vue';
import { createRouter, createWebHistory, RouterView } from 'vue-router';
import { dispatchSpaFlash, setSpaRouter } from '@/spa/inertiaShim';

axios.defaults.withCredentials = true;
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.headers.common['Accept'] = 'application/json';

async function ensureCsrf() {
    await axios.get('/sanctum/csrf-cookie');
}

function xsrfHeader() {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    if (!m) return {};
    return { 'X-XSRF-TOKEN': decodeURIComponent(m[1]) };
}

const pageRef = ref(null);

const Shell = {
    name: 'SpaShell',
    setup() {
        return () => {
            if (!pageRef.value) {
                return h('div', { class: 'container', style: 'padding:2rem' }, 'Загрузка…');
            }
            const glob = import.meta.glob('./Pages/**/*.vue', { eager: true });
            const mod = glob[`./Pages/${pageRef.value.component}.vue`];
            if (!mod?.default) {
                return h('div', { class: 'container' }, `Компонент не найден: ${pageRef.value.component}`);
            }
            return h(mod.default, pageRef.value.props);
        };
    },
};

const router = createRouter({
    history: createWebHistory(),
    routes: [{ path: '/:pathMatch(.*)*', name: 'spa', component: Shell }],
});

function paramsForBootstrap(fullPath) {
    const u = new URL(fullPath && fullPath !== '' ? fullPath : '/', window.location.origin);
    const pathname = u.pathname || '/';
    const params = { path: pathname };
    u.searchParams.forEach((value, key) => {
        params[key] = value;
    });
    return params;
}

async function fetchBootstrapPayload(fullPath) {
    const { data } = await axios.get('/api/spa/bootstrap', {
        params: paramsForBootstrap(fullPath),
        headers: xsrfHeader(),
    });
    return data;
}

async function loadPage(fullPath) {
    const data = await fetchBootstrapPayload(fullPath);
    if (data.redirect) {
        const u = new URL(data.redirect, window.location.origin);
        const nextLoc = u.pathname + u.search + u.hash;
        await router.replace(nextLoc);
        await loadPage(router.currentRoute.value.fullPath);

        return;
    }
    pageRef.value = data;
    dispatchSpaFlash(data?.flash ?? data?.props?.flash);
}

setSpaRouter(router, loadPage);

router.beforeEach(async (to, from, next) => {
    await ensureCsrf();
    pageRef.value = null;
    await loadPage(to.fullPath);
    next();
});

createApp({
    setup() {
        provide('spaPage', pageRef);
        return () => h(RouterView);
    },
})
    .use(router)
    .mount('#app');
