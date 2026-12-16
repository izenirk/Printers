<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import ArchivePieChartCard from '@/components/ArchivePieChartCard.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Chart from 'chart.js/auto';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { r } from '@/routes';

const props = defineProps({
    completedByUser: { type: Array, default: () => [] },
    devicesByWorkStatus: { type: Object, default: () => ({ on_work: 0, in_repair: 0 }) },
    devicesArchiveStatus: { type: Object, default: () => ({ active: 0, archived: 0 }) },
    suppliesArchiveStatus: { type: Object, default: () => ({ active: 0, archived: 0 }) },
    analyticsSummary: { type: Object, default: () => ({}) },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

const completedCanvas = ref(null);
const devicesCanvas = ref(null);
const completedChartCard = ref(null);
const devicesChartCard = ref(null);
let completedChart = null;
let devicesChart = null;
let resizeObserver = null;

function runScript(script) {
    router.post(r.dashboardScript(script));
}

function destroyCharts() {
    completedChart?.destroy();
    devicesChart?.destroy();
    completedChart = null;
    devicesChart = null;
}

/** Chart.js в SPA часто получает canvas с нулевой шириной до layout — ждём отрисовку сетки. */
async function afterLayoutReady() {
    await nextTick();
    await new Promise((resolve) => {
        requestAnimationFrame(() => requestAnimationFrame(resolve));
    });
}

function renderCharts() {
    destroyCharts();

    if (completedCanvas.value) {
        const rows = Array.isArray(props.completedByUser) ? props.completedByUser : [];
        const labels = rows.map((row) => row.user);
        const values = rows.map((row) => Number(row.count || 0));
        const hasData = values.some((n) => n > 0);

        completedChart = new Chart(completedCanvas.value, {
            type: 'bar',
            data: {
                labels: hasData ? labels : ['Нет данных за период'],
                datasets: [
                    {
                        label: 'Выполнено заявок',
                        data: hasData ? values : [0],
                        backgroundColor: '#4299e1',
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    title: {
                        display: true,
                        text: 'График учёта выполненных заявок',
                    },
                    legend: { display: hasData },
                },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                },
            },
        });
    }

    if (devicesCanvas.value) {
        const onWork = Number(props.devicesByWorkStatus?.on_work || 0);
        const inRepair = Number(props.devicesByWorkStatus?.in_repair || 0);
        devicesChart = new Chart(devicesCanvas.value, {
            type: 'doughnut',
            data: {
                labels: ['В рабочем состоянии', 'В ремонте'],
                datasets: [
                    {
                        data: [onWork, inRepair],
                        backgroundColor: ['#48bb78', '#ed8936'],
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    title: {
                        display: true,
                        text: 'График рабочих устройств',
                    },
                },
            },
        });
    }
}

async function refreshCharts() {
    await afterLayoutReady();
    renderCharts();
}

function setupResizeObserver() {
    resizeObserver?.disconnect();
    resizeObserver = new ResizeObserver(() => {
        completedChart?.resize();
        devicesChart?.resize();
    });
    if (completedChartCard.value) {
        resizeObserver.observe(completedChartCard.value);
    }
    if (devicesChartCard.value) {
        resizeObserver.observe(devicesChartCard.value);
    }
}

onMounted(async () => {
    await refreshCharts();
    setupResizeObserver();
});

watch(
    () => [props.completedByUser, props.devicesByWorkStatus],
    async () => {
        await refreshCharts();
    },
    { deep: true },
);

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    resizeObserver = null;
    destroyCharts();
});
</script>

<template>
    <AppLayout title="Главная">
        <div class="card welcome-card">
            <h1>Добро пожаловать</h1>
            <p class="name">{{ user?.full_name }}</p>
            <p class="hint">Выберите раздел в меню или перейдите к одному из разделов:</p>
            <p class="actions">
                <Link :href="r.devices.index" class="btn btn-primary">Устройства</Link>
                <Link :href="r.supplies.index" class="btn btn-secondary">Расходные материалы</Link>
                <Link :href="r.applications.index" class="btn btn-secondary">Заявки</Link>
            </p>
            <hr class="sep" />
            <section class="analytics-block">
                <h3 class="analytics-title">Аналитика</h3>
                <p class="analytics-subtitle">Сводка за {{ analyticsSummary.days || 30 }} дней</p>
                <div class="analytics-stats">
                    <div class="stat-card">
                        <div class="stat-label">Выполненные заявки</div>
                        <div class="stat-value">{{ analyticsSummary.completedCount ?? 0 }}</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">Операций по расходникам</div>
                        <div class="stat-value">{{ analyticsSummary.opsCount ?? 0 }}</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">Списано единиц</div>
                        <div class="stat-value">{{ analyticsSummary.writtenOff ?? 0 }}</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">Снимков тонера</div>
                        <div class="stat-value">{{ analyticsSummary.tonerCount ?? 0 }}</div>
                    </div>
                </div>
                <p class="analytics-links">
                    <Link :href="r.analytics.index" class="btn btn-secondary">Сводка аналитики</Link>
                    <Link :href="r.analytics.supplies" class="btn btn-secondary">Расходники</Link>
                    <Link :href="r.analytics.toner" class="btn btn-secondary">Сетевой мониторинг</Link>
                    <Link :href="r.analytics.availability" class="btn btn-secondary">Обеспеченность</Link>
                    <Link :href="r.analytics.charts" class="btn btn-secondary">Графики</Link>
                </p>
                <div class="charts-grid">
                    <div class="archive-charts-stack">
                        <ArchivePieChartCard
                            title="Устройства: архив"
                            :active="devicesArchiveStatus.active"
                            :archived="devicesArchiveStatus.archived"
                            active-label="Не в архиве"
                            archived-label="В архиве"
                        />
                        <ArchivePieChartCard
                            title="Расходники: архив"
                            :active="suppliesArchiveStatus.active"
                            :archived="suppliesArchiveStatus.archived"
                            active-label="Не в архиве"
                            archived-label="В архиве"
                        />
                    </div>
                    <div ref="completedChartCard" class="chart-card chart-card--bar">
                        <canvas ref="completedCanvas" class="dashboard-chart-canvas"></canvas>
                    </div>
                    <div ref="devicesChartCard" class="chart-card chart-card--doughnut">
                        <canvas ref="devicesCanvas" class="dashboard-chart-canvas"></canvas>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
.welcome-card {
    text-align: center;
    padding: 3rem;
}
.welcome-card h1 {
    margin: 0 0 0.5rem;
    font-size: 1.75rem;
}
.name {
    font-size: 1.125rem;
    color: #4a5568;
}
.hint {
    color: #718096;
    margin-top: 1.5rem;
}
.actions {
    margin-top: 1rem;
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    justify-content: center;
}
.sep {
    margin: 2rem 0 1rem;
    border: none;
    border-top: 1px solid #e2e8f0;
}
.charts-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 0.75rem;
    text-align: left;
    justify-content: center;
    align-items: stretch;
}
.archive-charts-stack {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.3rem;
    width: fit-content;
    justify-self: center;
}
.chart-card {
    border: 1px solid #e2e8f0;
    border-radius: 0.6rem;
    padding: 0.5rem;
    background: #fff;
    min-width: 280px;
    position: relative;
}
.chart-card--bar {
    min-height: 220px;
}
.chart-card--doughnut {
    min-height: 200px;
}
.dashboard-chart-canvas {
    display: block;
    width: 100% !important;
    height: 100% !important;
    min-height: 180px;
}
.analytics-block {
    margin-top: 0.5rem;
}
.analytics-title {
    margin: 0 0 0.75rem;
    font-size: 1.05rem;
    color: #2d3748;
}
.analytics-subtitle {
    margin: 0 0 0.6rem;
    color: #718096;
    font-size: 0.9rem;
}
.analytics-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 0.6rem;
    margin-bottom: 0.75rem;
    text-align: left;
}
.stat-card {
    border: 1px solid #e2e8f0;
    border-radius: 0.6rem;
    padding: 0.55rem 0.7rem;
    background: #f8fafc;
}
.stat-label {
    font-size: 0.8rem;
    color: #718096;
}
.stat-value {
    margin-top: 0.1rem;
    font-size: 1.1rem;
    font-weight: 700;
    color: #2d3748;
}
.analytics-links {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
    justify-content: center;
    margin: 0 0 0.75rem;
}
</style>
