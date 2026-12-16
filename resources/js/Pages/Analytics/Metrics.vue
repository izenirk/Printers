<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import AnalyticsSubnav from '@/components/AnalyticsSubnav.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { useQueryFilters } from '@/composables/useQueryFilters';
import { formatDateDMY } from '@/lib/formatDate';
import { Link } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { r } from '@/routes';

const FILTER_DEFAULTS = {
    date_from: '',
    date_to: '',
    cabinet_id: '',
    device_id: '',
};

const props = defineProps({
    pagesByDevice: Array,
    cartridgeTotals: Object,
    cartridgeBySupply: Array,
    devices: Array,
    cabinets: Array,
    filters: Object,
    dateFrom: String,
    dateTo: String,
});

const { filters, apply } = useQueryFilters(props, FILTER_DEFAULTS);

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

const filteredDevices = computed(() => {
    const list = props.devices || [];
    const cabinetId = filters.cabinet_id;
    if (!cabinetId) {
        return list;
    }
    return list.filter((d) => String(d.cabinet?.id ?? d.id_cabinet ?? '') === String(cabinetId));
});

const cabinetOptions = computed(() =>
    (props.cabinets ?? []).map((cabinet) => ({
        id: cabinet.id,
        label: cabinet.name,
    })),
);

const deviceOptions = computed(() =>
    filteredDevices.value.map((device) => ({
        id: device.id,
        label: deviceLabel(device),
    })),
);

watch(
    () => filters.cabinet_id,
    () => {
        if (!filters.device_id) {
            return;
        }
        const stillVisible = filteredDevices.value.some((d) => String(d.id) === String(filters.device_id));
        if (!stillVisible) {
            filters.device_id = '';
        }
    },
);

