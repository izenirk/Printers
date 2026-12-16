<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import AnalyticsSubnav from '@/components/AnalyticsSubnav.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { useQueryFilters } from '@/composables/useQueryFilters';
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { r } from '@/routes';

const FILTER_DEFAULTS = {
    history_date_from: '',
    history_date_to: '',
    forecast_months: 1,
    supply_id: '',
    type_id: '',
    device_id: '',
    cabinet_id: '',
    q: '',
    sort: 'projected_balance',
    dir: 'asc',
};

const props = defineProps({
    filters: Object,
    summary: Object,
    table: Object,
    supplies: Array,
    supplyTypes: Array,
    devices: Array,
    cabinets: Array,
});

const { filters, apply, toQueryString } = useQueryFilters(props, FILTER_DEFAULTS);

const typeOptions = computed(() =>
    (props.supplyTypes ?? []).map((type) => ({
        id: type.id,
        label: type.name,
    })),
);

function applyFilters() {
    apply(r.analytics.availability);
}

function sortUrl(column) {
    const cur = filters.sort || FILTER_DEFAULTS.sort;
    const curDir = filters.dir === 'desc' ? 'desc' : 'asc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    return `${r.analytics.availability}?${toQueryString({ sort: column, dir: nextDir })}`;
}

function sortIcon(column) {
    if (filters.sort !== column) return '';
    return filters.dir === 'desc' ? ' ↓' : ' ↑';
}

function riskLabel(level) {
    if (level === 'critical') return 'Критично';
    if (level === 'warning') return 'Риск';
    return 'Норма';
}

function riskClass(level) {
    if (level === 'critical') return 'risk risk--critical';
    if (level === 'warning') return 'risk risk--warning';
    return 'risk risk--normal';
}

function numberOrDash(value, digits = 2) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return '—';
    }
    return Number(value).toLocaleString('ru-RU', {
        minimumFractionDigits: 0,
        maximumFractionDigits: digits,
    });
}

const DEVICES_PREVIEW_COUNT = 3;
const expandedDeviceRows = ref({});

function toggleDevicesRow(supplyId) {
    expandedDeviceRows.value = {
        ...expandedDeviceRows.value,
        [supplyId]: !expandedDeviceRows.value[supplyId],
    };
}

function isDevicesRowExpanded(supplyId) {
    return !!expandedDeviceRows.value[supplyId];
}

function visibleDevices(row) {
    const devices = row.devices ?? [];
    if (devices.length <= DEVICES_PREVIEW_COUNT || isDevicesRowExpanded(row.supply_id)) {
        return devices;
    }
    return devices.slice(0, DEVICES_PREVIEW_COUNT);
}

function hasMoreDevices(row) {
    return (row.devices?.length ?? 0) > DEVICES_PREVIEW_COUNT;
}

function hiddenDevicesCount(row) {
    return Math.max(0, (row.devices?.length ?? 0) - DEVICES_PREVIEW_COUNT);
}
</script>

