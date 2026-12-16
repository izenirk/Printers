<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { useDeviceFilterCascade } from '@/composables/useDeviceFilterCascade';
import { useQueryFilters } from '@/composables/useQueryFilters';
import axios from 'axios';
import { clientToastError, clientToastSuccess } from '@/lib/clientToast';
import { formatDateDMY } from '@/lib/formatDate';
import {
    DEVICE_STATUS_TRANSFER_OPTIONS,
    DEVICE_STATUS_WORK_OPTIONS,
    REPORT_FORMAT_OPTIONS,
    optionsFromIdName,
    optionsFromModels,
} from '@/lib/selectOptions.js';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { r } from '@/routes';

const FILTER_DEFAULTS = {
    search_inv: '',
    search_serial: '',
    filter_model: '',
    filter_maker: '',
    filter_cabinet: '',
    filter_status_transfer: '',
    filter_status_work: '',
    filter_type: '',
    sort: 'inv',
    dir: 'asc',
    date_from: '',
    date_to: '',
};

const props = defineProps({
    devices: Object,
    makers: Array,
    types: Array,
    cabinets: Array,
    models: Array,
    deviceFilterHints: { type: Array, default: () => [] },
    filters: Object,
});

const page = usePage();
const isSenior = computed(() => page.props.auth?.user?.isSenior);

const { filters, apply, toQueryString } = useQueryFilters(props, FILTER_DEFAULTS);

const mainCascade = useDeviceFilterCascade({
    getModels: () => props.models || [],
    getHints: () => props.deviceFilterHints || [],
    getTypes: () => props.types || [],
    getMakers: () => props.makers || [],
    getCabinets: () => props.cabinets || [],
    getFilters: () => filters,
});

const {
    filteredModels: mainFilteredModels,
    filteredTypes: mainFilteredTypes,
    filteredMakers: mainFilteredMakers,
    filteredCabinets: mainFilteredCabinets,
    sanitize: sanitizeMainFilters,
} = mainCascade;

function applyFilters() {
    apply(r.devices.index);
}

function sortUrl(column) {
    const cur = filters.sort || FILTER_DEFAULTS.sort;
    const curDir = filters.dir === 'desc' ? 'desc' : 'asc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    return `${r.devices.index}?${toQueryString({ sort: column, dir: nextDir })}`;
}

function sortIcon(column) {
    if (filters.sort !== column) return '';
    return filters.dir === 'desc' ? ' ↓' : ' ↑';
}

const selectedIds = ref([]);
const checkAll = ref(false);

watch(checkAll, (v) => {
    if (!v) {
        selectedIds.value = [];
        return;
    }
    selectedIds.value = props.devices.data.map((d) => d.id);
});

const bulkForm = useForm({ device_ids: [] });

function clearArchiveSelection() {
    selectedIds.value = [];
    checkAll.value = false;
}

const archivePostOptions = {
    onSuccess: () => clearArchiveSelection(),
};

function submitBulkArchive() {
    if (selectedIds.value.length === 0) {
        clientToastError('Отметьте хотя бы одно устройство.');
        return;
    }
    if (!confirm(`Перенести в архив выбранные устройства (${selectedIds.value.length} шт.)?`)) return;
    bulkForm.device_ids = selectedIds.value;
    bulkForm.post(r.devices.archiveBulk, archivePostOptions);
}

function archiveDevice(id) {
    if (!confirm('Перенести устройство в архив?')) return;
    router.post(r.devices.archive(id), {}, archivePostOptions);
}

const reportOpen = ref(false);
const reportForm = useForm({
    filter_model: '',
    filter_maker: '',
    filter_cabinet: '',
    filter_status_transfer: '',
    filter_status_work: '',
    filter_type: '',
    date_from: '',
    date_to: '',
    format: 'csv',
});

const reportCascade = useDeviceFilterCascade({
    getModels: () => props.models || [],
    getHints: () => props.deviceFilterHints || [],
    getTypes: () => props.types || [],
    getMakers: () => props.makers || [],
    getCabinets: () => props.cabinets || [],
    getFilters: () => reportForm,
});

