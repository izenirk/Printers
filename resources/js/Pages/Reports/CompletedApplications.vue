<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDateDMY } from '@/lib/formatDate';
import { Link } from '@inertiajs/vue3';
import { r } from '@/routes';

defineProps({ applications: Array });
</script>

<template>
    <AppLayout title="Выполненные заявки">
        <div class="card">
            <h2>Выполненные заявки</h2>
            <p><Link :href="r.reports.index" class="btn btn-secondary">← Отчёты</Link></p>
            <table>
                <thead>
                    <tr>
                        <th>Дата</th>
                        <th>Название</th>
                        <th>Тип работ</th>
                        <th>Устройство</th>
                        <th>Кабинет</th>
                        <th>Исполнитель</th>
                        <th>Описание сотрудника</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in applications" :key="a.id">
                        <td>{{ formatDateDMY(a.created_at) }}</td>
                        <td>{{ a.name }}</td>
                        <td>{{ a.work_type ?? '' }}</td>
                        <td>{{ a.device?.hardware_model?.name ?? a.device?.inv ?? '' }}</td>
                        <td>{{ a.device?.cabinet?.name ?? '' }}</td>
                        <td>{{ a.user?.full_name ?? '' }}</td>
                        <td>{{ a.emp_description ?? '' }}</td>
                    </tr>
                    <tr v-if="!applications?.length">
                        <td colspan="7">Нет данных за выбранный период.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
