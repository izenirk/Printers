<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { useQueryFilters } from '@/composables/useQueryFilters';
import { formatMonitoringLastUpdatedAt } from '@/lib/formatDate';
import { initMonitoringPage } from '@/lib/monitoringPage';
import { optionsFromIdName, optionsFromModels } from '@/lib/selectOptions.js';
import { Link } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import { r } from '@/routes';

const FILTER_DEFAULTS = {
    filter_model: '',
    filter_cabinet: '',
    search: '',
    sort: 'inv',
    dir: 'asc',
};

const props = defineProps({
    discoveries: Array,
    urls: Object,
    models: { type: Array, default: () => [] },
    cabinets: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});

const { filters, apply, toQueryString } = useQueryFilters(props, FILTER_DEFAULTS);

const modelOptions = computed(() => optionsFromModels(props.models));
const cabinetSelectOptions = computed(() => optionsFromIdName(props.cabinets));

function applyFilters() {
    apply(r.monitoring.index);
}

function sortUrl(column) {
    const cur = filters.sort || FILTER_DEFAULTS.sort;
    const curDir = filters.dir === 'desc' ? 'desc' : 'asc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    return `${r.monitoring.index}?${toQueryString({ sort: column, dir: nextDir })}`;
}

function sortIcon(column) {
    if ((filters.sort || FILTER_DEFAULTS.sort) !== column) return '';
    return filters.dir === 'desc' ? ' ↓' : ' ↑';
}

onMounted(() => {
    initMonitoringPage(props.discoveries || []);
});
</script>

