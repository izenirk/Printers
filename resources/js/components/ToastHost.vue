<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const pageUrl = computed(() => page.url ?? '');

const toastSuccess = ref('');
const toastError = ref('');
let toastTimer = null;

/** Содержимое, по которому решаем, показывать ли тост (без importDetails и т.п.). */
const FINGERPRINT_KEYS = [
    'success',
    'error',
    'dashboard_script_status',
    'dashboard_script_error',
    'analytics_script_status',
    'analytics_script_error',
];

function fingerprintFromFlash(f) {
    if (!f || typeof f !== 'object') return '';
    return FINGERPRINT_KEYS.map((k) => String(f[k] ?? '')).join('\x1e');
}

function mergeFlashFromPage(p) {
    if (!p || typeof p !== 'object') return null;
    const pf = p.props?.flash;
    const rf = p.flash;
    const a = pf && typeof pf === 'object' ? pf : {};
    const b = rf && typeof rf === 'object' && rf !== null ? rf : {};
    return { ...a, ...b };
}

let lastToastFingerprint = '';
let lastToastAt = 0;

function applyFlashToastsDeduped(f) {
    if (!f || typeof f !== 'object') return;
    const hasMessage = FINGERPRINT_KEYS.some((k) => {
        const v = f[k];
        return v !== null && v !== undefined && String(v).trim() !== '';
    });
    if (!hasMessage) return;

    const fp = fingerprintFromFlash(f);
    const now = Date.now();
    if (fp === lastToastFingerprint && now - lastToastAt < 400) return;
    lastToastFingerprint = fp;
    lastToastAt = now;

    applyFlashToasts(f);
}

function closeSuccessToast() {
    toastSuccess.value = '';
    if (toastTimer) {
        clearTimeout(toastTimer);
        toastTimer = null;
    }
}

function closeErrorToast() {
    toastError.value = '';
    if (toastTimer) {
        clearTimeout(toastTimer);
        toastTimer = null;
    }
}

function showSuccessToast(message) {
    if (!message) return;
    toastError.value = '';
    toastSuccess.value = String(message);
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastSuccess.value = '';
    }, 3500);
}

function showErrorToast(message) {
    if (!message) return;
    toastSuccess.value = '';
    toastError.value = String(message);
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastError.value = '';
    }, 4500);
}

function applyFlashToasts(f) {
    if (!f || typeof f !== 'object') return;
    if (f.success) {
        showSuccessToast(String(f.success));
        return;
    }
    if (f.error) {
        showErrorToast(String(f.error));
        return;
    }
    if (f.dashboard_script_error) {
        showErrorToast(String(f.dashboard_script_error));
        return;
    }
    if (f.analytics_script_error) {
        showErrorToast(String(f.analytics_script_error));
        return;
    }
    if (f.dashboard_script_status) {
        showSuccessToast(String(f.dashboard_script_status));
        return;
    }
    if (f.analytics_script_status) {
        showSuccessToast(String(f.analytics_script_status));
    }
}

/** Inertia: не полагаемся на watch(usePage) — события срабатывают всегда после setPage. */
function onInertiaNavigate(e) {
    const merged = mergeFlashFromPage(e.detail?.page);
    if (merged) applyFlashToastsDeduped(merged);
}

function onInertiaFlash(e) {
    const f = e.detail?.flash;
    if (f && typeof f === 'object') applyFlashToastsDeduped(f);
}

function onInertiaSuccess(e) {
    const merged = mergeFlashFromPage(e.detail?.page);
    if (merged) applyFlashToastsDeduped(merged);
}

function consumeNoticeFromUrl() {
    const rawUrl = String(pageUrl.value || '');
    if (!rawUrl.includes('?')) return;
    const [path, query] = rawUrl.split('?', 2);
    const params = new URLSearchParams(query || '');
    const notice = params.get('notice');
    const errorNotice = params.get('error_notice');
    if (!notice && !errorNotice) return;
    if (notice) showSuccessToast(notice);
    if (errorNotice) showErrorToast(errorNotice);
    params.delete('notice');
    params.delete('error_notice');
    const nextQuery = params.toString();
    const cleaned = nextQuery ? `${path}?${nextQuery}` : path;
    window.history.replaceState(window.history.state, '', cleaned);
}

function onDpToastSuccess(e) {
    const m = e?.detail?.message;
    if (m) showSuccessToast(String(m));
}

function onDpToastError(e) {
    const m = e?.detail?.message;
    if (m) showErrorToast(String(m));
}

onMounted(() => {
    consumeNoticeFromUrl();
    document.addEventListener('inertia:navigate', onInertiaNavigate);
    document.addEventListener('inertia:flash', onInertiaFlash);
    document.addEventListener('inertia:success', onInertiaSuccess);
    window.addEventListener('dp-toast-success', onDpToastSuccess);
    window.addEventListener('dp-toast-error', onDpToastError);
    /* События первого визита могли уйти до mount — читаем актуальную страницу после nextTick. */
    nextTick(() => {
        const initial = mergeFlashFromPage(page);
        if (initial) applyFlashToastsDeduped(initial);
    });
});

onUnmounted(() => {
    document.removeEventListener('inertia:navigate', onInertiaNavigate);
    document.removeEventListener('inertia:flash', onInertiaFlash);
    document.removeEventListener('inertia:success', onInertiaSuccess);
    window.removeEventListener('dp-toast-success', onDpToastSuccess);
    window.removeEventListener('dp-toast-error', onDpToastError);
    if (toastTimer) {
        clearTimeout(toastTimer);
        toastTimer = null;
    }
});

watch(pageUrl, () => {
    consumeNoticeFromUrl();
});

watch(
    () => mergeFlashFromPage({ props: page.props, flash: page.flash }),
    (merged) => {
        if (merged) applyFlashToastsDeduped(merged);
    },
    { deep: true },
);
</script>

<template>
    <Teleport to="body">
        <div v-if="toastSuccess" class="toast toast-success app-toast" role="status" aria-live="polite">
            <span>{{ toastSuccess }}</span>
            <button type="button" class="toast-close" aria-label="Закрыть уведомление" @click="closeSuccessToast">×</button>
        </div>
        <div v-if="toastError" class="toast toast-error app-toast" role="alert" aria-live="assertive">
            <span>{{ toastError }}</span>
            <button type="button" class="toast-close" aria-label="Закрыть уведомление" @click="closeErrorToast">×</button>
        </div>
    </Teleport>
</template>

<style scoped>
.toast-close {
    border: none;
    background: transparent;
    color: inherit;
    font-size: 1.1rem;
    line-height: 1;
    cursor: pointer;
    padding: 0;
}
</style>
