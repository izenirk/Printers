<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { useQueryFilters } from '@/composables/useQueryFilters';
import { clientToastError } from '@/lib/clientToast';
import { formatDateDMY } from '@/lib/formatDate';
import { optionsFromSupplies } from '@/lib/selectOptions.js';
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { r } from '@/routes';

const OP_LABELS = {
    keeping: 'Закупили',
    at_work: 'Выписан со склада',
    written_off: 'Списан',
    disposed_of: 'Утилизирован',
};

const FILTER_DEFAULTS = { supply: '' };

const props = defineProps({
    operations: Object,
    supplies: Array,
    filters: Object,
});

const { filters, apply } = useQueryFilters(props, FILTER_DEFAULTS);

const supplyOptions = computed(() => optionsFromSupplies(props.supplies));

function applyFilter() {
    apply(r.transferOperations.index);
}

function destroy(id) {
    if (!confirm('Удалить?')) return;
    const operationId = Number(id);
    if (!Number.isInteger(operationId) || operationId < 1) {
        clientToastError('Некорректный идентификатор операции.');
        return;
    }
    router.post(r.transferOperations.destroyPost(operationId));
}
</script>

<template>
    <AppLayout title="Операции">
        <div class="card">
            <h2>Операции над расходными материалами</h2>
            <form class="filters" @submit.prevent="applyFilter">
                <div class="form-group">
                    <label>Расходный материал</label>
                    <SearchableSelect
                        v-model="filters.supply"
                        :options="supplyOptions"
                        search-placeholder="Расходный материал…"
                    />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Применить</button>
                </div>
            </form>
            <p>
                <Link :href="`${r.supplies.index}?ops_journal=1`" class="btn btn-primary">К расходникам: таблица и журнал</Link>
            </p>
            <table>
                <thead>
                    <tr>
                        <th>Дата</th>
                        <th>Расходный материал</th>
                        <th>Заявка</th>
                        <th>Количество</th>
                        <th>Операция</th>
                        <th>Причина</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="op in operations.data" :key="op.id">
                        <td>{{ formatDateDMY(op.created_at) }}</td>
                        <td>{{ op.supply?.hardware_model?.name ?? '—' }} (#{{ op.id_supply }})</td>
                        <td>
                            <Link v-if="op.id_application" :href="r.applications.show(op.id_application)">
                                #{{ op.id_application }}
                            </Link>
                            <span v-else>—</span>
                        </td>
                        <td>{{ op.quantity }}</td>
                        <td>{{ OP_LABELS[op.operation] ?? op.operation }}</td>
                        <td class="cell-reason">
                            <div class="reason-actions">
                                <span v-if="op.write_off_reason" class="reason-text">{{ op.write_off_reason }}</span>
                                <span v-else-if="!op.document_url" class="text-muted">—</span>
                                <a
                                    v-if="op.document_url"
                                    :href="op.document_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-secondary btn-sm reason-action-btn"
                                    >{{ op.document_label || 'Документ' }}</a
                                >
                            </div>
                        </td>
                        <td>
                            <button type="button" class="btn btn-danger" @click="destroy(op.id)">Удалить</button>
                        </td>
                    </tr>
                    <tr v-if="!operations.data.length">
                        <td colspan="7">Нет операций.</td>
                    </tr>
                </tbody>
            </table>
            <PaginationBar :paginator="operations" />
        </div>
    </AppLayout>
</template>

<style scoped>
.reason-actions {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.35rem;
}
.reason-text {
    line-height: 1.35;
}
.reason-action-btn {
    text-decoration: none;
    white-space: nowrap;
    font-weight: 500;
}
.reason-action-btn:hover {
    background: #cbd5e0;
    color: #1a202c;
}
</style>
