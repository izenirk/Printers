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

const OP_LABELS = {
    keeping: 'Закупили',
    at_work: 'Выписан со склада',
    written_off: 'Списан',
    disposed_of: 'Утилизирован',
};

const FILTER_DEFAULTS = {
    date_from: '',
    date_to: '',
    supply: '',
    operation: '',
};

const props = defineProps({
    operations: Object,
    aggregates: Object,
    supplies: Array,
    filters: Object,
});

const { filters, apply, toParams } = useQueryFilters(props, FILTER_DEFAULTS);

const supplyOptions = computed(() =>
    (props.supplies ?? []).map((supply) => ({
        id: supply.id,
        label: `#${supply.id} — ${supply.hardware_model?.name ?? '—'}`,
    })),
);

const operationOptions = computed(() =>
    Object.entries(OP_LABELS).map(([id, label]) => ({ id, label })),
);

function applyFilters() {
    apply(r.analytics.supplies);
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
    () => `${r.analytics.suppliesExport}?${new URLSearchParams(buildExportQuery({ format: 'pdf' })).toString()}`,
);

function deviceLabelFromOp(op) {
    const d = op?.application?.device;
    if (!d) {
        return '—';
    }
    const cabinet = d.cabinet?.name || '—';
    const model = d.hardware_model?.name ?? '—';
    const ip = d.ip || '—';
    return `инв. ${d.inv}, ${model} (${ip}) — ${cabinet}`;
}

function operationApplicationLabel(op) {
    const externalId = op?.application?.external_id;
    if (externalId !== null && externalId !== undefined && String(externalId).trim() !== '') {
        return `Заявка №${String(externalId).trim()}`;
    }
    const localId = Number(op?.id_application);
    if (Number.isInteger(localId) && localId > 0) {
        return `Заявка #${localId}`;
    }
    return '';
}

function reasonText(op) {
    const reason = String(op?.write_off_reason ?? '').trim();
    const appRef = operationApplicationLabel(op);
    if (reason && appRef) {
        return { main: reason, sub: appRef };
    }
    if (reason) {
        return { main: reason, sub: '' };
    }
    if (appRef) {
        return { main: appRef, sub: '' };
    }
    return { main: '—', sub: '' };
}

function dateAndOperation(op) {
    const date = formatDateDMY(op.created_at);
    const opLabel = OP_LABELS[op.operation] ?? op.operation;
    return { date, opLabel };
}
</script>

<template>
    <AppLayout title="Аналитика — расходники">
        <div class="card">
            <h2>Расход расходных материалов</h2>
            <p><Link :href="r.analytics.index">← Сводка аналитики</Link></p>
            <AnalyticsSubnav active="supplies" />
            <form class="filters" @submit.prevent="applyFilters">
                <div class="form-group">
                    <label>Дата с</label>
                    <DateInput v-model="filters.date_from" name="date_from" />
                </div>
                <div class="form-group">
                    <label>Дата по</label>
                    <DateInput v-model="filters.date_to" name="date_to" />
                </div>
                <div class="form-group">
                    <label>Расходник</label>
                    <SearchableSelect
                        v-model="filters.supply"
                        :options="supplyOptions"
                        search-placeholder="Модель, № расходника…"
                    />
                </div>
                <div class="form-group">
                    <label>Тип операции</label>
                    <SearchableSelect
                        v-model="filters.operation"
                        :options="operationOptions"
                        search-placeholder="Тип операции…"
                    />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Показать</button>
                    <Link :href="r.analytics.supplies" class="btn btn-secondary">Сбросить</Link>
                </div>
            </form>
            <p class="analytics-supplies-export">
                <a :href="exportPdfUrl" class="btn btn-primary">Скачать PDF</a>
            </p>
            <div class="agg-row">
                <div v-for="(qty, op) in aggregates" :key="op" class="agg-pill">
                    <strong>{{ OP_LABELS[op] ?? op }}</strong>: <span>{{ qty }} шт.</span>
                </div>
            </div>
            <div class="analytics-supplies-table-wrap">
            <table class="analytics-supplies-table">
                <thead>
                    <tr>
                        <th>Расходник</th>
                        <th>Дата, проведённая операция</th>
                        <th>Устройство</th>
                        <th>Причина</th>
                        <th>Количество</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="op in operations.data" :key="op.id">
                        <td>{{ op.supply?.hardware_model?.name ?? '—' }} (#{{ op.id_supply }})</td>
                        <td class="cell-date-op">
                            <span class="cell-date">{{ dateAndOperation(op).date }}</span>
                            <span class="cell-op text-muted">{{ dateAndOperation(op).opLabel }}</span>
                        </td>
                        <td>{{ deviceLabelFromOp(op) }}</td>
                        <td class="cell-reason">
                            <span>{{ reasonText(op).main }}</span>
                            <span v-if="reasonText(op).sub" class="text-muted cell-reason-sub">{{ reasonText(op).sub }}</span>
                        </td>
                        <td>{{ op.quantity }}</td>
                    </tr>
                    <tr v-if="!operations.data.length">
                        <td colspan="5">Нет операций по выбранным условиям.</td>
                    </tr>
                </tbody>
            </table>
            </div>
            <PaginationBar :paginator="operations" />
        </div>
    </AppLayout>
</template>

<style scoped>
.analytics-supplies-export {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    margin: 0.75rem 0 1rem;
}
.agg-row {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    margin: 1rem 0;
}
.agg-pill {
    padding: 0.5rem 1rem;
    background: #f7fafc;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
}
.analytics-supplies-table-wrap {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
.analytics-supplies-table th,
.analytics-supplies-table td {
    vertical-align: top;
}
.analytics-supplies-table td:first-child {
    min-width: 12rem;
    word-break: break-word;
}
.cell-date-op .cell-date,
.cell-date-op .cell-op,
.cell-reason > span {
    display: block;
}
.cell-date-op .cell-op {
    margin-top: 0.15rem;
}
.cell-date {
    font-weight: 500;
}
.cell-op {
    font-size: 0.875rem;
}
.cell-reason-sub {
    margin-top: 0.2rem;
    font-size: 0.875rem;
}
</style>
