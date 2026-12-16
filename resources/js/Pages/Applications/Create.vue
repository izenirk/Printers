<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DateInput from '@/components/DateInput.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import {optionsFromIdName, optionsFromStrings} from '@/lib/selectOptions.js';
import {Link, useForm, usePage} from '@inertiajs/vue3';
import {computed, watch} from 'vue';
import {r} from '@/routes';

const props = defineProps({
    cabinets: Array,
    devices: Array,
    users: Array,
    workTypes: Array,
});

const page = usePage();
const currentUser = computed(() => page.props.auth?.user);

const cabinetOptions = computed(() => optionsFromIdName(props.cabinets));
const userOptions = computed(() => optionsFromIdName(props.users, 'full_name'));
const workTypeOptions = computed(() => optionsFromStrings(props.workTypes));

const form = useForm({
    work_type: props.workTypes?.[0] ?? '',
    initiator_name: currentUser.value?.full_name ?? '',
    date: new Date().toISOString().slice(0, 10),
    id_cabinet: '',
    id_devices: '',
    id_users: '',
    description: '',
    file: null,
});

const filteredDevices = computed(() => {
    const list = props.devices ?? [];
    if (!form.id_cabinet) return list;
    return list.filter((d) => String(d.id_cabinet ?? '') === String(form.id_cabinet));
});
const deviceOptions = computed(() => optionsFromIdName(filteredDevices.value, 'label'));

watch(
    () => form.id_cabinet,
    () => {
        if (!form.id_devices) return;
        const exists = filteredDevices.value.some((d) => String(d.id) === String(form.id_devices));
        if (!exists) {
            form.id_devices = '';
        }
    },
);

function submit() {
    form.post(r.applications.store);
}
</script>

<template>
    <AppLayout title="Создать заявку">
        <div class="card">
            <h2>Создать заявку</h2>
            <form @submit.prevent="submit">
                <div class="form-group">
                    <label>Тип работ *</label>
                    <SearchableSelect
                        v-model="form.work_type"
                        :options="workTypeOptions"
                        :allow-empty="false"
                        search-placeholder="Тип работ…"
                        :invalid="!!form.errors.work_type"
                    />
                    <p v-if="form.errors.work_type" class="form-field-error">{{ form.errors.work_type }}</p>
                </div>

                <div class="form-group">
                    <label>От кого (инициатор) *</label>
                    <input
                        v-model="form.initiator_name"
                        type="text"
                        required
                        maxlength="255"
                        placeholder="ФИО инициатора"
                        :class="{ 'has-field-error': !!form.errors.initiator_name }"
                    />
                    <p v-if="form.errors.initiator_name" class="form-field-error">{{ form.errors.initiator_name }}</p>
                </div>

                <div class="form-group">
                    <label>Дата *</label>
                    <DateInput v-model="form.date" required/>
                    <p v-if="form.errors.date" class="form-field-error">{{ form.errors.date }}</p>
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
                    <label>Устройство</label>
                    <SearchableSelect
                        v-model="form.id_devices"
                        :options="deviceOptions"
                        search-placeholder="Устройство…"
                        :invalid="!!form.errors.id_devices"
                    />
                    <p v-if="form.errors.id_devices" class="form-field-error">{{ form.errors.id_devices }}</p>
                </div>

                <div class="form-group">
                    <label>Исполнитель (необязательно — при выборе заявка сразу перейдёт «В работу»)</label>
                    <SearchableSelect
                        v-model="form.id_users"
                        :options="userOptions"
                        search-placeholder="Сотрудник…"
                    />
                </div>

                <div class="form-group">
                    <label>Описание *</label>
                    <textarea
                        v-model="form.description"
                        rows="4"
                        required
                        maxlength="2000"
                        :class="{ 'has-field-error': !!form.errors.description }"
                    />
                    <p v-if="form.errors.description" class="form-field-error">{{ form.errors.description }}</p>
                </div>

                <div class="form-group">
                    <label>Файл заявки</label>
                    <input
                        type="file"
                        accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.jpg,.jpeg,.png"
                        @change="form.file = $event.target.files?.[0] ?? null"
                    />
                    <p v-if="form.errors.file" class="form-field-error">{{ form.errors.file }}</p>
                    <p v-else style="margin-top: 0.35rem; color: #718096; font-size: 0.875rem">
                        Форматы: PDF, Word, Excel, CSV, JPG, PNG. До 10 МБ.
                    </p>
                </div>

                <button type="submit" class="btn btn-primary" :disabled="form.processing">Создать заявку</button>
                <Link :href="r.applications.index" class="btn btn-secondary" style="margin-left: 0.5rem">Отмена</Link>
            </form>
        </div>
    </AppLayout>
</template>