<template>
    <AppLayout title="Аналитика — обеспеченность" wide>
        <div class="card">
            <h2>Обеспеченность расходными материалами</h2>
            <p><Link :href="r.analytics.index">← Сводка аналитики</Link></p>
            <AnalyticsSubnav active="availability" />

            <form class="filters" @submit.prevent="applyFilters">
                <div class="form-group">
                    <label>Ретроспектива: дата с</label>
                    <DateInput v-model="filters.history_date_from" />
                </div>
                <div class="form-group">
                    <label>Ретроспектива: дата по</label>
                    <DateInput v-model="filters.history_date_to" />
                </div>
                <div class="form-group">
                    <label>Горизонт прогноза (мес.)</label>
                    <input v-model.number="filters.forecast_months" type="number" min="1" max="24" />
                </div>
                <div class="form-group">
                    <label>Тип расходника</label>
                    <SearchableSelect
                        v-model="filters.type_id"
                        :options="typeOptions"
                        search-placeholder="Тип расходника…"
                    />
                </div>
                <div class="form-group">
                    <label>Расходник</label>
                    <SearchableSelect
                        v-model="filters.supply_id"
                        :options="supplies ?? []"
                        search-placeholder="Модель, № расходника…"
                    />
                </div>
                <div class="form-group">
                    <label>Устройство</label>
                    <SearchableSelect
                        v-model="filters.device_id"
                        :options="devices ?? []"
                        search-placeholder="Инв., IP, модель…"
                    />
                </div>
                <div class="form-group">
                    <label>Кабинет</label>
                    <SearchableSelect
                        v-model="filters.cabinet_id"
                        :options="(cabinets ?? []).map((cab) => ({ id: cab.id, label: cab.name }))"
                        search-placeholder="Номер кабинета…"
                    />
                </div>
                <div class="form-group">
                    <label>Поиск</label>
                    <input
                        v-model="filters.q"
                        type="text"
                        placeholder="Расходник, инв., модель, IP"
                    />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Построить</button>
                    <Link :href="r.analytics.availability" class="btn btn-secondary">Сбросить</Link>
                </div>
            </form>

            <div class="agg-row">
                <div class="agg-pill"><strong>Позиции:</strong> {{ summary.positions_total }}</div>
                <div class="agg-pill"><strong>Критично:</strong> {{ summary.critical_total }}</div>
                <div class="agg-pill"><strong>Риск:</strong> {{ summary.warning_total }}</div>
                <div class="agg-pill"><strong>Норма:</strong> {{ summary.normal_total }}</div>
            </div>

            <p class="hint">
                Расчёт: средний расход/мес = расход за ретроспективу / {{ summary.history_months }} мес.;
                прогноз строится на {{ summary.forecast_months }} мес.
            </p>

            <div class="table-wrap">
                <table class="availability-table">
                    <colgroup>
                        <col class="col-supply" />
                        <col class="col-status" />
                        <col class="col-type" />
                        <col class="col-num" />
                        <col class="col-num" />
                        <col class="col-num" />
                        <col class="col-num" />
                        <col class="col-num" />
                        <col class="col-devices" />
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="col-supply">Расходник</th>
                            <th class="col-status">Статус</th>
                            <th class="col-type"><Link class="sort-link" :href="sortUrl('type')">Тип{{ sortIcon('type') }}</Link></th>
                            <th class="col-num">
                                <Link class="sort-link" :href="sortUrl('current_balance')" title="Текущий остаток">
                                    Остаток{{ sortIcon('current_balance') }}
                                </Link>
                            </th>
                            <th class="col-num">
                                <Link class="sort-link" :href="sortUrl('avg_monthly')" title="Средний расход в месяц">
                                    Ср.&nbsp;расход/мес{{ sortIcon('avg_monthly') }}
                                </Link>
                            </th>
                            <th class="col-num">
                                <Link class="sort-link" :href="sortUrl('forecast_consumption')" title="Прогнозный расход">
                                    Прогноз{{ sortIcon('forecast_consumption') }}
                                </Link>
                            </th>
                            <th class="col-num">
                                <Link class="sort-link" :href="sortUrl('projected_balance')" title="Остаток на горизонте">
                                    На&nbsp;горизонте{{ sortIcon('projected_balance') }}
                                </Link>
                            </th>
                            <th class="col-num">
                                <Link class="sort-link" :href="sortUrl('coverage_months')" title="Обеспеченность, месяцев">
                                    Обесп.,&nbsp;мес.{{ sortIcon('coverage_months') }}
                                </Link>
                            </th>
                            <th class="col-devices">Связанные устройства</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in table?.data ?? []" :key="row.supply_id">
                            <td class="col-supply" :data-label="'Расходник'">{{ row.supply_label }}</td>
                            <td class="col-status" :data-label="'Статус'">
                                <span :class="riskClass(row.risk_level)">{{ riskLabel(row.risk_level) }}</span>
                            </td>
                            <td class="col-type" :data-label="'Тип'">{{ row.supply_type ?? '—' }}</td>
                            <td class="col-num" :data-label="'Текущий остаток'">{{ numberOrDash(row.current_balance, 0) }}</td>
                            <td class="col-num" :data-label="'Средний расход/мес'">{{ numberOrDash(row.avg_monthly, 1) }}</td>
                            <td class="col-num" :data-label="'Прогнозный расход'">{{ numberOrDash(row.forecast_consumption, 1) }}</td>
                            <td class="col-num" :data-label="'Остаток на горизонте'">{{ numberOrDash(row.projected_balance, 1) }}</td>
                            <td class="col-num" :data-label="'Обеспеченность, мес.'">{{ numberOrDash(row.coverage_months, 1) }}</td>
                            <td class="col-devices" :data-label="'Связанные устройства'">
                                <div v-if="row.devices?.length" class="devices-list">
                                    <div v-for="device in visibleDevices(row)" :key="device.id">{{ device.label }}</div>
                                    <button
                                        v-if="hasMoreDevices(row)"
                                        type="button"
                                        class="devices-toggle"
                                        @click="toggleDevicesRow(row.supply_id)"
                                    >
                                        {{
                                            isDevicesRowExpanded(row.supply_id)
                                                ? 'Свернуть'
                                                : `Показать ещё ${hiddenDevicesCount(row)}`
                                        }}
                                    </button>
                                </div>
                                <span v-else>—</span>
                            </td>
                        </tr>
                        <tr v-if="!(table?.data?.length > 0)">
                            <td colspan="9">Нет данных по выбранным условиям.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar v-if="table" :paginator="table" />
        </div>
    </AppLayout>
