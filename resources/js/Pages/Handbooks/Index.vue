<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { clientToastError } from '@/lib/clientToast';
import {
    CABINET_SORT_OPTIONS,
    optionsFromIdName,
    SORT_DIR_OPTIONS,
    TYPE_CATEGORY_OPTIONS,
} from '@/lib/selectOptions.js';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { r } from '@/routes';

/** Inertia отдаёт ошибки строкой или массивом; для шаблона — одна строка. */
function normalizeErrors(raw) {
    const out = {};
    if (!raw || typeof raw !== 'object') return out;
    for (const [k, v] of Object.entries(raw)) {
        out[k] = Array.isArray(v) ? String(v[0] ?? '') : String(v ?? '');
    }
    return out;
}

const props = defineProps({
    activeTab: { type: String, default: 'cabinets' },
    isSenior: { type: Boolean, default: false },
    cabinets: { type: Object, required: true },
    makersPaginator: { type: Object, required: true },
    typesPaginator: { type: Object, required: true },
    models: { type: Object, required: true },
    makersList: { type: Array, default: () => [] },
    typesList: { type: Array, default: () => [] },
    allModels: { type: Array, default: () => [] },
    modelFilters: { type: Object, default: () => ({}) },
    cabinetFilters: { type: Object, default: () => ({}) },
    makerFilters: { type: Object, default: () => ({}) },
    typeFilters: { type: Object, default: () => ({}) },
});

const page = usePage();

/** Иначе Inertia сохраняет старые props и серверный flash не доходит до ToastHost. */
const HANDBOOK_POST_OPTIONS = { preserveScroll: true, preserveState: false };

function handbookQuery(overrides = {}) {
    let base = {};
    try {
        const u = new URL(page.url, window.location.origin);
        base = Object.fromEntries(u.searchParams.entries());
    } catch {
        /* ignore */
    }
    const merged = { ...base, ...overrides };
    const out = {};
    for (const [k, v] of Object.entries(merged)) {
        if (v === '' || v === null || v === undefined) continue;
        out[k] = v;
    }
    return out;
}

function tabHref(tab) {
    return r.handbooks.url(handbookQuery({ tab }));
}

/* ——— Кабинеты ——— */
const cabinetOpen = ref(false);
const cabinetEditId = ref(null);
const cabinetForm = reactive({ name: '', errors: {}, processing: false });

function openCabinetCreate() {
    cabinetEditId.value = null;
    cabinetForm.errors = {};
    cabinetForm.name = '';
    cabinetOpen.value = true;
}

function openCabinetEdit(c) {
    cabinetEditId.value = c.id;
    cabinetForm.errors = {};
    cabinetForm.name = c.name;
    cabinetOpen.value = true;
}

function closeCabinetModal() {
    cabinetOpen.value = false;
}

function submitCabinet() {
    const visitOpts = {
        ...HANDBOOK_POST_OPTIONS,
        onStart: () => {
            cabinetForm.processing = true;
        },
        onFinish: () => {
            cabinetForm.processing = false;
        },
        onSuccess: closeCabinetModal,
        onError: (errors) => {
            cabinetForm.errors = normalizeErrors(errors);
        },
    };
    if (cabinetEditId.value == null) {
        router.post(r.cabinets.store, { name: cabinetForm.name }, visitOpts);
    } else {
        const id = Number(cabinetEditId.value);
        if (!Number.isFinite(id) || id < 1) {
            clientToastError('Некорректный идентификатор кабинета.');
            return;
        }
        const url = `/cabinets/${id}`;
        router.put(url, { name: cabinetForm.name }, visitOpts);
    }
}

function destroyCabinet(id) {
    if (!confirm('Удалить?')) return;
    const cabinetId = Number(id);
    if (!Number.isInteger(cabinetId) || cabinetId < 1) {
        clientToastError('Некорректный идентификатор кабинета.');
        return;
    }
    router.post(r.cabinets.destroyPost(cabinetId), {}, HANDBOOK_POST_OPTIONS);
}

/* ——— Производители ——— */
const makerOpen = ref(false);
const makerEditId = ref(null);
const makerForm = reactive({ name: '', errors: {}, processing: false });

function openMakerCreate() {
    makerEditId.value = null;
    makerForm.errors = {};
    makerForm.name = '';
    makerOpen.value = true;
}

function openMakerEdit(m) {
    makerEditId.value = m.id;
    makerForm.errors = {};
    makerForm.name = m.name;
    makerOpen.value = true;
}

function closeMakerModal() {
    makerOpen.value = false;
}

