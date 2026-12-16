import { reactive, watch } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * Фильтры списков через GET: полный набор ключей, синхронизация с props.filters, запрос router.get.
 */
export function useQueryFilters(props, defaults) {
    const filters = reactive({ ...defaults });

    function pullFromProps() {
        const src = props.filters && typeof props.filters === 'object' ? props.filters : {};
        for (const key of Object.keys(defaults)) {
            const v = src[key];
            filters[key] = v === undefined || v === null ? defaults[key] : v;
        }
    }

    pullFromProps();
    watch(() => props.filters, pullFromProps, { deep: true });

    function toParams(overrides = {}) {
        const data = {};
        for (const key of Object.keys(defaults)) {
            let v = Object.prototype.hasOwnProperty.call(overrides, key) ? overrides[key] : filters[key];
            if (v === undefined || v === null) {
                v = defaults[key];
            }
            data[key] = v;
        }
        return data;
    }

    function apply(url, options = {}) {
        const params = {};
        for (const [k, v] of Object.entries(toParams())) {
            params[k] = typeof v === 'number' ? v : String(v);
        }
        router.get(url, params, {
            preserveState: true,
            replace: true,
            preserveScroll: true,
            ...options,
        });
    }

    function toQueryString(overrides = {}) {
        const data = toParams(overrides);
        const pairs = {};
        for (const [k, v] of Object.entries(data)) {
            pairs[k] = v === undefined || v === null ? '' : String(v);
        }
        return new URLSearchParams(pairs).toString();
    }

    return { filters, apply, toParams, toQueryString };
}