function toYmd(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function applyFilters() {
    apply(r.analytics.metrics);
}

function applyPreset(days) {
    const to = new Date();
    const from = new Date();
    from.setDate(from.getDate() - days);
    filters.date_from = toYmd(from);
    filters.date_to = toYmd(to);
    applyFilters();
}

function deviceLabel(d) {
    return `инв. ${d.inv}, ${d.hardware_model?.name ?? '—'} (${d.ip})`;
}

function formatPages(value) {
    const n = value ?? null;
    if (n === null || n === '' || Number.isNaN(Number(n))) {
        return '—';
    }
    return Number(n).toLocaleString('ru-RU');
}
</script>

<template>
    <AppLayout title="Аналитика — сводные показатели">
        <div class="card">
            <h2>Аналитика за период</h2>
            <p><Link :href="r.analytics.index">← Сводка аналитики</Link></p>
            <AnalyticsSubnav active="metrics" />

            <section class="period-panel" aria-label="Фильтры">
                <form class="filters period-filters" @submit.prevent="applyFilters">
                    <div class="form-group">
                        <label for="metrics-date-from">Дата с</label>
                        <DateInput id="metrics-date-from" v-model="filters.date_from" name="date_from" required />
                    </div>
                    <div class="form-group">
                        <label for="metrics-date-to">Дата по</label>
                        <DateInput id="metrics-date-to" v-model="filters.date_to" name="date_to" required />
                    </div>
                    <div class="form-group">
                        <label>Кабинет</label>
                        <SearchableSelect
                            v-model="filters.cabinet_id"
                            :options="cabinetOptions"
                            search-placeholder="Номер кабинета…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Устройство</label>
                        <SearchableSelect
                            v-model="filters.device_id"
                            :options="deviceOptions"
                            search-placeholder="Инв., IP, модель…"
                        />
                    </div>
                    <div class="form-group period-actions">
                        <button type="submit" class="btn btn-primary">Показать</button>
                        <Link :href="r.analytics.metrics" class="btn btn-secondary">Сбросить</Link>
                    </div>
                </form>
                <div class="period-presets">
                    <span class="period-presets-label">Быстрый выбор:</span>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applyPreset(7)">7 дней</button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applyPreset(30)">30 дней</button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applyPreset(90)">90 дней</button>
                </div>
            </section>

            <p class="hint">
                По умолчанию — последние 30 дней. Напечатанные страницы считаются как разница SNMP-счётчика между первым и
                последним снимком с данными о страницах в выбранном периоде.
            </p>

            <h3 class="section-title">Расход картриджей</h3>
            <div class="stat-grid">
                <div class="stat-card">
                    <div class="stat-label">Выдано в работу</div>
                    <div class="stat-val">{{ cartridgeTotals?.at_work ?? 0 }}</div>
                    <div class="stat-sub">шт. за период</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Списано</div>
                    <div class="stat-val">{{ cartridgeTotals?.written_off ?? 0 }}</div>
                    <div class="stat-sub">шт. за период</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Утилизировано</div>
                    <div class="stat-val">{{ cartridgeTotals?.disposed_of ?? 0 }}</div>
                    <div class="stat-sub">шт. за период</div>
                </div>
                <div class="stat-card stat-card-total">
                    <div class="stat-label">Всего расход</div>
                    <div class="stat-val">{{ cartridgeTotals?.total ?? 0 }}</div>
                    <div class="stat-sub">шт. за период</div>
                </div>
            </div>

            <table v-if="cartridgeBySupply?.length" class="metrics-table">
                <thead>
                    <tr>
                        <th>Расходник</th>
                        <th>Дата</th>
                        <th>Связанная заявка</th>
                        <th>Выдано в работу</th>
                        <th>Списано</th>
                        <th>Утилизировано</th>
                        <th>Всего</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in cartridgeBySupply" :key="row.id">
                        <td>{{ row.supply_label }}</td>
                        <td class="cell-nowrap">{{ row.date }}</td>
                        <td>
                            <Link
                                v-if="row.id_application"
                                :href="r.applications.show(row.id_application)"
                                class="btn btn-secondary btn-sm metrics-application-btn"
                            >
                                {{ row.application_label }}
                            </Link>
                            <span v-else class="text-muted">—</span>
                        </td>
                        <td>{{ row.at_work }}</td>
                        <td>{{ row.written_off }}</td>
                        <td>{{ row.disposed_of }}</td>
                        <td><strong>{{ row.total }}</strong></td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="text-muted">Нет операций расхода картриджей за период {{ activePeriodLabel }}.</p>

            <h3 class="section-title">Напечатанные страницы</h3>
            <p class="section-period-hint text-muted">Данные за период: <strong>{{ activePeriodLabel }}</strong></p>
            <table class="metrics-table">
                <thead>
                    <tr>
                        <th>Кабинет</th>
                        <th>Устройство</th>
                        <th>Счётчик на начало</th>
                        <th>Счётчик на конец</th>
                        <th>Напечатано за период</th>
                        <th>Период снимков</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in pagesByDevice" :key="row.device_id">
                        <td>{{ row.cabinet_name }}</td>
                        <td>{{ row.device_label }}</td>
                        <td>{{ formatPages(row.pages_start) }}</td>
                        <td>{{ formatPages(row.pages_end) }}</td>
                        <td><strong>{{ formatPages(row.pages_delta) }}</strong></td>
                        <td class="cell-period">
                            <span v-if="row.period_start_at">{{ row.period_start_at }}</span>
                            <span v-if="row.period_start_at && row.period_end_at"> — </span>
                            <span v-if="row.period_end_at">{{ row.period_end_at }}</span>
                            <span v-if="!row.period_start_at && !row.period_end_at">—</span>
                        </td>
                    </tr>
                    <tr v-if="!pagesByDevice?.length">
                        <td colspan="6">Нет снимков тонера за период {{ activePeriodLabel }}.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>

<style scoped>
.hint {
    color: #4a5568;
    margin: 0 0 1rem;
    font-size: 0.875rem;
    line-height: 1.45;
}

.section-title {
    margin: 1.75rem 0 0.75rem;
    font-size: 1.1rem;
    color: #2d3748;
}
.section-period-hint {
    margin: -0.35rem 0 0.75rem;
    font-size: 0.875rem;
}
.stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
    gap: 1rem;
    margin-bottom: 1rem;
}
.stat-card {
    padding: 1rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #fff;
}
.stat-card-total {
    border-color: #9ae6b4;
    background: linear-gradient(145deg, #f0fff4 0%, #fff 100%);
}
.stat-label {
    font-size: 0.875rem;
    color: #718096;
}
.stat-val {
    font-size: 1.5rem;
    font-weight: 700;
}
.stat-sub {
    font-size: 0.8125rem;
    color: #a0aec0;
}
.metrics-table {
    margin-bottom: 0.5rem;
}
.cell-period {
    font-size: 0.875rem;
    color: #4a5568;
}
.cell-nowrap {
    white-space: nowrap;
}
.metrics-application-btn {
    white-space: nowrap;
    font-weight: 500;
}
.metrics-application-btn:hover {
    background: #cbd5e0;
    color: #1a202c;
}
</style>
