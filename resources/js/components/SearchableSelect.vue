<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: '',
    },
    options: {
        type: Array,
        default: () => [],
    },
    emptyLabel: {
        type: String,
        default: '— все —',
    },
    searchPlaceholder: {
        type: String,
        default: 'Поиск…',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    allowEmpty: {
        type: Boolean,
        default: true,
    },
    searchable: {
        type: Boolean,
        default: true,
    },
    invalid: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue', 'change']);

const open = ref(false);
const query = ref('');
const root = ref(null);
const searchInput = ref(null);

function optionValue(option) {
    return String(option.id ?? option.value ?? '');
}

const selectedLabel = computed(() => {
    const current = String(props.modelValue ?? '');
    if (current === '') {
        return props.emptyLabel;
    }
    const match = props.options.find((o) => optionValue(o) === current);

    return match?.label ?? props.emptyLabel;
});

const filteredOptions = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (q === '') {
        return props.options;
    }

    return props.options.filter((option) => {
        const label = String(option.label ?? '').toLowerCase();
        const blob = String(option.search_blob ?? option.label ?? '').toLowerCase();

        return label.includes(q) || blob.includes(q);
    });
});

function toggle() {
    if (props.disabled) {
        return;
    }
    open.value = !open.value;
}

function close() {
    open.value = false;
}

function select(value) {
    const next = value === '' ? '' : String(value);
    emit('update:modelValue', next);
    emit('change', next);
    close();
}

function onDocumentClick(event) {
    if (root.value && !root.value.contains(event.target)) {
        close();
    }
}

function onTriggerKeydown(event) {
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        toggle();
    }
    if (event.key === 'Escape') {
        close();
    }
}

watch(open, (isOpen) => {
    if (isOpen) {
        query.value = '';
        setTimeout(() => {
            document.addEventListener('click', onDocumentClick);
            if (props.searchable) {
                searchInput.value?.focus();
            }
        }, 0);
    } else {
        document.removeEventListener('click', onDocumentClick);
        query.value = '';
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick);
});
</script>

<template>
    <div ref="root" class="searchable-select" :class="{ 'searchable-select--open': open, 'searchable-select--disabled': disabled }">
        <button
            type="button"
            class="searchable-select__trigger"
            :class="{ 'searchable-select__trigger--invalid': invalid }"
            :disabled="disabled"
            :aria-expanded="open"
            @click="toggle"
            @keydown="onTriggerKeydown"
        >
            <span class="searchable-select__value">{{ selectedLabel }}</span>
            <span class="searchable-select__caret" aria-hidden="true">▾</span>
        </button>
        <div v-if="open" class="searchable-select__panel" @click.stop>
            <input
                v-if="searchable"
                ref="searchInput"
                v-model="query"
                type="search"
                class="searchable-select__search"
                :placeholder="searchPlaceholder"
                autocomplete="off"
                @keydown.escape.prevent="close"
            />
            <ul class="searchable-select__list" role="listbox">
                <li v-if="allowEmpty">
                    <button
                        type="button"
                        class="searchable-select__option"
                        :class="{ 'searchable-select__option--active': modelValue === '' || modelValue === null }"
                        @click="select('')"
                    >
                        {{ emptyLabel }}
                    </button>
                </li>
                <li v-for="option in filteredOptions" :key="optionValue(option)">
                    <button
                        type="button"
                        class="searchable-select__option"
                        :class="{ 'searchable-select__option--active': optionValue(option) === String(modelValue) }"
                        @click="select(optionValue(option))"
                    >
                        {{ option.label }}
                    </button>
                </li>
                <li v-if="filteredOptions.length === 0" class="searchable-select__empty">Ничего не найдено</li>
            </ul>
        </div>
    </div>
</template>

<style scoped>
.searchable-select {
    position: relative;
    width: 100%;
    min-width: 12rem;
}

.searchable-select__trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    width: 100%;
    min-height: 2.25rem;
    padding: 0.35rem 0.6rem;
    border: 1px solid #cbd5e0;
    border-radius: 0.375rem;
    background: #fff;
    color: #2d3748;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.searchable-select__trigger:disabled {
    cursor: not-allowed;
    opacity: 0.65;
    background: #f7fafc;
}

.searchable-select--open .searchable-select__trigger {
    border-color: #4299e1;
    box-shadow: 0 0 0 1px #4299e1;
}

.searchable-select__trigger--invalid {
    border-color: #fc8181;
}

.searchable-select__value {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.searchable-select__caret {
    flex-shrink: 0;
    color: #718096;
    font-size: 0.75rem;
}

.searchable-select__panel {
    position: absolute;
    z-index: 40;
    top: calc(100% + 0.2rem);
    left: 0;
    right: 0;
    min-width: 100%;
    max-width: min(36rem, 95vw);
    overflow-x: hidden;
    border: 1px solid #cbd5e0;
    border-radius: 0.375rem;
    background: #fff;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
}

.searchable-select__search {
    display: block;
    width: 100%;
    box-sizing: border-box;
    padding: 0.45rem 0.6rem;
    border: none;
    border-bottom: 1px solid #e2e8f0;
    border-radius: 0.375rem 0.375rem 0 0;
    font: inherit;
}

.searchable-select__search:focus {
    outline: none;
}

.searchable-select__list {
    list-style: none;
    margin: 0;
    padding: 0.25rem 0;
    max-height: 16rem;
    overflow-x: hidden;
    overflow-y: auto;
}

.searchable-select__option {
    display: block;
    width: 100%;
    padding: 0.45rem 0.65rem;
    border: none;
    background: transparent;
    color: #2d3748;
    font: inherit;
    text-align: left;
    cursor: pointer;
    white-space: normal;
    line-height: 1.35;
}

.searchable-select__option:hover,
.searchable-select__option--active {
    background: #ebf8ff;
}

.searchable-select__empty {
    padding: 0.65rem;
    color: #718096;
    font-size: 0.875rem;
}
</style>
