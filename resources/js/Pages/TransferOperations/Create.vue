<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { optionsFromOperationsMap, optionsFromSupplies } from '@/lib/selectOptions.js';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { r } from '@/routes';

const props = defineProps({
    supplies: Array,
    operations: Object,
});

const supplyOptions = computed(() => optionsFromSupplies(props.supplies));
const operationOptions = computed(() => optionsFromOperationsMap(props.operations));

const form = useForm({
    id_supply: '',
    quantity: 1,
    operation: 'keeping',
    document: null,
});

function submit() {
    form.post(r.transferOperations.store, { forceFormData: true });
}
</script>

<template>
    <AppLayout title="Добавить операцию">
        <div class="card">
            <h2>Добавить операцию над расходным материалом</h2>
            <p style="margin: 0 0 1rem; color: #4a5568; font-size: 0.95rem">
                Обычно операции проводятся на странице
                <Link :href="r.supplies.index">«Расходные материалы»</Link>
                — нажмите на число в колонке остатков или откройте «Журнал операций».
            </p>
            <form @submit.prevent="submit">
                <div class="form-group">
                    <label>Расходный материал *</label>
                    <SearchableSelect
                        v-model="form.id_supply"
                        :options="supplyOptions"
                        :allow-empty="!supplies.length"
                        :disabled="!supplies.length"
                        empty-label="Нет расходных материалов"
                        search-placeholder="Расходный материал…"
                        :invalid="!!form.errors.id_supply"
                    />
                    <p v-if="!supplies.length" style="margin-top: 0.5rem; color: #718096">
                        Добавьте расходные материалы в разделе
                        <Link :href="r.supplies.index">Расходные материалы</Link>.
                    </p>
                </div>
                <div class="form-group">
                    <label>Количество *</label>
                    <input v-model.number="form.quantity" type="number" min="1" required />
                </div>
                <div class="form-group">
                    <label>Операция *</label>
                    <SearchableSelect
                        v-model="form.operation"
                        :options="operationOptions"
                        :allow-empty="false"
                        :searchable="false"
                        :invalid="!!form.errors.operation"
                    />
                </div>
                <div class="form-group">
                    <label>Связанный документ</label>
                    <input
                        type="file"
                        accept=".pdf,.csv,.xlsx,.xls,application/pdf,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                        @input="form.document = $event.target.files[0]"
                    />
                    <p v-if="form.errors.document" class="alert alert-error">{{ form.errors.document }}</p>
                    <p v-else style="margin-top: 0.35rem; color: #718096; font-size: 0.9rem">
                        Допустимые форматы: PDF, CSV, Excel (.xlsx, .xls). Максимальный размер — 10 МБ.
                    </p>
                </div>
                <button type="submit" class="btn btn-primary" :disabled="form.processing">Сохранить</button>
                <Link :href="r.transferOperations.index" class="btn btn-secondary">Отмена</Link>
            </form>
        </div>
    </AppLayout>
</template>