const {
    filteredModels: reportFilteredModels,
    filteredTypes: reportFilteredTypes,
    filteredMakers: reportFilteredMakers,
    filteredCabinets: reportFilteredCabinets,
    sanitize: sanitizeReportFilters,
} = reportCascade;

const mainModelOptions = computed(() => optionsFromModels(mainFilteredModels.value));
const mainTypeOptions = computed(() => optionsFromIdName(mainFilteredTypes.value));
const mainMakerOptions = computed(() => optionsFromIdName(mainFilteredMakers.value));
const mainCabinetOptions = computed(() => optionsFromIdName(mainFilteredCabinets.value));

const reportModelOptions = computed(() => optionsFromModels(reportFilteredModels.value));
const reportTypeOptions = computed(() => optionsFromIdName(reportFilteredTypes.value));
const reportMakerOptions = computed(() => optionsFromIdName(reportFilteredMakers.value));
const reportCabinetOptions = computed(() => optionsFromIdName(reportFilteredCabinets.value));

function openReportModal() {
    reportForm.filter_model = filters.filter_model || '';
    reportForm.filter_maker = filters.filter_maker || '';
    reportForm.filter_cabinet = filters.filter_cabinet || '';
    reportForm.filter_status_transfer = filters.filter_status_transfer || '';
    reportForm.filter_status_work = filters.filter_status_work || '';
    reportForm.filter_type = filters.filter_type || '';
    reportForm.date_from = filters.date_from || '';
    reportForm.date_to = filters.date_to || '';
    reportForm.format = 'csv';
    reportOpen.value = true;
    nextTick(() => sanitizeReportFilters(reportForm));
}

function closeReportModal() {
    reportOpen.value = false;
}

function submitReport() {
    const p = {};
    [
        'filter_model',
        'filter_maker',
        'filter_cabinet',
        'filter_status_transfer',
        'filter_status_work',
        'filter_type',
        'date_from',
        'date_to',
        'format',
    ].forEach((k) => {
        const v = reportForm[k];
        if (v !== undefined && v !== null && String(v) !== '') {
            p[k] = String(v);
        }
    });
    const url = `${r.devices.report}?${new URLSearchParams(p).toString()}`;
    window.open(url, '_blank');
    closeReportModal();
    clientToastSuccess('Отчёт открыт в новой вкладке.');
}

const suppliesModalOpen = ref(false);
const suppliesLoading = ref(false);
const suppliesError = ref('');
const suppliesRows = ref([]);
const deviceApplicationsRows = ref([]);
const suppliesDeviceTitle = ref('');
const linksTab = ref('supplies');

function closeSuppliesModal() {
    suppliesModalOpen.value = false;
    suppliesError.value = '';
    suppliesRows.value = [];
    deviceApplicationsRows.value = [];
    linksTab.value = 'supplies';
}

function applicationRefLabel(app) {
    const ext = app?.external_id;
    if (ext !== null && ext !== undefined && String(ext).trim() !== '') {
        return `№${String(ext).trim()}`;
    }
    return `#${app?.id ?? '—'}`;
}

watch(
    () => [
        filters.filter_type,
        filters.filter_maker,
        filters.filter_model,
        filters.filter_cabinet,
    ],
    () => nextTick(() => sanitizeMainFilters(filters)),
);

watch(
    () => [
        reportForm.filter_type,
        reportForm.filter_maker,
        reportForm.filter_model,
        reportForm.filter_cabinet,
    ],
    () => nextTick(() => sanitizeReportFilters(reportForm)),
);

onMounted(() => {
    nextTick(() => {
        sanitizeMainFilters(filters);
        sanitizeReportFilters(reportForm);
    });
});

