import { computed } from 'vue';
import { numEq } from '@/composables/useDeviceFilterCascade';

/**
 * Модели справочника, по которым есть неархивные расходники, согласованные с выбранными фильтрами.
 * @param {object} opt ignoreType | ignoreMaker | ignoreModel
 */
export function buildAllowedSupplyModelIds(models, supplyHintRows, f, opt = {}) {
    const list = models || [];
    const hints = supplyHintRows || [];
    const withSupply = new Set(hints.map((h) => Number(h.m)));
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
    return new Set(pool.map((m) => m.id).filter((id) => withSupply.has(Number(id))));
}

/**
 * Каскадные списки фильтра расходных материалов (как у устройств, без кабинета).
 */
export function useSupplyFilterCascade({ getModels, getHints, getTypes, getMakers, getFilters }) {
    const filteredModels = computed(() => {
        const models = getModels();
        const hints = getHints();
        const f = getFilters();
        const ids = buildAllowedSupplyModelIds(models, hints, f, { ignoreModel: true });
        return models.filter((m) => ids.has(m.id));
    });

    const filteredTypes = computed(() => {
        const models = getModels();
        const hints = getHints();
        const types = getTypes();
        const f = getFilters();
        const ids = buildAllowedSupplyModelIds(models, hints, f, { ignoreType: true });
        const typeIds = new Set(models.filter((m) => ids.has(m.id)).map((m) => m.id_type));
        return types.filter((t) => typeIds.has(t.id));
    });

    const filteredMakers = computed(() => {
        const models = getModels();
        const hints = getHints();
        const makers = getMakers();
        const f = getFilters();
        const ids = buildAllowedSupplyModelIds(models, hints, f, { ignoreMaker: true });
        const makerIds = new Set(models.filter((m) => ids.has(m.id)).map((m) => m.id_maker));
        return makers.filter((mk) => makerIds.has(mk.id));
    });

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
            if (!touched) {
                break;
            }
        }
    }

    return {
        filteredModels,
        filteredTypes,
        filteredMakers,
        sanitize,
    };
}