function submitMaker() {
    const visitOpts = {
        ...HANDBOOK_POST_OPTIONS,
        onStart: () => {
            makerForm.processing = true;
        },
        onFinish: () => {
            makerForm.processing = false;
        },
        onSuccess: closeMakerModal,
        onError: (errors) => {
            makerForm.errors = normalizeErrors(errors);
        },
    };
    if (makerEditId.value == null) {
        router.post(r.makers.store, { name: makerForm.name }, visitOpts);
    } else {
        const id = Number(makerEditId.value);
        if (!Number.isFinite(id) || id < 1) {
            clientToastError('Некорректный идентификатор производителя.');
            return;
        }
        const url = `/makers/${id}`;
        router.put(url, { name: makerForm.name }, visitOpts);
    }
}

function destroyMaker(id) {
    if (!confirm('Удалить?')) return;
    const makerId = Number(id);
    if (!Number.isInteger(makerId) || makerId < 1) {
        clientToastError('Некорректный идентификатор производителя.');
        return;
    }
    router.post(r.makers.destroyPost(makerId), {}, HANDBOOK_POST_OPTIONS);
}

/* ——— Типы ——— */
const typeOpen = ref(false);
const typeEditId = ref(null);
const typeForm = reactive({ name: '', category: 'device', errors: {}, processing: false });
const typeSub = computed(() => {
    const tc = String(props.typeFilters?.type_category ?? '');
    return tc === 'supplies' || tc === '1' ? 'supply' : 'device';
});

function openTypeCreate() {
    typeEditId.value = null;
    typeForm.errors = {};
    typeForm.name = '';
    typeForm.category = typeSub.value === 'supply' ? 'supplies' : 'device';
    typeOpen.value = true;
}

function openTypeEdit(t) {
    typeEditId.value = t.id;
    typeForm.errors = {};
    typeForm.name = t.name;
    typeForm.category =
        t.category === 'supplies' || t.category === 1 || t.category === '1' ? 'supplies' : 'device';
    typeOpen.value = true;
}

function closeTypeModal() {
    typeOpen.value = false;
}

function submitType() {
    const visitOpts = {
        ...HANDBOOK_POST_OPTIONS,
        onStart: () => {
            typeForm.processing = true;
        },
        onFinish: () => {
            typeForm.processing = false;
        },
        onSuccess: closeTypeModal,
        onError: (errors) => {
            typeForm.errors = normalizeErrors(errors);
        },
    };
    const payload = { name: typeForm.name, category: typeForm.category };
    if (typeEditId.value == null) {
        router.post(r.types.store, payload, visitOpts);
    } else {
        const id = Number(typeEditId.value);
        if (!Number.isFinite(id) || id < 1) {
            clientToastError('Некорректный идентификатор типа.');
            return;
        }
        const url = `/types/${id}`;
        router.put(url, payload, visitOpts);
    }
}

function destroyType(id) {
    if (!confirm('Удалить?')) return;
    const typeId = Number(id);
    if (!Number.isInteger(typeId) || typeId < 1) {
        clientToastError('Некорректный идентификатор типа.');
        return;
    }
    router.post(r.types.destroyPost(typeId), {}, HANDBOOK_POST_OPTIONS);
}

/* ——— Модели ——— */
const hwOpen = ref(false);
const hwEditId = ref(null);
const hwForm = reactive({
    name: '',
    id_maker: '',
    id_type: '',
    related_ids: [],
    models_sub: 'device',
    errors: {},
    processing: false,
});
const relatedSearch = ref('');

const modelsSub = computed(() => (props.modelFilters?.models_sub === 'supply' ? 'supply' : 'device'));

const typesForModelsSub = computed(() =>
    (props.typesList || []).filter((t) =>
        modelsSub.value === 'supply' ? t.category === 'supplies' : t.category === 'device',
    ),
);

const makerFilterOptions = computed(() => optionsFromIdName(props.makersList));
const modelTypeFilterOptions = computed(() => optionsFromIdName(typesForModelsSub.value));
const hwMakerOptions = computed(() => optionsFromIdName(props.makersList));
const hwTypeOptions = computed(() => optionsFromIdName(typesForModelsSub.value));

function openHwCreate() {
    hwEditId.value = null;
    hwForm.errors = {};
    hwForm.name = '';
    hwForm.id_maker = props.makersList?.[0]?.id ?? '';
    hwForm.models_sub = modelsSub.value;
    const types = typesForModelsSub.value;
    hwForm.id_type = types[0]?.id ?? '';
    hwForm.related_ids = [];
    relatedSearch.value = '';
    hwOpen.value = true;
}

function openHwEdit(row) {
    hwEditId.value = row.id;
    hwForm.errors = {};
    hwForm.name = row.name;
    hwForm.id_maker = row.id_maker;
    hwForm.id_type = row.id_type;
    hwForm.models_sub = modelsSub.value;
    hwForm.related_ids = [...(row.related_model_ids || [])];
    relatedSearch.value = '';
    hwOpen.value = true;
}

function closeHwModal() {
    hwOpen.value = false;
}

function isSupplyTypeCategory(category) {
    const c = category;
    return c === 'supplies' || c === 1 || c === '1';
}

