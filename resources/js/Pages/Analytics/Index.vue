<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import AnalyticsSubnav from '@/components/AnalyticsSubnav.vue';
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';
import { r } from '@/routes';

const props = defineProps({
    days: Number,
    opsCount: Number,
    writtenOff: Number,
    tonerCount: Number,
});

const page = usePage();
const isSenior = computed(() => page.props.auth?.user?.isSenior);

const daysState = reactive({ days: props.days });
watch(
    () => props.days,
    (d) => {
        daysState.days = d;
    },
);

function applyDays() {
    router.get(r.analytics.index, { days: daysState.days }, { preserveState: false });
}
</script>

<template>
    <AppLayout title="Аналитика">
        <div class="card">
            <h2>Аналитика</h2>
            <form v-if="isSenior" style="margin-bottom: 1rem" @submit.prevent="router.post(r.analytics.collectToner)">
                <button type="submit" class="btn btn-secondary">Массовый снимок тонера (все устройства)</button>
            </form>
            <form class="filters" style="margin-bottom: 1rem" @submit.prevent="applyDays">
                <div class="form-group">
                    <label>Период для блока ниже (дней)</label>
                    <input v-model.number="daysState.days" type="number" name="days" min="7" max="90" style="max-width: 120px" />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-secondary">Применить</button>
                </div>
            </form>
            <div class="stat-grid">
                <div class="stat-card">
                    <div class="stat-label">Операций с расходниками</div>
                    <div class="stat-val">{{ opsCount }}</div>
                    <div class="stat-sub">за {{ days }} дн.</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Списано (операции «Списан»)</div>
                    <div class="stat-val">{{ writtenOff }}</div>
                    <div class="stat-sub">шт. за {{ days }} дн.</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Снимков уровня тонера</div>
                    <div class="stat-val">{{ tonerCount }}</div>
                    <div class="stat-sub">за {{ days }} дн.</div>
                </div>
            </div>
            <h3 class="analytics-sections-title">Разделы</h3>
            <AnalyticsSubnav />
        </div>
    </AppLayout>
</template>

<style scoped>
.stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 1rem;
    margin-bottom: 1.5rem;
}
.stat-card {
    margin: 0;
    padding: 1rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #fff;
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
.analytics-sections-title {
    margin-top: 1.75rem;
    margin-bottom: 0.65rem;
    font-size: 1.1rem;
    color: #2d3748;
}
</style>
