<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { clientToastError } from '@/lib/clientToast';
import { formatDateDMY } from '@/lib/formatDate';
import { linkableDeviceOptionLabel, optionsFromSupplies } from '@/lib/selectOptions.js';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { r } from '@/routes';

const props = defineProps({
    application: Object,
    integration: Object,
    supplies: Array,
    /** Уже закреплённые за заявкой расходники (операции + fallback по полям заявки). */
    attached_supplies: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const isSenior = computed(() => page.props.auth?.user?.isSenior);

const attachedSuppliesRows = computed(() => props.attached_supplies ?? []);

const isActiveWorkStatus = computed(() => {
    const st = props.application?.status;
    return st === 'at_work' || st === 'returned_to_work';
});

const showAttachedSuppliesEmptyHint = computed(() => {
    const st = props.application?.status;
    return (isActiveWorkStatus.value || st === 'completed') && !attachedSuppliesRows.value.length;
});
const actionInFlight = ref(false);
const deviceLinkId = ref('');
const linkableDevices = computed(() => {
    const raw = props.application?.linkable_devices;
    return Array.isArray(raw) ? raw : [];
});
const linkableDeviceOptions = computed(() =>
    linkableDevices.value.map((device) => ({
        id: device.id,
        label: linkableDeviceOptionLabel(device),
    })),
);
const supplySelectOptions = computed(() => optionsFromSupplies(props.supplies, { includeStock: true }));
const canLinkDevice = computed(() => {
    const st = props.application?.status;
    return st === 'new' || isActiveWorkStatus.value;
});

watch(
    () => props.application?.id_devices,
    (id) => {
        deviceLinkId.value = id != null && id !== '' ? String(id) : '';
    },
    { immediate: true },
);

const completionComment = ref('');
watch(
    () => props.application?.completion_comment,
    (v) => {
        completionComment.value = typeof v === 'string' ? v : '';
    },
    { immediate: true },
);

const supplyForm = ref({
    id_supply: '',
    quantity: 1,
});
const selectedSupplies = ref([]);
const updateHref = computed(() => {
    const id = props.application?.id;
    if (id === null || id === undefined) return null;
    const num = Number(id);
    if (!Number.isInteger(num) || num < 1) return null;
    return r.applications.update(num);
});

function complete() {
    performUpdate({
        complete: 1,
        completion_comment: completionComment.value,
    });
}

function startWork() {
    performUpdate({ start_work: 1 });
}

function linkDevice() {
    const id = Number(deviceLinkId.value);
    if (!Number.isInteger(id) || id < 1) {
        clientToastError('Выберите устройство из списка.');
        return;
    }
    performUpdate({ link_device: 1, id_devices: id });
}

function unlinkDevice() {
    performUpdate({ unlink_device: 1 });
}

const suppliesById = computed(() => {
    const map = new Map();
    for (const s of props.supplies ?? []) {
        map.set(Number(s.id), s);
    }
    return map;
});

function supplyLabelById(id) {
    const s = suppliesById.value.get(Number(id));
    if (!s) return `#${id}`;
    const model = s.hardware_model?.name ?? 'Без модели';
    const maker = s.hardware_model?.maker?.name ? ` (${s.hardware_model.maker.name})` : '';
    return `${s.id} — ${model}${maker}`;
}

function addSupplyToSelection() {
    const idSupply = Number(supplyForm.value.id_supply);
    const qty = Number(supplyForm.value.quantity);
    if (!Number.isInteger(idSupply) || idSupply < 1) return;
    if (!Number.isInteger(qty) || qty < 1) return;

    const existing = selectedSupplies.value.find((x) => Number(x.id_supply) === idSupply);
    if (existing) {
        existing.quantity = Number(existing.quantity) + qty;
    } else {
        selectedSupplies.value.push({
            id_supply: idSupply,
            quantity: qty,
        });
    }

    supplyForm.value.id_supply = '';
    supplyForm.value.quantity = 1;
}

function removeSelectedSupply(idSupply) {
    selectedSupplies.value = selectedSupplies.value.filter((x) => Number(x.id_supply) !== Number(idSupply));
}

function approveSupplySelection() {
    if (!selectedSupplies.value.length) {
        clientToastError('Добавьте в список хотя бы одну позицию расходного материала.');
        return;
    }
    performUpdate({
        commit_supplies: 1,
        items: selectedSupplies.value.map((x) => ({
            id_supply: Number(x.id_supply),
            quantity: Number(x.quantity),
        })),
    });
}

function unlinkSupply(row) {
    const supplyId = Number(row?.supply_id);
    const qty = row?.quantity != null ? Number(row.quantity) : null;
    const label = row?.name ?? `расходник #${supplyId}`;
    if (!Number.isInteger(supplyId) || supplyId < 1) {
        clientToastError('Не удалось определить расходный материал.');
        return;
    }
    const qtyHint = qty != null && !Number.isNaN(qty) ? ` (${qty} шт.)` : '';
    if (!confirm(`Отвязать «${label}»${qtyHint} от заявки? Остаток вернётся на склад.`)) {
        return;
    }
    performUpdate({
        unlink_supply: 1,
        id_supply: supplyId,
    });
}

function performUpdate(payload) {
    const href = updateHref.value;
    if (!href) {
        clientToastError('Не удалось определить адрес заявки. Обновите страницу.');
        return;
    }
    // Последняя защита от случайного PUT в /applications без id.
    if (!/^\/applications\/\d+$/.test(href)) {
        clientToastError('Некорректный адрес заявки. Обновите страницу.');
        return;
    }
    if (actionInFlight.value) return;
    actionInFlight.value = true;

    router.put(href, payload, {
        onFinish: () => {
            actionInFlight.value = false;
        },
    });
}

const externalDetails = computed(() => {
    const v = props.application?.external_details;
    // На всякий случай нормализуем "псевдо-объект" в null/undefined.
    return v && typeof v === 'object' ? v : null;
});

const cabinetDevicesById = computed(() => {
    const v = props.application?.cabinet_devices_by_id;
    return v && typeof v === 'object' ? v : {};
});

const cabinetDevicesByName = computed(() => {
    const v = props.application?.cabinet_devices_by_name;
    return v && typeof v === 'object' ? v : {};
});

function normalizeCabinetItem(cabinet) {
    if (!cabinet) return null;

    if (typeof cabinet === 'string' || typeof cabinet === 'number') {
        return { id: null, name: String(cabinet) };
    }

    if (cabinet && typeof cabinet === 'object') {
        const name = cabinet.name ?? cabinet.title ?? null;
        const id = cabinet.id ?? null;
        return {
            id: id === null || id === undefined || id === '' ? null : id,
            name: typeof name === 'string' || typeof name === 'number' ? String(name) : null,
        };
    }

    return null;
}

const externalCabinets = computed(() => {
    const details = externalDetails.value;
    const cab = details?.request_layout?.cabinet;
    if (!cab) return [];

    const items = Array.isArray(cab) ? cab : [cab];
    const normalized = items.map((x) => normalizeCabinetItem(x)).filter(Boolean);

    // Дедупликация по id (если есть), иначе по имени.
    const seen = new Set();
    const result = [];
    for (const c of normalized) {
        const key = c.id !== null ? String(c.id) : `name:${c.name ?? ''}`;
        if (!key) continue;
        if (seen.has(key)) continue;
        seen.add(key);
        result.push(c);
    }
    return result;
});

const externalRequestPayload = computed(() => {
    const details = externalDetails.value;
    if (!details) return null;
    // По вашему требованию: данные должны браться именно из `request`.
    if (isPlainObject(details.request)) return details.request;
    // Fallback на старую схему, если `request` отсутствует.
    return details;
});

function isPlainObject(v) {
    return v !== null && typeof v === 'object' && !Array.isArray(v);
}

function normalizeScalar(v) {
    if (v === null || v === undefined) return '';
    if (typeof v === 'string') return v.trim();
    if (typeof v === 'number' || typeof v === 'boolean') return String(v);
    return '';
}

function uppercaseFirstChar(s) {
    const text = String(s ?? '').trim();
    if (!text) return '';
    return text.charAt(0).toUpperCase() + text.slice(1);
}

function lowercaseFirstChar(s) {
    const text = String(s ?? '').trim();
    if (!text) return '';
    return text.charAt(0).toLowerCase() + text.slice(1);
}

function formatMultiSelectParts(parts) {
    if (!Array.isArray(parts) || parts.length === 0) return [];
    return parts.map((part, idx) => (idx === 0 ? uppercaseFirstChar(part) : lowercaseFirstChar(part)));
}

function formatValue(v) {
    if (v === null || v === undefined) return '—';
    if (typeof v === 'string' || typeof v === 'number' || typeof v === 'boolean') {
        const s = String(v).trim();
        return s !== '' ? s : '—';
    }
    if (Array.isArray(v)) {
        const parts = v
            .map((x) => normalizeScalar(x))
            .filter((x) => x !== '');
        const normalizedParts = formatMultiSelectParts(parts);
        const shown = normalizedParts.slice(0, 5).join(', ');
        return parts.length > 5 ? `${shown}…` : (shown || '—');
    }
    if (isPlainObject(v)) {
        // Если похоже на файл — отдельным блоком.
        if (typeof v.url === 'string' || typeof v.path === 'string') return 'Файл';
        const json = JSON.stringify(v);
        return json.length > 240 ? `${json.slice(0, 240)}…` : json;
    }
    return '—';
}

function looksLikeFileObject(obj) {
    if (!isPlainObject(obj)) return false;
    const hasUrl = typeof obj.url === 'string' && obj.url.trim() !== '';
    const hasPath = typeof obj.path === 'string' && obj.path.trim() !== '';
    const hasName = typeof obj.name === 'string' && obj.name.trim() !== '';
    return hasUrl || hasPath || hasName;
}

function basename(p) {
    const s = String(p || '');
    if (!s) return '';
    const parts = s.split('/').pop()?.split('\\').pop();
    return parts || '';
}

function collectFiles(value, files = [], depth = 0) {
    // Ограничиваем глубину, чтобы не зависнуть на огромных/цикличных структурах.
    if (depth > 10) return files;

    if (Array.isArray(value)) {
        for (const item of value) collectFiles(item, files, depth + 1);
        return files;
    }

    if (isPlainObject(value)) {
        if (looksLikeFileObject(value)) {
            const url = typeof value.url === 'string' ? value.url : null;
            const path = typeof value.path === 'string' ? value.path : null;
            const name = typeof value.name === 'string' ? value.name : (basename(url || path) || null);
            files.push({ url, path, name });
        }
        for (const k of Object.keys(value)) {
            collectFiles(value[k], files, depth + 1);
        }
    }

    return files;
}

const externalFiles = computed(() => {
    const payload = externalRequestPayload.value;
    if (!payload) return [];
    const rawFiles = collectFiles(payload);
    // Дедупликация по url/path.
    const seen = new Set();
    const result = [];
    for (const f of rawFiles) {
        const key = f.url || f.path || f.name || '';
        if (!key) continue;
        if (seen.has(key)) continue;
        seen.add(key);
        result.push(f);
    }
    return result;
});

function devicesForCabinet(cabinet) {
    // Сначала имя из внешней заявки — оно сопоставляется со справочником кабинетов.
    // Внешний числовой id часто не совпадает с локальным id_cabinet; по нему ищем только если имени нет.
    const name = String(cabinet?.name ?? '').trim();
    if (name !== '') {
        const byNameMap = cabinetDevicesByName.value;
        const exact = byNameMap?.[name];
        if (Array.isArray(exact) && exact.length) return exact;
        const lower = name.toLowerCase();
        for (const k of Object.keys(byNameMap || {})) {
            if (String(k).trim().toLowerCase() === lower) {
                const arr = byNameMap[k];
                if (Array.isArray(arr) && arr.length) return arr;
            }
        }
    }

    const id = cabinet?.id;
    if (id !== null && id !== undefined && id !== '') {
        const key = String(id);
        const map = cabinetDevicesById.value;
        const byId = map?.[key];
        if (Array.isArray(byId) && byId.length) return byId;
    }

    return [];
}

function isTableType(type) {
    const normalized = String(type ?? '').trim().toLowerCase();
    return normalized === 'table' || normalized.includes('table');
}

function firstDefined(obj, keys) {
    if (!obj || typeof obj !== 'object') return undefined;
    for (const k of keys) {
        if (obj[k] !== undefined) return obj[k];
    }
    return undefined;
}

function toTableRows(rawValue) {
    // Вариант 1: уже массив строк-объектов
    if (Array.isArray(rawValue)) {
        if (rawValue.every((x) => isPlainObject(x))) return rawValue;
        // Вариант 2: массив массивов/скаляров — нормализуем в одну колонку
        return rawValue.map((x) => (isPlainObject(x) ? x : { value: x }));
    }

    // Вариант 3: объект-обертка, например { rows: [...] } / { data: [...] } / { value: [...] }
    if (isPlainObject(rawValue)) {
        const nested = firstDefined(rawValue, ['rows', 'data', 'value', 'items']);
        if (Array.isArray(nested)) {
            return nested.map((x) => (isPlainObject(x) ? x : { value: x }));
        }
    }

    return [];
}

function normalizeColumnDef(col, idx) {
    if (typeof col === 'string' || typeof col === 'number') {
        const s = String(col).trim();
        return { key: s || `col_${idx}`, label: s || `Колонка ${idx + 1}` };
    }
    if (isPlainObject(col)) {
        const key = String(firstDefined(col, ['key', 'name', 'code', 'id']) ?? '').trim();
        const label = String(firstDefined(col, ['title', 'label', 'name', 'key']) ?? '').trim();
        return {
            key: key || `col_${idx}`,
            label: label || key || `Колонка ${idx + 1}`,
        };
    }
    return { key: `col_${idx}`, label: `Колонка ${idx + 1}` };
}

function extractColumnsFromSchemaRow(row) {
    const raw = firstDefined(row, ['columns', 'table_columns', 'headers', 'fields']);
    const nestedRaw = firstDefined(row, ['settings', 'config', 'meta'])?.columns;
    const list = Array.isArray(raw) ? raw : (Array.isArray(nestedRaw) ? nestedRaw : null);
    if (!Array.isArray(list)) return [];
    return list.map((col, idx) => normalizeColumnDef(col, idx));
}

function findSchemaRowByFieldId(fieldId, schema) {
    const fid = String(fieldId ?? '').trim();
    if (!fid || !Array.isArray(schema)) return null;
    return (
        schema.find(
            (r) =>
                r &&
                typeof r === 'object' &&
                (String(r.id ?? '') === fid ||
                    String(r.fieldId ?? '') === fid ||
                    String(r.uid ?? '') === fid ||
                    String(r.uuid ?? '') === fid ||
                    String(r.field_id ?? '') === fid),
        ) ?? null
    );
}

function findSchemaRowForDataKey(key, schema) {
    const k = String(key ?? '').trim();
    if (!k || !Array.isArray(schema)) return null;
    return schema.find((r) => r && typeof r === 'object' && String(r.name ?? '') === k) ?? null;
}

function findSchemaLabelForFieldId(fieldId, schema) {
    const row = findSchemaRowByFieldId(fieldId, schema);
    if (!row) return '';
    return String(firstDefined(row, ['label', 'title', 'name']) ?? '').trim();
}

/**
 * Те же правила, что у блока «Таблицы» на карточке: ключи данных, массив массивов → объекты по колонкам схемы.
 * @returns {{ columns: { key: string, label: string }[], rows: Record<string, unknown>[] } | null}
 */
function normalizeStatementTableRowsAndColumns(schemaRow, data) {
    if (!schemaRow || typeof schemaRow !== 'object' || !isPlainObject(data) || !isTableType(schemaRow.type)) {
        return null;
    }

    const candidateKeys = [
        schemaRow.name,
        schemaRow.title,
        schemaRow.label,
        schemaRow.key,
        schemaRow.code,
        schemaRow.slug,
        schemaRow.id,
    ]
        .map((x) => String(x ?? '').trim())
        .filter((x) => x !== '');

    let rawRows;
    for (const key of candidateKeys) {
        if (Object.prototype.hasOwnProperty.call(data, key)) {
            rawRows = data[key];
            break;
        }
    }
    if (rawRows === undefined) return null;

    let rows = toTableRows(rawRows);
    const schemaColumns = extractColumnsFromSchemaRow(schemaRow);
    let columns = schemaColumns;

    if (Array.isArray(rawRows) && rawRows.some((x) => Array.isArray(x)) && schemaColumns.length) {
        rows = rawRows
            .filter((x) => Array.isArray(x))
            .map((arr) => {
                const obj = {};
                schemaColumns.forEach((col, cidx) => {
                    obj[col.key] = arr[cidx] ?? null;
                });
                return obj;
            });
    }

    if (!columns.length) {
        const keys = [];
        for (const r of rows) {
            if (!isPlainObject(r)) continue;
            for (const key of Object.keys(r)) {
                if (!keys.includes(key)) keys.push(key);
            }
        }
        columns = keys.map((k, idx) => ({
            key: k,
            label: k || `Колонка ${idx + 1}`,
        }));
    }

    if (!rows.length || !columns.length) return null;
    return { columns, rows };
}

/** Таблица в «Тексте заявления» (как в блоке «Таблицы», те же normalize + formatValue). */
function buildStatementTableBlockFromFieldId(fieldId, data, schema) {
    const schemaRow =
        findSchemaRowByFieldId(fieldId, schema) ??
        findSchemaRowForDataKey(fieldId, schema) ??
        (Array.isArray(schema)
            ? schema.find(
                  (r) =>
                      r &&
                      typeof r === 'object' &&
                      isTableType(r.type) &&
                      String(r.id ?? '') === String(fieldId).trim(),
              )
            : null);
    if (!schemaRow || !isTableType(schemaRow.type)) return null;
    const n = normalizeStatementTableRowsAndColumns(schemaRow, data);
    if (!n) return null;
    const fid = String(fieldId ?? '').trim();
    return {
        type: 'table',
        fieldId: fid,
        headerRow: n.columns.map((c) => c.label),
        rows: n.rows.map((r) => n.columns.map((c) => formatStatementTableCellValue(r[c.key]))),
    };
}

function consolidateStatementTextSegments(segments) {
    const out = [];
    for (const s of segments) {
        if (s.type === 'text' && out.length && out[out.length - 1].type === 'text') {
            out[out.length - 1].text += s.text;
        } else {
            out.push(s);
        }
    }
    return out;
}

/** Узлы с одинаковой структурой (текст, токены), но разными attrs/marks — дубликаты после blockGroup. */
function structuralNodeKeyForStatementDedupe(node) {
    if (!node || typeof node !== 'object') return '';
    const t = node.type;
    if (t === 'text') return `text:${String(node.text ?? '')}`;
    if (t === 'hardBreak') return 'hardBreak';
    if (t === 'fieldToken' || t === 'tableFieldToken') {
        return `${t}:${String(node.attrs?.fieldId ?? '')}`;
    }
    if (!Array.isArray(node.content)) return `${t}:`;
    return `${t}<${node.content.map(structuralNodeKeyForStatementDedupe).join(',')}>`;
}

function dedupeAdjacentIdenticalTextSegments(segments) {
    const out = [];
    for (const s of segments) {
        if (s.type === 'text' && out.length && out[out.length - 1].type === 'text') {
            if (out[out.length - 1].text === s.text) continue;
        }
        out.push(s);
    }
    return out;
}

function dedupeRepeatedLinesInText(text) {
    const raw = String(text ?? '');
    if (!raw) return '';
    const lines = raw.split('\n');
    const seen = new Set();
    const deduped = [];
    for (const line of lines) {
        const key = normalizeStatementDedupeKey(line);
        // Пустые строки сохраняем как есть, чтобы не ломать структуру абзацев.
        if (key === '') {
            deduped.push(line);
            continue;
        }
        if (seen.has(key)) continue;
        seen.add(key);
        deduped.push(line);
    }
    return deduped.join('\n');
}

function collapseAdjacentRepeatedPrefixInLine(line) {
    let out = String(line ?? '');
    if (!out) return out;

    // Убираем случаи вида: "ФразаФраза продолжение..." (склейка дубля без разделителя).
    // Ищем достаточно длинный общий префикс, повторённый подряд дважды.
    const minPrefixLength = 20;
    let changed = true;
    while (changed) {
        changed = false;
        const maxPrefixLength = Math.floor(out.length / 2);
        for (let len = maxPrefixLength; len >= minPrefixLength; len -= 1) {
            const prefix = out.slice(0, len);
            if (!prefix.trim()) continue;
            if (out.startsWith(prefix + prefix)) {
                out = prefix + out.slice(len * 2);
                changed = true;
                break;
            }
        }
    }

    return out;
}

function normalizeStatementTextDupes(text) {
    const byLines = dedupeRepeatedLinesInText(text);
    const lines = byLines.split('\n').map((line) => collapseAdjacentRepeatedPrefixInLine(line));
    const byParagraphs = dedupeRepeatedParagraphsInText(lines.join('\n'));
    return byParagraphs;
}

function normalizeStatementDedupeKey(value) {
    return String(value ?? '')
        .replace(/\u00A0/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/[.,;:!?]+$/u, '')
        .toLowerCase();
}

function dedupeRepeatedParagraphsInText(text) {
    const raw = String(text ?? '');
    if (!raw) return '';
    const chunks = raw.split(/\n{2,}/);
    const seen = new Set();
    const out = [];
    for (const chunk of chunks) {
        const key = normalizeStatementDedupeKey(chunk);
        if (key === '') {
            out.push(chunk);
            continue;
        }
        if (seen.has(key)) continue;
        seen.add(key);
        out.push(chunk);
    }
    return out.join('\n\n');
}

function dedupeStatementTextSegments(segments) {
    const out = [];
    const seenText = new Set();
    for (const seg of segments) {
        if (seg?.type !== 'text') {
            out.push(seg);
            continue;
        }
        const text = String(seg.text ?? '');
        const key = normalizeStatementDedupeKey(text);
        if (key === '') continue;
        if (seenText.has(key)) continue;
        seenText.add(key);
        out.push({ ...seg, text });
    }
    return out;
}

/** Разделение соседних блоков TipTap, иначе consolidate склеивает «1.А» и «1.А» в «1.А1.А». */
function pushBlockStatementText(segments, text) {
    const t = String(text ?? '');
    if (!t) return;
    const last = segments[segments.length - 1];
    if (last && last.type === 'text' && last.text && !/\n\s*$/.test(last.text)) {
        segments.push({ type: 'text', text: `\n${t}` });
    } else {
        segments.push({ type: 'text', text: t });
    }
}

function parseStatementSegmentsFromPlainTemplate(template, data, schema) {
    const re = /\{\{\s*field:\s*([^}]+?)\s*\}\}/g;
    const resolveField = (id) => resolveDataValueForFieldId(id, data, schema);
    const segments = [];
    const usedFieldIds = new Set();
    const tableFieldIdsEmitted = new Set();
    let last = 0;
    let m;
    while ((m = re.exec(template)) !== null) {
        const before = template.slice(last, m.index);
        if (before) segments.push({ type: 'text', text: before });

        const fieldId = String(m[1]).trim();
        if (usedFieldIds.has(fieldId)) {
            last = m.lastIndex;
            continue;
        }
        usedFieldIds.add(fieldId);

        const tbl = buildStatementTableBlockFromFieldId(fieldId, data, schema);
        if (tbl) {
            tableFieldIdsEmitted.add(tbl.fieldId);
            segments.push(tbl);
        } else {
            const val = resolveField(fieldId);
            const label = findSchemaLabelForFieldId(fieldId, schema);
            segments.push({ type: 'text', text: val || (label ? `[${label}]` : '…') });
        }
        last = m.lastIndex;
    }
    const tail = template.slice(last);
    if (tail) segments.push({ type: 'text', text: tail });

    const merged = dedupeAdjacentIdenticalTextSegments(consolidateStatementTextSegments(segments));
    return dedupeStatementTextSegments(merged.map((seg) =>
        seg.type === 'text'
            ? {
                  ...seg,
                  text: normalizeStatementTextDupes(
                      replaceFieldPlaceholdersInText(seg.text, resolveField, schema, tableFieldIdsEmitted),
                  ),
              }
            : seg,
    ));
}

/** Абзац с tableFieldToken: таблица отдельным сегментом, без «сырого» значения поля в тексте. */
function segmentizeParagraphWithTableTokens(node, data, schema, tableFieldIdsEmitted) {
    const resolveField = (fieldId) => resolveDataValueForFieldId(fieldId, data, schema);
    const parts = [];
    let textBuf = '';
    const flushText = () => {
        if (textBuf) {
            parts.push({ type: 'text', text: textBuf });
            textBuf = '';
        }
    };
    for (const ch of node.content || []) {
        if (ch?.type === 'tableFieldToken') {
            flushText();
            const fid = String(ch.attrs?.fieldId ?? '').trim();
            if (!fid) continue;
            const tbl = buildStatementTableBlockFromFieldId(fid, data, schema);
            if (!tbl) continue;
            if (tableFieldIdsEmitted.has(tbl.fieldId)) continue;
            tableFieldIdsEmitted.add(tbl.fieldId);
            parts.push(tbl);
            continue;
        }
        textBuf += renderTiptapInline(ch, resolveField);
    }
    flushText();
    return parts;
}

function parseStatementSegmentsFromTiptapStorage(storageStr, data, schema) {
    let doc;
    try {
        doc = JSON.parse(storageStr);
    } catch {
        return [];
    }
    if (!doc || doc.type !== 'doc' || !Array.isArray(doc.content)) return [];

    const resolveField = (fieldId) => resolveDataValueForFieldId(fieldId, data, schema);
    const segments = [];
    const tableFieldIdsEmitted = new Set();

    for (const node of flattenTiptapDocContent(doc)) {
        if (node.type === 'tableFieldToken' && isPlainObject(data)) {
            const fid = String(node.attrs?.fieldId ?? '').trim();
            if (fid) {
                const tbl = buildStatementTableBlockFromFieldId(fid, data, schema);
                if (tbl && !tableFieldIdsEmitted.has(tbl.fieldId)) {
                    tableFieldIdsEmitted.add(tbl.fieldId);
                    segments.push(tbl);
                }
                continue;
            }
        }
        if (node.type === 'paragraph' && Array.isArray(node.content)) {
            const hasTableToken = node.content.some((c) => c?.type === 'tableFieldToken');
            if (hasTableToken && isPlainObject(data)) {
                for (const part of segmentizeParagraphWithTableTokens(node, data, schema, tableFieldIdsEmitted)) {
                    if (part.type === 'text') pushBlockStatementText(segments, part.text);
                    else segments.push(part);
                }
                continue;
            }
        }
        if (
            node.type === 'paragraph' &&
            Array.isArray(node.content) &&
            node.content.length === 1 &&
            node.content[0]?.type === 'fieldToken' &&
            isPlainObject(data)
        ) {
            const tok = node.content[0];
            const fid = String(tok?.attrs?.fieldId ?? '').trim();
            if (fid) {
                const tbl = buildStatementTableBlockFromFieldId(fid, data, schema);
                if (tbl && !tableFieldIdsEmitted.has(tbl.fieldId)) {
                    tableFieldIdsEmitted.add(tbl.fieldId);
                    segments.push(tbl);
                    continue;
                }
            }
        }
        const t = renderTiptapBlock(node, resolveField);
        if (t) pushBlockStatementText(segments, t);
    }

    const merged = dedupeAdjacentIdenticalTextSegments(consolidateStatementTextSegments(segments));
    return dedupeStatementTextSegments(merged.map((seg) =>
        seg.type === 'text'
            ? {
                  ...seg,
                  text: normalizeStatementTextDupes(
                      replaceFieldPlaceholdersInText(seg.text, resolveField, schema, tableFieldIdsEmitted),
                  ),
              }
            : seg,
    ));
}

/** Дата в тексте заявления: ДД.ММ.ГГГГ (ISO YYYY-MM-DD, с/без времени, unix s/ms). */
function tryFormatStatementDate(val) {
    if (val == null || val === '') return null;
    if (typeof val === 'number' && Number.isFinite(val)) {
        let ms = null;
        if (val >= 1e12 && val < 1e14) ms = val;
        else if (val >= 1e9 && val < 1e11) ms = val * 1000;
        if (ms != null) {
            const d = new Date(ms);
            if (!Number.isNaN(d.getTime())) {
                const out = formatDateDMY(d);
                return out !== '—' ? out : null;
            }
        }
        return null;
    }
    if (typeof val === 'string') {
        const s = val.trim();
        if (/^\d{2}\.\d{2}\.\d{4}/.test(s)) return s.slice(0, 10);
        if (/^\d{4}-\d{2}-\d{2}/.test(s)) {
            const out = formatDateDMY(s);
            return out !== '—' ? out : null;
        }
    }
    return null;
}

function formatStatementScalarOrPlainValue(val) {
    const asDate = tryFormatStatementDate(val);
    if (asDate != null) return asDate;
    const v = formatValue(val);
    return v === '—' ? '' : v;
}

function formatStatementTableCellValue(val) {
    const asDate = tryFormatStatementDate(val);
    if (asDate != null) return asDate;
    return formatValue(val);
}

function formatStatementFieldValue(val) {
    if (val === null || val === undefined) return '';
    if (Array.isArray(val)) {
        const parts = val.map(formatStatementScalarOrPlainValue).filter((x) => x !== '');
        if (parts.length === 0) return '';
        const normalizedParts = formatMultiSelectParts(parts);
        const shown = normalizedParts.slice(0, 5).join(', ');
        return parts.length > 5 ? `${shown}…` : shown;
    }
    return formatStatementScalarOrPlainValue(val);
}

function mergeOtherIntoValue(data, dataKey, val) {
    let out = val;
    const otherSelected = data[`${dataKey}_other_selected`] === true;
    const otherValue = data[`${dataKey}_other`];
    if (otherSelected && otherValue !== null && otherValue !== undefined && String(otherValue).trim() !== '') {
        if (Array.isArray(out)) {
            out = [...out, String(otherValue).trim()];
        } else if (out === null || out === undefined || String(out).trim() === '') {
            out = String(otherValue).trim();
        } else {
            out = [out, String(otherValue).trim()];
        }
    }
    return out;
}

function isCabinetSelectType(type) {
    const t = String(type ?? '')
        .trim()
        .toLowerCase()
        .replace(/-/g, '_');
    return t === 'cabinet_select' || t === 'cabinetselect' || (t.includes('cabinet') && t.includes('select'));
}

function getSchemaRowType(row) {
    if (!row || typeof row !== 'object') return '';
    const t = firstDefined(row, ['type', 'field_type', 'fieldType', 'kind', 'component', 'input_type', 'inputType']);
    return String(t ?? '').trim();
}

/** Объект кабинета из JSON: сам объект или первый элемент списка (в т.ч. request_layout.cabinet — массив). */
function isUsableCabinetRecord(obj) {
    if (!obj || typeof obj !== 'object' || Array.isArray(obj)) return false;
    return (
        normalizeScalar(obj.name ?? obj.title ?? obj.label) !== '' ||
        normalizeScalar(obj.id) !== '' ||
        normalizeScalar(obj.code) !== ''
    );
}

function pickFirstCabinetObject(...raws) {
    for (const raw of raws) {
        if (raw == null) continue;
        if (Array.isArray(raw)) {
            for (const item of raw) {
                if (item && typeof item === 'object' && !Array.isArray(item) && isUsableCabinetRecord(item)) {
                    return item;
                }
            }
            continue;
        }
        if (typeof raw === 'object' && !Array.isArray(raw) && isUsableCabinetRecord(raw)) {
            return raw;
        }
    }
    return null;
}

function shouldUseStatementCabinetName(fieldId, row, schema) {
    const typeStr = getSchemaRowType(row);
    if (isCabinetSelectType(typeStr)) return true;
    let label = '';
    if (row && typeof row === 'object') {
        label = String(firstDefined(row, ['label', 'title', 'name']) ?? '').trim();
    }
    if (!label) {
        label = findSchemaLabelForFieldId(fieldId, schema);
    }
    if (!label) return false;
    return /кабинет/i.test(label);
}

function cabinetNameFromUnknown(value) {
    if (value === null || value === undefined) return '';
    if (Array.isArray(value)) {
        const names = value.map((x) => cabinetNameFromUnknown(x)).filter((x) => x !== '');
        return names.join(', ');
    }
    if (isPlainObject(value)) {
        const name = normalizeScalar(value.name ?? value.title ?? value.label);
        if (name !== '') return name;
    }
    return '';
}

function resolveCabinetSelectName(data, dataKey, rawValue) {
    // По требованию: для cabinet_select берём только name из поля cabinet в JSON.
    // Если cabinet отсутствует или name пустой — не подставляем UUID/сырое значение.
    const cabinet = data?.cabinet;
    const selectedId = normalizeScalar(rawValue);

    // Если cabinet — массив, пытаемся выбрать имя по id выбранного значения поля.
    if (Array.isArray(cabinet) && selectedId !== '') {
        const matched = cabinet.find((item) => normalizeScalar(item?.id) === selectedId);
        const matchedName = cabinetNameFromUnknown(matched);
        if (matchedName !== '') return matchedName;
    }

    // Если cabinet — один объект, берём его name.
    const directName = cabinetNameFromUnknown(cabinet);
    if (directName !== '') return directName;

    return '';
}

function resolveDataValueForFieldId(fieldId, data, schema) {
    const fid = String(fieldId ?? '').trim();
    if (!fid || !isPlainObject(data)) return '';

    const row = findSchemaRowByFieldId(fid, schema) ?? findSchemaRowForDataKey(fid, schema);
    const useCabinetName = shouldUseStatementCabinetName(fid, row, schema);

    const applyCabinet = (val, dataKey) => {
        if (!useCabinetName) return val;
        const cabinetName = resolveCabinetSelectName(data, dataKey, val);
        return cabinetName !== '' ? cabinetName : val;
    };

    if (Object.prototype.hasOwnProperty.call(data, fid)) {
        let val = mergeOtherIntoValue(data, fid, data[fid]);
        val = applyCabinet(val, fid);
        return formatStatementFieldValue(val);
    }

    if (row) {
        const keys = [row.name, row.key, row.code, row.slug]
            .map((x) => String(x ?? '').trim())
            .filter((x) => x !== '');
        for (const k of keys) {
            if (Object.prototype.hasOwnProperty.call(data, k)) {
                let val = mergeOtherIntoValue(data, k, data[k]);
                val = applyCabinet(val, k);
                return formatStatementFieldValue(val);
            }
        }
    }

    if (useCabinetName) {
        const onlyCabinet = resolveCabinetSelectName(data, fid, '');
        if (onlyCabinet !== '') return formatStatementFieldValue(onlyCabinet);
    }

    return '';
}

/**
 * Плейсхолдеры вида {{field:id}} во вложенном тексте (часто в TipTap как text, а не fieldToken).
 * @param {Set<string>|undefined} omitTokenIds — id полей, уже выведенных отдельным сегментом-таблицей: токен удаляется.
 */
function replaceFieldPlaceholdersInText(text, resolveField, schema, omitTokenIds) {
    if (typeof text !== 'string' || !text.includes('{{')) return text;
    const omit = omitTokenIds instanceof Set ? omitTokenIds : null;
    return text.replace(/\{\{\s*field:\s*([^}]+?)\s*\}\}/g, (_, rawId) => {
        const id = String(rawId).trim();
        if (omit && omit.has(id)) return '';
        const val = resolveField(id);
        if (val !== '') return val;
        const label = findSchemaLabelForFieldId(id, schema);
        return label ? `[${label}]` : '…';
    });
}

