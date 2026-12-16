<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import PrinterMark from '@/components/PrinterMark.vue';
import { navItemsForUser, r } from '@/routes';
import { router } from '@/spa/inertiaShim';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const userRoleLabel = computed(() => (user.value?.isSenior ? 'Старший сотрудник' : 'Сотрудник'));
const navItems = computed(() => navItemsForUser(user.value));
const open = ref(false);

function toggle() {
    open.value = !open.value;
}

function close() {
    open.value = false;
}

/**
 * Выход через POST + X-XSRF-TOKEN (как логин и прочие мутации), а не через _token из meta:
 * после session()->regenerate() при входе значение в <meta name="csrf-token"> устаревает → 419.
 */
function onLogout(e) {
    e.preventDefault();
    router.post(r.logout, {});
}
</script>

<template>
    <header class="topbar">
        <button type="button" class="menu-btn" aria-label="Меню" @click="toggle">☰</button>
        <span class="brand-block">
            <PrinterMark />
            <span class="brand">Учёт устройств</span>
        </span>
        <span v-if="user" class="user">
            {{ user.full_name }} ({{ user.login }}) |
            <a href="#" @click="onLogout">Выход</a>
        </span>
    </header>

    <div
        class="sidebar-overlay"
        :class="{ 'sidebar-overlay--open': open }"
        role="presentation"
        @click="close"
    />

    <aside class="sidebar" :class="{ 'sidebar--open': open }">
        <div class="sidebar-brand">
            <PrinterMark />
            <span>Учёт устройств</span>
        </div>
        <nav>
            <Link v-for="(item, i) in navItems" :key="i" :href="item.href" @click="close">{{ item.label }}</Link>
        </nav>
        <div v-if="user" class="sidebar-user">
            <span class="sidebar-user-name">{{ user.full_name }}</span>
            <span class="sidebar-user-role">{{ userRoleLabel }}</span>
            <a href="#" @click="onLogout">Выход</a>
        </div>
    </aside>
</template>

<style scoped>
.topbar {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    height: 56px;
    background: #1a365d;
    color: #fff;
    display: flex;
    align-items: center;
    padding: 0 1rem;
    gap: 1rem;
    z-index: 100;
}

.topbar .menu-btn {
    background: none;
    border: none;
    color: #e2e8f0;
    cursor: pointer;
    padding: 0.5rem;
    font-size: 1.5rem;
    line-height: 1;
}

.topbar .menu-btn:hover {
    color: #fff;
}

.topbar .brand-block {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}

.topbar .brand {
    font-weight: 700;
    font-size: 1.125rem;
}

.topbar .user {
    margin-left: auto;
    font-size: 0.875rem;
}

.topbar .user a {
    color: #e2e8f0;
    text-decoration: none;
}

.topbar .user a:hover {
    color: #fff;
}

.sidebar-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.4);
    z-index: 198;
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition:
        opacity 0.25s,
        visibility 0.25s;
}

.sidebar-overlay--open {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: 280px;
    max-width: 85vw;
    background: #1a365d;
    color: #fff;
    z-index: 200;
    transform: translateX(-100%);
    transition: transform 0.25s ease;
    overflow-y: auto;
}

.sidebar--open {
    transform: translateX(0);
}

.sidebar .sidebar-brand {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 1.25rem 1rem;
    font-weight: 700;
    font-size: 1.125rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.sidebar nav {
    padding: 0.75rem 0;
}

.sidebar nav a {
    display: block;
    padding: 0.6rem 1rem;
    color: #e2e8f0;
    text-decoration: none;
}

.sidebar nav a:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
}

.sidebar .sidebar-user {
    padding: 1rem;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    font-size: 0.875rem;
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.sidebar .sidebar-user-name {
    font-weight: 600;
    line-height: 1.3;
}

.sidebar .sidebar-user-role {
    font-size: 0.8125rem;
    color: rgba(226, 232, 240, 0.85);
    line-height: 1.3;
}

.sidebar .sidebar-user a {
    color: #e2e8f0;
    text-decoration: none;
}

.sidebar .sidebar-user a:hover {
    color: #fff;
}
</style>
