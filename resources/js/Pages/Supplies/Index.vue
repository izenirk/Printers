<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { useQueryFilters } from '@/composables/useQueryFilters';
import { useSupplyFilterCascade } from '@/composables/useSupplyFilterCascade';
import { clientToastError, clientToastSuccess } from '@/lib/clientToast';
import { formatDateDMY } from '@/lib/formatDate';
import {
    optionsFromIdName,
    optionsFromModels,
    optionsFromOperationsMap,
    optionsFromSupplies,
    optionsFromValueLabel,
    REPORT_FORMAT_OPTIONS,
    SUPPLY_TRANSFER_STATUS_OPTIONS,
} from '@/lib/selectOptions.js';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { r } from '@/routes';

const FILTER_DEFAULTS = {
    search: '',
    filter_model: '',
    filter_maker: '',
    filter_type: '',
    sort: 'id',
    dir: 'asc',
};

const props = defineProps({
    supplies: Object,
    makers: Array,
    types: Array,
    models: Array,
    supplyFilterHints: { type: Array, default: () => [] },
    filters: Object,
    transferOperations: Object,
    transferOperationSupplies: Array,
    transferOperationFilters: Object,
});

const page = usePage();
const route = useRoute();
const isSenior = computed(() => page.props.auth?.user?.isSenior);
const OP_LABELS = {
    keeping: 'Закупили',
    at_work: 'Выписан со склада',
    written_off: 'Списан',
    disposed_of: 'Утилизирован',
};

const { filters } = useQueryFilters(props, FILTER_DEFAULTS);

const mainCascade = useSupplyFilterCascade({
    getModels: () => props.models || [],
    getHints: () => props.supplyFilterHints || [],
    getTypes: () => props.types || [],
    getMakers: () => props.makers || [],
    getFilters: () => filters,
});

const {
    filteredModels: mainFilteredModels,
    filteredTypes: mainFilteredTypes,
    filteredMakers: mainFilteredMakers,
    sanitize: sanitizeMainFilters,
} = mainCascade;

const mainFilterTypeOptions = computed(() => optionsFromIdName(mainFilteredTypes.value));
const mainFilterMakerOptions = computed(() => optionsFromIdName(mainFilteredMakers.value));
const mainFilterModelOptions = computed(() => optionsFromModels(mainFilteredModels.value));
const operationSupplyFilter = ref(props.transferOperationFilters?.op_supply ?? '');
const operationDateFrom = ref(props.transferOperationFilters?.op_date_from ?? '');
const operationDateTo = ref(props.transferOperationFilters?.op_date_to ?? '');
const showOperationsJournal = computed(() => route.query.ops_journal === '1');

watch(
    () => props.transferOperationFilters,
    (f) => {
        if (!f) return;
        operationSupplyFilter.value = f.op_supply ?? '';
        operationDateFrom.value = f.op_date_from ?? '';
        operationDateTo.value = f.op_date_to ?? '';
    },
    { deep: true },
);
let suppliesVisitInFlight = false;
let lastSuppliesVisitSignature = '';
let lastSuppliesVisitAt = 0;

function applyFilters() {
    visitSupplies(tabQuery({ ops_journal: undefined, operations_page: undefined }));
}

function sortParams(column) {
    const cur = filters.sort || FILTER_DEFAULTS.sort;
    const curDir = filters.dir === 'desc' ? 'desc' : 'asc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    return tabQuery({ sort: column, dir: nextDir, ops_journal: undefined, operations_page: undefined });
}

function sortIcon(column) {
    if (filters.sort !== column) return '';
    return filters.dir === 'desc' ? ' ↓' : ' ↑';
}

function applySort(column) {
    visitSupplies(sortParams(column));
}

function resetFilters() {
    filters.search = '';
    filters.filter_type = '';
    filters.filter_model = '';
    filters.filter_maker = '';
    filters.sort = FILTER_DEFAULTS.sort;
    filters.dir = FILTER_DEFAULTS.dir;
    visitSupplies(tabQuery({ ops_journal: undefined, operations_page: undefined }));
}

function tabQuery(extra = {}) {
    return {
        search: filters.search?.trim() || undefined,
        filter_type: filters.filter_type || undefined,
        filter_model: filters.filter_model || undefined,
        filter_maker: filters.filter_maker || undefined,
        sort: filters.sort || undefined,
        dir: filters.dir || undefined,
        ...extra,
    };
}

function journalFilterQuery() {
    return {
        ops_journal: 1,
        op_supply: operationSupplyFilter.value || undefined,
        op_date_from: operationDateFrom.value || undefined,
        op_date_to: operationDateTo.value || undefined,
    };
}

function openOperationsJournal() {
    visitSupplies(tabQuery(journalFilterQuery()));
}

function closeOperationsJournal() {
    visitSupplies(
        tabQuery({
            ops_journal: undefined,
            operations_page: undefined,
            op_supply: undefined,
            op_date_from: undefined,
            op_date_to: undefined,
        }),
    );
}

function applyOperationFilter() {
    if (operationDateFrom.value && operationDateTo.value && operationDateFrom.value > operationDateTo.value) {
        clientToastError('Дата «с» не может быть позже даты «по».');
        return;
    }
    visitSupplies(
        tabQuery({
            ...journalFilterQuery(),
            operations_page: undefined,
        }),
    );
}

function resetOperationPeriod() {
    operationDateFrom.value = '';
    operationDateTo.value = '';
    visitSupplies(
        tabQuery({
            ...journalFilterQuery(),
            operations_page: undefined,
        }),
    );
}

