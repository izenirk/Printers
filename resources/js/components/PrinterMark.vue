<script setup>
defineProps({
    /** on-dark: шапка/сайдбар; on-light: светлый фон (вход) */
    variant: {
        type: String,
        default: 'on-dark',
        validator: (v) => ['on-dark', 'on-light'].includes(v),
    },
});
</script>

<template>
    <svg
        class="printer-mark"
        :class="'printer-mark--' + variant"
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 32 32"
        aria-hidden="true"
    >
        <g class="printer-mark__body" fill="currentColor">
            <rect x="9" y="6" width="14" height="5" rx="1" opacity="0.95" />
            <rect x="5" y="13" width="22" height="11" rx="2" />
            <rect x="8" y="16" width="16" height="6" rx="1" class="printer-mark__panel" />
            <rect x="10" y="22" width="12" height="2.5" rx="0.5" class="printer-mark__slot" />
        </g>
        <circle cx="23" cy="18" r="1.25" class="printer-mark__led" />
    </svg>
</template>

<style scoped>
.printer-mark {
    width: 1.5rem;
    height: 1.5rem;
    flex-shrink: 0;
    vertical-align: middle;
}

.printer-mark--on-dark {
    color: #e2e8f0;
}

.printer-mark--on-dark .printer-mark__panel {
    fill: #f1f5f9;
}

.printer-mark--on-dark .printer-mark__slot {
    fill: #cbd5e1;
}

.printer-mark--on-dark .printer-mark__led {
    fill: #63b3ed;
}

.printer-mark--on-light {
    color: #1a365d;
}

.printer-mark--on-light .printer-mark__panel {
    fill: #edf2f7;
}

.printer-mark--on-light .printer-mark__slot {
    fill: #a0aec0;
}

.printer-mark--on-light .printer-mark__led {
    fill: #3182ce;
}
</style>
