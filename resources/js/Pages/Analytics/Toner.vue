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
    device_id: '',
};

const props = defineProps({
    readings: Object,
    devices: Array,
    filters: Object,
});

const { filters, apply, toParams } = useQueryFilters(props, FILTER_DEFAULTS);

const deviceOptions = computed(() =>
    (props.devices ?? []).map((device) => ({
        id: device.id,
        label: deviceLabel(device),
    })),
);

function applyFilters() {
    apply(r.analytics.toner);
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
    () => `${r.analytics.tonerExport}?${new URLSearchParams(buildExportQuery({ format: 'pdf' })).toString()}`,
);

function deviceLabel(d) {
    return `${d.cabinet?.name || '—'} — инв. ${d.inv}, ${d.hardware_model?.name ?? '—'} (${d.ip})`;
}

function formatPagesPrinted(value) {
    const n = value ?? null;
    if (n === null || n === '' || Number.isNaN(Number(n))) {
        return '—';
    }
    return Number(n).toLocaleString('ru-RU');
}
</script>

<template>
    <AppLayout title="Аналитика — тонер">
        <div class="card">
            <h2>История уровня тонера</h2>
            <p><Link :href="r.analytics.index">← Сводка аналитики</Link></p>
            <AnalyticsSubnav active="toner" />
            <form class="filters" @submit.prevent="applyFilters">
                <div class="form-group">
                    <label>Дата с</label>
                    <DateInput v-model="filters.date_from" />
                </div>
                <div class="form-group">
                    <label>Дата по</label>
                    <DateInput v-model="filters.date_to" />
                </div>
                <div class="form-group">
                    <label>Устройство</label>
                    <SearchableSelect
                        v-model="filters.device_id"
                        :options="deviceOptions"
                        search-placeholder="Инв., IP, модель…"
                    />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Показать</button>
                    <Link :href="r.analytics.toner" class="btn btn-secondary">Сбросить</Link>
                </div>
            </form>
            <p class="analytics-toner-export">
                <a :href="exportPdfUrl" class="btn btn-primary">Скачать PDF</a>
            </p>
            <table>
                <thead>
                    <tr>
                        <th>Дата/время</th>
                        <th>Инв.</th>
                        <th>IP</th>
                        <th>Модель</th>
                        <th>Сводка</th>
                        <th>Напечатано, стр.</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in readings.data" :key="row.id">
                        <td>{{ formatDateDMY(row.created_at) }}</td>
                        <td>{{ row.device?.inv ?? '—' }}</td>
                        <td>{{ row.ip }}</td>
                        <td>{{ row.model_label ?? '—' }}</td>
                        <td style="max-width: 28rem; white-space: normal">{{ row.summary ?? '—' }}</td>
                        <td>{{ formatPagesPrinted(row.pages_printed_resolved) }}</td>
                    </tr>
                    <tr v-if="!readings.data.length">
                        <td colspan="6">Нет записей.</td>
                    </tr>
                </tbody>
            </table>
            <PaginationBar :paginator="readings" />
        </div>
    </AppLayout>
</template>

<style scoped>
.hint {
    color: #718096;
    font-size: 0.9375rem;
}
.analytics-toner-export {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}
</style>
