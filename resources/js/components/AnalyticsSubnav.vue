<script setup>
import { Link } from '@inertiajs/vue3';
import { r } from '@/routes';

defineProps({
    /** 'charts' | 'supplies' | 'toner' | 'metrics' | 'availability' | 'employees' | 'applications' — подсветка текущего раздела; null — только на сводке */
    active: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <nav class="analytics-subnav" aria-label="Разделы аналитики">
        <Link
            :href="r.analytics.charts"
            class="analytics-subnav-item analytics-subnav-charts"
            :class="{ 'is-active': active === 'charts' }"
        >
            <span class="as-title">Графики</span>
            <span class="as-desc">Движение расходников и уровень тонера</span>
        </Link>
        <Link
            :href="r.analytics.employees"
            class="analytics-subnav-item analytics-subnav-employees"
            :class="{ 'is-active': active === 'employees' }"
        >
            <span class="as-title">Сотрудники</span>
            <span class="as-desc">Выполненные заявки, время и возвраты в работу</span>
        </Link>
        <Link
            :href="r.analytics.applications"
            class="analytics-subnav-item analytics-subnav-applications"
            :class="{ 'is-active': active === 'applications' }"
        >
            <span class="as-title">Заявки</span>
            <span class="as-desc">Инициаторы, частота и типы работ</span>
        </Link>
        <Link
            :href="r.analytics.supplies"
            class="analytics-subnav-item analytics-subnav-supplies"
            :class="{ 'is-active': active === 'supplies' }"
        >
            <span class="as-title">Расход</span>
            <span class="as-desc">Операции с расходниками и выгрузка CSV</span>
        </Link>
        <Link
            :href="r.analytics.toner"
            class="analytics-subnav-item analytics-subnav-toner"
            :class="{ 'is-active': active === 'toner' }"
        >
            <span class="as-title">Сетевой мониторинг</span>
            <span class="as-desc">Измерения Brother / Xerox</span>
        </Link>
        <Link
            :href="r.analytics.metrics"
            class="analytics-subnav-item analytics-subnav-metrics"
            :class="{ 'is-active': active === 'metrics' }"
        >
            <span class="as-title">Картриджи/Страницы</span>
            <span class="as-desc">Страницы и расход картриджей за период</span>
        </Link>
        <Link
            :href="r.analytics.availability"
            class="analytics-subnav-item analytics-subnav-availability"
            :class="{ 'is-active': active === 'availability' }"
        >
            <span class="as-title">Обеспеченность</span>
            <span class="as-desc">Прогноз остатка расходников и связанные устройства</span>
        </Link>
    </nav>
</template>

<style scoped>
.analytics-subnav {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 1rem;
    margin: 0 0 1.5rem;
}

.analytics-subnav-item {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    padding: 1rem 1.2rem;
    border-radius: 10px;
    text-decoration: none;
    color: #1a202c;
    border: 2px solid #e2e8f0;
    background: linear-gradient(145deg, #fff 0%, #f8fafc 100%);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease,
        transform 0.15s ease;
}

.analytics-subnav-item:hover {
    border-color: #cbd5e0;
    box-shadow: 0 4px 14px rgba(49, 130, 206, 0.12);
    transform: translateY(-1px);
}

.analytics-subnav-item.is-active {
    border-width: 2px;
    box-shadow: 0 4px 16px rgba(49, 130, 206, 0.18);
}

.analytics-subnav-charts.is-active {
    border-color: #5a67d8;
    background: linear-gradient(145deg, #eef2ff 0%, #e0e7ff 100%);
}

.analytics-subnav-supplies.is-active {
    border-color: #2f855a;
    background: linear-gradient(145deg, #f0fff4 0%, #c6f6d5 55%, #fff 100%);
}

.analytics-subnav-toner.is-active {
    border-color: #c05621;
    background: linear-gradient(145deg, #fffaf0 0%, #feebc8 50%, #fff 100%);
}

.analytics-subnav-charts:not(.is-active):hover {
    border-color: #a5b4fc;
}

.analytics-subnav-supplies:not(.is-active):hover {
    border-color: #9ae6b4;
}

.analytics-subnav-toner:not(.is-active):hover {
    border-color: #f6ad55;
}

.analytics-subnav-metrics.is-active {
    border-color: #2b6cb0;
    background: linear-gradient(145deg, #ebf8ff 0%, #bee3f8 55%, #fff 100%);
}

.analytics-subnav-metrics:not(.is-active):hover {
    border-color: #90cdf4;
}

.analytics-subnav-availability.is-active {
    border-color: #805ad5;
    background: linear-gradient(145deg, #faf5ff 0%, #e9d8fd 55%, #fff 100%);
}

.analytics-subnav-availability:not(.is-active):hover {
    border-color: #b794f4;
}

.analytics-subnav-employees.is-active {
    border-color: #d69e2e;
    background: linear-gradient(145deg, #fffff0 0%, #fefcbf 55%, #fff 100%);
}

.analytics-subnav-employees:not(.is-active):hover {
    border-color: #ecc94b;
}

.analytics-subnav-applications.is-active {
    border-color: #3182ce;
    background: linear-gradient(145deg, #ebf8ff 0%, #bee3f8 55%, #fff 100%);
}

.analytics-subnav-applications:not(.is-active):hover {
    border-color: #63b3ed;
}

.as-title {
    font-size: 1.05rem;
    font-weight: 700;
    letter-spacing: -0.02em;
}

.as-desc {
    font-size: 0.8125rem;
    line-height: 1.4;
    color: #4a5568;
}
</style>