function renderTiptapInline(node, resolveField) {
    if (!node || typeof node !== 'object') return '';
    if (node.type === 'text') return String(node.text ?? '');
    if (node.type === 'tableFieldToken') {
        return '';
    }
    if (node.type === 'fieldToken') {
        const id = String(node.attrs?.fieldId ?? '').trim();
        const label = String(node.attrs?.label ?? '').trim();
        if (!id) return label ? `[${label}]` : '';
        const val = resolveField(id);
        if (val !== '') return val;
        return label ? `[${label}]` : '…';
    }
    if (node.type === 'hardBreak') return '\n';
    if (Array.isArray(node.content)) {
        return node.content.map((c) => renderTiptapInline(c, resolveField)).join('');
    }
    return '';
}

function renderTiptapBlock(node, resolveField) {
    if (!node || typeof node !== 'object') return '';
    if (node.type === 'paragraph' || node.type === 'heading') {
        if (!Array.isArray(node.content)) return '';
        return node.content.map((c) => renderTiptapInline(c, resolveField)).join('');
    }
    if (node.type === 'bulletList' && Array.isArray(node.content)) {
        return node.content
            .filter((c) => c && c.type === 'listItem')
            .map((li) => {
                if (!Array.isArray(li.content)) return '';
                const inner = li.content
                    .map((p) => renderTiptapBlock(p, resolveField))
                    .filter(Boolean)
                    .join('\n');
                return inner ? `• ${inner}` : '';
            })
            .filter(Boolean)
            .join('\n');
    }
    if (node.type === 'orderedList' && Array.isArray(node.content)) {
        return node.content
            .filter((c) => c && c.type === 'listItem')
            .map((li, idx) => {
                if (!Array.isArray(li.content)) return '';
                const inner = li.content
                    .map((p) => renderTiptapBlock(p, resolveField))
                    .filter(Boolean)
                    .join('\n');
                return inner ? `${idx + 1}. ${inner}` : '';
            })
            .filter(Boolean)
            .join('\n');
    }
    if (Array.isArray(node.content)) {
        return node.content.map((c) => renderTiptapBlock(c, resolveField)).filter(Boolean).join('\n');
    }
    return '';
}

