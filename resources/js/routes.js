/** Пути совпадают с routes/web.php. */

export const r = {
    home: '/',
    dashboard: '/dashboard',
    dashboardScript: (name) => `/dashboard/scripts/${encodeURIComponent(name)}`,
    devices: {
        index: '/devices',
        compatibleSupplies: (id) => `/devices/${id}/compatible-supplies`,
        report: '/devices/report',
        create: '/devices/create',
        store: '/devices',
        edit: (id) => `/devices/${id}/edit`,
        update: (id) => `/devices/${id}`,
        archive: (id) => `/devices/${id}/archive`,
        archiveBulk: '/devices/archive-bulk',
        restore: (id) => `/devices/${id}/restore`,
        restorePreview: '/devices/restore-preview',
        restoreBulk: '/devices/restore-bulk',
        destroy: (id) => `/devices/${id}`,
        destroyPost: (id) => `/devices/${id}/delete`,
        deleteBulk: '/devices/archive-delete-bulk',
    },
    supplies: {
        index: '/supplies',
        report: '/supplies/report',
        store: '/supplies',
        update: (id) => `/supplies/${id}`,
        archive: (id) => `/supplies/${id}/archive`,
        restore: (id) => `/supplies/${id}/restore`,
        restoreBulk: '/supplies/restore-bulk',
        destroy: (id) => `/supplies/${id}`,
        destroyPost: (id) => `/supplies/${id}/delete`,
        deleteBulk: '/supplies/archive-delete-bulk',
    },
    applications: {
        index: '/applications',
        create: '/applications/create',
        store: '/applications',
        show: (id) => `/applications/${id}`,
        update: (id) => `/applications/${id}`,
        file: (id) => `/applications/${id}/file`,
    },
    monitoring: {
        index: '/monitoring',
        discover: '/monitoring/discover',
        toner: '/monitoring/toner',
        tonerCachedBulk: '/monitoring/toner-cached-bulk',
    },
    users: {
        index: '/users',
        store: '/users',
        updateRole: (id) => `/users/${id}/role`,
    },
    reports: {
        index: '/reports',
        completedApplications: '/reports/completed-applications',
    },
    analytics: {
        index: '/analytics',
        supplies: '/analytics/supplies',
        suppliesExport: '/analytics/supplies/export',
        toner: '/analytics/toner',
        tonerExport: '/analytics/toner/export',
        charts: '/analytics/charts',
        metrics: '/analytics/metrics',
        availability: '/analytics/availability',
        employees: '/analytics/employees',
        applications: '/analytics/applications',
        applicationsExport: '/analytics/applications/export',
        collectToner: '/analytics/collect-toner',
    },
    archive: { index: '/archive' },
    archived: { index: '/archived' },
    handbooks: {
        index: '/handbooks',
        /** Сохраняй tab, пагинацию и фильтры через query. Пустые значения не попадают в строку. */
        url(query = {}) {
            const q = new URLSearchParams();
            Object.entries(query).forEach(([k, v]) => {
                if (v === undefined || v === null || v === '') return;
                q.set(k, String(v));
            });
            const s = q.toString();
            return s ? `/handbooks?${s}` : '/handbooks';
        },
    },
    cabinets: {
        index: '/cabinets',
        create: '/cabinets/create',
        store: '/cabinets',
        edit: (id) => `/cabinets/${id}/edit`,
        update: (id) => `/cabinets/${id}`,
        destroy: (id) => `/cabinets/${id}`,
        destroyPost: (id) => `/cabinets/${id}/delete`,
    },
    makers: {
        index: '/makers',
        create: '/makers/create',
        store: '/makers',
        edit: (id) => `/makers/${id}/edit`,
        update: (id) => `/makers/${id}`,
        destroy: (id) => `/makers/${id}`,
        destroyPost: (id) => `/makers/${id}/delete`,
    },
    hardwareModels: {
        index: '/hardware-models',
        create: '/hardware-models/create',
        store: '/hardware-models',
        edit: (id) => `/hardware-models/${id}/edit`,
        update: (id) => `/hardware-models/${id}`,
        destroy: (id) => `/hardware-models/${id}`,
        destroyPost: (id) => `/hardware-models/${id}/delete`,
    },
    types: {
        index: '/types',
        create: '/types/create',
        store: '/types',
        edit: (id) => `/types/${id}/edit`,
        update: (id) => `/types/${id}`,
        destroy: (id) => `/types/${id}`,
        destroyPost: (id) => `/types/${id}/delete`,
    },
    transferOperations: {
        index: '/transfer-operations',
        create: '/transfer-operations/create',
        store: '/transfer-operations',
        document: (id) => `/transfer-operations/${id}/document`,
        destroy: (id) => `/transfer-operations/${id}`,
        destroyPost: (id) => `/transfer-operations/${id}/delete`,
    },
    logout: '/logout',
};

export function navItemsForUser(user) {
    const items = [
        { label: 'Главная', href: r.dashboard },
        { label: 'Устройства', href: r.devices.index },
        { label: 'Расходные материалы', href: r.supplies.index },
        { label: 'Заявки', href: r.applications.index },
        { label: 'Мониторинг', href: r.monitoring.index },
        { label: 'Аналитика', href: r.analytics.index },
        { label: 'Журнал изменений', href: r.archive.index },
    ];
    if (user?.isSenior) {
        items.push(
            { label: 'Пользователи', href: r.users.index },
            { label: 'Архив', href: r.archived.index },
            { label: 'Справочники', href: r.handbooks.index },
        );
    }
    return items;
}
