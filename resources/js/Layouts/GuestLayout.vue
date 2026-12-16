<script setup>
import { Head } from '@inertiajs/vue3';
import ToastHost from '@/components/ToastHost.vue';

defineOptions({
    inheritAttrs: false,
});

defineProps({
    title: { type: String, default: 'Авторизация' },
});
</script>

<template>
    <Head :title="title" />
    <div class="guest-root">
        <ToastHost />
        <slot />
    </div>
</template>

<style scoped>
.guest-root {
    font-family: system-ui, sans-serif;
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 100vh;
    margin: 0;
    background: #f5f5f5;
}
</style>