function flattenTiptapNode(node) {
    if (!node || typeof node !== 'object') return [];
    if (node.type === 'blockGroup' && Array.isArray(node.content)) {
        return node.content.flatMap(flattenTiptapNode);
    }
    return [node];
}

function flattenTiptapDocContent(doc) {
    const out = (doc.content || []).flatMap(flattenTiptapNode);
    const seen = new Set();
    const deduped = [];
    for (const n of out) {
        const k = structuralNodeKeyForStatementDedupe(n);
        if (seen.has(k)) continue;
        seen.add(k);
        deduped.push(n);
    }
    return deduped;
}

/** request_layout из того же объекта, что и data (часто вложен в request). */
const mergedRequestLayout = computed(() => {
    const payload = externalRequestPayload.value;
    const pRl = payload?.request_layout;
    if (isPlainObject(pRl)) return pRl;
    const dRl = externalDetails.value?.request_layout;
    return isPlainObject(dRl) ? dRl : null;
});

const externalStatementParts = computed(() => {
    const layout = mergedRequestLayout.value;
    const rt = layout?.request_text;
    if (!isPlainObject(rt)) return [];

    const payload = externalRequestPayload.value;
    const details = externalDetails.value;
    const payloadData = isPlainObject(payload?.data) ? payload.data : {};
    // `cabinet` часто лежит рядом с `data`, иногда — массив объектов в `request_layout.cabinet`.
    const cabinetFromPayload = pickFirstCabinetObject(
        payloadData.cabinet,
        payload?.cabinet,
        isPlainObject(payload) ? payload.request?.cabinet : null,
        layout?.cabinet,
        details?.request?.cabinet,
        details?.cabinet,
        payloadData.request?.cabinet,
        isPlainObject(details?.data) ? details.data.cabinet : null,
        isPlainObject(details?.data) ? details.data.request?.cabinet : null,
    );
    const data = {
        ...payloadData,
        cabinet: cabinetFromPayload,
    };
    const schema = Array.isArray(layout.schema) ? layout.schema : [];

    if (typeof rt.plain_template_with_tokens === 'string' && rt.plain_template_with_tokens.trim() !== '') {
        const resolveField = (id) => resolveDataValueForFieldId(id, data, schema);
        const text = normalizeStatementTextDupes(
            replaceFieldPlaceholdersInText(rt.plain_template_with_tokens, resolveField, schema),
        );
        return text.trim() !== '' ? [{ type: 'text', text }] : [];
    }

    return [];
});