/** Связи: для устройства показываем расходники, для расходника — устройства. */
const relatedModelsHint = computed(() =>
    modelsSub.value === 'supply'
        ? 'В списке только модели устройств.'
        : 'В списке только модели расходников (совместимые материалы).',
);
const allModelsFiltered = computed(() => {
    const q = relatedSearch.value.toLowerCase().trim();
    const exclude = hwEditId.value;
    const wantSupplyModels = modelsSub.value === 'device';
    return (props.allModels || []).filter((m) => {
        if (exclude != null && m.id === exclude) return false;
        const isSupply = isSupplyTypeCategory(m.type?.category);
        if (wantSupplyModels ? !isSupply : isSupply) return false;
        const label = `${m.name} (${m.maker?.name ?? '—'})`.toLowerCase();
        return !q || label.includes(q);
    });
});

function modelsHandbookQuery(overrides = {}) {
    return handbookQuery({
        tab: 'models',
        models_sub: modelsSub.value,
        maker: modelsTabFilters.maker || undefined,
        model_search: modelsTabFilters.model_search || undefined,
        model_type: modelsTabFilters.model_type || undefined,
        sort: modelsTabFilters.sort,
        dir: modelsTabFilters.dir,
        ...overrides,
    });
}

function hardwareModelActionUrl(path, overrides = {}) {
    const q = new URLSearchParams(modelsHandbookQuery(overrides)).toString();
    return q ? `${path}?${q}` : path;
}

function submitHw() {
    const visitOpts = {
        ...HANDBOOK_POST_OPTIONS,
        onStart: () => {
            hwForm.processing = true;
        },
        onFinish: () => {
            hwForm.processing = false;
        },
        onSuccess: closeHwModal,
        onError: (errors) => {
            hwForm.errors = normalizeErrors(errors);
        },
    };
    const payload = {
        name: hwForm.name,
        id_maker: hwForm.id_maker,
        id_type: hwForm.id_type,
        related_ids: hwForm.related_ids,
        models_sub: hwForm.models_sub,
    };
    if (hwEditId.value == null) {
        router.post(hardwareModelActionUrl(r.hardwareModels.store), payload, visitOpts);
    } else {
        const id = Number(hwEditId.value);
        if (!Number.isFinite(id) || id < 1) {
            clientToastError('Некорректный идентификатор модели.');
            return;
        }
        router.put(hardwareModelActionUrl(r.hardwareModels.update(id)), payload, visitOpts);
    }
}

function destroyHw(id) {
    if (!confirm('Удалить?')) return;
    const modelId = Number(id);
    if (!Number.isInteger(modelId) || modelId < 1) {
        clientToastError('Некорректный идентификатор модели.');
        return;
    }
    router.post(hardwareModelActionUrl(r.hardwareModels.destroyPost(modelId)), {}, HANDBOOK_POST_OPTIONS);
}

/** Только поля фильтра (reactive): не смешивать с объектами отправки форм. */
const modelsTabFilters = reactive({
    maker: props.modelFilters?.maker ?? '',
    model_search: props.modelFilters?.model_search ?? '',
    model_type: props.modelFilters?.model_type ?? '',
    sort: props.modelFilters?.sort ?? 'name',
    dir: props.modelFilters?.dir ?? 'asc',
});

const cabinetFilters = reactive({
    cabinet_search: props.cabinetFilters?.cabinet_search ?? '',
    cabinet_sort: props.cabinetFilters?.cabinet_sort ?? 'name',
    cabinet_dir: props.cabinetFilters?.cabinet_dir ?? 'asc',
});

const makerFilters = reactive({
    maker_search: props.makerFilters?.maker_search ?? '',
    maker_sort: props.makerFilters?.maker_sort ?? 'name',
    maker_dir: props.makerFilters?.maker_dir ?? 'asc',
});

const typeFilters = reactive({
    type_search: props.typeFilters?.type_search ?? '',
    type_category: props.typeFilters?.type_category ?? '',
    type_sort: props.typeFilters?.type_sort ?? 'name',
    type_dir: props.typeFilters?.type_dir ?? 'asc',
});

watch(
    () => props.modelFilters,
    (f) => {
        if (!f) return;
        modelsTabFilters.maker = f.maker ?? '';
        modelsTabFilters.model_search = f.model_search ?? '';
        modelsTabFilters.model_type = f.model_type ?? '';
        modelsTabFilters.sort = f.sort ?? 'name';
        modelsTabFilters.dir = f.dir ?? 'asc';
    },
    { deep: true },
);

watch(
    () => props.cabinetFilters,
    (f) => {
        if (!f) return;
        cabinetFilters.cabinet_search = f.cabinet_search ?? '';
        cabinetFilters.cabinet_sort = f.cabinet_sort ?? 'name';
        cabinetFilters.cabinet_dir = f.cabinet_dir ?? 'asc';
    },
    { deep: true },
);

