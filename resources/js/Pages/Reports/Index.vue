<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import { ref } from 'vue';
import { r } from '@/routes';

const dateFrom = ref('');
const dateTo = ref('');

function openReport(extra = {}) {
    const params = new URLSearchParams();
    if (dateFrom.value) {
        params.set('date_from', dateFrom.value);
    }
    if (dateTo.value) {
        params.set('date_to', dateTo.value);
    }
    Object.entries(extra).forEach(([key, value]) => {
        if (value !== undefined && value !== null && String(value) !== '') {
            params.set(key, String(value));
        }
    });
    const query = params.toString();
    window.location.href = query ? `${r.reports.completedApplications}?${query}` : r.reports.completedApplications;
}
</script>

<template>
    <AppLayout title="Отчёты">
        <div class="card">
            <h2>Отчёты</h2>
            <h3>Отчёт о выполненных заявках</h3>
            <form class="filters" @submit.prevent="openReport()">
                <div class="form-group">
                    <label>Дата с</label>
                    <DateInput v-model="dateFrom" />
                </div>
                <div class="form-group">
                    <label>Дата по</label>
                    <DateInput v-model="dateTo" />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Показать</button>
                    <button type="button" class="btn btn-secondary" @click="openReport({ format: 'csv' })">
                        Скачать CSV
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