const requestStatementHasContent = computed(() =>
    externalStatementParts.value.some(
        (p) => p.type === 'table' || (p.type === 'text' && String(p.text ?? '').trim() !== ''),
    ),
);

/** Заявки «Печать на принтере» — текст заявления не показываем (дублирует поля ниже). */
const isPrintApplication = computed(() => {
    const layout = mergedRequestLayout.value;
    const payload = externalRequestPayload.value;
    const details = externalDetails.value;
    const sources = [
        layout?.title,
        layout?.category,
        payload?.title,
        details?.request_layout?.title,
        props.application?.name,
    ];
    const data = isPlainObject(payload?.data) ? payload.data : null;
    if (data) {
        for (const key of ['Тип работ', 'тип работ', 'Тип', 'Категория', 'category']) {
            if (data[key] !== undefined && data[key] !== null) {
                sources.push(data[key]);
            }
        }
    }

    for (const source of sources) {
        const raw = normalizeScalar(source).toLowerCase();
        if (!raw) continue;
        if (raw === 'печать на принтере' || raw === 'печать') return true;
        if (raw.includes('печать на принтере')) return true;
        if (raw.includes('печат') || raw.includes('print')) return true;
    }

    return false;
});

const showRequestStatementBlock = computed(() => requestStatementHasContent.value && !isPrintApplication.value);

