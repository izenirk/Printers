<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { clientToastError } from '@/lib/clientToast';
import { USER_ROLE_FILTER_OPTIONS } from '@/lib/selectOptions.js';
import { router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { r } from '@/routes';

const props = defineProps({
    users: Object,
    filters: Object,
});

const processingByUserId = reactive({});
const search = ref(props.filters?.search ?? '');
const filterRole = ref(props.filters?.filter_role ?? '');

function applyFilters() {
    router.get(
        r.users.index,
        {
            search: search.value || undefined,
            filter_role: filterRole.value || undefined,
        },
        {
            preserveScroll: true,
            replace: true,
        },
    );
}

function resetFilters() {
    search.value = '';
    filterRole.value = '';
    applyFilters();
}

function updateRole(user, event) {
    const userId = Number(user?.id);
    if (!Number.isInteger(userId) || userId < 1) {
        clientToastError('Некорректный идентификатор пользователя.');
        return;
    }
    const roleValue = event?.target?.value === '1';
    processingByUserId[userId] = true;
    router.put(
        r.users.updateRole(userId),
        { role: roleValue ? 1 : 0 },
        {
            preserveScroll: true,
            onError: (errors) => {
                const msg = Array.isArray(errors?._message) ? errors._message[0] : '';
                clientToastError(msg || 'Не удалось обновить роль пользователя.');
            },
            onFinish: () => {
                processingByUserId[userId] = false;
            },
        },
    );
}
</script>

<template>
    <AppLayout title="Пользователи">
        <div class="card">
            <h2>Управление пользователями</h2>
            <p class="text-muted">В разделе доступно только изменение роли пользователя.</p>
            <form class="filters" @submit.prevent="applyFilters">
                <div class="form-group">
                    <label>Поиск</label>
                    <input v-model="search" type="text" placeholder="ФИО или логин" />
                </div>
                <div class="form-group">
                    <label>Роль</label>
                    <SearchableSelect
                        v-model="filterRole"
                        :options="USER_ROLE_FILTER_OPTIONS"
                        empty-label="Все"
                        search-placeholder="Роль…"
                    />
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Применить</button>
                    <button type="button" class="btn btn-secondary" @click="resetFilters">Сбросить</button>
                </div>
            </form>

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>ФИО</th>
                        <th>Логин</th>
                        <th>Роль</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="u in users.data" :key="u.id">
                        <td>{{ u.id }}</td>
                        <td>{{ u.full_name || '—' }}</td>
                        <td>{{ u.login || '—' }}</td>
                        <td>
                            <select
                                :value="u.is_senior ? '1' : '0'"
                                :disabled="!!processingByUserId[u.id]"
                                @change="updateRole(u, $event)"
                            >
                                <option value="0">Сотрудник</option>
                                <option value="1">Старший сотрудник</option>
                            </select>
                        </td>
                    </tr>
                    <tr v-if="!users.data.length">
                        <td colspan="4">Нет пользователей.</td>
                    </tr>
                </tbody>
            </table>

            <PaginationBar :paginator="users" />
        </div>
    </AppLayout>
</template>

