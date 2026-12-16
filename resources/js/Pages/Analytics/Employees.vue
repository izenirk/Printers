<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import AnalyticsSubnav from '@/components/AnalyticsSubnav.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { useQueryFilters } from '@/composables/useQueryFilters';
import { formatDateDMY } from '@/lib/formatDate';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { r } from '@/routes';

const FILTER_DEFAULTS = {
    date_from: '',
    date_to: '',
    user_id: '',
    q: '',
    sort: 'completed_count',
    dir: 'desc',
};

const props = defineProps({
    rows: Object,
    summary: Object,
    users: Array,
    filters: Object,
    dateFrom: String,
    dateTo: String,
});

const { filters, apply, toQueryString } = useQueryFilters(props, FILTER_DEFAULTS);

const tableRows = computed(() => props.rows?.data ?? []);

const userOptions = computed(() => props.users ?? []);

const activePeriodLabel = computed(() => {
    const from = filters.date_from || props.dateFrom;
    const to = filters.date_to || props.dateTo;
    if (from && to) {
        return `${formatDateDMY(from)} — ${formatDateDMY(to)}`;
    }
    if (from) {
        return `с ${formatDateDMY(from)}`;
    }
    if (to) {
        return `по ${formatDateDMY(to)}`;
    }
    return '—';
});

function toYmd(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function applyFilters() {
    apply(r.analytics.employees);
}

function applyPreset(days) {
    const to = new Date();
    const from = new Date();
    from.setDate(from.getDate() - days);
    filters.date_from = toYmd(from);
    filters.date_to = toYmd(to);
    applyFilters();
}

function sortUrl(column) {
    const cur = filters.sort || FILTER_DEFAULTS.sort;
    const curDir = filters.dir === 'asc' ? 'asc' : 'desc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    return `${r.analytics.employees}?${toQueryString({ sort: column, dir: nextDir })}`;
}

function sortIcon(column) {
    if (filters.sort !== column) {
        return '';
    }
    return filters.dir === 'desc' ? ' ↓' : ' ↑';
}
</script>

<template>
    <AppLayout title="Аналитика — сотрудники">
        <div class="card">
            <h2>Статистика по сотрудникам</h2>
            <p><Link :href="r.analytics.index">← Сводка аналитики</Link></p>
            <AnalyticsSubnav active="employees" />

            <section class="period-panel" aria-label="Фильтры">
                <form class="filters period-filters" @submit.prevent="applyFilters">
                    <div class="form-group">
                        <label for="emp-date-from">Дата с</label>
                        <DateInput id="emp-date-from" v-model="filters.date_from" name="date_from" />
                    </div>
                    <div class="form-group">
                        <label for="emp-date-to">Дата по</label>
                        <DateInput id="emp-date-to" v-model="filters.date_to" name="date_to" />
                    </div>
                    <div class="form-group">
                        <label>Сотрудник</label>
                        <SearchableSelect
                            v-model="filters.user_id"
                            :options="userOptions"
                            search-placeholder="ФИО или логин…"
                        />
                    </div>
                    <div class="form-group">
                        <label for="emp-q">Поиск</label>
                        <input
                            id="emp-q"
                            v-model="filters.q"
                            type="text"
                            name="q"
                            placeholder="ФИО или логин"
                            maxlength="255"
                        />
                    </div>
                    <div class="form-group period-actions">
                        <button type="submit" class="btn btn-primary">Показать</button>
                        <Link :href="r.analytics.employees" class="btn btn-secondary">Сбросить</Link>
                    </div>
                </form>
                <div class="period-presets">
                    <span class="period-presets-label">Быстрый выбор:</span>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applyPreset(7)">7 дней</button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applyPreset(30)">30 дней</button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applyPreset(90)">90 дней</button>
                </div>
            </section>

            <table v-if="tableRows.length" class="metrics-table">
                <thead>
                    <tr>
                        <th>
                            <Link :href="sortUrl('name')" class="sort-link">Сотрудник{{ sortIcon('name') }}</Link>
                        </th>
                        <th>
                            <Link :href="sortUrl('completed_count')" class="sort-link"
                                >Выполнено{{ sortIcon('completed_count') }}</Link
                            >
                        </th>
                        <th>
                            <Link :href="sortUrl('avg_seconds')" class="sort-link"
                                >Среднее время{{ sortIcon('avg_seconds') }}</Link
                            >
                        </th>
                        <th>
                            <Link :href="sortUrl('returned_count')" class="sort-link"
                                >Возвращено в работу{{ sortIcon('returned_count') }}</Link
                            >
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in tableRows" :key="row.user_id">
                        <td>
                            <strong>{{ row.name }}</strong>
                            <span class="text-muted" style="display: block; font-size: 0.875rem">{{ row.login }}</span>
                        </td>
                        <td>{{ row.completed_count }}</td>
                        <td>{{ row.avg_duration_label }}</td>
                        <td>{{ row.returned_count }}</td>
                    </tr>
                </tbody>
                <tfoot v-if="summary && tableRows.length">
                    <tr>
                        <th>Итого</th>
                        <th>{{ summary.completed_count }}</th>
                        <th>{{ summary.avg_duration_label }}</th>
                        <th>{{ summary.returned_count }}</th>
                    </tr>
                </tfoot>
            </table>
            <p v-else class="text-muted">Нет данных за период {{ activePeriodLabel }}.</p>

            <PaginationBar v-if="rows" :paginator="rows" />
        </div>
    </AppLayout>
</template>

<style scoped>
.sort-link {
    color: inherit;
    text-decoration: none;
}

.sort-link:hover {
    text-decoration: underline;
}
</style>
