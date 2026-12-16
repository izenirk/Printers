<script setup>
import { onMounted, onUnmounted, watch } from 'vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, default: '' },
    wide: { type: Boolean, default: false },
    /** Широкое окно для форм с двумя колонками (справочник моделей и т.п.). */
    extraWide: { type: Boolean, default: false },
    /** Дополнительные CSS-классы на панель (например, modal-panel-journal). */
    panelClass: { type: String, default: '' },
});

const emit = defineEmits(['close']);

function onKeydown(e) {
    if (props.show && e.key === 'Escape') {
        emit('close');
    }
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown);
    document.body.classList.remove('modal-open');
});

watch(
    () => props.show,
    (open) => {
        if (open) {
            document.body.classList.add('modal-open');
        } else {
            document.body.classList.remove('modal-open');
        }
    },
    { immediate: true },
);
</script>

<template>
    <Teleport to="body">
        <div v-if="show" class="modal-backdrop">
            <div
                class="modal-panel"
                :class="[
                    {
                        'modal-panel-wide': wide && !extraWide,
                        'modal-panel-extra-wide': extraWide,
                    },
                    panelClass,
                ]"
                role="dialog"
                :aria-label="title"
            >
                <header class="modal-header">
                    <h3 class="modal-title">{{ title }}</h3>
                    <button type="button" class="modal-close" aria-label="Закрыть" @click="emit('close')">×</button>
                </header>
                <div class="modal-body">
                    <slot />
                </div>
            </div>
        </div>
    </Teleport>
</template>
