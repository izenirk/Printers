/**
 * Подмена API Inertia для SPA: те же имена (Link, router, useForm), но навигация через vue-router
 * и перезагрузка данных через /api/spa/bootstrap (см. useSpaPage).
 */
import axios from 'axios';
import { defineComponent, h, onMounted, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { clientToastError } from '@/lib/clientToast';
import { reactive, toRaw } from 'vue';


export { usePage } from './useSpaPage';

function xsrfHeader() {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    if (!m) return {};
    return { 'X-XSRF-TOKEN': decodeURIComponent(m[1]) };
}

/** Laravel ValidationException отдаёт ошибки как массивы строк; для отображения без JSON-подобных скобок — строка. */
function jsonMutationHeaders(isFormData = false) {
    const headers = { Accept: 'application/json', ...xsrfHeader() };
    if (!isFormData) {
        headers['Content-Type'] = 'application/json';
    }
    return headers;
}

function resolveMutationErrorMessage(err) {
    const status = err?.response?.status;
    const data = err?.response?.data;
    if (data?.message && typeof data.message === 'string') {
        return data.message;
    }
    if (status === 403) {
        return 'Недостаточно прав для выполнения операции.';
    }
    if (status === 419) {
        return 'Сессия истекла. Обновите страницу и повторите попытку.';
    }
    if (status === 401) {
        return 'Требуется вход в систему.';
    }
    if (status >= 500) {
        return 'Ошибка сервера. Попробуйте позже.';
    }
    return 'Не удалось выполнить запрос.';
}

function flattenValidationBag(bag) {
    if (!bag || typeof bag !== 'object') return {};
    const out = {};
    for (const [k, v] of Object.entries(bag)) {
        if (Array.isArray(v)) {
            out[k] = v
                .map((x) => (x != null ? String(x).trim() : ''))
                .filter(Boolean)
                .join(' ');
        } else if (v != null && v !== '') {
            out[k] = String(v);
        }
    }
    return out;
}

let routerSingleton = null;
/** Перезагрузка JSON-страницы без смены маршрута (Vue Router не вызывает guards при push на тот же URL). */
let reloadBootstrap = null;

function spaLocationKey(fullPath) {
    const u = new URL(fullPath && fullPath !== '' ? fullPath : '/', window.location.origin);
    let p = u.pathname || '/';
    if (p.length > 1 && p.endsWith('/')) {
        p = p.slice(0, -1);
    }
    return p + (u.search || '');
}

function normalizePathname(pathname) {
    let p = pathname || '/';
    if (p.length > 1 && p.endsWith('/')) {
        p = p.slice(0, -1);
    }
    return p;
}

export function dispatchSpaFlash(flash) {
    if (!flash || typeof flash !== 'object') {
        return;
    }
    const hasMessage = ['success', 'error', 'dashboard_script_status', 'dashboard_script_error', 'analytics_script_status', 'analytics_script_error'].some(
        (k) => flash[k] != null && String(flash[k]).trim() !== '',
    );
    if (!hasMessage) {
        return;
    }
    document.dispatchEvent(new CustomEvent('inertia:flash', { detail: { flash } }));
}

function afterRedirectFromMutation(redirectUrl, onSuccess, payload) {
    const u = new URL(redirectUrl, window.location.origin);
    const current = routerSingleton?.currentRoute.value.fullPath ?? '/';
    const currentUrl = new URL(current, window.location.origin);

    // Редирект на тот же путь без query (например devices.index) — сохраняем фильтры текущей страницы.
    if (
        !u.search &&
        currentUrl.search &&
        normalizePathname(u.pathname) === normalizePathname(currentUrl.pathname)
    ) {
        u.search = currentUrl.search;
    }

    const target = (u.pathname || '/') + (u.search || '');
    const finish = () => {
        dispatchSpaFlash(payload?.flash);
        onSuccess?.(payload);
    };
    if (spaLocationKey(target) === spaLocationKey(current)) {
        return Promise.resolve(reloadBootstrap?.(target)).then(finish);
    }
    return routerSingleton?.push(target).then(finish);
}

const VISIT_OPTION_KEYS = new Set([
    'preserveScroll',
    'preserveState',
    'only',
    'except',
    'replace',
    'onFinish',
    'onSuccess',
    'onError',
    'onCancel',
    'onBefore',
    'onProgress',
    'data',
]);

/** Склеивает query из пути url и объекта data (data перезаписывает совпадающие ключи). */
function mergeQueryIntoPath(raw, data) {
    const s = String(raw || '/');
    const base = s.split('?')[0].startsWith('/') ? s.split('?')[0] : `/${s.split('?')[0]}`;
    const usp = new URLSearchParams();
    if (s.includes('?')) {
        const qs = s.slice(s.indexOf('?') + 1);
        new URLSearchParams(qs).forEach((v, k) => usp.set(k, v));
    }
    if (data && typeof data === 'object') {
        for (const [k, v] of Object.entries(data)) {
            if (v === undefined || v === null || v === '') {
                continue;
            }
            usp.set(k, String(v));
        }
    }
    const out = usp.toString();
    return out ? `${base}?${out}` : base;
}

export function setSpaRouter(router, reloadFn = null) {
    routerSingleton = router;
    reloadBootstrap = typeof reloadFn === 'function' ? reloadFn : null;
}

export const Link = defineComponent({
    name: 'SpaLink',
    inheritAttrs: false,
    props: {
        href: { type: [String, Object], required: true },
        method: { type: String, default: 'get' },
    },
    setup(props, { slots, attrs }) {
        return () => {
            if (String(props.method).toLowerCase() !== 'get') {
                return h(
                    'button',
                    {
                        type: 'button',
                        ...attrs,
                        onClick: (e) => {
                            e.preventDefault();
                            const u = typeof props.href === 'string' ? props.href : props.href?.url ?? '/';
                            const m = String(props.method).toLowerCase();
                            if (m === 'post') router.post(u, {}, {});
                            else if (m === 'put') router.put(u, {}, {});
                            else if (m === 'delete') router.delete(u, {});
                            else router.visit(u);
                        },
                    },
                    slots.default?.(),
                );
            }
            const to = typeof props.href === 'string' ? props.href : props.href?.url ?? '/';
            return h(
                RouterLink,
                { to, ...attrs },
                {
                    default: () => slots.default?.(),
                },
            );
        };
    },
});

export const Head = defineComponent({
    name: 'SpaHead',
    props: { title: { type: String, default: '' } },
    setup(props, { slots }) {
        const apply = () => {
            const t = props.title || (slots.default ? String(slots.default()[0]?.children ?? '') : '');
            if (t) document.title = t.includes('—') ? t : `${t} — Учёт устройств`;
        };
        onMounted(apply);
        watch(() => props.title, apply);
        return () => null;
    },
});

export const router = {
    /** Повторная загрузка текущей страницы с тем же path/query (bootstrap JSON). */
    reload(opts = {}) {
        const fullPath = routerSingleton?.currentRoute.value.fullPath ?? '/';
        if (typeof reloadBootstrap !== 'function') {
            return Promise.resolve().finally(() => opts.onFinish?.());
        }
        return Promise.resolve(reloadBootstrap(fullPath))
            .then(() => opts.onSuccess?.())
            .finally(() => opts.onFinish?.());
    },
    visit(url, opts = {}) {
        const raw = typeof url === 'string' ? url : url?.url ?? '/';
        let path = raw;
        if (opts.data && typeof opts.data === 'object' && Object.keys(opts.data).length > 0) {
            path = mergeQueryIntoPath(raw, opts.data);
        }
        const nav = opts.replace ? routerSingleton?.replace(path) : routerSingleton?.push(path);
        return Promise.resolve(nav)
            .then(() => opts.onSuccess?.())
            .finally(() => opts.onFinish?.());
    },
    /**
     * Inertia-совместимо: get(url), get(url, data), get(url, data, options).
     */
    get(url, arg2, arg3) {
        if (arg2 === undefined) {
            return this.visit(url, {});
        }
        if (arg3 === undefined) {
            if (arg2 && typeof arg2 === 'object') {
                const keys = Object.keys(arg2);
                const allVisitOpts = keys.length > 0 && keys.every((k) => VISIT_OPTION_KEYS.has(k));
                if (allVisitOpts) {
                    return this.visit(url, arg2);
                }
                return this.visit(url, { data: arg2 });
            }
            return this.visit(url, {});
        }
        return this.visit(url, { ...arg3, data: arg2 });
    },
    post(url, data = {}, opts = {}) {
        const isFormData = typeof FormData !== 'undefined' && data instanceof FormData;
        return axios
            .post(url, data, { headers: jsonMutationHeaders(isFormData) })
            .then((res) => {
                if (res.data?.redirect) {
                    return afterRedirectFromMutation(res.data.redirect, () => opts.onSuccess?.(res.data), res.data);
                }
                dispatchSpaFlash(res.data?.flash);
                opts.onSuccess?.(res.data);
            })
            .catch((err) => {
                if (err.response?.status === 422) {
                    const d = err.response.data ?? {};
                    let bag = d.errors && typeof d.errors === 'object' ? { ...d.errors } : {};
                    if (d.message && typeof d.message === 'string' && Object.keys(bag).length === 0) {
                        bag._message = [d.message];
                    }
                    bag = flattenValidationBag(bag);
                    opts.onError?.(bag);
                } else {
                    const msg = resolveMutationErrorMessage(err);
                    clientToastError(msg);
                    opts.onError?.({ _message: msg });
                }
            })
            .finally(() => opts.onFinish?.());
    },
    put(url, data = {}, opts = {}) {
        return axios
            .put(url, data, { headers: jsonMutationHeaders() })
            .then((res) => {
                if (res.data?.redirect) {
                    return afterRedirectFromMutation(res.data.redirect, () => opts.onSuccess?.(res.data), res.data);
                }
                dispatchSpaFlash(res.data?.flash);
                opts.onSuccess?.(res.data);
            })
            .catch((err) => {
                if (err.response?.status === 422) {
                    const d = err.response.data ?? {};
                    let bag = d.errors && typeof d.errors === 'object' ? { ...d.errors } : {};
                    if (d.message && typeof d.message === 'string' && Object.keys(bag).length === 0) {
                        bag._message = [d.message];
                    }
                    bag = flattenValidationBag(bag);
                    opts.onError?.(bag);
                } else {
                    const msg = resolveMutationErrorMessage(err);
                    clientToastError(msg);
                    opts.onError?.({ _message: msg });
                }
            })
            .finally(() => opts.onFinish?.());
    },
    delete(url, opts = {}) {
        return axios
            .delete(url, { headers: jsonMutationHeaders() })
            .then((res) => {
                if (res.data?.redirect) {
                    return afterRedirectFromMutation(res.data.redirect, () => opts.onSuccess?.(res.data), res.data);
                }
                dispatchSpaFlash(res.data?.flash);
                opts.onSuccess?.(res.data);
            })
            .catch((err) => {
                if (err.response?.status === 422) {
                    const raw = err.response.data?.errors;
                    const bag = flattenValidationBag(raw && typeof raw === 'object' ? { ...raw } : {});
                    opts.onError?.(bag);
                } else {
                    const msg = resolveMutationErrorMessage(err);
                    clientToastError(msg);
                    opts.onError?.({ _message: msg });
                }
            })
            .finally(() => opts.onFinish?.());
    },
};

export function useForm(initial) {
    const snapshot = { ...(initial && typeof initial === 'object' ? initial : {}) };
    let transformFn = null;

    const data = reactive({
        ...snapshot,
        errors: {},
        processing: false,
        clearErrors(field) {
            if (field !== undefined && field !== null && field !== '') {
                delete data.errors[field];
            } else {
                Object.keys(data.errors).forEach((k) => delete data.errors[k]);
            }
        },
        setError(field, message) {
            const flat = Array.isArray(message)
                ? message
                      .map((x) => (x != null ? String(x).trim() : ''))
                      .filter(Boolean)
                      .join(' ')
                : String(message ?? '');
            data.errors[field] = flat;
        },
        reset(...fields) {
            if (fields.length) {
                for (const f of fields) {
                    if (Object.prototype.hasOwnProperty.call(snapshot, f)) {
                        data[f] = snapshot[f];
                    }
                }
            } else {
                for (const k of Object.keys(snapshot)) {
                    data[k] = snapshot[k];
                }
            }
            transformFn = null;
            data.clearErrors();
        },
        transform(fn) {
            if (typeof fn === 'function') {
                transformFn = fn;
            }
            return data;
        },
        post(u, o = {}) {
            return submit('post', u, o);
        },
        put(u, o = {}) {
            return submit('put', u, o);
        },
        delete(u, o = {}) {
            return submit('delete', u, o);
        },
    });

    Object.defineProperty(data, 'hasErrors', {
        enumerable: true,
        configurable: true,
        get() {
            return Object.keys(data.errors).length > 0;
        },
    });

    function submit(method, url, opts) {
        data.processing = true;
        data.clearErrors();
        let payload = {};
        for (const k of Object.keys(snapshot)) {
            payload[k] = toRaw(data[k]);
        }
        if (transformFn) {
            payload = transformFn({ ...payload }) ?? payload;
            transformFn = null;
        }

        const isMultipart =
            method !== 'delete' &&
            Object.values(payload).some(
                (v) =>
                    (typeof File !== 'undefined' && v instanceof File) ||
                    (typeof Blob !== 'undefined' && v instanceof Blob),
            );

        let body = payload;
        if (isMultipart) {
            body = new FormData();
            for (const [k, v] of Object.entries(payload)) {
                if (v !== undefined && v !== null) {
                    body.append(k, v);
                }
            }
        }

        const req =
            method === 'delete'
                ? axios.delete(url, { headers: jsonMutationHeaders() })
                : axios[method](url, body, { headers: jsonMutationHeaders(isMultipart) });
        return req
            .then((res) => {
                if (res.data?.redirect) {
                    return afterRedirectFromMutation(res.data.redirect, () => opts.onSuccess?.(res.data), res.data);
                }
                dispatchSpaFlash(res.data?.flash);
                opts.onSuccess?.(res.data);
            })
            .catch((err) => {
                if (err.response?.status === 422) {
                    const d = err.response.data ?? {};
                    let bag = d.errors && typeof d.errors === 'object' ? { ...d.errors } : {};
                    if (d.message && typeof d.message === 'string' && Object.keys(bag).length === 0) {
                        bag._message = [d.message];
                    }
                    Object.assign(data.errors, flattenValidationBag(bag));
                    opts.onError?.(data.errors);
                } else {
                    const msg = resolveMutationErrorMessage(err);
                    data.setError('_message', msg);
                    clientToastError(msg);
                    opts.onError?.(data.errors);
                }
            })
            .finally(() => {
                data.processing = false;
                opts.onFinish?.();
            });
    }


    return data;
}

export function createInertiaApp() {
    throw new Error('Используйте resources/js/app.js (чистый SPA).');
}