function visitSupplies(params) {
    const signature = JSON.stringify(params ?? {});
    const now = Date.now();

    // Защита от циклических одинаковых запросов на /supplies.
    if (suppliesVisitInFlight && signature === lastSuppliesVisitSignature) return;
    if (signature === lastSuppliesVisitSignature && now - lastSuppliesVisitAt < 1000) return;

    suppliesVisitInFlight = true;
    lastSuppliesVisitSignature = signature;
    lastSuppliesVisitAt = now;

    router.get(r.supplies.index, params, {
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            suppliesVisitInFlight = false;
        },
    });
}

/** Допустимые операции при клике по ячейке «ведра» остатков. */
function transferOptionsForBucket(supply, bucket) {
    const q = Number(supply?.quanity ?? 0);
    const aw = Number(supply?.quanity_at_work ?? 0);
    const wo = Number(supply?.quanity_written_off ?? 0);
    const opts = [];
    if (bucket === 'stock') {
        if (q > 0) {
            opts.push({ value: 'at_work', label: OP_LABELS.at_work, max: q });
            opts.push({ value: 'written_off', label: `${OP_LABELS.written_off} (брак)`, max: q });
        }
        opts.push({ value: 'keeping', label: OP_LABELS.keeping, max: null });
    } else if (bucket === 'at_work' && aw > 0) {
        opts.push({ value: 'written_off', label: OP_LABELS.written_off, max: aw });
    } else if (bucket === 'written_off' && wo > 0) {
        opts.push({ value: 'disposed_of', label: OP_LABELS.disposed_of, max: wo });
    }
    return opts;
}

function canOpenTransferCell(supply, bucket) {
    return transferOptionsForBucket(supply, bucket).length > 0;
}

function operationApplicationLabel(op) {
    const externalId = op?.application?.external_id;
    if (externalId !== null && externalId !== undefined && String(externalId).trim() !== '') {
        return `Заявка №${String(externalId).trim()}`;
    }
    const localId = Number(op?.id_application);
    if (Number.isInteger(localId) && localId > 0) {
        return `Заявка #${localId}`;
    }
    return '';
}

function operationApplicationHref(op) {
    const localId = Number(op?.id_application);
    if (Number.isInteger(localId) && localId > 0) {
        return r.applications.show(localId);
    }
    return null;
}

const showTransferModal = ref(false);
const transferSupply = ref(null);
const transferBucket = ref(null);
const transferOp = ref('at_work');
const transferQty = ref(1);
const transferFile = ref(null);
const transferWriteOffReason = ref('');
const transferErr = ref('');
const transferProcessing = ref(false);

const transferOpChoices = computed(() =>
    transferSupply.value ? transferOptionsForBucket(transferSupply.value, transferBucket.value) : [],
);

const transferOpSelectOptions = computed(() => optionsFromValueLabel(transferOpChoices.value));

const transferSelectedMeta = computed(() => transferOpChoices.value.find((o) => o.value === transferOp.value) ?? null);
const transferRequiresWriteOffReason = computed(() => transferBucket.value === 'stock' && transferOp.value === 'written_off');

function openTransferModal(supply, bucket) {
    if (!isSenior.value) return;
    const opts = transferOptionsForBucket(supply, bucket);
    if (!opts.length) return;
    transferSupply.value = supply;
    transferBucket.value = bucket;
    transferOp.value = opts[0].value;
    const m = opts[0].max;
    transferQty.value = m != null ? Math.min(1, m) : 1;
    transferFile.value = null;
    transferWriteOffReason.value = '';
    transferErr.value = '';
    showTransferModal.value = true;
}

function closeTransferModal() {
    showTransferModal.value = false;
    transferSupply.value = null;
    transferBucket.value = null;
    transferErr.value = '';
    transferFile.value = null;
    transferWriteOffReason.value = '';
    transferProcessing.value = false;
}

watch(transferOp, () => {
    if (!showTransferModal.value || !transferSupply.value) return;
    const meta = transferSelectedMeta.value;
    if (!meta) return;
    if (meta.max != null && Number(transferQty.value) > meta.max) {
        transferQty.value = meta.max;
    }
});

function submitTransferOperation() {
    const s = transferSupply.value;
    if (!s) return;
    const meta = transferSelectedMeta.value;
    const qty = Number(transferQty.value);
    if (!Number.isInteger(qty) || qty < 1) {
        transferErr.value = 'Укажите целое количество не меньше 1.';
        return;
    }
    if (meta?.max != null && qty > meta.max) {
        transferErr.value = `Не больше ${meta.max}.`;
        return;
    }
    if (transferRequiresWriteOffReason.value && !String(transferWriteOffReason.value || '').trim()) {
        transferErr.value = 'Для списания брака со склада укажите причину.';
        return;
    }
    transferErr.value = '';
    transferProcessing.value = true;
    const fd = new FormData();
    fd.append('id_supply', String(s.id));
    fd.append('quantity', String(qty));
    fd.append('operation', transferOp.value);
    fd.append('source_bucket', String(transferBucket.value || ''));
    if (transferRequiresWriteOffReason.value) {
        fd.append('write_off_reason', String(transferWriteOffReason.value || '').trim());
    }
    if (transferFile.value) {
        fd.append('document', transferFile.value);
    }
    router.post(r.transferOperations.store, fd, {
        onSuccess: () => closeTransferModal(),
        onError: (errors) => {
            transferErr.value =
                fieldError(errors?._message) ||
                fieldError(errors?.document) ||
                fieldError(errors?.quantity) ||
                fieldError(errors?.operation) ||
                fieldError(errors?.write_off_reason) ||
                'Не удалось выполнить операцию.';
        },
        onFinish: () => {
            transferProcessing.value = false;
        },
    });
}