async function openSuppliesModal(device) {
    suppliesModalOpen.value = true;
    suppliesLoading.value = true;
    suppliesError.value = '';
    suppliesRows.value = [];
    deviceApplicationsRows.value = [];
    linksTab.value = 'supplies';
    suppliesDeviceTitle.value = `Устройство инв. ${device.inv}`;
    try {
        const { data } = await axios.get(r.devices.compatibleSupplies(device.id));
        suppliesRows.value = data.supplies ?? [];
        deviceApplicationsRows.value = data.applications_history ?? [];
        if (data.device?.model_name) {
            suppliesDeviceTitle.value = `Инв. ${data.device.inv} — ${data.device.model_name}`;
        }
    } catch (e) {
        const msg =
            e.response?.data?.message ?? e.message ?? 'Не удалось загрузить список расходных материалов.';
        suppliesError.value = msg;
        clientToastError(msg);
    } finally {
        suppliesLoading.value = false;
    }
}
</script>

<template>
    <AppLayout title="Устройства">
        <div class="card devices-card">
            <h2>Устройства</h2>

            <form class="filters" @submit.prevent="applyFilters">
                <div class="form-group">
                    <label>Поиск по инв. номеру</label>
                    <input v-model="filters.search_inv" type="text" name="search_inv" placeholder="Инв. номер" />
                </div>
                <div class="form-group">
                    <label>Поиск по серийному</label>
                    <input v-model="filters.search_serial" type="text" name="search_serial" placeholder="Серийный номер" />
                </div>
                <div class="form-group">
                    <label>Модель</label>
                    <SearchableSelect
                        v-model="filters.filter_model"
                        :options="mainModelOptions"
                        empty-label="—"
                        search-placeholder="Модель…"
                    />
                </div>
                <div class="form-group">
                    <label>Тип</label>
                    <SearchableSelect
                        v-model="filters.filter_type"
                        :options="mainTypeOptions"
                        empty-label="—"
                        search-placeholder="Тип…"
                    />
                </div>
                <div class="form-group">
                    <label>Производитель</label>
                    <SearchableSelect
                        v-model="filters.filter_maker"
                        :options="mainMakerOptions"
                        empty-label="—"
                        search-placeholder="Производитель…"
                    />
                </div>
                <div class="form-group">
                    <label>Кабинет</label>
                    <SearchableSelect
                        v-model="filters.filter_cabinet"
                        :options="mainCabinetOptions"
                        empty-label="—"
                        search-placeholder="Кабинет…"
                    />
                </div>
                <div class="form-group">
                    <label>Статус перемещения</label>
                    <SearchableSelect
                        v-model="filters.filter_status_transfer"
                        :options="DEVICE_STATUS_TRANSFER_OPTIONS"
                        empty-label="—"
                        search-placeholder="Статус перемещения…"
                    />
                </div>
                <div class="form-group">
                    <label>Статус работы</label>
                    <SearchableSelect
                        v-model="filters.filter_status_work"
                        :options="DEVICE_STATUS_WORK_OPTIONS"
                        empty-label="—"
                        search-placeholder="Статус работы…"
                    />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Применить</button>
                    <Link :href="r.devices.index" class="btn btn-secondary">Сбросить</Link>
                </div>
            </form>

            <p>
                <span>Отчёт за период:</span>
                <button type="button" class="btn btn-secondary" style="margin-left: 0.35rem" @click="openReportModal">
                    Скачать отчёт
                </button>
                <template v-if="isSenior">
                    <Link :href="r.devices.create" class="btn btn-primary" style="margin-left: 0.5rem">Добавить устройство</Link>
                    <button type="button" class="btn btn-primary" style="margin-left: 0.5rem" @click="submitBulkArchive">Выделенное в архив</button>
                </template>
            </p>

            <div class="devices-table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th v-if="isSenior" style="width: 2.5rem">
                                <label class="archived-check-all-label">
                                    <input v-model="checkAll" type="checkbox" autocomplete="off" /> Все
                                </label>
                            </th>
                            <th><Link class="sort-link" :href="sortUrl('inv')">Инв. №{{ sortIcon('inv') }}</Link></th>
                            <th><Link class="sort-link" :href="sortUrl('serial_number')">Серийный{{ sortIcon('serial_number') }}</Link></th>
                            <th>IP</th>
                            <th><Link class="sort-link" :href="sortUrl('model')">Модель{{ sortIcon('model') }}</Link></th>
                            <th><Link class="sort-link" :href="sortUrl('maker')">Производитель{{ sortIcon('maker') }}</Link></th>
                            <th><Link class="sort-link" :href="sortUrl('type')">Тип{{ sortIcon('type') }}</Link></th>
                            <th><Link class="sort-link" :href="sortUrl('cabinet')">Кабинет{{ sortIcon('cabinet') }}</Link></th>
                            <th>Статус перемещения</th>
                            <th>Статус работы</th>
                            <th>Связи</th>
                            <th v-if="isSenior"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="d in devices.data" :key="d.id">
                            <td v-if="isSenior">
                                <input v-model="selectedIds" type="checkbox" :value="d.id" autocomplete="off" />
                            </td>
                            <td>{{ d.inv }}</td>
                            <td>{{ d.serial_number }}</td>
                            <td>{{ d.ip ?? '—' }}</td>
                            <td>{{ d.hardware_model?.name ?? '—' }}</td>
                            <td>{{ d.hardware_model?.maker_name ?? '—' }}</td>
                            <td>{{ d.hardware_model?.type_name ?? '—' }}</td>
                            <td>{{ d.cabinet?.name ?? '—' }}</td>
                            <td>
                                <span class="badge-status" :class="'badge-transfer-' + d.status_transfer">{{ d.status_transfer_label }}</span>
                            </td>
                            <td>
                                <span class="badge-status" :class="'badge-work-' + d.status_work">{{ d.status_work_label }}</span>
                            </td>
                            <td>
                                <button type="button" class="btn btn-secondary" @click="openSuppliesModal(d)">Открыть</button>
                            </td>
                            <td v-if="isSenior">
                                <div class="device-actions">
                                    <Link :href="r.devices.edit(d.id)" class="btn btn-secondary">Изм.</Link>
                                    <button type="button" class="btn btn-primary" @click="archiveDevice(d.id)">В архив</button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!devices.data.length">
                            <td :colspan="isSenior ? 12 : 10">Нет записей.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationBar :paginator="devices" />
        </div>

        <ModalDialog :show="suppliesModalOpen" :title="suppliesDeviceTitle" wide @close="closeSuppliesModal">
            <div class="links-tabs">
                <button
                    type="button"
                    class="btn"
                    :class="linksTab === 'supplies' ? 'btn-primary' : 'btn-secondary'"
                    @click="linksTab = 'supplies'"
                >
                    Связанные расходные материалы
                </button>
                <button
                    type="button"
                    class="btn"
                    :class="linksTab === 'applications' ? 'btn-primary' : 'btn-secondary'"
                    @click="linksTab = 'applications'"
                >
                    История заявок с этим устройством
                </button>
            </div>
            <p v-if="suppliesLoading" class="supplies-modal-status">Загрузка…</p>
            <p v-else-if="suppliesError" class="text-error supplies-modal-status">{{ suppliesError }}</p>
            <template v-else-if="linksTab === 'supplies'">
                <p class="supplies-modal-hint">
                    Совместимые расходные материалы по модели устройства и связям моделей в справочнике (неархивные записи).
                </p>
                <template v-if="suppliesRows.length">
                    <div class="table-wrap">
                        <table class="supplies-modal-table">
                            <thead>
                                <tr>
                                    <th>Модель</th>
                                    <th>Производитель</th>
                                    <th>Тип</th>
                                    <th>Кол-во</th>
                                    <th>Выписан со склада</th>
                                    <th>Списано</th>
                                    <th>Утилиз.</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="s in suppliesRows" :key="s.id">
                                    <td>{{ s.model_name }}</td>
                                    <td>{{ s.maker_name }}</td>
                                    <td>{{ s.type_name }}</td>
                                    <td>{{ s.quanity ?? '—' }}</td>
                                    <td>{{ s.quanity_at_work }}</td>
                                    <td>{{ s.quanity_written_off }}</td>
                                    <td>{{ s.quanity_disposed_of }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
                <p v-else class="supplies-modal-empty">Нет подходящих расходных материалов для этой модели.</p>
            </template>
            <template v-else>
                <template v-if="deviceApplicationsRows.length">
                    <div class="table-wrap">
                        <table class="supplies-modal-table">
                            <thead>
                                <tr>
                                    <th>Заявка</th>
                                    <th>Дата</th>
                                    <th>Статус</th>
                                    <th>Исполнитель</th>
                                    <th>Комментарий</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="a in deviceApplicationsRows" :key="a.id">
                                    <td>{{ applicationRefLabel(a) }}</td>
                                    <td>{{ formatDateDMY(a.date_report || a.created_at) }}</td>
                                    <td>{{ a.status_label ?? a.status ?? '—' }}</td>
                                    <td>{{ a.user_name ?? '—' }}</td>
                                    <td>{{ a.completion_comment ?? '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
                <p v-else class="supplies-modal-empty">По этому устройству заявок пока нет.</p>
            </template>
        </ModalDialog>

        <ModalDialog :show="reportOpen" title="Формирование отчёта по устройствам" wide @close="closeReportModal">
            <form @submit.prevent="submitReport">
                <div class="filters report-modal-grid">
                    <div class="form-group">
                        <label>Модель</label>
                        <SearchableSelect
                            v-model="reportForm.filter_model"
                            :options="reportModelOptions"
                            empty-label="— Все —"
                            search-placeholder="Модель…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Тип</label>
                        <SearchableSelect
                            v-model="reportForm.filter_type"
                            :options="reportTypeOptions"
                            empty-label="— Все —"
                            search-placeholder="Тип…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Производитель</label>
                        <SearchableSelect
                            v-model="reportForm.filter_maker"
                            :options="reportMakerOptions"
                            empty-label="— Все —"
                            search-placeholder="Производитель…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Кабинет</label>
                        <SearchableSelect
                            v-model="reportForm.filter_cabinet"
                            :options="reportCabinetOptions"
                            empty-label="— Все —"
                            search-placeholder="Кабинет…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Статус перемещения</label>
                        <SearchableSelect
                            v-model="reportForm.filter_status_transfer"
                            :options="DEVICE_STATUS_TRANSFER_OPTIONS"
                            empty-label="— Все —"
                            search-placeholder="Статус перемещения…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Статус работы</label>
                        <SearchableSelect
                            v-model="reportForm.filter_status_work"
                            :options="DEVICE_STATUS_WORK_OPTIONS"
                            empty-label="— Все —"
                            search-placeholder="Статус работы…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Дата с</label>
                        <DateInput v-model="reportForm.date_from" />
                    </div>
                    <div class="form-group">
                        <label>Дата по</label>
                        <DateInput v-model="reportForm.date_to" />
                    </div>
                    <div class="form-group">
                        <label>Тип файла</label>
                        <SearchableSelect
                            v-model="reportForm.format"
                            :options="REPORT_FORMAT_OPTIONS"
                            :allow-empty="false"
                            :searchable="false"
                        />
                    </div>
                </div>
                <div class="modal-footer-btns">
                    <button type="submit" class="btn btn-primary">Сформировать</button>
                    <button type="button" class="btn btn-secondary" @click="closeReportModal">Отмена</button>
                </div>
            </form>
        </ModalDialog>
    </AppLayout>
</template>

<style scoped>
.devices-card {
    width: min(1680px, calc(100vw - 4rem));
    margin-left: 50%;
    transform: translateX(-50%);
}

.devices-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.devices-table-wrap table {
    min-width: 1180px;
}

.supplies-modal-hint {
    margin: 0 0 0.75rem;
    font-size: 0.875rem;
    color: #4a5568;
}
.links-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin: 0 0 0.8rem;
}
.supplies-modal-status {
    margin: 0;
}
.supplies-modal-empty {
    margin: 0;
    color: #718096;
}
.text-error {
    color: #c53030;
}
.table-wrap {
    overflow-x: auto;
    margin: 0 -0.25rem;
}
.supplies-modal-table {
    width: 100%;
    font-size: 0.875rem;
}
.supplies-modal-table th,
.supplies-modal-table td {
    padding: 0.4rem 0.5rem;
}
.report-modal-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 0.25rem 0.75rem;
}

@media (max-width: 980px) {
    .devices-card {
        width: 100%;
        margin-left: 0;
        transform: none;
    }
}
</style>