const externalFields = computed(() => {
    const details = externalRequestPayload.value;
    if (!details) return [];

    const pairs = [];

    // Приоритет: data (как в inbound payload).
    const data = isPlainObject(details.data) ? details.data : null;
    if (data) {
        for (const key of Object.keys(data)) {
            let val = data[key];
            // Если опция "other" не выбрана, скрываем связанное поле *_other
            // и сам флаг *_other_selected=false, чтобы не засорять карточку.
            if (key.endsWith('_other_selected')) continue;
            if (key.endsWith('_other')) continue;

            const otherSelected = data[`${key}_other_selected`] === true;
            const otherValue = data[`${key}_other`];
            if (otherSelected && otherValue !== null && otherValue !== undefined && String(otherValue).trim() !== '') {
                if (Array.isArray(val)) {
                    val = [...val, String(otherValue).trim()];
                } else if (val === null || val === undefined || String(val).trim() === '') {
                    val = String(otherValue).trim();
                } else {
                    val = [val, String(otherValue).trim()];
                }
            }

            // Если значение похоже на файл — показываем отдельно.
            if (looksLikeFileObject(val)) continue;
            if (Array.isArray(val) && val.some((x) => looksLikeFileObject(x))) continue;
            // Поля типа table выводятся отдельными таблицами ниже.
            const schema = Array.isArray(mergedRequestLayout.value?.schema) ? mergedRequestLayout.value.schema : [];
            const schemaRow = schema.find((row) => row && typeof row === 'object' && String(row.name ?? '') === key);
            if (schemaRow && isTableType(schemaRow.type)) continue;

            if (pairs.length >= 12) break;
            const label = key;
            const value = formatValue(val);
            if (value !== '—') pairs.push({ label, value });
        }
    }

    // Дополнительно: request_layout (часто там title/category).
    const layout = isPlainObject(details.request_layout) ? details.request_layout : null;
    if (layout) {
        const preferred = ['title', 'category'];
        for (const k of preferred) {
            if (layout[k] !== undefined) {
                const v = formatValue(layout[k]);
                if (v !== '—') pairs.unshift({ label: k, value: v });
            }
        }
    }

    // Если совсем пусто — покажем часть верхнего уровня.
    if (pairs.length === 0) {
        const topKeys = Object.keys(details).filter((k) => k !== 'data' && k !== 'request_layout');
        for (const k of topKeys.slice(0, 12)) {
            const v = formatValue(details[k]);
            if (v !== '—') pairs.push({ label: k, value: v });
        }
    }

    return pairs;
});