/* ——— Создание ——— */
const showCreate = ref(false);
const createType = ref('');
const createMaker = ref('');
const createForm = useForm({ quanity: 0, id_model: '' });

const createFilteredTypes = computed(() => {
    const maker = String(createMaker.value || '');
    if (!maker) return props.types || [];
    const allowedTypeIds = new Set(
        (props.models || [])
            .filter((m) => String(m.id_maker) === maker)
            .map((m) => Number(m.id_type)),
    );
    return (props.types || []).filter((t) => allowedTypeIds.has(Number(t.id)));
});

const createFilteredMakers = computed(() => {
    const type = String(createType.value || '');
    if (!type) return props.makers || [];
    const allowedMakerIds = new Set(
        (props.models || [])
            .filter((m) => String(m.id_type) === type)
            .map((m) => Number(m.id_maker)),
    );
    return (props.makers || []).filter((m) => allowedMakerIds.has(Number(m.id)));
});

const createFilteredModels = computed(() => {
    if (!createType.value || !createMaker.value) {
        return [];
    }
    return props.models.filter(
        (m) => String(m.id_type) === String(createType.value) && String(m.id_maker) === String(createMaker.value),
    );
});

const createTypeOptions = computed(() => optionsFromIdName(createFilteredTypes.value));
const createMakerOptions = computed(() => optionsFromIdName(createFilteredMakers.value));
const createModelOptions = computed(() => optionsFromIdName(createFilteredModels.value));

watch(
    createFilteredModels,
    (list) => {
        if (list.length === 1) {
            createForm.id_model = String(list[0].id);
            return;
        }
        if (list.length === 0) {
            createForm.id_model = '';
            return;
        }
        if (!createForm.id_model || !list.some((m) => String(m.id) === String(createForm.id_model))) {
            createForm.id_model = '';
        }
    },
    { immediate: true },
);

watch(createFilteredTypes, (list) => {
    if (createType.value && !list.some((t) => String(t.id) === String(createType.value))) {
        createType.value = '';
    }
});

watch(createFilteredMakers, (list) => {
    if (createMaker.value && !list.some((m) => String(m.id) === String(createMaker.value))) {
        createMaker.value = '';
    }
});

function openCreateModal() {
    createType.value = '';
    createMaker.value = '';
    createForm.clearErrors();
    createForm.reset();
    createForm.quanity = 0;
    showCreate.value = true;
}

function closeCreateModal() {
    showCreate.value = false;
}

function submitCreate() {
    createForm.clearErrors();
    if (!createForm.id_model) {
        createForm.setError(
            'id_model',
            'Выберите тип и производителя, затем модель из справочника.',
        );
        return;
    }
    createForm
        .transform((d) => ({ ...d, id_model: d.id_model ? Number(d.id_model) : null }))
        .post(r.supplies.store, {
            onSuccess: closeCreateModal,
            preserveScroll: true,
            onError: onSupplyValidationError,
        });
}

/* ——— Редактирование ——— */
const showEdit = ref(false);
const editSupplyId = ref(null);
const editSupply = ref(null);
const editType = ref('');
const editMaker = ref('');
const editForm = useForm({ id_model: '' });

const editFilteredModels = computed(() => {
    if (!editType.value || !editMaker.value) {
        return [];
    }
    return props.models.filter(
        (m) => String(m.id_type) === String(editType.value) && String(m.id_maker) === String(editMaker.value),
    );
});

const editTypeOptions = computed(() => optionsFromIdName(props.types));
const editMakerOptions = computed(() => optionsFromIdName(props.makers));
const editModelOptions = computed(() => optionsFromIdName(editFilteredModels.value));

watch(
    editFilteredModels,
    (list) => {
        if (list.length === 1) {
            editForm.id_model = String(list[0].id);
            return;
        }
        if (list.length === 0) {
            editForm.id_model = '';
            return;
        }
        if (!editForm.id_model || !list.some((m) => String(m.id) === String(editForm.id_model))) {
            editForm.id_model = '';
        }
    },
    { immediate: true },
);

function openEditModal(s) {
    editSupplyId.value = s.id;
    editSupply.value = s;
    const hm = s.hardware_model;
    editType.value = hm?.id_type != null ? String(hm.id_type) : '';
    editMaker.value = hm?.id_maker != null ? String(hm.id_maker) : '';
    editForm.clearErrors();
    editForm.id_model = s.id_model != null ? String(s.id_model) : '';
    showEdit.value = true;
}

function closeEditModal() {
    showEdit.value = false;
    editSupplyId.value = null;
    editSupply.value = null;
}

function submitEdit() {
    if (!editSupplyId.value) return;
    editForm.clearErrors();
    if (!editForm.id_model) {
        editForm.setError('id_model', 'Выберите тип, производителя и модель из справочника.');
        return;
    }
    editForm
        .transform((d) => ({ ...d, id_model: d.id_model ? Number(d.id_model) : null }))
        .put(r.supplies.update(editSupplyId.value), {
            onSuccess: closeEditModal,
            preserveScroll: true,
            onError: onSupplyValidationError,
        });
}

/** Текст ошибки (строка или первый элемент массива с бэкенда). */
function fieldError(err) {
    if (err == null || err === '') return '';
    return Array.isArray(err) ? String(err[0] ?? '') : String(err);
}

/** Ошибка уникальности тройки «тип + производитель + наименование» с бэкенда (store/update). */
function isSupplyDuplicateServerError(message) {
    const t = String(message || '');
    return t.includes('такой же комбинацией «тип + производитель + наименование»');
}

const showDuplicatePopup = ref(false);
const duplicatePopupText = ref('');

