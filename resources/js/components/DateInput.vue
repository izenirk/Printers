<script setup>
import { isoToInputDate, inputDateToIso } from '@/lib/formatDate';
import { ref, watch } from 'vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    id: {
        type: String,
        default: undefined,
    },
    name: {
        type: String,
        default: undefined,
    },
    placeholder: {
        type: String,
        default: 'дд.мм.гггг',
    },
    required: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue']);

const displayValue = ref(isoToInputDate(props.modelValue));

watch(
    () => props.modelValue,
    (value) => {
        const next = isoToInputDate(value);
        if (next !== displayValue.value) {
            displayValue.value = next;
        }
    },
);

function commitDisplay() {
    const raw = displayValue.value.trim();
    if (raw === '') {
        emit('update:modelValue', '');
        return;
    }
    const iso = inputDateToIso(raw);
    if (iso) {
        displayValue.value = isoToInputDate(iso);
        emit('update:modelValue', iso);
        return;
    }
    displayValue.value = isoToInputDate(props.modelValue);
}

function onBlur() {
    commitDisplay();
}

function onKeydown(event) {
    if (event.key === 'Enter') {
        commitDisplay();
    }
}

function onInput() {
    const iso = inputDateToIso(displayValue.value);
    if (iso && displayValue.value.trim().length >= 8) {
        displayValue.value = isoToInputDate(iso);
        emit('update:modelValue', iso);
    }
}
</script>

<template>
    <div class="date-input">
        <input
            :id="id"
            v-model="displayValue"
            type="text"
            class="date-input__field"
            inputmode="numeric"
            :placeholder="placeholder"
            autocomplete="off"
            :required="required && !name"
            :disabled="disabled"
            @input="onInput"
            @blur="onBlur"
            @keydown="onKeydown"
        />
        <input
            v-if="name"
            type="hidden"
            :name="name"
            :value="modelValue"
            :required="required"
        />
    </div>
</template>

<style scoped>
.date-input {
    width: 100%;
}

.date-input__field {
    width: 100%;
    box-sizing: border-box;
}
</style>