const externalTableFields = computed(() => {
    const data = externalRequestPayload.value?.data;
    const schema = mergedRequestLayout.value?.schema;
    if (!Array.isArray(schema) || !isPlainObject(data)) return [];

    return schema
        .filter((row) => row && typeof row === 'object' && isTableType(row.type))
        .map((row, idx) => {
            const fieldName = String(row.name ?? row.title ?? row.label ?? `Таблица ${idx + 1}`).trim();
            const n = normalizeStatementTableRowsAndColumns(row, data);
            if (!n) {
                return {
                    id: row.id ?? idx,
                    name: fieldName || `Таблица ${idx + 1}`,
                    rows: [],
                    columns: [],
                };
            }
            return {
                id: row.id ?? idx,
                name: fieldName || `Таблица ${idx + 1}`,
                rows: n.rows,
                columns: n.columns,
            };
        })
        .filter((t) => t.rows.length > 0 && t.columns.length > 0);
});

</script>

<template>
    <AppLayout title="Заявка">
        <div class="card">
            <h2>Заявка: {{ application.name }}</h2>
            <p>
                <strong>Дата:</strong> {{ formatDateDMY(application.date) }} | <strong>Статус: </strong>
                <span class="badge" :class="'badge-' + application.status">{{ application.status_label }}</span>
            </p>
            <div
                v-if="application.completion_comment && application.status === 'completed'"
                class="completion-comment-readonly"
            >
                <strong>Комментарий исполнителя</strong>
                <p class="completion-comment-body">{{ application.completion_comment }}</p>
            </div>
            <div v-if="application.return_to_work_reason" class="completion-comment-readonly return-to-work-reason">
                <strong>Причина возврата в работу</strong>
                <p class="completion-comment-body">{{ application.return_to_work_reason }}</p>
            </div>
            <p v-if="application.linked_device" class="linked-device-readonly">
                <strong>Устройство заявки:</strong>
                {{ application.linked_device.model ?? '—' }} (инв. {{ application.linked_device.inv ?? '—' }})
                <span v-if="application.linked_device.cabinet_name"> · {{ application.linked_device.cabinet_name }}</span>
                <span v-if="application.linked_device.ip"> · {{ application.linked_device.ip }}</span>
            </p>
            <p v-if="application.external_error" class="text-error">
                Не удалось получить детали из внешней системы: {{ application.external_error }}
            </p>

            <div v-if="application.external_details" class="application-details-block">
                <h3>Данные заявки</h3>

                <div v-if="showRequestStatementBlock" class="request-statement-block">
                    <h4 class="request-statement-title">Текст заявления</h4>
                    <div class="request-statement-body request-statement-body--segmented">
                        <template v-for="(part, stmtIdx) in externalStatementParts" :key="stmtIdx">
                            <p v-if="part.type === 'text'" class="request-statement-text">{{ part.text }}</p>
                            <table v-else-if="part.type === 'table'" class="statement-table statement-table--in-statement">
                                <thead v-if="part.headerRow && part.headerRow.length">
                                    <tr>
                                        <th v-for="(h, hi) in part.headerRow" :key="hi">{{ h }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(row, ri) in part.rows" :key="ri">
                                        <td v-for="(cell, ci) in row" :key="ci">{{ cell }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </template>
                    </div>
                </div>

                <div v-if="externalFields.length" class="external-fields">
                    <div v-for="(p, idx) in externalFields" :key="idx" class="external-field">
                        <div class="external-label">{{ p.label }}</div>
                        <div class="external-value">{{ p.value }}</div>
                    </div>
                </div>

                <div v-else-if="!externalCabinets.length" class="text-muted">
                    Внешняя система вернула детали, но их не удалось удобно отобразить.
                </div>

                <div v-if="externalCabinets.length" class="external-cabinets">
                    <div class="external-cabinets-list">
                        <div v-for="(c, idx) in externalCabinets" :key="c.id ?? c.name ?? idx" class="external-cabinet-row">
                            <span class="external-cabinet-prefix">Кабинет:</span>
                            <span class="cabinet-chip-wrapper">
                                <span class="cabinet-chip">{{ c.name ?? c.id ?? '—' }}</span>
                                <span class="cabinet-tooltip">
                                    <template v-if="devicesForCabinet(c).length">
                                        <strong class="cabinet-tooltip-title">Устройства</strong>
                                        <ul class="cabinet-devices">
                                            <li v-for="(d, didx) in devicesForCabinet(c)" :key="d.id ?? didx" class="cabinet-device-item">
                                                <span class="cabinet-device-name">{{ d.model ?? 'Неизвестная модель' }} ({{ d.inv ?? '—' }})</span>
                                                <span v-if="d.ip" class="cabinet-device-ip">({{ d.ip }})</span>
                                            </li>
                                        </ul>
                                    </template>
                                    <template v-else>
                                        <span class="text-muted">Устройства не найдены</span>
                                    </template>
                                </span>
                            </span>
                        </div>
                    </div>
                </div>

                <div v-if="externalTableFields.length" class="external-schema">
                    <h4>Таблицы</h4>
                    <div v-for="tableField in externalTableFields" :key="tableField.id" class="table-field">
                        <div class="table-field-title">{{ tableField.name }}</div>
                        <table class="schema-table">
                            <thead>
                                <tr>
                                    <th v-for="col in tableField.columns" :key="col.key">{{ col.label }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, ridx) in tableField.rows" :key="`${tableField.id}-${ridx}`">
                                    <td v-for="col in tableField.columns" :key="`${tableField.id}-${ridx}-${col.key}`">
                                        {{ formatValue(row[col.key]) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div v-if="externalFiles.length" class="external-files">
                    <h4>Файлы</h4>
                    <ul>
                        <li v-for="(f, idx) in externalFiles" :key="idx">
                            <div class="file-row">
                                <div class="file-name">{{ f.name ?? f.url ?? f.path ?? 'Файл' }}</div>
                                <div class="file-actions">
                                    <a
                                        v-if="f.url"
                                        class="btn btn-secondary btn-sm"
                                        :href="f.url"
                                        target="_blank"
                                        rel="noopener"
                                    >Скачать</a>
                                    <span v-else class="text-muted">{{ f.path }}</span>
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>

                <!-- Временно скрыто -->
                <details v-if="false" class="external-raw">
                    <summary>Оригинальный ответ (debug)</summary>
                    <pre>{{ JSON.stringify(application.external_details, null, 2) }}</pre>
                </details>
            </div>
            <div v-if="application.file_url" class="external-files">
                <h4>Прикреплённый файл заявки</h4>
                <div class="file-row">
                    <div class="file-name">{{ application.file_name || 'Файл заявки' }}</div>
                    <div class="file-actions">
                        <a
                            class="btn btn-secondary btn-sm"
                            :href="application.file_url"
                            target="_blank"
                            rel="noopener"
                        >
                            Скачать
                        </a>
                    </div>
                </div>
            </div>


            <div v-if="attachedSuppliesRows.length" class="attached-supplies">
                <h3>Прикреплённые расходники</h3>
                <div class="attached-supplies-scroll">
                    <table class="attached-supplies-table">
                        <thead>
                            <tr>
                                <th>Номер заявки</th>
                                <th>Наименование</th>
                                <th>Тип / производитель</th>
                                <th>Кол-во</th>
                                <th v-if="isActiveWorkStatus"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(row, idx) in attachedSuppliesRows"
                                :key="row.transfer_operation_id ?? `legacy-${row.supply_id}-${idx}`"
                            >
                                <td>{{ application.external_id ?? application.id ?? '—' }}</td>
                                <td>{{ row.name }}</td>
                                <td>
                                    <template v-if="row.type || row.maker">
                                        <span v-if="row.type">{{ row.type }}</span>
                                        <span v-if="row.type && row.maker"> · </span>
                                        <span v-if="row.maker">{{ row.maker }}</span>
                                    </template>
                                    <span v-else>—</span>
                                </td>
                                <td>{{ row.quantity != null ? row.quantity : '—' }}</td>
                                <td v-if="isActiveWorkStatus">
                                    <button
                                        type="button"
                                        class="btn btn-secondary btn-sm"
                                        :disabled="actionInFlight || !updateHref || !row.supply_id"
                                        @click="unlinkSupply(row)"
                                    >
                                        Отвязать
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <p v-else-if="showAttachedSuppliesEmptyHint" class="attached-supplies-empty text-muted">
                Расходные материалы к этой заявке пока не прикреплены.
            </p>

            <hr />
            <h3>Действия по заявке</h3>
            <p v-if="application.status === 'new'">
                <button
                    type="button"
                    class="btn btn-primary"
                    :disabled="!updateHref || actionInFlight"
                    @click="startWork"
                >
                    В работу
                </button>
            </p>
            <div
                v-if="
                    isActiveWorkStatus &&
                    isSenior &&
                    canLinkDevice &&
                    (linkableDevices.length || application.linked_device)
                "
                class="supply-link-box device-link-box"
            >
                <h4>Привязка устройства</h4>
                <p v-if="!application.linked_device" class="text-muted">Устройство не привязано.</p>
                <div v-if="linkableDevices.length" class="supply-link-row">
                    <SearchableSelect
                        v-model="deviceLinkId"
                        :options="linkableDeviceOptions"
                        empty-label="Выберите устройство из кабинета"
                        search-placeholder="Устройство…"
                        :disabled="actionInFlight"
                    />
                    <button
                        type="button"
                        class="btn btn-primary"
                        :disabled="actionInFlight || !updateHref || !deviceLinkId"
                        @click="linkDevice"
                    >
                        Привязать
                    </button>
                </div>
                <p v-else-if="!application.linked_device" class="text-muted">
                    В кабинетах этой заявки нет устройств в справочнике.
                </p>
                <p v-if="application.linked_device" style="margin-top: 0.5rem">
                    <button
                        type="button"
                        class="btn btn-secondary"
                        :disabled="!updateHref || actionInFlight"
                        @click="unlinkDevice"
                    >
                        Снять привязку
                    </button>
                </p>
            </div>
            <div v-if="isActiveWorkStatus" class="supply-link-box">
                <h4>Связать расходный материал</h4>
                <div class="supply-link-row">
                    <SearchableSelect
                        v-model="supplyForm.id_supply"
                        :options="supplySelectOptions"
                        empty-label="Выберите расходный материал"
                        search-placeholder="Расходный материал…"
                        :disabled="actionInFlight || !supplies?.length"
                    />
                    <input
                        v-model.number="supplyForm.quantity"
                        type="number"
                        min="1"
                        :disabled="actionInFlight"
                        placeholder="Количество"
                    />
                    <button
                        type="button"
                        class="btn btn-secondary"
                        :disabled="actionInFlight || !updateHref || !supplyForm.id_supply || !supplyForm.quantity"
                        @click="addSupplyToSelection"
                    >
                        Добавить
                    </button>
                </div>
                <div class="selected-supplies" v-if="selectedSupplies.length">
                    <h5>Добавленные расходники</h5>
                    <ul>
                        <li v-for="item in selectedSupplies" :key="item.id_supply" class="selected-supply-item">
                            <span>{{ supplyLabelById(item.id_supply) }} — {{ item.quantity }} шт.</span>
                            <button
                                type="button"
                                class="btn btn-danger btn-sm"
                                :disabled="actionInFlight"
                                @click="removeSelectedSupply(item.id_supply)"
                            >
                                Убрать
                            </button>
                        </li>
                    </ul>
                    <button
                        type="button"
                        class="btn btn-primary"
                        :disabled="actionInFlight || !updateHref || !selectedSupplies.length"
                        @click="approveSupplySelection"
                    >
                        Утвердить выбор
                    </button>
                </div>
            </div>
            <div v-if="isActiveWorkStatus" class="completion-comment-box">
                <label for="completion-comment" class="completion-comment-label">Комментарий исполнителя</label>
                <textarea
                    id="completion-comment"
                    v-model="completionComment"
                    class="completion-comment-textarea"
                    rows="4"
                    maxlength="2000"
                    :disabled="actionInFlight"
                    placeholder="Сохранится автоматически при закрытии заявки и уйдёт во внешнюю систему."
                />
                <p class="text-muted completion-comment-hint">Не более 2000 символов.</p>
            </div>
            <p v-if="isActiveWorkStatus">
                <button
                    type="button"
                    class="btn btn-primary"
                    :disabled="!updateHref || actionInFlight"
                    @click="complete"
                >
                    Закрыть заявку
                </button>
            </p>

            <p style="margin-top: 1rem">
                <Link :href="r.applications.index" class="btn btn-secondary">← К списку</Link>
            </p>
        </div>
    </AppLayout>
</template>

<style scoped>
.text-error {
    color: #c53030;
    font-size: 0.8125rem;
    margin-top: 0.25rem;
}
.text-muted {
    color: #718096;
    font-size: 0.9rem;
}
.completion-comment-readonly {
    margin: 0.75rem 0 0;
    padding: 0.5rem 0.65rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f7fafc;
}
.completion-comment-body {
    margin: 0.35rem 0 0;
    white-space: pre-wrap;
    word-break: break-word;
}
.completion-comment-box {
    margin: 0.75rem 0 0;
    max-width: 42rem;
}
.completion-comment-label {
    display: block;
    font-weight: 600;
    margin-bottom: 0.35rem;
    color: #2d3748;
}
.completion-comment-textarea {
    width: 100%;
    box-sizing: border-box;
    padding: 0.45rem 0.5rem;
    border: 1px solid #cbd5e0;
    border-radius: 6px;
    font: inherit;
    resize: vertical;
    min-height: 5rem;
}
.completion-comment-hint {
    margin: 0.25rem 0 0.5rem;
    font-size: 0.8125rem;
}
.application-details-block {
    margin-top: 0.35rem;
    position: relative;
    z-index: 1;
}
.request-statement-block {
    margin: 0.65rem 0 0.75rem;
    padding: 0.55rem 0.65rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
}
.request-statement-title {
    margin: 0 0 0.4rem;
    font-size: 1rem;
    font-weight: 600;
    color: #2d3748;
}
.request-statement-body {
    margin: 0;
    white-space: pre-wrap;
    word-break: break-word;
    line-height: 1.55;
    color: #1a202c;
    font-size: 0.9375rem;
}
.request-statement-body--segmented {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    white-space: normal;
}
.request-statement-text {
    margin: 0;
    white-space: pre-wrap;
    word-break: break-word;
    line-height: 1.55;
}
.statement-table--in-statement {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
    line-height: 1.45;
}
.statement-table--in-statement th,
.statement-table--in-statement td {
    border: 1px solid #cbd5e1;
    padding: 0.35rem 0.45rem;
    text-align: left;
    vertical-align: top;
    word-break: break-word;
}
.statement-table--in-statement thead th {
    background: #edf2f7;
    font-weight: 600;
    color: #2d3748;
}
.external-fields {
    display: grid;
    gap: 0.35rem;
    margin: 0.45rem 0 0;
}
.external-field {
    display: grid;
    grid-template-columns: 170px 1fr;
    column-gap: 0.1rem;
    row-gap: 0.35rem;
    padding: 0.35rem 0.5rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #fff;
}
.external-label {
    color: #4a5568;
    font-weight: 600;
    word-break: break-word;
}
.external-value {
    word-break: break-word;
}
.external-files {
    margin-top: 0.6rem;
}
.external-schema {
    margin-top: 0.6rem;
}
.table-field {
    margin-top: 0.4rem;
}
.table-field-title {
    font-weight: 600;
    color: #2d3748;
    margin-bottom: 0.2rem;
}
.schema-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 0.25rem;
}
.schema-table th,
.schema-table td {
    border: 1px solid #e2e8f0;
    padding: 0.3rem 0.4rem;
    text-align: left;
    vertical-align: top;
}
.schema-table thead th {
    background: #f7fafc;
}
.external-files ul {
    padding-left: 1rem;
    margin: 0.25rem 0 0;
}
.file-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}
.file-name {
    flex: 1;
    word-break: break-word;
}
.external-raw {
    margin-top: 0.6rem;
}
.external-raw pre {
    background: #f7fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0.5rem;
    max-height: 360px;
    overflow: auto;
}
.external-cabinets {
    margin-top: 0.45rem;
}

.external-cabinets-list {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem 0.8rem;
}

.external-cabinet-row {
    display: flex;
    align-items: center;
    gap: 0.35rem;
}

.external-cabinet-prefix {
    color: #4a5568;
    font-weight: 600;
}

.cabinet-chip-wrapper {
    position: relative;
    display: inline-block;
}

.cabinet-chip {
    display: inline-block;
    background: #edf2f7;
    border: 1px solid #cbd5e0;
    border-radius: 9999px;
    padding: 0.15rem 0.6rem;
    line-height: 1.4;
}

.cabinet-tooltip {
    display: none;
    position: absolute;
    top: calc(100% + 0.35rem);
    left: 0;
    min-width: 260px;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0.55rem 0.65rem;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
    z-index: 30;
}

.cabinet-chip-wrapper:hover .cabinet-tooltip {
    display: block;
}

.cabinet-tooltip-title {
    display: block;
    margin-bottom: 0.25rem;
    color: #4a5568;
    font-size: 0.9rem;
}

.cabinet-devices {
    margin: 0;
    padding-left: 1.1rem;
}

.cabinet-device-item {
    margin: 0.15rem 0;
}

.cabinet-device-ip {
    color: #4a5568;
    margin-left: 0.25rem;
    font-size: 0.9rem;
}

.attached-supplies {
    margin-top: 1.35rem;
    padding: 0.65rem 0.75rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #fafbfc;
    max-width: 100%;
    position: relative;
    z-index: 0;
    clear: both;
}

.attached-supplies h3 {
    margin: 0 0 0.5rem;
    font-size: 1.05rem;
}

.attached-supplies-scroll {
    max-width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.attached-supplies-table {
    width: 100%;
    min-width: 520px;
    border-collapse: collapse;
    font-size: 0.92rem;
}

.attached-supplies-table th,
.attached-supplies-table td {
    border: 1px solid #e2e8f0;
    padding: 0.4rem 0.5rem;
    text-align: left;
    vertical-align: top;
}

.attached-supplies-table th {
    background: #edf2f7;
    font-weight: 600;
}

.attached-supplies-empty {
    margin-top: 0.75rem;
    font-size: 0.95rem;
}

.supply-link-box {
    margin-top: 0.5rem;
    padding: 0.45rem 0.55rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    max-width: 780px;
}

.supply-link-box h4 {
    margin: 0 0 0.3rem;
    font-size: 0.95rem;
}

.supply-link-row {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) 120px auto;
    gap: 0.35rem;
    align-items: center;
}

.supply-link-row :deep(.searchable-select__trigger) {
    border: 2px solid #4c7cf3;
    background: #eef4ff;
    font-weight: 600;
}

.supply-link-row :deep(.searchable-select--open .searchable-select__trigger),
.supply-link-row :deep(.searchable-select__trigger:focus) {
    outline: none;
    border-color: #2f5bd1;
    box-shadow: 0 0 0 2px rgba(76, 124, 243, 0.2);
}

.supply-link-row input[type="number"] {
    padding: 0.35rem 0.45rem;
}

.selected-supplies {
    margin-top: 0.55rem;
}

.selected-supplies h5 {
    margin: 0 0 0.35rem;
}

.selected-supplies ul {
    margin: 0 0 0.45rem;
    padding-left: 1rem;
}

.selected-supply-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
    margin: 0.2rem 0;
}

</style>
