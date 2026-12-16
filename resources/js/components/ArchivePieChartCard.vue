<script setup>
import ModalDialog from '@/components/ModalDialog.vue';
import Chart from 'chart.js/auto';
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    active: { type: Number, default: 0 },
    archived: { type: Number, default: 0 },
    activeLabel: { type: String, default: 'Активные' },
    archivedLabel: { type: String, default: 'В архиве' },
});

const miniCanvas = ref(null);
const modalCanvas = ref(null);
const showModal = ref(false);
let miniChart = null;
let modalChart = null;

function chartData() {
    const active = Number(props.active || 0);
    const archived = Number(props.archived || 0);
    const hasData = active + archived > 0;

    return {
        labels: hasData ? [props.activeLabel, props.archivedLabel] : ['Нет данных'],
        datasets: [
            {
                data: hasData ? [active, archived] : [1],
                backgroundColor: hasData ? ['#4299e1', '#a0aec0'] : ['#e2e8f0'],
            },
        ],
    };
}

function chartOptions(large = false) {
    return {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    boxWidth: large ? 14 : 10,
                    font: { size: large ? 13 : 10 },
                },
            },
            tooltip: {
                callbacks: {
                    label(context) {
                        if (context.label === 'Нет данных') {
                            return 'Нет данных';
                        }
                        const value = context.parsed ?? 0;
                        const total = context.dataset.data.reduce((sum, n) => sum + Number(n || 0), 0);
                        const percent = total > 0 ? Math.round((value / total) * 100) : 0;
                        return `${context.label}: ${value} (${percent}%)`;
                    },
                },
            },
        },
    };
}

function destroyMini() {
    miniChart?.destroy();
    miniChart = null;
}

function destroyModal() {
    modalChart?.destroy();
    modalChart = null;
}

function renderMini() {
    destroyMini();
    if (!miniCanvas.value) {
        return;
    }
    miniChart = new Chart(miniCanvas.value, {
        type: 'doughnut',
        data: chartData(),
        options: chartOptions(false),
    });
}

function renderModal() {
    destroyModal();
    if (!modalCanvas.value) {
        return;
    }
    modalChart = new Chart(modalCanvas.value, {
        type: 'doughnut',
        data: chartData(),
        options: chartOptions(true),
    });
}

async function openModal() {
    showModal.value = true;
    await nextTick();
    renderModal();
}

function closeModal() {
    showModal.value = false;
    destroyModal();
}

onMounted(async () => {
    await nextTick();
    renderMini();
});

watch(
    () => [props.active, props.archived],
    async () => {
        await nextTick();
        renderMini();
        if (showModal.value) {
            renderModal();
        }
    },
);

onBeforeUnmount(() => {
    destroyMini();
    destroyModal();
});
</script>

<template>
    <button type="button" class="archive-chart-card" :aria-label="`Открыть график: ${title}`" @click="openModal">
        <span class="archive-chart-title">{{ title }}</span>
        <canvas ref="miniCanvas" class="archive-chart-canvas" height="110"></canvas>
        <span class="archive-chart-hint">Нажмите для увеличения</span>
    </button>

    <ModalDialog :show="showModal" :title="title" wide @close="closeModal">
        <div class="archive-chart-modal">
            <canvas ref="modalCanvas" height="340"></canvas>
        </div>
    </ModalDialog>
</template>

<style scoped>
.archive-chart-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.25rem;
    width: 100%;
    max-width: 168px;
    padding: 0.55rem 0.45rem 0.45rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.6rem;
    background: #fff;
    cursor: pointer;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    text-align: center;
}

.archive-chart-card:hover {
    border-color: #cbd5e0;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
}

.archive-chart-title {
    font-size: 0.82rem;
    font-weight: 600;
    color: #2d3748;
    line-height: 1.2;
}

.archive-chart-canvas {
    width: 100% !important;
    max-height: 110px;
}

.archive-chart-hint {
    font-size: 0.68rem;
    color: #a0aec0;
}

.archive-chart-modal {
    display: flex;
    justify-content: center;
    padding: 0.5rem 0 0.25rem;
}

.archive-chart-modal canvas {
    max-width: 420px;
    width: 100% !important;
}
</style>