function closeDuplicatePopup() {
    showDuplicatePopup.value = false;
    duplicatePopupText.value = '';
}

function onSupplyValidationError(errors) {
    const msg = fieldError(errors?.id_model);
    if (isSupplyDuplicateServerError(msg)) {
        duplicatePopupText.value = msg;
        showDuplicatePopup.value = true;
    }
}

const reportOpen = ref(false);
const reportForm = useForm({
    filter_type: '',
    filter_model: '',
    filter_maker: '',
    filter_status_transfer: '',
    date_from: '',
    date_to: '',
    format: 'csv',
});

const reportCascade = useSupplyFilterCascade({
    getModels: () => props.models || [],
    getHints: () => props.supplyFilterHints || [],
    getTypes: () => props.types || [],
    getMakers: () => props.makers || [],
    getFilters: () => reportForm,
});

const {
    filteredModels: reportFilteredModels,
    filteredTypes: reportFilteredTypes,
    filteredMakers: reportFilteredMakers,
    sanitize: sanitizeReportFilters,
} = reportCascade;

const reportFilterTypeOptions = computed(() => optionsFromIdName(reportFilteredTypes.value));
const reportFilterMakerOptions = computed(() => optionsFromIdName(reportFilteredMakers.value));
const reportFilterModelOptions = computed(() => optionsFromModels(reportFilteredModels.value));
const operationSupplyOptions = computed(() => optionsFromSupplies(props.transferOperationSupplies));

function openReportModal() {
    reportForm.filter_type = filters.filter_type || '';
    reportForm.filter_model = filters.filter_model || '';
    reportForm.filter_maker = filters.filter_maker || '';
    reportForm.filter_status_transfer = '';
    reportForm.date_from = '';
    reportForm.date_to = '';
    reportForm.format = 'csv';
    reportOpen.value = true;
    nextTick(() => sanitizeReportFilters(reportForm));
}

function closeReportModal() {
    reportOpen.value = false;
}

function submitReport() {
    const p = {};
    ['filter_type', 'filter_model', 'filter_maker', 'filter_status_transfer', 'date_from', 'date_to', 'format'].forEach((k) => {
        const v = reportForm[k];
        if (v !== undefined && v !== null && String(v) !== '') {
            p[k] = String(v);
        }
    });
    const search = filters.search?.trim();
    if (search) {
        p.search = search;
    }
    window.open(`${r.supplies.report}?${new URLSearchParams(p).toString()}`, '_blank');
    closeReportModal();
    clientToastSuccess('Отчёт открыт в новой вкладке.');
}

watch(
    () => [filters.filter_type, filters.filter_maker, filters.filter_model],
    () => nextTick(() => sanitizeMainFilters(filters)),
);

watch(
    () => [reportForm.filter_type, reportForm.filter_maker, reportForm.filter_model],
    () => nextTick(() => sanitizeReportFilters(reportForm)),
);

onMounted(() => {
    nextTick(() => {
        sanitizeMainFilters(filters);
        sanitizeReportFilters(reportForm);
    });
});
</script>

