<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { useQueryFilters } from '@/composables/useQueryFilters';
import { formatDateDMY } from '@/lib/formatDate';
import { optionsFromIdName, optionsFromStrings } from '@/lib/selectOptions.js';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { r } from '@/routes';

const FILTER_DEFAULTS = {
    filter_action: '',
    filter_user_id: '',
    date_from: '',
    date_to: '',
    sort: 'created_at',
    dir: 'desc',
};

const props = defineProps({
    activities: Object,
    filters: Object,
    actionOptions: Array,
    userOptions: Array,
});

const { filters, apply, toQueryString } = useQueryFilters(props, FILTER_DEFAULTS);

const actionSelectOptions = computed(() => optionsFromStrings(props.actionOptions));
const userSelectOptions = computed(() => optionsFromIdName(props.userOptions, 'label'));

function applyFilters() {
    apply(r.archive.index);
}

function sortUrl(column) {
    const cur = filters.sort || FILTER_DEFAULTS.sort;
    const curDir = filters.dir === 'asc' ? 'asc' : 'desc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    return `${r.archive.index}?${toQueryString({ sort: column, dir: nextDir })}`;
}

function sortIcon(column) {
    if (filters.sort !== column) return '';
    return filters.dir === 'asc' ? ' ↑' : ' ↓';
}
</script>

<template>
    <AppLayout title="Журнал изменений">
        <div class="card">
            <h2>Журнал изменений</h2>
            <p style="color: #718096">Все действия, зафиксированные в системе (activity log).</p>
            <form class="filters" @submit.prevent="applyFilters">
                <div class="form-group">
                    <label>Действие</label>
                    <SearchableSelect
                        v-model="filters.filter_action"
                        :options="actionSelectOptions"
                        search-placeholder="Действие…"
                    />
                </div>
                <div class="form-group">
                    <label>Пользователь</label>
                    <SearchableSelect
                        v-model="filters.filter_user_id"
                        :options="userSelectOptions"
                        search-placeholder="Пользователь…"
                    />
                </div>
                <div class="form-group">
                    <label>Дата с</label>
                    <DateInput v-model="filters.date_from" />
                </div>
                <div class="form-group">
                    <label>Дата по</label>
                    <DateInput v-model="filters.date_to" />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Применить</button>
                    <Link :href="r.archive.index" class="btn btn-secondary">Сбросить</Link>
                </div>
            </form>
            <table>
                <thead>
                    <tr>
                        <th><Link class="sort-link" :href="sortUrl('created_at')">Дата{{ sortIcon('created_at') }}</Link></th>
                        <th><Link class="sort-link" :href="sortUrl('description')">Действие{{ sortIcon('description') }}</Link></th>
                        <th><Link class="sort-link" :href="sortUrl('causer')">Кто выполнил{{ sortIcon('causer') }}</Link></th>
                        <th><Link class="sort-link" :href="sortUrl('subject')">Объект{{ sortIcon('subject') }}</Link></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(a, i) in activities.data" :key="i">
                        <td>{{ formatDateDMY(a.created_at) }}</td>
                        <td>{{ a.description }}</td>
                        <td>{{ a.causer ?? '—' }}</td>
                        <td>{{ a.subject }}</td>
                    </tr>
                    <tr v-if="!activities.data.length">
                        <td colspan="4">Записей пока нет.</td>
                    </tr>
                </tbody>
            </table>
            <PaginationBar :paginator="activities" />
        </div>
    </AppLayout>
</template>
