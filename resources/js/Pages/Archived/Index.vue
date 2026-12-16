<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import { clientToastError } from '@/lib/clientToast';
import { formatDateDMY } from '@/lib/formatDate';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import { r } from '@/routes';

const props = defineProps({
    devices: Object,
    supplies: Object,
});

const page = usePage();
const isSenior = computed(() => page.props.auth?.user?.isSenior);

const tab = ref(new URLSearchParams(page.url.split('?')[1] || '').get('tab') === 'supplies' ? 'supplies' : 'devices');

const devSelected = ref([]);
const supSelected = ref([]);
const devCheckAll = ref(false);
const supCheckAll = ref(false);

/** @type {import('vue').Ref<null | { type: string, id?: number, label?: string, count?: number }>} */
const deleteConfirm = ref(null);

/** @type {import('vue').Ref<null | { deviceIds: number[], devices: Array<{ id: number, inv: string, serial_number: string, ip: string, model_name?: string, conflicts: Record<string, string> }> }>} */
const restoreModal = ref(null);
const restorePreviewLoading = ref(false);
const restoreSubmitting = ref(false);
/** @type {import('vue').Ref<Record<string, string>>} */
const restoreErrors = ref({});

const deleteModalOpen = computed(() => deleteConfirm.value !== null);
const restoreModalOpen = computed(() => restoreModal.value !== null);

const deleteModalTitle = computed(() => {
    const t = deleteConfirm.value?.type;
    if (t === 'device') return 'Удалить устройство из архива?';
    if (t === 'devices-bulk') return 'Удалить устройства из архива?';
    if (t === 'supply') return 'Удалить расходный материал из архива?';
    if (t === 'supplies-bulk') return 'Удалить расходные материалы из архива?';
    return '';
});

const deleteModalMessage = computed(() => {
    const c = deleteConfirm.value;
    if (!c) return '';
    if (c.type === 'device') {
        return `Запись «${c.label}» будет удалена безвозвратно.`;
    }
    if (c.type === 'devices-bulk') {
        return `Будет удалено записей: ${c.count}. Действие необратимо.`;
    }
    if (c.type === 'supply') {
        return `Запись «${c.label}» будет удалена безвозвратно.`;
    }
    if (c.type === 'supplies-bulk') {
        return `Будет удалено записей: ${c.count}. Действие необратимо.`;
    }
    return '';
});

function xsrfHeader() {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    if (!m) return {};
    return { 'X-XSRF-TOKEN': decodeURIComponent(m[1]) };
}

function restoreFieldError(deviceId, field) {
    return restoreErrors.value[`overrides.${deviceId}.${field}`] || '';
}

watch(devCheckAll, (v) => {
    devSelected.value = v ? props.devices.data.map((d) => d.id) : [];
});
watch(supCheckAll, (v) => {
    supSelected.value = v ? props.supplies.data.map((s) => s.id) : [];
});