<template>
    <AppLayout title="Расходные материалы">
        <div class="card">
            <h2>Расходные материалы</h2>
            <p v-if="isSenior" class="supply-ops-toolbar">
                <button type="button" class="btn btn-secondary" @click="openOperationsJournal">Журнал операций</button>
            </p>
            <form class="filters" @submit.prevent="applyFilters">
                <div class="form-group">
                    <label>Поиск</label>
                    <input
                        v-model="filters.search"
                        type="search"
                        name="search"
                        placeholder="ID, модель, производитель, тип"
                        autocomplete="off"
                    />
                </div>
                <div class="form-group">
                    <label>Тип</label>
                    <SearchableSelect
                        v-model="filters.filter_type"
                        :options="mainFilterTypeOptions"
                        empty-label="—"
                        search-placeholder="Тип…"
                    />
                </div>
                <div class="form-group">
                    <label>Производитель</label>
                    <SearchableSelect
                        v-model="filters.filter_maker"
                        :options="mainFilterMakerOptions"
                        empty-label="—"
                        search-placeholder="Производитель…"
                    />
                </div>
                <div class="form-group">
                    <label>Модель</label>
                    <SearchableSelect
                        v-model="filters.filter_model"
                        :options="mainFilterModelOptions"
                        empty-label="—"
                        search-placeholder="Модель…"
                    />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Применить</button>
                    <button type="button" class="btn btn-secondary" @click="resetFilters">Сбросить</button>
                </div>
            </form>
            <p class="supplies-toolbar-row">
                <span class="supplies-report-label">Отчёт за период:</span>
                <button type="button" class="btn btn-secondary" @click="openReportModal">Скачать отчёт</button>
                <template v-if="isSenior">
                    <button type="button" class="btn btn-primary supplies-toolbar-add" @click="openCreateModal">
                        Добавить расходный материал
                    </button>
                </template>
            </p>
            <table>
                <thead>
                    <tr>
                        <th><button type="button" class="sort-link" @click="applySort('id')">ID{{ sortIcon('id') }}</button></th>
                        <th><button type="button" class="sort-link" @click="applySort('type')">Тип{{ sortIcon('type') }}</button></th>
                        <th><button type="button" class="sort-link" @click="applySort('maker')">Производитель{{ sortIcon('maker') }}</button></th>
                        <th><button type="button" class="sort-link" @click="applySort('model')">Модель{{ sortIcon('model') }}</button></th>
                        <th>На складе</th>
                        <th>{{ OP_LABELS.at_work }}</th>
                        <th>Списан</th>
                        <th>Утилизирован</th>
                        <th v-if="isSenior"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in supplies.data" :key="s.id">
                        <td>{{ s.id }}</td>
                        <td>{{ s.hardware_model?.type?.name ?? '—' }}</td>
                        <td>{{ s.hardware_model?.maker?.name ?? '—' }}</td>
                        <td>{{ s.hardware_model?.name ?? '—' }}</td>
                        <td>
                            <button
                                v-if="isSenior && canOpenTransferCell(s, 'stock')"
                                type="button"
                                class="qty-cell"
                                :title="'Операция: со склада или поступление'"
                                @click="openTransferModal(s, 'stock')"
                            >
                                {{ s.quanity ?? 0 }}
                            </button>
                            <span v-else>{{ s.quanity ?? 0 }}</span>
                        </td>
                        <td>
                            <button
                                v-if="isSenior && canOpenTransferCell(s, 'at_work')"
                                type="button"
                                class="qty-cell"
                                title="Операция: в списание"
                                @click="openTransferModal(s, 'at_work')"
                            >
                                {{ s.quanity_at_work ?? 0 }}
                            </button>
                            <span v-else>{{ s.quanity_at_work ?? 0 }}</span>
                        </td>
                        <td>
                            <button
                                v-if="isSenior && canOpenTransferCell(s, 'written_off')"
                                type="button"
                                class="qty-cell"
                                title="Операция: утилизация"
                                @click="openTransferModal(s, 'written_off')"
                            >
                                {{ s.quanity_written_off ?? 0 }}
                            </button>
                            <span v-else>{{ s.quanity_written_off ?? 0 }}</span>
                        </td>
                        <td>{{ s.quanity_disposed_of ?? 0 }}</td>
                        <td v-if="isSenior">
                            <button type="button" class="btn btn-secondary" @click="router.post(r.supplies.archive(s.id))">В архив</button>
                        </td>
                    </tr>
                    <tr v-if="!supplies.data.length">
                        <td :colspan="isSenior ? 9 : 8">Нет записей.</td>
                    </tr>
                </tbody>
            </table>
            <PaginationBar :paginator="supplies" />
        </div>

        <ModalDialog
            v-if="isSenior"
            :show="showOperationsJournal"
            title="Журнал операций над расходниками"
            wide
            panel-class="modal-panel-journal"
            @close="closeOperationsJournal"
        >
            <div class="operations-journal-body">
                <form class="filters journal-filters" @submit.prevent="applyOperationFilter">
                    <div class="form-group">
                        <label>Расходный материал</label>
                        <SearchableSelect
                            v-model="operationSupplyFilter"
                            :options="operationSupplyOptions"
                            empty-label="— Все —"
                            search-placeholder="Расходный материал…"
                        />
                    </div>
                    <div class="form-group">
                        <label for="op-date-from">Период: с</label>
                        <DateInput id="op-date-from" v-model="operationDateFrom" name="op_date_from" />
                    </div>
                    <div class="form-group">
                        <label for="op-date-to">по</label>
                        <DateInput id="op-date-to" v-model="operationDateTo" name="op_date_to" />
                    </div>
                    <div class="form-group journal-filter-actions">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <button type="button" class="btn btn-secondary" @click="resetOperationPeriod">Сбросить период</button>
                    </div>
                </form>
                <p class="text-muted journal-hint">
                    Новую операцию проводите в таблице выше: нажмите на число в колонке «На складе», «{{ OP_LABELS.at_work }}» или «Списан» и укажите количество.
                </p>
                <div class="operations-journal-table-scroll" role="region" aria-label="Таблица операций">
                    <table class="operations-journal-table">
                        <thead>
                            <tr>
                                <th>Дата</th>
                                <th>Расходный материал</th>
                                <th>Количество</th>
                                <th>Операция</th>
                                <th>Причина</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="op in transferOperations?.data || []" :key="op.id">
                                <td class="journal-cell-nowrap">{{ formatDateDMY(op.created_at) }}</td>
                                <td class="journal-cell-supply">
                                    {{ op.supply?.hardware_model?.name ?? '—' }} (#{{ op.id_supply }})
                                </td>
                                <td class="journal-cell-nowrap">{{ op.quantity }}</td>
                                <td>{{ OP_LABELS[op.operation] ?? op.operation }}</td>
                                <td class="journal-cell-reason">
                                    <div class="journal-reason-actions">
                                        <span v-if="op.write_off_reason" class="journal-reason-text">{{
                                            op.write_off_reason
                                        }}</span>
                                        <span
                                            v-else-if="!op.document_url && !operationApplicationHref(op)"
                                            class="text-muted"
                                            >—</span
                                        >
                                        <a
                                            v-if="op.document_url"
                                            :href="op.document_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="btn btn-secondary btn-sm reason-action-btn"
                                            >{{ op.document_label || 'Документ' }}</a
                                        >
                                        <Link
                                            v-if="operationApplicationHref(op)"
                                            :href="operationApplicationHref(op)"
                                            class="btn btn-secondary btn-sm reason-action-btn"
                                        >
                                            {{ operationApplicationLabel(op) }}
                                        </Link>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!(transferOperations?.data || []).length">
                                <td colspan="5">Нет операций.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <PaginationBar
                    class="operations-journal-pagination"
                    :paginator="transferOperations"
                    page-param="operations_page"
                    per-page-param="operations_per_page"
                />
            </div>
        </ModalDialog>

        <ModalDialog
            v-if="isSenior"
            :show="showTransferModal"
            title="Операция над расходником"
            wide
            @close="closeTransferModal"
        >
            <div v-if="transferSupply" class="supply-modal-form">
                <p class="transfer-modal-lead">
                    <strong>#{{ transferSupply.id }}</strong>
                    — {{ transferSupply.hardware_model?.name ?? '—' }}
                    <span v-if="transferSupply.hardware_model?.maker?.name" class="text-muted">
                        ({{ transferSupply.hardware_model.maker.name }})
                    </span>
                </p>
                <p class="text-muted transfer-modal-balances">
                    На складе: {{ transferSupply.quanity ?? 0 }} · {{ OP_LABELS.at_work }}: {{ transferSupply.quanity_at_work ?? 0 }} · Списан:
                    {{ transferSupply.quanity_written_off ?? 0 }} · Утилизирован: {{ transferSupply.quanity_disposed_of ?? 0 }}
                </p>
                <div v-if="transferErr" class="supply-modal-field-error" role="alert">{{ transferErr }}</div>
                <div class="form-group">
                    <label>Операция</label>
                    <SearchableSelect
                        v-model="transferOp"
                        :options="transferOpSelectOptions"
                        :allow-empty="false"
                        :searchable="false"
                        :disabled="transferProcessing"
                    />
                </div>
                <div class="form-group">
                    <label>Количество</label>
                    <input
                        v-model.number="transferQty"
                        type="number"
                        min="1"
                        :max="transferSelectedMeta?.max != null ? transferSelectedMeta.max : undefined"
                        :disabled="transferProcessing"
                    />
                    <p v-if="transferSelectedMeta?.max != null" class="supply-modal-field-hint">Максимум: {{ transferSelectedMeta.max }}</p>
                </div>
                <div v-if="transferRequiresWriteOffReason" class="form-group">
                    <label>Причина списания брака *</label>
                    <textarea
                        v-model="transferWriteOffReason"
                        rows="3"
                        maxlength="1000"
                        :disabled="transferProcessing"
                        placeholder="Опишите причину списания расходника как брак"
                    />
                </div>
                <div class="form-group">
                    <label>Связанный документ (необязательно)</label>
                    <input
                        type="file"
                        accept=".pdf,.csv,.xlsx,.xls,application/pdf,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                        :disabled="transferProcessing"
                        @change="transferFile = $event.target.files?.[0] ?? null"
                    />
                    <p class="supply-modal-field-hint">Допустимые форматы: PDF, CSV, Excel (.xlsx, .xls). Максимальный размер — 10 МБ.</p>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-primary" :disabled="transferProcessing" @click="submitTransferOperation">
                        Выполнить
                    </button>
                    <button type="button" class="btn btn-secondary" :disabled="transferProcessing" @click="closeTransferModal">Отмена</button>
                </div>
            </div>
        </ModalDialog>

        <ModalDialog v-if="isSenior" :show="showCreate" title="Добавить расходный материал" wide @close="closeCreateModal">
            <form class="supply-modal-form" @submit.prevent="submitCreate">
                <div
                    v-if="createForm.hasErrors"
                    class="supply-modal-errors-summary"
                    role="alert"
                    aria-live="polite"
                >
                    Не удалось сохранить — проверьте поля ниже.
                </div>
                <div class="form-group">
                    <label>Тип *</label>
                    <SearchableSelect
                        v-model="createType"
                        :options="createTypeOptions"
                        empty-label="—"
                        search-placeholder="Тип…"
                        @change="createForm.clearErrors('id_model')"
                    />
                </div>
                <div class="form-group">
                    <label>Производитель *</label>
                    <SearchableSelect
                        v-model="createMaker"
                        :options="createMakerOptions"
                        empty-label="—"
                        search-placeholder="Производитель…"
                        @change="createForm.clearErrors('id_model')"
                    />
                </div>
                <div class="form-group">
                    <label for="supply-create-id-model">Модель (справочник) *</label>
                    <SearchableSelect
                        id="supply-create-id-model"
                        v-model="createForm.id_model"
                        :options="createModelOptions"
                        :disabled="!createFilteredModels.length"
                        :invalid="!!fieldError(createForm.errors.id_model)"
                        empty-label="—"
                        search-placeholder="Модель…"
                        @change="createForm.clearErrors('id_model')"
                    />
                    <p
                        v-if="fieldError(createForm.errors.id_model)"
                        id="supply-create-id-model-err"
                        class="supply-modal-field-error"
                    >
                        {{ fieldError(createForm.errors.id_model) }}
                    </p>
                    <p v-else-if="createType && createMaker && !createFilteredModels.length" class="supply-modal-field-hint">
                        Нет модели для этой пары — добавьте её в справочнике «Модели оборудования».
                    </p>
                </div>
                <div class="form-group">
                    <label for="supply-create-quanity">Начальный остаток на складе *</label>
                    <input
                        id="supply-create-quanity"
                        v-model.number="createForm.quanity"
                        type="number"
                        min="0"
                        :class="{ 'has-field-error': !!fieldError(createForm.errors.quanity) }"
                        :aria-invalid="fieldError(createForm.errors.quanity) ? 'true' : 'false'"
                        :aria-describedby="fieldError(createForm.errors.quanity) ? 'supply-create-quanity-err' : undefined"
                        required
                        @input="createForm.clearErrors('quanity')"
                    />
                    <p
                        v-if="fieldError(createForm.errors.quanity)"
                        id="supply-create-quanity-err"
                        class="supply-modal-field-error"
                    >
                        {{ fieldError(createForm.errors.quanity) }}
                    </p>
                </div>
                <template v-for="(raw, key) in createForm.errors" :key="'extra-' + key">
                    <p
                        v-if="fieldError(raw) && key !== 'id_model' && key !== 'quanity'"
                        class="supply-modal-field-error"
                    >
                        {{ fieldError(raw) }}
                    </p>
                </template>
                <div class="modal-actions">
                    <button type="submit" class="btn btn-primary" :disabled="createForm.processing">Сохранить</button>
                    <button type="button" class="btn btn-secondary" @click="closeCreateModal">Отмена</button>
                </div>
            </form>
        </ModalDialog>

        <ModalDialog v-if="isSenior" :show="showEdit" title="Редактировать расходный материал" wide @close="closeEditModal">
            <form class="supply-modal-form" @submit.prevent="submitEdit">
                <div
                    v-if="editForm.hasErrors"
                    class="supply-modal-errors-summary"
                    role="alert"
                    aria-live="polite"
                >
                    Не удалось сохранить — проверьте поля ниже.
                </div>
                <div class="form-group">
                    <label>Тип *</label>
                    <SearchableSelect
                        v-model="editType"
                        :options="editTypeOptions"
                        empty-label="—"
                        search-placeholder="Тип…"
                        @change="editForm.clearErrors('id_model')"
                    />
                </div>
                <div class="form-group">
                    <label>Производитель *</label>
                    <SearchableSelect
                        v-model="editMaker"
                        :options="editMakerOptions"
                        empty-label="—"
                        search-placeholder="Производитель…"
                        @change="editForm.clearErrors('id_model')"
                    />
                </div>
                <div class="form-group">
                    <label for="supply-edit-id-model">Модель (справочник) *</label>
                    <SearchableSelect
                        id="supply-edit-id-model"
                        v-model="editForm.id_model"
                        :options="editModelOptions"
                        :disabled="!editFilteredModels.length"
                        :invalid="!!fieldError(editForm.errors.id_model)"
                        empty-label="—"
                        search-placeholder="Модель…"
                        @change="editForm.clearErrors('id_model')"
                    />
                    <p
                        v-if="fieldError(editForm.errors.id_model)"
                        id="supply-edit-id-model-err"
                        class="supply-modal-field-error"
                    >
                        {{ fieldError(editForm.errors.id_model) }}
                    </p>
                    <p v-else-if="editType && editMaker && !editFilteredModels.length" class="supply-modal-field-hint">
                        Нет модели для этой пары — добавьте её в справочнике.
                    </p>
                </div>
                <div v-if="editSupply" class="form-group">
                    <label>Учёт (только просмотр)</label>
                    <p style="margin: 0.25rem 0">
                        На складе: <strong>{{ editSupply.quanity ?? 0 }}</strong> | {{ OP_LABELS.at_work }}:
                        <strong>{{ editSupply.quanity_at_work ?? 0 }}</strong> | Списан:
                        <strong>{{ editSupply.quanity_written_off ?? 0 }}</strong> | Утилизирован:
                        <strong>{{ editSupply.quanity_disposed_of ?? 0 }}</strong>
                    </p>
                    <p style="color: #718096; margin: 0.5rem 0 0; font-size: 0.875rem">
                        Количества меняются по нажатию на числа в таблице (склад / выписан со склада / списан) или через «Журнал операций».
                    </p>
                </div>
                <template v-for="(raw, key) in editForm.errors" :key="'extra-edit-' + key">
                    <p
                        v-if="fieldError(raw) && key !== 'id_model' && key !== 'quanity'"
                        class="supply-modal-field-error"
                    >
                        {{ fieldError(raw) }}
                    </p>
                </template>
                <div class="modal-actions">
                    <button type="submit" class="btn btn-primary" :disabled="editForm.processing">Сохранить</button>
                    <button type="button" class="btn btn-secondary" @click="closeEditModal">Отмена</button>
                </div>
            </form>
        </ModalDialog>

        <ModalDialog
            v-if="isSenior"
            :show="showDuplicatePopup"
            title="Позиция не создана"
            wide
            @close="closeDuplicatePopup"
        >
            <div class="supply-dup-wrap" role="alert">
                <div class="supply-dup-icon" aria-hidden="true">!</div>
                <div class="supply-dup-body">
                    <p class="supply-dup-title">Дубликат по комбинации «тип + производитель + наименование»</p>
                    <p class="supply-dup-lead">
                        Такая неархивная запись уже есть. Выберите другую комбинацию в форме или перенесите существующую позицию в архив.
                    </p>
                    <blockquote v-if="duplicatePopupText" class="supply-dup-quote">{{ duplicatePopupText }}</blockquote>
                </div>
            </div>
            <div class="supply-dup-actions">
                <button type="button" class="btn btn-primary supply-dup-btn-main" @click="closeDuplicatePopup">
                    Изменить данные
                </button>
            </div>
        </ModalDialog>

        <ModalDialog :show="reportOpen" title="Формирование отчёта по расходным материалам" wide @close="closeReportModal">
            <form @submit.prevent="submitReport">
                <div class="filters report-modal-grid">
                    <div class="form-group">
                        <label>Тип</label>
                        <SearchableSelect
                            v-model="reportForm.filter_type"
                            :options="reportFilterTypeOptions"
                            empty-label="— Все —"
                            search-placeholder="Тип…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Производитель</label>
                        <SearchableSelect
                            v-model="reportForm.filter_maker"
                            :options="reportFilterMakerOptions"
                            empty-label="— Все —"
                            search-placeholder="Производитель…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Модель</label>
                        <SearchableSelect
                            v-model="reportForm.filter_model"
                            :options="reportFilterModelOptions"
                            empty-label="— Все —"
                            search-placeholder="Модель…"
                        />
                    </div>
                    <div class="form-group">
                        <label>Статус учёта</label>
                        <SearchableSelect
                            v-model="reportForm.filter_status_transfer"
                            :options="SUPPLY_TRANSFER_STATUS_OPTIONS"
                            empty-label="— Все —"
                            search-placeholder="Статус учёта…"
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
.supply-dup-wrap {
    align-items: flex-start;
    background: linear-gradient(135deg, #fffdf5 0%, #fff8e7 100%);
    border: 1px solid rgba(214, 158, 46, 0.45);
    border-radius: 10px;
    box-shadow: 0 1px 3px rgba(113, 63, 18, 0.08);
    display: flex;
    gap: 1rem;
    margin: 0 0 1.25rem;
    padding: 1.1rem 1.15rem;
}
.supply-dup-icon {
    align-items: center;
    background: linear-gradient(180deg, #f6ad55 0%, #dd6b20 100%);
    border-radius: 50%;
    color: #fff;
    display: flex;
    flex-shrink: 0;
    font-size: 1.15rem;
    font-weight: 800;
    height: 2.5rem;
    justify-content: center;
    line-height: 1;
    width: 2.5rem;
}
.supply-dup-body {
    flex: 1;
    min-width: 0;
}
.supply-dup-title {
    color: #744210;
    font-size: 1rem;
    font-weight: 700;
    line-height: 1.35;
    margin: 0 0 0.4rem;
}
.supply-dup-lead {
    color: #5c4d2a;
    font-size: 0.9375rem;
    line-height: 1.5;
    margin: 0;
}
.supply-dup-quote {
    background: rgba(255, 255, 255, 0.75);
    border: none;
    border-left: 3px solid #dd6b20;
    border-radius: 0 6px 6px 0;
    color: #4a3b18;
    font-size: 0.875rem;
    line-height: 1.45;
    margin: 0.85rem 0 0;
    padding: 0.6rem 0.75rem;
}
.supply-dup-actions {
    display: flex;
    justify-content: flex-end;
}
.supply-dup-btn-main {
    min-width: 11rem;
}
.supply-modal-field-hint {
    color: #c05621;
    font-size: 0.875rem;
    margin: 0.35rem 0 0;
}
.supply-modal-errors-summary {
    background: #fff5f5;
    border: 1px solid #feb2b2;
    border-radius: 6px;
    color: #742a2a;
    font-size: 0.875rem;
    margin-bottom: 1rem;
    padding: 0.65rem 0.85rem;
}
.supply-modal-field-error {
    color: #c53030;
    font-size: 0.875rem;
    margin: 0.35rem 0 0;
}
.supply-modal-form .has-field-error {
    border-color: #c53030 !important;
}
.supply-modal-form .modal-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-top: 0.5rem;
}
.report-modal-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 0.25rem 0.75rem;
}
.supply-ops-toolbar {
    margin: 0.35rem 0 0.75rem;
}
.supplies-toolbar-row {
    align-items: center;
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem 0.5rem;
    margin: 0.5rem 0 0.75rem;
}
.supplies-report-label {
    color: #4a5568;
    font-size: 0.9375rem;
}
.supplies-toolbar-add {
    margin-left: 0.35rem;
}
.qty-cell {
    background: none;
    border: none;
    border-bottom: 1px dashed #4a5568;
    color: #2b6cb0;
    cursor: pointer;
    font: inherit;
    font-weight: 600;
    padding: 0;
    text-decoration: none;
}
.qty-cell:hover {
    color: #2c5282;
    border-bottom-color: #2c5282;
}
.operations-journal-body {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    min-height: 0;
    max-height: min(70vh, 640px);
    overflow: auto;
    padding-right: 0.15rem;
}
.journal-hint {
    font-size: 0.9rem;
    line-height: 1.45;
    margin: 0;
}
.journal-filters {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
    gap: 0.65rem 1rem;
    align-items: end;
    margin-bottom: 0;
}
.journal-filters .form-group {
    margin-bottom: 0;
    min-width: 0;
}
.journal-filters .form-group input,
.journal-filters .form-group select {
    max-width: none;
    width: 100%;
}
.journal-filter-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    align-items: center;
    grid-column: 1 / -1;
}
.operations-journal-table-scroll {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #fff;
}
.operations-journal-table {
    width: 100%;
    min-width: 36rem;
    margin: 0;
}
.operations-journal-table th,
.operations-journal-table td {
    font-size: 0.875rem;
    vertical-align: top;
}
.journal-cell-nowrap {
    white-space: nowrap;
}
.journal-cell-supply {
    min-width: 8rem;
    word-break: break-word;
}
.journal-cell-reason {
    min-width: 9rem;
    word-break: break-word;
}
.journal-reason-actions {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.35rem;
}
.journal-reason-text {
    line-height: 1.35;
}
.reason-action-btn {
    text-decoration: none;
    white-space: nowrap;
    font-weight: 500;
}
.reason-action-btn:hover {
    background: #cbd5e0;
    color: #1a202c;
}
.operations-journal-pagination {
    flex-shrink: 0;
}

@media (max-width: 720px) {
    .journal-filters {
        grid-template-columns: 1fr;
    }
    .journal-filter-actions {
        flex-direction: column;
        align-items: stretch;
    }
    .journal-filter-actions .btn {
        width: 100%;
    }
    .operations-journal-body {
        max-height: none;
    }
    .operations-journal-table {
        min-width: 32rem;
    }
    .operations-journal-table th,
    .operations-journal-table td {
        font-size: 0.8125rem;
        padding: 0.4rem 0.5rem;
    }
}

@media (max-width: 480px) {
    .operations-journal-table {
        min-width: 28rem;
    }
}
.transfer-modal-lead {
    margin: 0 0 0.35rem;
    font-size: 1rem;
}
.transfer-modal-balances {
    font-size: 0.875rem;
    margin: 0 0 1rem;
}
</style>
