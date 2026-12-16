let lastSuccessMessage = '';
let lastSuccessAt = 0;

/**
 * Тосты вне Vue (мониторинг, скрипты) — слушает {@link ToastHost}.
 * @param {string} message
 */
export function clientToastSuccess(message) {
    if (typeof window === 'undefined') return;
    const text = String(message || '').trim();
    if (!text) return;
    const now = Date.now();
    if (text === lastSuccessMessage && now - lastSuccessAt < 800) return;
    lastSuccessMessage = text;
    lastSuccessAt = now;
    window.dispatchEvent(new CustomEvent('dp-toast-success', { detail: { message: text } }));
}

/** @param {string} message */
export function clientToastError(message) {
    if (typeof window === 'undefined') return;
    window.dispatchEvent(
        new CustomEvent('dp-toast-error', { detail: { message: String(message || '') } }),
    );
}
