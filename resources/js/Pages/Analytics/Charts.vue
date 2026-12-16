<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import AnalyticsSubnav from '@/components/AnalyticsSubnav.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import Chart from 'chart.js/auto';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { r } from '@/routes';

const props = defineProps({
    devices: Array,
    device: Object,
    dateFrom: String,
    dateTo: String,
    suppliesChart: Object,
    tonerChart: Object,
    filters: Object,
});

const filterForm = useForm({
    device_id: props.filters?.device_id ?? props.device?.id ?? '',
    date_from: props.filters?.date_from ?? props.dateFrom ?? '',
    date_to: props.filters?.date_to ?? props.dateTo ?? '',
});

const chartRevision = computed(() => [props.device?.id ?? '', props.dateFrom ?? '', props.dateTo ?? ''].join('|'));

const deviceOptions = computed(() =>
    (props.devices ?? []).map((device) => ({
        id: device.id,
        label: deviceLabel(device),
    })),
);

watch(
    () => [props.device?.id, props.dateFrom, props.dateTo, props.filters],
    () => {
        const id = props.filters?.device_id ?? props.device?.id;
        filterForm.device_id = id != null && id !== '' ? id : '';
        filterForm.date_from = props.filters?.date_from ?? props.dateFrom ?? '';
        filterForm.date_to = props.filters?.date_to ?? props.dateTo ?? '';
    },
    { flush: 'post' },
);

function apply() {
    const q = {};
    if (filterForm.device_id !== '' && filterForm.device_id != null) {
        q.device_id = filterForm.device_id;
    }
    if (filterForm.date_from) {
        q.date_from = filterForm.date_from;
    }
    if (filterForm.date_to) {
        q.date_to = filterForm.date_to;
    }
    router.get(r.analytics.charts, q, { preserveState: false, replace: true });
}

const barCanvas = ref(null);
const lineCanvas = ref(null);
let barInst = null;
let lineInst = null;

function destroyCharts() {
    barInst?.destroy();
    lineInst?.destroy();
    barInst = lineInst = null;
}

/** Подсказка по столбцам: в выбранный день — сколько шт. по каждой операции */
const suppliesTooltip = {
    callbacks: {
        title(items) {
            if (!items.length) return '';
            return `День: ${items[0].label}`;
        },
        label(ctx) {
            const name = ctx.dataset.label || '';
            const v = ctx.parsed.y;
            if (v == null || Number.isNaN(v)) {
                return `${name}: —`;
            }
            return `${name}: ${v} шт.`;
        },
    },
};

/** Подсказка по линии тонера: в момент времени — уровень каждого канала в % */
const tonerTooltip = {
    callbacks: {
        title(items) {
            if (!items.length) return '';
            return `Момент: ${items[0].label}`;
        },
        label(ctx) {
            const name = ctx.dataset.label || '';
            const raw = ctx.raw;
            if (raw === null || raw === undefined || Number.isNaN(Number(raw))) {
                return `${name}: нет данных`;
            }
            return `${name}: ${raw}%`;
        },
    },
};

function renderCharts() {
    destroyCharts();
    if (props.suppliesChart && barCanvas.value) {
        barInst = new Chart(barCanvas.value, {
            type: 'bar',
            data: {
                labels: props.suppliesChart.labels,
                datasets: props.suppliesChart.datasets.map((d) => ({
                    label: d.label,
                    data: d.data,
                    backgroundColor: d.backgroundColor,
                })),
            },
            options: {
                responsive: true,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    title: { display: true, text: props.suppliesChart.title },
                    subtitle: { display: !!props.suppliesChart.subtitle, text: props.suppliesChart.subtitle },
                    tooltip: suppliesTooltip,
                },
                scales: {
                    x: { stacked: props.suppliesChart.stacked },
                    y: { stacked: props.suppliesChart.stacked, beginAtZero: true },
                },
            },
        });
    }
    if (props.tonerChart && lineCanvas.value) {
        lineInst = new Chart(lineCanvas.value, {
            type: 'line',
            data: {
                labels: props.tonerChart.labels,
                datasets: props.tonerChart.datasets.map((d) => ({
                    label: d.label,
                    data: d.data,
                    borderColor: d.borderColor,
                    backgroundColor: d.backgroundColor || 'transparent',
                    tension: d.tension ?? 0.35,
                    spanGaps: true,
                    pointRadius: 3,
                    pointHoverRadius: 6,
                })),
            },
            options: {
                responsive: true,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    title: { display: true, text: props.tonerChart.title },
                    subtitle: { display: !!props.tonerChart.subtitle, text: props.tonerChart.subtitle },
                    tooltip: tonerTooltip,
                },
                scales: {
                    y: { min: 0, max: 100 },
                },
            },
        });
    }
}

onMounted(async () => {
    await nextTick();
    renderCharts();
});
watch(
    () => [props.suppliesChart, props.tonerChart],
    async () => {
        await nextTick();
        renderCharts();
    },
    { deep: true },
);
onBeforeUnmount(destroyCharts);

function deviceLabel(d) {
    return `${d.cabinet_name || '—'} — инв. ${d.inv}, ${d.model_name ?? '—'} (${d.ip})`;
}
</script>

<template>
    <AppLayout title="Аналитика — графики">
        <div class="card">
            <h2>Графики аналитики</h2>
            <p><Link :href="r.analytics.index">← Сводка аналитики</Link></p>
            <AnalyticsSubnav active="charts" />
            <form class="filters" @submit.prevent="apply">
                <div class="form-group">
                    <label>Устройство</label>
                    <SearchableSelect
                        v-model="filterForm.device_id"
                        :options="deviceOptions"
                        empty-label="— выберите —"
                        search-placeholder="Инв., IP, модель…"
                    />
                </div>
                <div class="form-group">
                    <label>Дата с</label>
                    <DateInput v-model="filterForm.date_from" />
                </div>
                <div class="form-group">
                    <label>Дата по</label>
                    <DateInput v-model="filterForm.date_to" />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Построить</button>
                    <Link :href="r.analytics.charts" class="btn btn-secondary">Сбросить</Link>
                </div>
            </form>
            <p v-if="!device" class="muted">Выберите устройство и нажмите «Построить», чтобы увидеть графики.</p>
            <div v-if="device && suppliesChart" :key="'sup-' + chartRevision" class="chart-wrap">
                <canvas ref="barCanvas" height="120"></canvas>
            </div>
            <div v-if="device && tonerChart" :key="'ton-' + chartRevision" class="chart-wrap">
                <canvas ref="lineCanvas" height="120"></canvas>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.chart-wrap {
    margin-top: 1.5rem;
    max-width: 100%;
}
.muted {
    margin-top: 1.25rem;
    color: #718096;
}
</style>