function setTab(t) {
    tab.value = t;
    router.get(
        r.archived.index,
        { tab: t },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function normalizeDeviceIds(deviceIds) {
    return [...new Set(deviceIds.map((id) => Number(id)).filter((id) => Number.isInteger(id) && id > 0))];
}

async function beginRestore(deviceIds) {
    const ids = normalizeDeviceIds(deviceIds);
    if (!ids.length) {
        clientToastError('Отметьте хотя бы одно устройство.');
        return;
    }

    restorePreviewLoading.value = true;
    try {
        const { data } = await axios.post(
            r.devices.restorePreview,
            { device_ids: ids },
            { headers: { Accept: 'application/json', ...xsrfHeader() } },
        );

        if (!data.has_conflicts) {
            const label = ids.length === 1 ? 'устройство' : `устройства (${ids.length} шт.)`;
            if (!confirm(`Восстановить выбранные ${label}?`)) {
                return;
            }
            submitRestore(ids, {});
            return;
        }

        restoreErrors.value = {};
        restoreModal.value = {
            deviceIds: ids,
            devices: (data.devices || [])
                .filter((d) => d.has_conflicts)
                .map((d) => ({
                    id: d.id,
                    inv: d.inv ?? '',
                    serial_number: d.serial_number ?? '',
                    ip: d.ip ?? '',
                    model_name: d.model_name,
                    conflicts: d.conflicts ?? {},
                })),
        };
    } catch (e) {
        const msg = e?.response?.data?.message || 'Не удалось проверить устройства перед восстановлением.';
        clientToastError(msg);
    } finally {
        restorePreviewLoading.value = false;
    }
}

function submitRestore(deviceIds, overrides) {
    restoreSubmitting.value = true;
    router.post(
        r.devices.restoreBulk,
        { device_ids: deviceIds, overrides },
        {
            onError: (errors) => {
                restoreErrors.value = errors;
                restoreSubmitting.value = false;
            },
            onSuccess: () => {
                restoreModal.value = null;
                restoreErrors.value = {};
                restoreSubmitting.value = false;
                devSelected.value = [];
                devCheckAll.value = false;
            },
        },
    );
}

function closeRestoreModal() {
    if (restoreSubmitting.value) return;
    restoreModal.value = null;
    restoreErrors.value = {};
}

function confirmRestoreWithOverrides() {
    if (!restoreModal.value) return;

    const overrides = {};
    for (const d of restoreModal.value.devices) {
        overrides[d.id] = {
            inv: d.inv,
            serial_number: d.serial_number,
            ip: d.ip,
        };
    }

    submitRestore(restoreModal.value.deviceIds, overrides);
}

function restoreDevices() {
    beginRestore(devSelected.value);
}

function restoreSupplies() {
    if (!supSelected.value.length) {
        clientToastError('Отметьте хотя бы одну позицию.');
        return;
    }
    if (!confirm(`Восстановить выбранные расходные материалы (${supSelected.value.length} шт.)?`)) return;
    router.post(r.supplies.restoreBulk, { supply_ids: supSelected.value });
}

function closeDeleteModal() {
    deleteConfirm.value = null;
}

function requestDeleteDevices() {
    if (!devSelected.value.length) {
        clientToastError('Отметьте хотя бы одно устройство.');
        return;
    }
    deleteConfirm.value = { type: 'devices-bulk', count: devSelected.value.length };
}

function requestDeleteSupplies() {
    if (!supSelected.value.length) {
        clientToastError('Отметьте хотя бы одну позицию.');
        return;
    }
    deleteConfirm.value = { type: 'supplies-bulk', count: supSelected.value.length };
}

function requestDeleteDevice(d) {
    const deviceId = Number(d?.id);
    if (!Number.isInteger(deviceId) || deviceId < 1) {
        clientToastError('Некорректный идентификатор устройства.');
        return;
    }
    const label = d.inv ? String(d.inv) : `#${deviceId}`;
    deleteConfirm.value = { type: 'device', id: deviceId, label };
}

function requestDeleteSupply(s) {
    const supplyId = Number(s?.id);
    if (!Number.isInteger(supplyId) || supplyId < 1) {
        clientToastError('Некорректный идентификатор расходного материала.');
        return;
    }
    const label = s.name ? String(s.name) : `#${supplyId}`;
    deleteConfirm.value = { type: 'supply', id: supplyId, label };
}

function confirmDelete() {
    const c = deleteConfirm.value;
    if (!c) return;

    if (c.type === 'device' && c.id) {
        router.post(r.devices.destroyPost(c.id));
    } else if (c.type === 'devices-bulk') {
        router.post(r.devices.deleteBulk, { device_ids: devSelected.value });
    } else if (c.type === 'supply' && c.id) {
        router.post(r.supplies.destroyPost(c.id));
    } else if (c.type === 'supplies-bulk') {
        router.post(r.supplies.deleteBulk, { supply_ids: supSelected.value });
    }

    closeDeleteModal();
}
</script>

<template>
    <AppLayout title="Архив">
        <div class="card">
            <h2>Архив</h2>
            <p style="color: #718096">Устройства и расходные материалы, перенесённые в архив.</p>
            <div class="tabs" role="tablist">
                <button type="button" class="tab-btn" :class="{ active: tab === 'devices' }" @click="setTab('devices')">Устройства</button>
                <button type="button" class="tab-btn" :class="{ active: tab === 'supplies' }" @click="setTab('supplies')">Расходные материалы</button>
            </div>
            <div v-show="tab === 'devices'" class="tab-panel">
                <div class="archived-panel-heading">
                    <h3>Устройства в архиве</h3>
                    <template v-if="isSenior">
                        <button
                            type="button"
                            class="btn btn-primary"
                            :disabled="restorePreviewLoading"
                            @click="restoreDevices"
                        >
                            {{ restorePreviewLoading ? 'Проверка…' : 'Восстановить выделенное' }}
                        </button>
                        <button type="button" class="btn btn-danger" @click="requestDeleteDevices">Удалить выделенное</button>
                    </template>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th v-if="isSenior" style="width: 2.5rem">
                                <label class="archived-check-all-label">
                                    <input v-model="devCheckAll" type="checkbox" autocomplete="off" /> Все
                                </label>
                            </th>
                            <th>Инв. №</th>
                            <th>Серийный</th>
                            <th>IP</th>
                            <th>Модель</th>
                            <th>Кабинет</th>
                            <th>В архиве с</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="d in devices.data" :key="d.id">
                            <td v-if="isSenior">
                                <input v-model="devSelected" type="checkbox" :value="d.id" autocomplete="off" />
                            </td>
                            <td>{{ d.inv }}</td>
                            <td>{{ d.serial_number }}</td>
                            <td>{{ d.ip || '—' }}</td>
                            <td>{{ d.model_name ?? '—' }}</td>
                            <td>{{ d.cabinet_name ?? '—' }}</td>
                            <td>{{ formatDateDMY(d.archived_at) }}</td>
                            <td v-if="isSenior">
                                <button type="button" class="btn btn-danger" @click="requestDeleteDevice(d)">Удалить</button>
                                <button
                                    type="button"
                                    class="btn btn-primary"
                                    :disabled="restorePreviewLoading"
                                    @click="beginRestore([d.id])"
                                >
                                    Восстановить
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!devices.data.length">
                            <td :colspan="isSenior ? 8 : 6">Нет устройств в архиве.</td>
                        </tr>
                    </tbody>
                </table>
                <PaginationBar
                    :paginator="devices"
                    page-param="devices_page"
                    per-page-param="devices_per_page"
                />
            </div>
            <div v-show="tab === 'supplies'" class="tab-panel">
                <div class="archived-panel-heading">
                    <h3>Расходные материалы в архиве</h3>
                    <template v-if="isSenior">
                        <button type="button" class="btn btn-primary" @click="restoreSupplies">Восстановить выделенное</button>
                        <button type="button" class="btn btn-danger" @click="requestDeleteSupplies">Удалить выделенное</button>
                    </template>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th v-if="isSenior" style="width: 2.5rem">
                                <label class="archived-check-all-label">
                                    <input v-model="supCheckAll" type="checkbox" autocomplete="off" /> Все
                                </label>
                            </th>
                            <th>ID</th>
                            <th>Наименование</th>
                            <th>На складе</th>
                            <th>В архиве с</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in supplies.data" :key="s.id">
                            <td v-if="isSenior">
                                <input v-model="supSelected" type="checkbox" :value="s.id" autocomplete="off" />
                            </td>
                            <td>{{ s.id }}</td>
                            <td>{{ s.name }}</td>
                            <td>{{ s.quanity ?? 0 }}</td>
                            <td>{{ formatDateDMY(s.archived_at) }}</td>
                            <td v-if="isSenior">
                                <button type="button" class="btn btn-danger" @click="requestDeleteSupply(s)">Удалить</button>
                                <button type="button" class="btn btn-primary" @click="router.post(r.supplies.restore(s.id))">Восстановить</button>
                            </td>
                        </tr>
                        <tr v-if="!supplies.data.length">
                            <td :colspan="isSenior ? 6 : 5">Нет расходных материалов в архиве.</td>
                        </tr>
                    </tbody>
                </table>
                <PaginationBar
                    :paginator="supplies"
                    page-param="supplies_page"
                    per-page-param="supplies_per_page"
                />
            </div>
        </div>

        <ModalDialog
            :show="restoreModalOpen"
            title="Совпадение с активными устройствами"
            wide
            @close="closeRestoreModal"
        >
            <p class="restore-conflict-intro">
                Перед восстановлением укажите уникальные значения для полей, которые уже заняты в учёте.
            </p>
            <p v-if="restoreErrors.restore" class="alert alert-error">{{ restoreErrors.restore }}</p>
            <div v-for="d in restoreModal?.devices ?? []" :key="d.id" class="restore-conflict-device">
                <h4 class="restore-conflict-device-title">
                    Устройство #{{ d.id }}
                    <span v-if="d.model_name">— {{ d.model_name }}</span>
                </h4>
                <div class="form-group">
                    <label :for="`restore-inv-${d.id}`">Инв. №</label>
                    <input
                        :id="`restore-inv-${d.id}`"
                        v-model="d.inv"
                        type="text"
                        maxlength="20"
                        :class="{ 'has-field-error': !!(d.conflicts.inv || restoreFieldError(d.id, 'inv')) }"
                    />
                    <p v-if="d.conflicts.inv && !restoreFieldError(d.id, 'inv')" class="form-field-error" role="alert">
                        {{ d.conflicts.inv }}
                    </p>
                    <p v-if="restoreFieldError(d.id, 'inv')" class="form-field-error" role="alert">
                        {{ restoreFieldError(d.id, 'inv') }}
                    </p>
                </div>
                <div class="form-group">
                    <label :for="`restore-serial-${d.id}`">Серийный номер</label>
                    <input
                        :id="`restore-serial-${d.id}`"
                        v-model="d.serial_number"
                        type="text"
                        maxlength="20"
                        :class="{ 'has-field-error': !!(d.conflicts.serial_number || restoreFieldError(d.id, 'serial_number')) }"
                    />
                    <p
                        v-if="d.conflicts.serial_number && !restoreFieldError(d.id, 'serial_number')"
                        class="form-field-error"
                        role="alert"
                    >
                        {{ d.conflicts.serial_number }}
                    </p>
                    <p v-if="restoreFieldError(d.id, 'serial_number')" class="form-field-error" role="alert">
                        {{ restoreFieldError(d.id, 'serial_number') }}
                    </p>
                </div>
                <div class="form-group">
                    <label :for="`restore-ip-${d.id}`">IP-адрес</label>
                    <input
                        :id="`restore-ip-${d.id}`"
                        v-model="d.ip"
                        type="text"
                        maxlength="15"
                        placeholder="Не задан"
                        :class="{ 'has-field-error': !!(d.conflicts.ip || restoreFieldError(d.id, 'ip')) }"
                    />
                    <p v-if="d.conflicts.ip && !restoreFieldError(d.id, 'ip')" class="form-field-error" role="alert">
                        {{ d.conflicts.ip }}
                    </p>
                    <p v-if="restoreFieldError(d.id, 'ip')" class="form-field-error" role="alert">
                        {{ restoreFieldError(d.id, 'ip') }}
                    </p>
                </div>
            </div>
            <div class="modal-footer-btns">
                <button type="button" class="btn btn-primary" :disabled="restoreSubmitting" @click="confirmRestoreWithOverrides">
                    {{ restoreSubmitting ? 'Восстановление…' : 'Восстановить' }}
                </button>
                <button type="button" class="btn btn-secondary" :disabled="restoreSubmitting" @click="closeRestoreModal">
                    Отмена
                </button>
            </div>
        </ModalDialog>

        <ModalDialog :show="deleteModalOpen" :title="deleteModalTitle" @close="closeDeleteModal">
            <p>{{ deleteModalMessage }}</p>
            <div class="modal-footer-btns">
                <button type="button" class="btn btn-danger" @click="confirmDelete">Удалить</button>
                <button type="button" class="btn btn-secondary" @click="closeDeleteModal">Отмена</button>
            </div>
        </ModalDialog>
    </AppLayout>
</template>

<style scoped>
.restore-conflict-intro {
    margin: 0 0 1rem;
    color: #4a5568;
}

.restore-conflict-device {
    padding: 0.75rem 0;
    border-top: 1px solid #e2e8f0;
}

.restore-conflict-device:first-of-type {
    border-top: none;
    padding-top: 0;
}

.restore-conflict-device-title {
    margin: 0 0 0.75rem;
    font-size: 1rem;
}
</style>
