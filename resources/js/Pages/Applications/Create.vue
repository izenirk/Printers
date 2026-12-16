<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { optionsFromIdName } from '@/lib/selectOptions.js';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { r } from '@/routes';

const props = defineProps({
    devices: Array,
    users: Array,
});

const deviceOptions = computed(() => optionsFromIdName(props.devices, 'label'));
const userOptions = computed(() => optionsFromIdName(props.users, 'full_name'));

const form = useForm({
    name: '',
    description: '',
    work_type: '',
    date: new Date().toISOString().slice(0, 10),
    id_devices: '',
    id_users: '',
});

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
                    <label>Название *</label>
                    <input v-model="form.name" type="text" required maxlength="50" />
                </div>
                <div class="form-group">
                    <label>Описание *</label>
                    <input v-model="form.description" type="text" required maxlength="255" />
                </div>
                <div class="form-group">
                    <label>Тип выполняемых работ</label>
                    <input v-model="form.work_type" type="text" maxlength="100" />
                </div>
                <div class="form-group">
                    <label>Дата *</label>
                    <input v-model="form.date" type="date" required />
                </div>
                <div class="form-group">
                    <label>Устройство *</label>
                    <SearchableSelect
                        v-model="form.id_devices"
                        :options="deviceOptions"
                        :allow-empty="false"
                        search-placeholder="Устройство…"
                        :invalid="!!form.errors.id_devices"
                    />
                </div>
                <div class="form-group">
                    <label>Назначить на *</label>
                    <SearchableSelect
                        v-model="form.id_users"
                        :options="userOptions"
                        :allow-empty="false"
                        search-placeholder="Сотрудник…"
                        :invalid="!!form.errors.id_users"
                    />
                </div>
                <button type="submit" class="btn btn-primary" :disabled="form.processing">Создать заявку</button>
                <Link :href="r.applications.index" class="btn btn-secondary">Отмена</Link>
            </form>
        </div>
    </AppLayout>
</template>
