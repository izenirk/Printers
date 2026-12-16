export function optionsFromIdName(items, labelKey = 'name') {
    return (items ?? []).map((item) => ({
        id: item.id ?? item.value,
        label: item[labelKey] ?? item.label ?? item.name ?? String(item.id ?? item.value),
    }));
}

export function optionsFromValueLabel(items) {
    return (items ?? []).map((item) => ({
        id: item.value,
        label: item.label,
    }));
}

export function optionsFromModels(models) {
    return (models ?? []).map((model) => ({
        id: model.id,
        label: model.maker?.name ? `${model.name} (${model.maker.name})` : model.name,
    }));
}

export function optionsFromStrings(items) {
    return (items ?? []).map((item) => ({
        id: item,
        label: item,
    }));
}

export function optionsFromOperationsMap(operations) {
    return Object.entries(operations ?? {}).map(([id, label]) => ({ id, label }));
}

export function supplyOptionLabel(supply, { includeStock = false } = {}) {
    const name = supply.hardware_model?.name ?? 'Без модели';
    const maker = supply.hardware_model?.maker?.name;
    let label = `${supply.id} — ${name}`;
    if (maker) {
        label += ` (${maker})`;
    }
    if (supply.archived_at) {
        label += ' (архив)';
    }
    if (includeStock) {
        label += ` | на складе: ${supply.quanity ?? 0}`;
    }
    return label;
}

export function optionsFromSupplies(supplies, options = {}) {
    return (supplies ?? []).map((supply) => ({
        id: supply.id,
        label: supplyOptionLabel(supply, options),
    }));
}

export function linkableDeviceOptionLabel(device) {
    let label = `${device.id} — ${device.model ?? 'Без модели'}`;
    if (device.maker) {
        label += ` (${device.maker})`;
    }
    if (device.cabinet_name) {
        label += ` · ${device.cabinet_name}`;
    }
    label += ` · инв. ${device.inv ?? '—'}`;
    return label;
}

export const APPLICATION_STATUS_OPTIONS = [
    { id: 'new', label: 'Новая' },
    { id: 'at_work', label: 'В работе' },
    { id: 'returned_to_work', label: 'Возвращена в работу' },
    { id: 'completed', label: 'Выполнена' },
];

export const DEVICE_STATUS_TRANSFER_OPTIONS = [
    { id: 'keeping', label: 'Хранение' },
    { id: 'at_work', label: 'В работе' },
    { id: 'written_off', label: 'Списан' },
    { id: 'disposed_of', label: 'Утилизирован' },
];

export const DEVICE_STATUS_WORK_OPTIONS = [
    { id: 'in_repair', label: 'В ремонте' },
    { id: 'on_work', label: 'В работе' },
];

export const SUPPLY_TRANSFER_STATUS_OPTIONS = [
    { id: 'keeping', label: 'Закупили' },
    { id: 'at_work', label: 'Выписан со склада' },
    { id: 'written_off', label: 'Списан' },
    { id: 'disposed_of', label: 'Утилизирован' },
];

export const REPORT_FORMAT_OPTIONS = [
    { id: 'csv', label: 'CSV' },
    { id: 'pdf', label: 'PDF' },
];

export const USER_ROLE_FILTER_OPTIONS = [
    { id: 'employee', label: 'Сотрудник' },
    { id: 'senior', label: 'Старший сотрудник' },
];

export const TYPE_CATEGORY_OPTIONS = [
    { id: 'device', label: 'Устройство' },
    { id: 'supplies', label: 'Расходный материал' },
];

export const CABINET_SORT_OPTIONS = [
    { id: 'name', label: 'По названию' },
    { id: 'devices_count', label: 'По числу устройств' },
];

export const SORT_DIR_OPTIONS = [
    { id: 'asc', label: 'По возрастанию' },
    { id: 'desc', label: 'По убыванию' },
];
