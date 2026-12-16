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

const STATUS_LABELS = {
    new: 'Новая',
    at_work: 'В работе',
    returned_to_work: 'Возвращена в работу',
    completed: 'Выполнена',
};

const FILTER_DEFAULTS = {
    date_from: '',
    date_to: '',
    status: '',
    work_type: '',
    initiator: '',
    q: '',
    sort: 'total_count',
    dir: 'desc',
};

const props = defineProps({
    rows: Object,
    summary: Object,
    initiatorOptions: Array,
    workTypeOptions: Array,
    filters: Object,
    dateFrom: String,
    dateTo: String,
});

const { filters, apply, toQueryString, toParams } = useQueryFilters(props, FILTER_DEFAULTS);

const tableRows = computed(() => props.rows?.data ?? []);

const statusOptions = computed(() =>
    Object.entries(STATUS_LABELS).map(([id, label]) => ({ id, label })),
);

const workTypeSelectOptions = computed(() =>
    (props.workTypeOptions ?? []).map((opt) => ({
        id: opt.value,
        label: opt.label,
    })),
);

const initiatorSelectOptions = computed(() =>
    (props.initiatorOptions ?? []).map((opt) => ({
        id: opt.value,
        label: opt.label,
    })),
);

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
    apply(r.analytics.applications);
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
    return `${r.analytics.applications}?${toQueryString({ sort: column, dir: nextDir })}`;
}

function sortIcon(column) {
    if (filters.sort !== column) {
        return '';
    }
    return filters.dir === 'desc' ? ' ↓' : ' ↑';
}

function buildExportQuery(extra = {}) {
    const p = { ...extra };
    Object.entries(toParams()).forEach(([k, v]) => {
        if (v !== undefined && v !== null && String(v) !== '') {
            p[k] = String(v);
        }
    });
    return p;
}

const exportPdfUrl = computed(
    () => `${r.analytics.applicationsExport}?${new URLSearchParams(buildExportQuery({ format: 'pdf' })).toString()}`,
);
</script>

<template>
    <AppLayout title="Аналитика — заявки">
        <div class="card">
            <h2>Заявки по инициаторам</h2>
            <p><Link :href="r.analytics.index">← Сводка аналитики</Link></p>
            <AnalyticsSubnav active="applications" />

            <section class="period-panel" aria-label="Фильтры">
                <form class="filters period-filters" @submit.prevent="applyFilters">
                    <div class="form-group">
                        <label for="app-date-from">Дата с</label>
                        <DateInput id="app-date-from" v-model="filters.date_from" name="date_from" />
                    </div>
                    <div class="form-group">
                        <label for="app-date-to">Дата по</label>
                        <DateInput id="app-date-to" v-model="filters.date_to" name="date_to" />
                    </div>
                    <div class="form-group">
                        <label>Статус</label>
                        <SearchableSelect
                            v-model="filters.status"
                            :options="statusOptions"
                            search-placeholder="Статус заявки…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Тип работ</label>
                        <SearchableSelect
                            v-model="filters.work_type"
                            :options="workTypeSelectOptions"
                            search-placeholder="Тип работ…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Инициатор</label>
                        <SearchableSelect
                            v-model="filters.initiator"
                            :options="initiatorSelectOptions"
                            search-placeholder="ФИО инициатора…"
                        />
                    </div>
                    <div class="form-group">
                        <label for="app-q">Поиск</label>
                        <input
                            id="app-q"
                            v-model="filters.q"
                            type="text"
                            name="q"
                            placeholder="ФИО инициатора"
                            maxlength="255"
                        />
                    </div>
                    <div class="form-group period-actions">
                        <button type="submit" class="btn btn-primary">Показать</button>
                        <Link :href="r.analytics.applications" class="btn btn-secondary">Сбросить</Link>
                    </div>
                </form>
                <div class="period-presets">
                    <span class="period-presets-label">Быстрый выбор:</span>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applyPreset(7)">7 дней</button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applyPreset(30)">30 дней</button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applyPreset(90)">90 дней</button>
                </div>
            </section>

            <p class="analytics-applications-export">
                <a :href="exportPdfUrl" class="btn btn-primary">Скачать PDF</a>
            </p>

            <div v-if="summary" class="stat-grid">
                <div class="stat-card">
                    <div class="stat-label">Всего заявок</div>
                    <div class="stat-val">{{ summary.total_applications }}</div>
                    <div class="stat-sub">{{ activePeriodLabel }}</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Инициаторов</div>
                    <div class="stat-val">{{ summary.unique_initiators }}</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Среднее в день</div>
                    <div class="stat-val">{{ summary.avg_per_day }}</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">По типам работ</div>
                    <div class="stat-sub">
                        Печать: {{ summary.print_count }} · Обслуживание: {{ summary.service_count }} · Прочее:
                        {{ summary.other_count }}
                    </div>
                </div>
            </div>

            <table v-if="tableRows.length" class="metrics-table">
                <thead>
                    <tr>
                        <th>
                            <Link :href="sortUrl('name')" class="sort-link">Инициатор{{ sortIcon('name') }}</Link>
                        </th>
                        <th>
                            <Link :href="sortUrl('total_count')" class="sort-link"
                                >Всего заявок{{ sortIcon('total_count') }}</Link
                            >
                        </th>
                        <th>
                            <Link :href="sortUrl('print_count')" class="sort-link"
                                >Печать{{ sortIcon('print_count') }}</Link
                            >
                        </th>
                        <th>
                            <Link :href="sortUrl('service_count')" class="sort-link"
                                >Обслуживание{{ sortIcon('service_count') }}</Link
                            >
                        </th>
                        <th>
                            <Link :href="sortUrl('other_count')" class="sort-link">Прочее{{ sortIcon('other_count') }}</Link>
                        </th>
                        <th>
                            <Link :href="sortUrl('requests_per_week')" class="sort-link"
                                >Заявок/нед{{ sortIcon('requests_per_week') }}</Link
                            >
                        </th>
                        <th>
                            <Link :href="sortUrl('last_date')" class="sort-link"
                                >Последняя{{ sortIcon('last_date') }}</Link
                            >
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in tableRows" :key="row.initiator">
                        <td><strong>{{ row.initiator }}</strong></td>
                        <td>{{ row.total_count }}</td>
                        <td>{{ row.print_count }}</td>
                        <td>{{ row.service_count }}</td>
                        <td>{{ row.other_count }}</td>
                        <td>{{ row.requests_per_week }}</td>
                        <td>{{ row.last_date_label }}</td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="text-muted">Нет данных за период {{ activePeriodLabel }}.</p>

            <PaginationBar v-if="rows" :paginator="rows" />
        </div>
    </AppLayout>
</template>

<style scoped>
.analytics-applications-export {
    margin: 0 0 1rem;
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 1rem;
    margin: 0 0 1.5rem;
}

.stat-card {
    margin: 0;
    padding: 1rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
}

.stat-label {
    font-size: 0.8125rem;
    color: #4a5568;
    margin-bottom: 0.35rem;
}

.stat-val {
    font-size: 1.5rem;
    font-weight: 700;
    color: #1a202c;
}

.stat-sub {
    font-size: 0.8125rem;
    color: #718096;
    margin-top: 0.25rem;
}

.sort-link {
    color: inherit;
    text-decoration: none;
}

.sort-link:hover {
    text-decoration: underline;
}
</style>
