import { computed } from 'vue';

/** Сравнение id из формы (строка) и из модели (число). */
export function numEq(a, b) {
    if (a === '' || a === null || a === undefined) return false;
    if (b === '' || b === null || b === undefined) return false;
    return String(a) === String(b);
}

/**
 * Множество id моделей оборудования, совместимых с выбранными фильтрами.
 * @param {object} opt ignoreType | ignoreMaker | ignoreModel | ignoreCabinet — не учитывать поле при расчёте (для списков других выпадающих списков).
 */
export function buildAllowedModelIds(models, hints, f, opt = {}) {
    const list = models || [];
    const h = hints || [];
    let pool = list;
    if (!opt.ignoreModel && f.filter_model) {
        pool = list.filter((m) => numEq(m.id, f.filter_model));
    } else {
        if (!opt.ignoreType && f.filter_type) {
            pool = pool.filter((m) => numEq(m.id_type, f.filter_type));
        }
        if (!opt.ignoreMaker && f.filter_maker) {
            pool = pool.filter((m) => numEq(m.id_maker, f.filter_maker));
        }
    }
    let ids = new Set(pool.map((m) => m.id));
    if (!opt.ignoreCabinet && f.filter_cabinet) {
        const inCab = new Set(h.filter((x) => numEq(x.c, f.filter_cabinet)).map((x) => x.m));
        ids = new Set([...ids].filter((id) => inCab.has(id)));
    }
    return ids;
}

/**
 * Каскадные списки для фильтра устройств и синхронизация значений.
 */
export function useDeviceFilterCascade({ getModels, getHints, getTypes, getMakers, getCabinets, getFilters }) {
    const filteredModels = computed(() => {
        const models = getModels();
        const hints = getHints();
        const f = getFilters();
        const ids = buildAllowedModelIds(models, hints, f, { ignoreModel: true });
        return models.filter((m) => ids.has(m.id));
    });

    const filteredTypes = computed(() => {
        const models = getModels();
        const hints = getHints();
        const types = getTypes();
        const f = getFilters();
        const ids = buildAllowedModelIds(models, hints, f, { ignoreType: true });
        const typeIds = new Set(models.filter((m) => ids.has(m.id)).map((m) => m.id_type));
        return types.filter((t) => typeIds.has(t.id));
    });

    const filteredMakers = computed(() => {
        const models = getModels();
        const hints = getHints();
        const makers = getMakers();
        const f = getFilters();
        const ids = buildAllowedModelIds(models, hints, f, { ignoreMaker: true });
        const makerIds = new Set(models.filter((m) => ids.has(m.id)).map((m) => m.id_maker));
        return makers.filter((mk) => makerIds.has(mk.id));
    });

    const filteredCabinets = computed(() => {
        const models = getModels();
        const hints = getHints();
        const cabinets = getCabinets();
        const f = getFilters();
        const ids = buildAllowedModelIds(models, hints, f, { ignoreCabinet: true });
        const cabIds = new Set();
        for (const x of hints) {
            if (ids.has(x.m)) {
                cabIds.add(x.c);
            }
        }
        return cabinets.filter((c) => cabIds.has(c.id));
    });

    /**
     * Сбрасывает значения, не входящие в допустимые списки (несколько проходов из-за взаимных зависимостей).
     */
    function sanitize(filters) {
        for (let i = 0; i < 12; i += 1) {
            let touched = false;
            if (
                filters.filter_model &&
                !filteredModels.value.some((m) => numEq(m.id, filters.filter_model))
            ) {
                filters.filter_model = '';
                touched = true;
            }
            if (
                filters.filter_maker &&
                !filteredMakers.value.some((m) => numEq(m.id, filters.filter_maker))
            ) {
                filters.filter_maker = '';
                touched = true;
            }
            if (
                filters.filter_type &&
                !filteredTypes.value.some((t) => numEq(t.id, filters.filter_type))
            ) {
                filters.filter_type = '';
                touched = true;
            }
            if (
                filters.filter_cabinet &&
                !filteredCabinets.value.some((c) => numEq(c.id, filters.filter_cabinet))
            ) {
                filters.filter_cabinet = '';
                touched = true;
            }
            if (!touched) {
                break;
            }
        }
    }

    return {
        filteredModels,
        filteredTypes,
        filteredMakers,
        filteredCabinets,
        sanitize,
    };
}
