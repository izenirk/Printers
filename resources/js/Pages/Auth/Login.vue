<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrinterMark from '@/components/PrinterMark.vue';
import { computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { r } from '@/routes';

const page = usePage();
const serverErrors = computed(() => page.props.errors ?? {});
const form = useForm({
    login: '',
    password: '',
    remember: false,
});

/** Laravel/Inertia отдают ошибки поля массивом строк — в шаблоне иначе видно [ "текст" ]. */
function formatAuthError(msg) {
    if (msg == null || msg === '') return '';
    if (Array.isArray(msg)) {
        return msg
            .map((x) => (x != null ? String(x).trim() : ''))
            .filter(Boolean)
            .join(' ');
    }
    return String(msg);
}

function submit() {
    form.post(r.home);
}
</script>

<template>
    <GuestLayout title="Авторизация">
        <div class="login-container">
            <h1 class="login-heading">
                <PrinterMark variant="on-light" />
                <span>Авторизация</span>
            </h1>
            <div v-if="Object.keys(form.errors).length || Object.keys(serverErrors).length" class="error">
                <div v-for="(msg, k) in form.errors" :key="'f-' + k">{{ formatAuthError(msg) }}</div>
                <div v-for="(msg, k) in serverErrors" :key="'s-' + k">{{ formatAuthError(msg) }}</div>
            </div>
            <form @submit.prevent="submit">
                <div class="form-group">
                    <label for="login">Логин</label>
                    <input id="login" v-model="form.login" type="text" name="login" required autofocus />
                </div>
                <div class="form-group">
                    <label for="password">Пароль</label>
                    <input id="password" v-model="form.password" type="password" name="password" required />
                </div>
                <div class="form-group checkbox-group">
                    <input id="remember" v-model="form.remember" type="checkbox" name="remember" value="1" />
                    <label for="remember">Запомнить этот компьютер</label>
                </div>
                <button type="submit" class="btn btn-primary" :disabled="form.processing">Войти</button>
            </form>
        </div>
    </GuestLayout>
</template>

<style scoped>
.login-heading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.6rem;
    margin: 0 0 1.25rem;
    font-size: 1.5rem;
    color: #1a365d;
}

.login-heading :deep(.printer-mark) {
    width: 2rem;
    height: 2rem;
}
</style>
