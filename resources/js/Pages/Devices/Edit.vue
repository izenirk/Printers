<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { clientToastError } from '@/lib/clientToast';
import { formatDateDMY } from '@/lib/formatDate';
import {
    DEVICE_STATUS_TRANSFER_OPTIONS,
    DEVICE_STATUS_WORK_OPTIONS,
    optionsFromIdName,
    optionsFromModels,
} from '@/lib/selectOptions.js';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { r } from '@/routes';

const props = defineProps({
    device: Object,
    cabinets: Array,
    models: Array,
    history: Object,
    historyFilters: Object,
});

const cabinetOptions = computed(() => optionsFromIdName(props.cabinets));
const modelOptions = computed(() => optionsFromModels(props.models));

const form = useForm({
    inv: props.device.inv,
    serial_number: props.device.serial_number,
    ip: props.device.ip ?? '',
    login: props.device.login ?? '',
    password: props.device.password ?? '',
    mac_address: props.device.mac_address ?? '',
    status_transfer: props.device.status_transfer,
    status_work: props.device.status_work,
    id_cabinet: props.device.id_cabinet ?? '',
    id_model: props.device.id_model ?? '',
});
const showPassword = ref(false);
const expandedHistoryPasswords = ref({});

const historyFilterForm = useForm({
    history_date_from: props.historyFilters?.history_date_from ?? '',
    history_date_to: props.historyFilters?.history_date_to ?? '',
});

const ipError = computed(() => {
    const value = String(form.ip ?? '').trim();
    if (!value) return '';
    const parts = value.split('.');
    if (parts.length !== 4) return 'IP должен быть в формате IPv4 (например, 10.100.2.175).';
    const ok = parts.every((p) => /^\d{1,3}$/.test(p) && Number(p) >= 0 && Number(p) <= 255);
    return ok ? '' : 'IP должен быть в формате IPv4 (например, 10.100.2.175).';
});

const macError = computed(() => {
    const value = String(form.mac_address ?? '').trim();
    if (!value) return '';
    return /^([0-9A-F]{2}:){5}[0-9A-F]{2}$/.test(value)
        ? ''
        : 'MAC должен быть в формате AA:BB:CC:DD:EE:FF.';
});

function fieldError(message) {
    const v = message;
    if (v == null || v === '') return '';
    return Array.isArray(v) ? v.filter(Boolean).join(' ') : String(v);
}

function normalizeIp(value) {
    const cleaned = String(value ?? '')
        .replace(/[^\d.]/g, '')
        .replace(/\.{2,}/g, '.')
        .replace(/^\./, '');
    const parts = cleaned.split('.').slice(0, 4).map((p) => p.slice(0, 3));
    return parts.join('.');
}

function formatMac(value) {
    const hex = String(value ?? '').toUpperCase().replace(/[^0-9A-F]/g, '').slice(0, 12);
    return hex.match(/.{1,2}/g)?.join(':') ?? '';
}

function onIpInput(event) {
    const next = normalizeIp(event?.target?.value ?? form.ip);
    form.ip = next;
    form.clearErrors('ip');
}

function onMacInput(event) {
    const next = formatMac(event?.target?.value ?? form.mac_address);
    form.mac_address = next;
    form.clearErrors('mac_address');
}

function resolveDeviceId() {
    return props.device?.id ?? null;
}

function submit() {
    const deviceId = resolveDeviceId();
    if (!deviceId) {
        clientToastError('Не удалось определить ID устройства для сохранения.');
        return;
    }
    form.clearErrors('ip', 'mac_address');
    if (ipError.value) {
        form.setError('ip', ipError.value);
        return;
    }
    if (macError.value) {
        form.setError('mac_address', macError.value);
        return;
    }
    form
        .transform((d) => ({
            ...d,
            id_cabinet: d.id_cabinet || null,
            id_model: d.id_model || null,
        }))
        .put(r.devices.update(deviceId));
}

