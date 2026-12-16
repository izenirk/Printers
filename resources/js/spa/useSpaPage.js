import { inject, reactive } from 'vue';

/**
 * Совместимость с прежним usePage() из Inertia (доступ page.props, page.url, page.flash).
 */
export function usePage() {
    const pageRef = inject('spaPage');
    if (!pageRef) {
        throw new Error('spaPage не передан (provide).');
    }
    return reactive({
        get props() {
            return pageRef.value?.props ?? {};
        },
        get url() {
            return pageRef.value?.url ?? '';
        },
        get component() {
            return pageRef.value?.component ?? '';
        },
        get flash() {
            return pageRef.value?.flash ?? {};
        },
    });
}