<template>
    <AppLayout title="Мониторинг">
        <div
            id="monitoring-card"
            class="card"
            :data-toner-url="urls.toner"
            :data-toner-cached-bulk-url="urls.tonerCachedBulk"
            :data-discover-url="urls.discover"
        >
            <h2>Мониторинг</h2>
            <p>
                В таблице — неархивные устройства из раздела «Устройства» с заполненным IP (пустой IP у записи не показывается). Опрос SNMP
                доступен только для IP, которые уже есть в учёте.
            </p>
            <form class="filters monitoring-filters" @submit.prevent="applyFilters">
                <div class="form-group">
                    <label>Модель</label>
                    <SearchableSelect
                        v-model="filters.filter_model"
                        :options="modelOptions"
                        empty-label="— Все —"
                        search-placeholder="Модель…"
                    />
                </div>
                <div class="form-group">
                    <label>Кабинет</label>
                    <SearchableSelect
                        v-model="filters.filter_cabinet"
                        :options="cabinetSelectOptions"
                        empty-label="— Все —"
                        search-placeholder="Кабинет…"
                    />
                </div>
                <div class="form-group">
                    <label>Поиск</label>
                    <input
                        v-model="filters.search"
                        name="search"
                        type="text"
                        placeholder="IP, инв. номер, модель, кабинет"
                    />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Применить</button>
                    <Link :href="r.monitoring.index" class="btn btn-secondary">Сбросить</Link>
                </div>
            </form>
            <p style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem">
                <button type="button" class="btn btn-secondary" id="btn-toner-refresh-selected">Обновить выделенные</button>
                <span style="font-size: 0.9rem; max-width: 28rem; color: #718096">
                    У каждого устройства — отдельный запрос, по очереди (без фоновой очереди и опроса «пакета»).
                </span>
            </p>

            <div id="add-device-form" class="card" style="display: none; margin-top: 1rem">
                <h3 style="margin-top: 0">IP должен совпадать с устройством в «Устройства»</h3>
                <form id="form-discover">
                    <div class="form-group">
                        <label for="monitoring-ip">IP-адрес или hostname</label>
                        <input id="monitoring-ip" type="text" name="ip" placeholder="192.168.1.100" required maxlength="255" style="max-width: 280px" />
                    </div>
                    <div class="form-group">
                        <label for="monitoring-community">Community (необязательно)</label>
                        <input id="monitoring-community" type="text" name="community" value="public" placeholder="public" maxlength="64" style="max-width: 280px" />
                    </div>
                    <div class="form-group">
                        <label for="monitoring-username">Логин (для Brother)</label>
                        <input id="monitoring-username" type="text" name="username" placeholder="admin" maxlength="20" style="max-width: 280px" />
                    </div>
                    <div class="form-group">
                        <label for="monitoring-password">Пароль (для Brother)</label>
                        <input id="monitoring-password" type="password" name="password" placeholder="необязательно" maxlength="50" style="max-width: 280px" />
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary" id="btn-submit-discover">Определить модель</button>
                        <button type="button" class="btn btn-secondary" id="btn-cancel-form" onclick="window.monitoringHideForm && window.monitoringHideForm()">
                            Отмена
                        </button>
                    </div>
                    <div id="discover-error" class="alert alert-error" style="display: none"></div>
                </form>
            </div>

            <table id="monitoring-table">
                <thead>
                    <tr>
                        <th style="width: 2.75rem" title="Выделить все">
                            <label style="cursor: pointer; display: flex; align-items: center; gap: 0.35rem; font-weight: 600; margin: 0">
                                <input id="monitoring-check-all" type="checkbox" autocomplete="off" /> Все
                            </label>
                        </th>
                        <th>IP / hostname</th>
                        <th>
                            <Link class="sort-link" :href="sortUrl('model')">Модель{{ sortIcon('model') }}</Link>
                        </th>
                        <th>
                            <Link class="sort-link" :href="sortUrl('cabinet')">Кабинет{{ sortIcon('cabinet') }}</Link>
                        </th>
                        <th>Уровень тонера/чернил</th>
                        <th>Пароль</th>
                        <th>Ошибки</th>
                        <th>
                            <Link class="sort-link" :href="sortUrl('last_update')">Последнее обновление{{ sortIcon('last_update') }}</Link>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="d in discoveries"
                        :key="d.id ?? d.ip"
                        :data-device-id="d.id ?? ''"
                        :data-ip="d.ip"
                        :data-model="d.model ?? ''"
                        :data-username="d.username ?? ''"
                        v-bind="
                            d.monitoring_toner_initial
                                ? { 'data-monitoring-initial': JSON.stringify(d.monitoring_toner_initial) }
                                : {}
                        "
                    >
                        <td><input type="checkbox" class="monitoring-row-check" autocomplete="off" /></td>
                        <td>{{ d.ip }}</td>
                        <td>
                            <Link
                                v-if="d.id"
                                :href="r.devices.edit(d.id)"
                                class="monitoring-model-link"
                            >{{ d.model }}</Link>
                            <span v-else>{{ d.model }}</span>
                        </td>
                        <td>{{ d.cabinet ?? '—' }}</td>
                        <td class="toner-cell">
                            <template
                                v-if="
                                    ['brother', 'xerox', 'designjet', 'canon'].some((k) =>
                                        String(d.model || '').toLowerCase().includes(k),
                                    )
                                "
                            >
                                <span class="toner-value">—</span>
                                <button type="button" class="btn btn-secondary btn-toner-refresh" style="margin-left: 0.25rem">Обновить</button>
                            </template>
                            <template v-else>
                                <span class="toner-value">—</span>
                            </template>
                        </td>
                        <td class="password-cell">
                            <span class="monitoring-password-value">{{ d.password ? '****' : '—' }}</span>
                            <button
                                v-if="d.password"
                                type="button"
                                class="btn btn-secondary monitoring-password-toggle"
                                style="margin-left: 0.25rem"
                            >
                                Показать
                            </button>
                        </td>
                        <td class="errors-cell"><span class="errors-value">—</span></td>
                        <td class="last-update-cell">
                            <span class="last-update-value">{{ formatMonitoringLastUpdatedAt(d.monitoring_last_updated_at) }}</span>
                        </td>
                    </tr>
                    <tr v-if="!discoveries.length" id="monitoring-empty-row">
                        <td colspan="8">Нет устройств с заполненным IP. Добавьте устройство в разделе «Устройства» и укажите IP.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>

<style scoped>
.monitoring-filters {
    margin-bottom: 1rem;
}
</style>
