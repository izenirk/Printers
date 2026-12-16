<script setup>
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { useQueryFilters } from '@/composables/useQueryFilters';
import { formatDateDMY } from '@/lib/formatDate';
import {
    APPLICATION_STATUS_OPTIONS,
    optionsFromIdName,
    optionsFromValueLabel,
} from '@/lib/selectOptions.js';
import { Link, router } from '@inertiajs/vue3';
import { r } from '@/routes';

const FILTER_DEFAULTS = {
    filter_status: '',
    filter_executor_id: '',
    filter_initiator: '',
    filter_cabinet_id: '',
    filter_date_from: '',
    filter_date_to: '',
};

const props = defineProps({
    applications: Object,
    filters: Object,
    executorOptions: Array,
    initiatorOptions: Array,
    cabinetOptions: Array,
});

const { filters, apply } = useQueryFilters(props, FILTER_DEFAULTS);

const executorSelectOptions = computed(() => optionsFromIdName(props.executorOptions, 'label'));
const initiatorSelectOptions = computed(() => optionsFromValueLabel(props.initiatorOptions));
const cabinetSelectOptions = computed(() => optionsFromIdName(props.cabinetOptions, 'label'));

const refreshing = ref(false);

function applyFilters() {
    const params = {};
    for (const [k, v] of Object.entries(filters)) {
        params[k] = v === undefined || v === null ? '' : String(v);
    }
    router.get(r.applications.index, { ...params, page: '1' }, {
        preserveState: true,
        replace: true,
        preserveScroll: false,
    });
}

function refreshList() {
    refreshing.value = true;
    router.reload({
        onFinish: () => {
            refreshing.value = false;
        },
    });
}
</script>

<template>
    <AppLayout title="Заявки">
        <div class="card">
            <h2>Заявки</h2>
            <p>
                <Link :href="r.applications.create" class="btn btn-primary">Создать заявку</Link>
            </p>
            <form class="filters" @submit.prevent="applyFilters">
                <div class="form-group">
                    <label>Фильтр: статус</label>
                    <SearchableSelect
                        v-model="filters.filter_status"
                        :options="APPLICATION_STATUS_OPTIONS"
                        empty-label="—"
                        search-placeholder="Статус…"
                    />
                </div>
                <div class="form-group">
                    <label>Исполнитель</label>
                    <SearchableSelect
                        v-model="filters.filter_executor_id"
                        :options="executorSelectOptions"
                        search-placeholder="Исполнитель…"
                    />
                </div>
                <div class="form-group">
                    <label>Инициатор</label>
                    <SearchableSelect
                        v-model="filters.filter_initiator"
                        :options="initiatorSelectOptions"
                        search-placeholder="Инициатор…"
                    />
                </div>
                <div class="form-group">
                    <label>Кабинет</label>
                    <SearchableSelect
                        v-model="filters.filter_cabinet_id"
                        :options="cabinetSelectOptions"
                        search-placeholder="Кабинет…"
                    />
                </div>
                <div class="form-group">
                    <label>Дата: с</label>
                    <DateInput v-model="filters.filter_date_from" />
                </div>
                <div class="form-group">
                    <label>Дата: по</label>
                    <DateInput v-model="filters.filter_date_to" />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Применить</button>
                    <button
                        type="button"
                        class="btn btn-secondary"
                        :disabled="refreshing"
                        @click="refreshList"
                    >
                        {{ refreshing ? 'Обновление…' : 'Обновить' }}
                    </button>
                    <Link :href="r.applications.index" class="btn btn-secondary">Сбросить</Link>
                </div>
            </form>
            <table>
                <thead>
                    <tr>
                        <th>Дата</th>
                        <th>Название</th>
                        <th>Инициатор</th>
                        <th>Исполнитель</th>
                        <th>Кабинет</th>
                        <th>Статус</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in applications.data" :key="a.id">
                        <td>{{ formatDateDMY(a.date) }}</td>
                        <td>{{ a.name }}</td>
                        <td>{{ a.initiator ?? '—' }}</td>
                        <td>{{ a.executor ?? '—' }}</td>
                        <td>{{ a.cabinet ?? '—' }}</td>
                        <td><span class="badge" :class="'badge-' + a.status">{{ a.status_label }}</span></td>
                        <td>
                            <Link :href="r.applications.show(a.id)" class="btn btn-secondary btn-sm">Детали заявки</Link>
                        </td>
                    </tr>
                    <tr v-if="!applications.data.length">
                        <td colspan="7">Нет заявок.</td>
                    </tr>
                </tbody>
            </table>
            <PaginationBar :paginator="applications" />
        </div>
    </AppLayout>
</template>