watch(
    () => props.makerFilters,
    (f) => {
        if (!f) return;
        makerFilters.maker_search = f.maker_search ?? '';
        makerFilters.maker_sort = f.maker_sort ?? 'name';
        makerFilters.maker_dir = f.maker_dir ?? 'asc';
    },
    { deep: true },
);

watch(
    () => props.typeFilters,
    (f) => {
        if (!f) return;
        typeFilters.type_search = f.type_search ?? '';
        typeFilters.type_category = f.type_category ?? '';
        typeFilters.type_sort = f.type_sort ?? 'name';
        typeFilters.type_dir = f.type_dir ?? 'asc';
    },
    { deep: true },
);

function applyCabinetFilters() {
    router.get(
        r.handbooks.url(
            handbookQuery({
                tab: 'cabinets',
                cabinet_page: 1,
                cabinet_search: cabinetFilters.cabinet_search || undefined,
                cabinet_sort: cabinetFilters.cabinet_sort,
                cabinet_dir: cabinetFilters.cabinet_dir,
            }),
        ),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function cabinetSortUrl(column) {
    const cur = props.cabinetFilters?.cabinet_sort || 'name';
    const curDir = props.cabinetFilters?.cabinet_dir === 'desc' ? 'desc' : 'asc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    return r.handbooks.url(
        handbookQuery({
            tab: 'cabinets',
            cabinet_page: 1,
            cabinet_search: props.cabinetFilters?.cabinet_search || undefined,
            cabinet_sort: column,
            cabinet_dir: nextDir,
        }),
    );
}

function cabinetSortIcon(column) {
    if ((props.cabinetFilters?.cabinet_sort || 'name') !== column) return '';
    return props.cabinetFilters?.cabinet_dir === 'desc' ? ' ↓' : ' ↑';
}

function cabinetResetHref() {
    return r.handbooks.url(
        handbookQuery({
            tab: 'cabinets',
            cabinet_page: 1,
            cabinet_search: '',
            cabinet_sort: '',
            cabinet_dir: '',
        }),
    );
}

function applyMakerFilters() {
    router.get(
        r.handbooks.url(
            handbookQuery({
                tab: 'makers',
                maker_page: 1,
                maker_search: makerFilters.maker_search || undefined,
                maker_sort: makerFilters.maker_sort,
                maker_dir: makerFilters.maker_dir,
            }),
        ),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function makerSortUrl(column) {
    const cur = props.makerFilters?.maker_sort || 'name';
    const curDir = props.makerFilters?.maker_dir === 'desc' ? 'desc' : 'asc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    return r.handbooks.url(
        handbookQuery({
            tab: 'makers',
            maker_page: 1,
            maker_search: props.makerFilters?.maker_search || undefined,
            maker_sort: column,
            maker_dir: nextDir,
        }),
    );
}

function makerSortIcon(column) {
    if ((props.makerFilters?.maker_sort || 'name') !== column) return '';
    return props.makerFilters?.maker_dir === 'desc' ? ' ↓' : ' ↑';
}

function makerResetHref() {
    return r.handbooks.url(
        handbookQuery({
            tab: 'makers',
            maker_page: 1,
            maker_search: '',
            maker_sort: '',
            maker_dir: '',
        }),
    );
}

function applyTypeFilters() {
    const category = typeSub.value === 'supply' ? 'supplies' : 'device';
    router.get(
        r.handbooks.url(
            handbookQuery({
                tab: 'types',
                type_page: 1,
                type_search: typeFilters.type_search || undefined,
                type_category: category,
                type_sort: typeFilters.type_sort,
                type_dir: typeFilters.type_dir,
            }),
        ),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function typeSortUrl(column) {
    const cur = props.typeFilters?.type_sort || 'name';
    const curDir = props.typeFilters?.type_dir === 'desc' ? 'desc' : 'asc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    const cat = typeSub.value === 'supply' ? 'supplies' : 'device';
    return r.handbooks.url(
        handbookQuery({
            tab: 'types',
            type_page: 1,
            type_search: props.typeFilters?.type_search || undefined,
            type_category: cat,
            type_sort: column,
            type_dir: nextDir,
        }),
    );
}

function typeSortIcon(column) {
    if ((props.typeFilters?.type_sort || 'name') !== column) return '';
    return props.typeFilters?.type_dir === 'desc' ? ' ↓' : ' ↑';
}

function typeResetHref() {
    const cat = typeSub.value === 'supply' ? 'supplies' : 'device';
    return r.handbooks.url(
        handbookQuery({
            tab: 'types',
            type_page: 1,
            type_search: '',
            type_category: cat,
            type_sort: '',
            type_dir: '',
        }),
    );
}

function typesSubHref(sub) {
    const cat = sub === 'supply' ? 'supplies' : 'device';
    return r.handbooks.url(
        handbookQuery({
            tab: 'types',
            type_page: 1,
            type_category: cat,
            type_search: props.typeFilters?.type_search || undefined,
            type_sort: props.typeFilters?.type_sort || undefined,
            type_dir: props.typeFilters?.type_dir || undefined,
        }),
    );
}

function modelsSubHref(sub) {
    return r.handbooks.url(
        handbookQuery({
            tab: 'models',
            models_sub: sub,
            model_page: 1,
            model_type: '',
        }),
    );
}

function applyModelFilter() {
    router.get(
        r.handbooks.url(
            handbookQuery({
                tab: 'models',
                model_page: 1,
                models_sub: modelsSub.value,
                maker: modelsTabFilters.maker || undefined,
                model_search: modelsTabFilters.model_search || undefined,
                model_type: modelsTabFilters.model_type || undefined,
                sort: modelsTabFilters.sort,
                dir: modelsTabFilters.dir,
            }),
        ),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function modelsSortUrl(column) {
    const cur = props.modelFilters?.sort || 'name';
    const curDir = props.modelFilters?.dir === 'desc' ? 'desc' : 'asc';
    const nextDir = cur === column && curDir === 'asc' ? 'desc' : 'asc';
    return r.handbooks.url(
        handbookQuery({
            tab: 'models',
            model_page: 1,
            models_sub: modelsSub.value,
            maker: props.modelFilters?.maker || undefined,
            model_search: props.modelFilters?.model_search || undefined,
            model_type: props.modelFilters?.model_type || undefined,
            sort: column,
            dir: nextDir,
        }),
    );
}

function sortIcon(column) {
    if ((props.modelFilters?.sort || 'name') !== column) return '';
    return props.modelFilters?.dir === 'desc' ? ' ↓' : ' ↑';
}

function modelsResetHref() {
    return r.handbooks.url(
        handbookQuery({
            tab: 'models',
            model_page: 1,
            models_sub: modelsSub.value,
            maker: '',
            model_search: '',
            model_type: '',
            sort: '',
            dir: '',
        }),
    );
}

function catLabel(c) {
    if (c === 'supplies' || Number(c) === 1) return 'Расходный материал';
    return 'Устройство';
}

const cabinetTitle = computed(() => (cabinetEditId.value == null ? 'Добавить кабинет' : 'Редактировать кабинет'));
const makerTitle = computed(() => (makerEditId.value == null ? 'Добавить производителя' : 'Редактировать производителя'));
const typeTitle = computed(() => (typeEditId.value == null ? 'Добавить тип' : 'Редактировать тип'));
const hwTitle = computed(() => (hwEditId.value == null ? 'Добавить модель' : 'Редактировать модель'));
</script>

<template>
    <AppLayout title="Справочники">
        <div class="card">
            <h2>Справочники</h2>
            <p v-if="!isSenior" class="hb-no-access">
                Просмотр и редактирование справочников доступны только старшему оператору.
            </p>
            <p v-else style="color: #718096; margin-top: 0">Управление справочными данными на одной странице.</p>

            <div class="tabs" style="margin-top: 1rem">
                <Link
                    :href="tabHref('cabinets')"
                    class="tab-btn"
                    :class="{ active: activeTab === 'cabinets' }"
                    preserve-scroll
                >
                    Кабинеты
                </Link>
                <Link
                    :href="tabHref('makers')"
                    class="tab-btn"
                    :class="{ active: activeTab === 'makers' }"
                    preserve-scroll
                >
                    Производители
                </Link>
                <Link
                    :href="tabHref('models')"
                    class="tab-btn"
                    :class="{ active: activeTab === 'models' }"
                    preserve-scroll
                >
                    Модели
                </Link>
                <Link
                    :href="tabHref('types')"
                    class="tab-btn"
                    :class="{ active: activeTab === 'types' }"
                    preserve-scroll
                >
                    Типы
                </Link>
            </div>

            <!-- Кабинеты -->
            <div v-show="activeTab === 'cabinets'" class="hb-panel">
                <form v-if="isSenior" class="filters" @submit.prevent="applyCabinetFilters">
                    <div class="form-group">
                        <label>Поиск по названию</label>
                        <input
                            v-model="cabinetFilters.cabinet_search"
                            type="text"
                            name="cabinet_search"
                            placeholder="Название кабинета"
                        />
                    </div>
                    <div class="form-group">
                        <label>Сортировка</label>
                        <SearchableSelect
                            v-model="cabinetFilters.cabinet_sort"
                            :options="CABINET_SORT_OPTIONS"
                            :allow-empty="false"
                            :searchable="false"
                        />
                    </div>
                    <div class="form-group">
                        <label>Порядок</label>
                        <SearchableSelect
                            v-model="cabinetFilters.cabinet_dir"
                            :options="SORT_DIR_OPTIONS"
                            :allow-empty="false"
                            :searchable="false"
                        />
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <Link :href="cabinetResetHref()" class="btn btn-secondary" preserve-scroll>Сбросить</Link>
                    </div>
                </form>
                <p v-if="isSenior">
                    <button type="button" class="btn btn-primary" @click="openCabinetCreate">Добавить кабинет</button>
                </p>
                <table>
                    <thead>
                        <tr>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="cabinetSortUrl('name')">
                                    Название{{ cabinetSortIcon('name') }}
                                </Link>
                                <template v-else>Название</template>
                            </th>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="cabinetSortUrl('devices_count')">
                                    Устройств{{ cabinetSortIcon('devices_count') }}
                                </Link>
                                <template v-else>Устройств</template>
                            </th>
                            <th v-if="isSenior"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in cabinets.data" :key="c.id">
                            <td>{{ c.name }}</td>
                            <td>{{ c.devices_count }}</td>
                            <td v-if="isSenior">
                                <button type="button" class="btn btn-secondary" @click="openCabinetEdit(c)">Изм.</button>
                                <button type="button" class="btn btn-danger" @click="destroyCabinet(c.id)">Удалить</button>
                            </td>
                        </tr>
                        <tr v-if="!cabinets.data.length">
                            <td :colspan="isSenior ? 3 : 2">Нет записей.</td>
                        </tr>
                    </tbody>
                </table>
                <PaginationBar
                    :paginator="cabinets"
                    page-param="cabinet_page"
                    per-page-param="cabinet_per_page"
                />
            </div>

            <!-- Производители -->
            <div v-show="activeTab === 'makers'" class="hb-panel">
                <form v-if="isSenior" class="filters" @submit.prevent="applyMakerFilters">
                    <div class="form-group">
                        <label>Поиск по названию</label>
                        <input
                            v-model="makerFilters.maker_search"
                            type="text"
                            name="maker_search"
                            placeholder="Производитель"
                        />
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <Link :href="makerResetHref()" class="btn btn-secondary" preserve-scroll>Сбросить</Link>
                    </div>
                </form>
                <p v-if="isSenior">
                    <button type="button" class="btn btn-primary" @click="openMakerCreate">Добавить</button>
                </p>
                <table>
                    <thead>
                        <tr>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="makerSortUrl('name')">
                                    Название{{ makerSortIcon('name') }}
                                </Link>
                                <template v-else>Название</template>
                            </th>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="makerSortUrl('models_count')">
                                    Моделей{{ makerSortIcon('models_count') }}
                                </Link>
                                <template v-else>Моделей</template>
                            </th>
                            <th v-if="isSenior"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in makersPaginator.data" :key="m.id">
                            <td>{{ m.name }}</td>
                            <td>{{ m.hardware_models_count }}</td>
                            <td v-if="isSenior">
                                <button type="button" class="btn btn-secondary" @click="openMakerEdit(m)">Изм.</button>
                                <button type="button" class="btn btn-danger" @click="destroyMaker(m.id)">Удалить</button>
                            </td>
                        </tr>
                        <tr v-if="!makersPaginator.data.length">
                            <td :colspan="isSenior ? 3 : 2">Нет записей.</td>
                        </tr>
                    </tbody>
                </table>
                <PaginationBar
                    :paginator="makersPaginator"
                    page-param="maker_page"
                    per-page-param="maker_per_page"
                />
            </div>

            <!-- Модели -->
            <div v-show="activeTab === 'models'" class="hb-panel">
                <div v-if="isSenior" class="hb-subtabs">
                    <Link
                        :href="modelsSubHref('device')"
                        class="tab-btn tab-btn-sm"
                        :class="{ active: modelsSub === 'device' }"
                        preserve-scroll
                    >
                        Модели устройств
                    </Link>
                    <Link
                        :href="modelsSubHref('supply')"
                        class="tab-btn tab-btn-sm"
                        :class="{ active: modelsSub === 'supply' }"
                        preserve-scroll
                    >
                        Модели расходников
                    </Link>
                </div>
                <form v-if="isSenior" class="filters" @submit.prevent="applyModelFilter">
                    <div class="form-group">
                        <label>Поиск по названию модели</label>
                        <input
                            v-model="modelsTabFilters.model_search"
                            type="text"
                            name="model_search"
                            placeholder="Название модели"
                        />
                    </div>
                    <div class="form-group">
                        <label>Производитель</label>
                        <SearchableSelect
                            v-model="modelsTabFilters.maker"
                            :options="makerFilterOptions"
                            empty-label="— Все —"
                            search-placeholder="Производитель…"
                        />
                    </div>
                    <div v-if="modelsSub === 'supply'" class="form-group">
                        <label>Тип</label>
                        <SearchableSelect
                            v-model="modelsTabFilters.model_type"
                            :options="modelTypeFilterOptions"
                            empty-label="— Все —"
                            search-placeholder="Тип…"
                        />
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <Link :href="modelsResetHref()" class="btn btn-secondary" preserve-scroll>Сбросить</Link>
                    </div>
                </form>
                <p v-if="isSenior">
                    <button type="button" class="btn btn-primary" @click="openHwCreate">Добавить модель</button>
                </p>
                <table>
                    <thead>
                        <tr>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="modelsSortUrl('name')">
                                    Название{{ sortIcon('name') }}
                                </Link>
                                <template v-else>Название</template>
                            </th>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="modelsSortUrl('maker')">
                                    Производитель{{ sortIcon('maker') }}
                                </Link>
                                <template v-else>Производитель</template>
                            </th>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="modelsSortUrl('type')">
                                    Тип{{ sortIcon('type') }}
                                </Link>
                                <template v-else>Тип</template>
                            </th>
                            <th v-if="isSenior"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in models.data" :key="m.id">
                            <td>{{ m.name }}</td>
                            <td>{{ m.maker?.name ?? '—' }}</td>
                            <td>{{ m.type?.name ?? '—' }}</td>
                            <td v-if="isSenior">
                                <button type="button" class="btn btn-secondary" @click="openHwEdit(m)">Изм.</button>
                                <button type="button" class="btn btn-danger" @click="destroyHw(m.id)">Удалить</button>
                            </td>
                        </tr>
                        <tr v-if="!models.data.length">
                            <td :colspan="isSenior ? 4 : 3">Нет записей.</td>
                        </tr>
                    </tbody>
                </table>
                <PaginationBar
                    :paginator="models"
                    page-param="model_page"
                    per-page-param="model_per_page"
                />
            </div>

            <!-- Типы -->
            <div v-show="activeTab === 'types'" class="hb-panel">
                <div class="hb-subtabs">
                    <Link
                        :href="typesSubHref('device')"
                        class="tab-btn tab-btn-sm"
                        :class="{ active: typeSub === 'device' }"
                        preserve-scroll
                    >
                        Типы устройств
                    </Link>
                    <Link
                        :href="typesSubHref('supply')"
                        class="tab-btn tab-btn-sm"
                        :class="{ active: typeSub === 'supply' }"
                        preserve-scroll
                    >
                        Типы расходников
                    </Link>
                </div>
                <form v-if="isSenior" class="filters" @submit.prevent="applyTypeFilters">
                    <div class="form-group">
                        <label>Поиск по названию</label>
                        <input
                            v-model="typeFilters.type_search"
                            type="text"
                            name="type_search"
                            placeholder="Название типа"
                        />
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <Link :href="typeResetHref()" class="btn btn-secondary" preserve-scroll>Сбросить</Link>
                    </div>
                </form>
                <p v-if="isSenior">
                    <button type="button" class="btn btn-primary" @click="openTypeCreate">Добавить тип</button>
                </p>
                <table>
                    <thead>
                        <tr>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="typeSortUrl('name')">
                                    Название{{ typeSortIcon('name') }}
                                </Link>
                                <template v-else>Название</template>
                            </th>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="typeSortUrl('category')">
                                    Категория{{ typeSortIcon('category') }}
                                </Link>
                                <template v-else>Категория</template>
                            </th>
                            <th>
                                <Link v-if="isSenior" class="sort-link" :href="typeSortUrl('models_count')">
                                    Моделей{{ typeSortIcon('models_count') }}
                                </Link>
                                <template v-else>Моделей</template>
                            </th>
                            <th v-if="isSenior"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="t in typesPaginator.data" :key="t.id">
                            <td>{{ t.name }}</td>
                            <td>{{ catLabel(t.category) }}</td>
                            <td>{{ t.hardware_models_count }}</td>
                            <td v-if="isSenior">
                                <button type="button" class="btn btn-secondary" @click="openTypeEdit(t)">Изм.</button>
                                <button type="button" class="btn btn-danger" @click="destroyType(t.id)">Удалить</button>
                            </td>
                        </tr>
                        <tr v-if="!typesPaginator.data.length">
                            <td :colspan="isSenior ? 4 : 3">Нет записей.</td>
                        </tr>
                    </tbody>
                </table>
                <PaginationBar
                    :paginator="typesPaginator"
                    page-param="type_page"
                    per-page-param="type_per_page"
                />
            </div>
        </div>

        <!-- Модальные окна -->
        <ModalDialog :show="cabinetOpen" :title="cabinetTitle" @close="closeCabinetModal">
            <form @submit.prevent="submitCabinet">
                <div class="form-group">
                    <label for="cab-name">Название (до 20 символов) *</label>
                    <input id="cab-name" v-model="cabinetForm.name" type="text" required maxlength="20" />
                    <div v-if="cabinetForm.errors.name" class="text-error">{{ cabinetForm.errors.name }}</div>
                </div>
                <div class="modal-footer-btns">
                    <button type="submit" class="btn btn-primary" :disabled="cabinetForm.processing">Сохранить</button>
                    <button type="button" class="btn btn-secondary" @click="closeCabinetModal">Отмена</button>
                </div>
            </form>
        </ModalDialog>

        <ModalDialog :show="makerOpen" :title="makerTitle" @close="closeMakerModal">
            <form @submit.prevent="submitMaker">
                <div class="form-group">
                    <label for="mk-name">Название *</label>
                    <input id="mk-name" v-model="makerForm.name" type="text" required maxlength="20" />
                    <div v-if="makerForm.errors.name" class="text-error">{{ makerForm.errors.name }}</div>
                </div>
                <div class="modal-footer-btns">
                    <button type="submit" class="btn btn-primary" :disabled="makerForm.processing">Сохранить</button>
                    <button type="button" class="btn btn-secondary" @click="closeMakerModal">Отмена</button>
                </div>
            </form>
        </ModalDialog>

        <ModalDialog :show="typeOpen" :title="typeTitle" @close="closeTypeModal">
            <form @submit.prevent="submitType">
                <div class="form-group">
                    <label for="tp-name">Название *</label>
                    <input id="tp-name" v-model="typeForm.name" type="text" required maxlength="50" />
                    <div v-if="typeForm.errors.name" class="text-error">{{ typeForm.errors.name }}</div>
                </div>
                <div class="form-group">
                    <label for="tp-cat">Категория *</label>
                    <SearchableSelect
                        v-model="typeForm.category"
                        :options="TYPE_CATEGORY_OPTIONS"
                        :allow-empty="false"
                        :searchable="false"
                        :invalid="!!typeForm.errors.category"
                    />
                    <div v-if="typeForm.errors.category" class="text-error">{{ typeForm.errors.category }}</div>
                </div>
                <div class="modal-footer-btns">
                    <button type="submit" class="btn btn-primary" :disabled="typeForm.processing">Сохранить</button>
                    <button type="button" class="btn btn-secondary" @click="closeTypeModal">Отмена</button>
                </div>
            </form>
        </ModalDialog>

        <ModalDialog :show="hwOpen" :title="hwTitle" extra-wide @close="closeHwModal">
            <form @submit.prevent="submitHw">
                <div class="hardware-model-form-grid">
                    <div class="hardware-model-form-main">
                        <div class="form-group">
                            <label for="hw-name">Название *</label>
                            <input id="hw-name" v-model="hwForm.name" type="text" required maxlength="255" />
                            <div v-if="hwForm.errors.name" class="text-error">{{ hwForm.errors.name }}</div>
                        </div>
                        <div class="form-group">
                            <label for="hw-maker">Производитель *</label>
                            <SearchableSelect
                                v-model="hwForm.id_maker"
                                :options="hwMakerOptions"
                                :allow-empty="false"
                                search-placeholder="Производитель…"
                                :invalid="!!hwForm.errors.id_maker"
                            />
                            <div v-if="hwForm.errors.id_maker" class="text-error">{{ hwForm.errors.id_maker }}</div>
                        </div>
                        <div class="form-group">
                            <label for="hw-type">Тип *</label>
                            <SearchableSelect
                                v-model="hwForm.id_type"
                                :options="hwTypeOptions"
                                :allow-empty="false"
                                search-placeholder="Тип…"
                                :invalid="!!hwForm.errors.id_type"
                            />
                            <div v-if="hwForm.errors.id_type" class="text-error">{{ hwForm.errors.id_type }}</div>
                        </div>
                    </div>
                    <div class="form-group hardware-model-form-related">
                        <label>Связанные модели</label>
                        <small class="related-models-hint">{{ relatedModelsHint }}</small>
                        <input v-model="relatedSearch" type="text" class="related-models-search" placeholder="Поиск..." />
                        <div class="related-models-list">
                            <label v-for="m in allModelsFiltered" :key="m.id" class="related-models-item">
                                <input v-model="hwForm.related_ids" type="checkbox" :value="m.id" />
                                {{ m.name }} ({{ m.maker?.name ?? '—' }})
                            </label>
                            <p v-if="!allModelsFiltered.length" style="margin: 0.35rem 0; color: #718096; font-size: 0.875rem">
                                Нет других моделей для связи.
                            </p>
                        </div>
                    </div>
                </div>
                <div v-if="hwForm.errors.related_ids" class="text-error">{{ hwForm.errors.related_ids }}</div>
                <div class="modal-footer-btns">
                    <button type="submit" class="btn btn-primary" :disabled="hwForm.processing">Сохранить</button>
                    <button type="button" class="btn btn-secondary" @click="closeHwModal">Отмена</button>
                </div>
            </form>
        </ModalDialog>
    </AppLayout>
</template>

<style scoped>
.hb-panel {
    margin-top: 1rem;
}
.hb-subtabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    margin-bottom: 0.75rem;
}
.tab-btn-sm {
    padding: 0.35rem 0.65rem;
    font-size: 0.875rem;
}
.related-models-hint {
    display: block;
    margin: 0 0 0.35rem;
    color: #718096;
    font-size: 0.8125rem;
    font-weight: normal;
}
.text-error {
    color: #c53030;
    font-size: 0.8125rem;
    margin-top: 0.25rem;
}
</style>
