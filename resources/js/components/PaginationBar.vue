<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    paginator: {
        type: Object,
        required: true,
    },
    pageParam: {
        type: String,
        default: 'page',
    },
    perPageParam: {
        type: String,
        default: 'per_page',
    },
});

const page = usePage();

const basePerPageOptions = computed(
    () => page.props.pagination?.perPageOptions ?? [10, 20, 25, 50, 100],
);

const currentPerPage = computed(() => props.paginator.meta?.per_page ?? basePerPageOptions.value[0]);

const perPageOptions = computed(() => {
    const opts = [...basePerPageOptions.value];
    const current = currentPerPage.value;
    if (current && !opts.includes(current)) {
        opts.push(current);
        opts.sort((a, b) => a - b);
    }
    return opts;
});

const rangeLabel = computed(() => {
    const meta = props.paginator.meta;
    if (!meta?.total) return '';
    const from = meta.from ?? 0;
    const to = meta.to ?? 0;
    return `${from}–${to} из ${meta.total}`;
});

const showBar = computed(() => (props.paginator.meta?.total ?? 0) > 0);

const showPageNav = computed(() => (props.paginator.meta?.last_page ?? 1) > 1);

function currentParams() {
    try {
        const u = new URL(page.url, window.location.origin);
        return Object.fromEntries(u.searchParams.entries());
    } catch {
        return {};
    }
}

function navigate(params) {
    const pathname = window.location.pathname;
    router.get(pathname, params, { preserveState: true, preserveScroll: true, replace: true });
}

function go(url) {
    if (!url) return;
    const parsed = new URL(url, window.location.origin);
    const params = Object.fromEntries(parsed.searchParams.entries());
    navigate(params);
}

function changePerPage(value) {
    const params = { ...currentParams(), [props.perPageParam]: String(value) };
    delete params[props.pageParam];
    navigate(params);
}
</script>

<template>
    <div v-if="showBar" class="pagination-bar">
        <div class="pagination-bar__controls">
            <label class="pagination-bar__per-page">
                <span class="pagination-bar__label">Показать по:</span>
                <select
                    class="pagination-bar__select"
                    :value="currentPerPage"
                    @change="changePerPage($event.target.value)"
                >
                    <option v-for="n in perPageOptions" :key="n" :value="n">{{ n }}</option>
                </select>
            </label>
            <span v-if="rangeLabel" class="pagination-bar__range">{{ rangeLabel }}</span>
        </div>
        <nav v-if="showPageNav" class="pagination-nav" aria-label="Pagination Navigation">
            <ul class="pagination">
                <li v-if="paginator.prev">
                    <button type="button" @click="go(paginator.prev)">‹</button>
                </li>
                <li v-for="(l, idx) in paginator.links" :key="idx">
                    <button v-if="l.url" type="button" :class="{ active: l.active }" @click="go(l.url)">
                        {{ l.label }}
                    </button>
                    <span v-else class="pagination-ellipsis">{{ l.label }}</span>
                </li>
                <li v-if="paginator.next">
                    <button type="button" @click="go(paginator.next)">›</button>
                </li>
            </ul>
        </nav>
    </div>
</template>

<style scoped>
.pagination-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-top: 0.75rem;
}
.pagination-bar__controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
}
.pagination-bar__per-page {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.875rem;
    color: #4a5568;
}
.pagination-bar__select {
    padding: 0.35rem 0.5rem;
    border: 1px solid #cbd5e0;
    border-radius: 6px;
    background: #fff;
    font-size: 0.875rem;
    color: #2d3748;
}
.pagination-bar__range {
    font-size: 0.875rem;
    color: #718096;
}
.pagination-nav {
    margin: 0;
}
.pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    list-style: none;
    margin: 0;
    padding: 0;
    gap: 0;
}
.pagination li {
    margin: 0;
}
.pagination button,
.pagination span.pagination-ellipsis {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.25rem;
    padding: 0.4rem 0.65rem;
    margin-left: -1px;
    border: 1px solid #cbd5e0;
    background: #fff;
    color: #2d3748;
    text-decoration: none;
    font-size: 0.875rem;
    line-height: 1.2;
    box-sizing: border-box;
    cursor: pointer;
}
.pagination li:first-child button {
    margin-left: 0;
    border-radius: 6px 0 0 6px;
}
.pagination li:last-child button {
    border-radius: 0 6px 6px 0;
}
.pagination button:hover {
    background: #edf2f7;
    color: #1a202c;
}
.pagination button.active {
    background: #3182ce;
    color: #fff;
    border-color: #2c5282;
    font-weight: 600;
}
</style>