</template>

<style scoped>
.agg-row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin: 0.75rem 0;
}

.agg-pill {
    padding: 0.45rem 0.8rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f7fafc;
}

.hint {
    color: #4a5568;
    margin: 0.75rem 0 1rem;
}

.table-wrap {
    margin-top: 1rem;
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.availability-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
}

.availability-table th,
.availability-table td {
    padding: 0.6rem 0.65rem;
    border-bottom: 1px solid #edf2f7;
    vertical-align: top;
}

.availability-table .col-supply {
    width: 18%;
    white-space: normal;
    overflow-wrap: anywhere;
    word-break: break-word;
    line-height: 1.35;
}

.availability-table .col-status {
    width: 7%;
    white-space: nowrap;
    vertical-align: middle;
}

.availability-table .col-type {
    width: 8%;
    white-space: nowrap;
}

.availability-table .col-num {
    width: 7%;
    white-space: nowrap;
    text-align: right;
    font-variant-numeric: tabular-nums;
}

.availability-table th.col-num,
.availability-table td.col-num {
    text-align: right;
}

.availability-table th.col-num {
    white-space: normal;
    font-size: 0.78rem;
    line-height: 1.25;
    font-weight: 600;
}

.availability-table .col-devices {
    width: 32%;
    min-width: 0;
}

.devices-list {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
    white-space: normal;
    overflow-wrap: anywhere;
    word-break: break-word;
    font-size: 0.875rem;
    line-height: 1.35;
}

.devices-toggle {
    align-self: flex-start;
    margin-top: 0.15rem;
    border: none;
    background: transparent;
    color: #2b6cb0;
    text-decoration: underline;
    cursor: pointer;
    padding: 0;
    font: inherit;
    font-size: 0.875rem;
}

.risk {
    display: inline-flex;
    border-radius: 999px;
    padding: 0.15rem 0.55rem;
    font-weight: 600;
    font-size: 0.8125rem;
    white-space: nowrap;
}

.risk--critical {
    color: #9b2c2c;
    background: #fed7d7;
}

.risk--warning {
    color: #975a16;
    background: #feebc8;
}

.risk--normal {
    color: #276749;
    background: #c6f6d5;
}

/* Адаптив: на узких экранах показываем таблицу как список "ключ: значение". */
@media (max-width: 900px) {
    .availability-table,
    .availability-table thead,
    .availability-table tbody,
    .availability-table tr,
    .availability-table td {
        display: block;
        width: 100%;
    }

    .availability-table thead {
        display: none;
    }

    .availability-table tbody tr {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 0.75rem;
        margin-bottom: 0.75rem;
        background: #fff;
    }

    .availability-table tbody tr td {
        border-bottom: none;
        padding: 0.35rem 0;
        display: flex;
        justify-content: space-between;
        gap: 0.75rem;
        text-align: right;
    }

    .availability-table tbody tr td[data-label]::before {
        content: attr(data-label);
        font-weight: 650;
        color: #4a5568;
        text-align: left;
        flex: 0 0 55%;
    }

    .devices-list {
        min-width: 0;
    }

    .col-supply,
    .col-status,
    .col-type,
    .col-num,
    .col-devices {
        width: auto;
        max-width: none;
        min-width: 0;
        white-space: normal;
        text-align: right;
    }

    th.col-num {
        font-size: inherit;
    }
}
</style>