function applyHistoryFilter() {
    const deviceId = resolveDeviceId();
    if (!deviceId) return;
    router.get(r.devices.edit(deviceId), {
        history_date_from: historyFilterForm.history_date_from || undefined,
        history_date_to: historyFilterForm.history_date_to || undefined,
    }, { preserveScroll: true, replace: true });
}

function passwordChangeKey(rowId, idx) {
    return `${rowId}-${idx}`;
}

function isPasswordChangeExpanded(rowId, idx) {
    return !!expandedHistoryPasswords.value[passwordChangeKey(rowId, idx)];
}

function togglePasswordChange(rowId, idx) {
    const key = passwordChangeKey(rowId, idx);
    expandedHistoryPasswords.value[key] = !expandedHistoryPasswords.value[key];
}
</script>

<template>
    <AppLayout title="Редактировать устройство">
        <div class="device-edit-grid">
            <div class="card">
                <h2>Редактировать устройство</h2>
                <p v-if="fieldError(form.errors._message)" class="alert alert-error">{{ fieldError(form.errors._message) }}</p>
                <form @submit.prevent="submit">
                    <div class="settings-block">
                        <h3 class="settings-title">Сетевые настройки</h3>
                        <div class="form-group">
                            <label>IP</label>
                            <input
                                v-model="form.ip"
                                type="text"
                                name="ip"
                                maxlength="15"
                                placeholder="например: 10.100.2.175"
                                :class="{ 'has-field-error': !!(fieldError(form.errors.ip) || ipError) }"
                                @input="onIpInput"
                            />
                            <p
                                v-if="fieldError(form.errors.ip) || ipError"
                                class="form-field-error"
                                role="alert"
                            >
                                {{ fieldError(form.errors.ip) || ipError }}
                            </p>
                        </div>
                        <div class="form-group">
                            <label>Логин</label>
                            <input v-model="form.login" type="text" name="login" maxlength="20" />
                        </div>
                        <div class="form-group">
                            <label>Пароль</label>
                            <div class="password-field">
                                <input
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    name="password"
                                    maxlength="50"
                                    autocomplete="new-password"
                                />
                                <button type="button" class="btn btn-secondary" @click="showPassword = !showPassword">
                                    {{ showPassword ? 'Скрыть' : 'Показать' }}
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>MAC</label>
                            <input
                                v-model="form.mac_address"
                                type="text"
                                name="mac_address"
                                maxlength="17"
                                placeholder="AA:BB:CC:DD:EE:FF"
                                :class="{ 'has-field-error': !!(fieldError(form.errors.mac_address) || macError) }"
                                @input="onMacInput"
                            />
                            <p
                                v-if="fieldError(form.errors.mac_address) || macError"
                                class="form-field-error"
                                role="alert"
                            >
                                {{ fieldError(form.errors.mac_address) || macError }}
                            </p>
                        </div>
                    </div>
                    <div class="settings-block">
                        <h3 class="settings-title">Инвентаризационные настройки</h3>
                        <div class="form-group">
                            <label>Инв. номер *</label>
                            <input
                                v-model="form.inv"
                                type="text"
                                name="inv"
                                required
                                maxlength="20"
                                autocomplete="off"
                                :class="{ 'has-field-error': !!fieldError(form.errors.inv) }"
                                @input="form.clearErrors('inv')"
                            />
                            <p v-if="fieldError(form.errors.inv)" class="form-field-error" role="alert">
                                {{ fieldError(form.errors.inv) }}
                            </p>
                        </div>
                        <div class="form-group">
                            <label>Серийный номер *</label>
                            <input
                                v-model="form.serial_number"
                                type="text"
                                name="serial_number"
                                required
                                maxlength="20"
                                :class="{ 'has-field-error': !!fieldError(form.errors.serial_number) }"
                                @input="form.clearErrors('serial_number')"
                            />
                            <p v-if="fieldError(form.errors.serial_number)" class="form-field-error" role="alert">
                                {{ fieldError(form.errors.serial_number) }}
                            </p>
                        </div>
                        <div class="form-group">
                            <label>Кабинет</label>
                            <SearchableSelect
                                v-model="form.id_cabinet"
                                :options="cabinetOptions"
                                search-placeholder="Кабинет…"
                            />
                        </div>
                        <div class="form-group">
                            <label>Модель</label>
                            <SearchableSelect
                                v-model="form.id_model"
                                :options="modelOptions"
                                search-placeholder="Модель…"
                            />
                        </div>
                    </div>
                    <div class="settings-block">
                        <h3 class="settings-title">Настройки статусов</h3>
                        <div class="form-group">
                            <label>Статус перемещения *</label>
                            <SearchableSelect
                                v-model="form.status_transfer"
                                :options="DEVICE_STATUS_TRANSFER_OPTIONS"
                                :allow-empty="false"
                                :searchable="false"
                            />
                        </div>
                        <div class="form-group">
                            <label>Статус работы *</label>
                            <SearchableSelect
                                v-model="form.status_work"
                                :options="DEVICE_STATUS_WORK_OPTIONS"
                                :allow-empty="false"
                                :searchable="false"
                            />
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" :disabled="form.processing">Сохранить</button>
                    <Link :href="r.devices.index" class="btn btn-secondary">Отмена</Link>
                </form>
            </div>

            <div class="card">
                <h2>История изменений</h2>
                <form class="filters" @submit.prevent="applyHistoryFilter">
                    <div class="form-group">
                        <label>Дата с</label>
                        <DateInput v-model="historyFilterForm.history_date_from" />
                    </div>
                    <div class="form-group">
                        <label>Дата по</label>
                        <DateInput v-model="historyFilterForm.history_date_to" />
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <Link :href="r.devices.edit(props.device.id)" class="btn btn-secondary">Сбросить</Link>
                    </div>
                </form>

                <table>
                    <thead>
                        <tr>
                            <th>Дата и время</th>
                            <th>Что изменено</th>
                            <th>Кто выполнил</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in history.data" :key="row.id">
                            <td>{{ formatDateDMY(row.created_at) }}</td>
                            <td>
                                <ul v-if="row.changes?.length" class="history-changes">
                                    <li v-for="(change, idx) in row.changes" :key="`${row.id}-${idx}`">
                                        <template v-if="change.field === 'Пароль'">
                                            <strong>{{ change.field }}:</strong>
                                            <button
                                                type="button"
                                                class="history-password-toggle"
                                                @click="togglePasswordChange(row.id, idx)"
                                            >
                                                {{
                                                    isPasswordChangeExpanded(row.id, idx)
                                                        ? `${change.old} -> ${change.new}`
                                                        : '**** -> ****'
                                                }}
                                            </button>
                                        </template>
                                        <template v-else>
                                            <strong>{{ change.field }}:</strong> {{ change.old }} -> {{ change.new }}
                                        </template>
                                    </li>
                                </ul>
                                <span v-else>Детализация изменений недоступна.</span>
                            </td>
                            <td>{{ row.causer }}</td>
                        </tr>
                        <tr v-if="!history.data.length">
                            <td colspan="3">Изменений пока нет.</td>
                        </tr>
                    </tbody>
                </table>
                <PaginationBar
                    :paginator="history"
                    page-param="history_page"
                    per-page-param="history_per_page"
                />
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.device-edit-grid {
    display: grid;
    gap: 1rem;
    grid-template-columns: minmax(0, 1fr) minmax(360px, 0.9fr);
}

.history-changes {
    margin: 0;
    padding-left: 1.1rem;
}

.settings-block {
    margin-bottom: 1rem;
    padding: 0.75rem;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
}

.settings-title {
    margin: 0 0 0.5rem;
    font-size: 1rem;
}

.password-field {
    display: flex;
    gap: 0.5rem;
    align-items: center;
}

.history-password-toggle {
    border: none;
    background: transparent;
    color: #2b6cb0;
    text-decoration: underline;
    cursor: pointer;
    padding: 0;
    font: inherit;
}

@media (max-width: 1200px) {
    .device-edit-grid {
        grid-template-columns: 1fr;
    }
}
</style>
