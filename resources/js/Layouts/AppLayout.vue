<script setup>
import { Head } from '@inertiajs/vue3';
import LayoutShell from '@/components/LayoutShell.vue';
import ToastHost from '@/components/ToastHost.vue';

defineProps({
    title: { type: String, default: '' },
    /** Шире основной контейнер — для таблиц и графиков аналитики. */
    wide: { type: Boolean, default: false },
});
</script>

<template>
    <Head :title="title" />
    <LayoutShell />
    <div class="main-wrap">
        <ToastHost />
        <main class="container" :class="{ 'container--wide': wide }">
            <slot />
        </main>
    </div>
</template>
