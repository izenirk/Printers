/**
 * Дата для отображения в интерфейсе: ДД.ММ.ГГГГ.
 * Поддерживает ISO от Laravel, поля YYYY-MM-DD и уже отформатированные строки.
 *
 * @param {string|Date|number|null|undefined} value
 * @returns {string}
 */
export function formatDateDMY(value) {
    if (value == null || value === '') {
        return '—';
    }
    const s = String(value).trim();
    if (/^\d{2}\.\d{2}\.\d{4}/.test(s)) {
        return s.slice(0, 10);
    }
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) {
        const [y, m, d] = s.split('-');
        return `${d}.${m}.${y}`;
    }
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) {
        return '—';
    }
    const dd = String(d.getDate()).padStart(2, '0');
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const yyyy = String(d.getFullYear());
    return `${dd}.${mm}.${yyyy}`;
}

/**
 * Дата/время мониторинга: сервер отдаёт «ДД.ММ.ГГГГ ЧЧ:ММ» — сохраняем как есть (formatDateDMY обрезал бы время).
 *
 * @param {string|Date|number|null|undefined} value
 * @returns {string}
 */
/** ISO YYYY-MM-DD → строка для поля ввода дд.мм.гггг */
export function isoToInputDate(value) {
    if (value == null || value === '') {
        return '';
    }
    const s = String(value).trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) {
        const [y, m, d] = s.split('-');
        return `${d}.${m}.${y}`;
    }
    if (/^\d{2}\.\d{2}\.\d{4}$/.test(s)) {
        return s;
    }
    return '';
}

/** дд.мм.гггг или дд/мм/гггг → ISO YYYY-MM-DD; пустая строка при ошибке */
export function inputDateToIso(value) {
    if (value == null || value === '') {
        return '';
    }
    const s = String(value).trim();
    const match = s.match(/^(\d{1,2})[./](\d{1,2})[./](\d{4})$/);
    if (!match) {
        return '';
    }
    const day = Number(match[1]);
    const month = Number(match[2]);
    const year = Number(match[3]);
    if (month < 1 || month > 12 || day < 1 || day > 31 || year < 1000) {
        return '';
    }
    const iso = `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    const check = new Date(`${iso}T12:00:00`);
    if (
        Number.isNaN(check.getTime()) ||
        check.getFullYear() !== year ||
        check.getMonth() + 1 !== month ||
        check.getDate() !== day
    ) {
        return '';
    }
    return iso;
}

export function formatMonitoringLastUpdatedAt(value) {
    if (value == null || value === '') {
        return '—';
    }
    const s = String(value).trim();
    if (s === '—' || s === '-') {
        return '—';
    }
    if (/^\d{2}\.\d{2}\.\d{4}(\s+\d{1,2}:\d{2})?/.test(s)) {
        return s;
    }
    return formatDateDMY(value);
}
