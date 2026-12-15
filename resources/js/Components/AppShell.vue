<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import Toast from './Toast.vue';
import { studyViewTransition } from '../studyMotion';

defineProps({ title: String, largeBanner: Boolean });
const page = usePage();
const nativeMotion = typeof document !== 'undefined' && typeof document.startViewTransition === 'function';
const user = computed(() => page.props.auth?.user);
const base = computed(() => user.value?.role === 'admin' ? '/admin' : '/user');
const path = computed(() => page.url.split(/[?#]/)[0]);
const shelves = computed(() => {
    const url = ['/', base.value + '/books'].includes(path.value) ? page.url.split('#')[0] : '/';
    return url + '#study-shelf';
});
const catalog = computed(() => {
    if (!user.value) return '/#study-search';
    return base.value + '/books';
});
const menu = ref(false);
const menuButton = ref(null);
const profileOpen = ref(false);
const profileButton = ref(null);
const logout = useForm({});
const initials = computed(() => user.value?.name.trim().split(/\s+/).slice(0, 2).map((name) => name[0]).join('').toUpperCase());
const links = computed(() => [
    ['/', 'Library', 'reading'],
    [base.value + '/dashboard', 'Dashboard', 'dashboard'],
    ...(user.value?.role === 'admin' ? [
        ['/admin/categories', 'Categories', 'folder'],
        ['/admin/users', 'Users', 'users'],
    ] : []),
    [base.value + '/borrowings', user.value?.role === 'admin' ? 'Borrowing requests' : 'My borrowed books', 'clipboard'],
    [base.value + '/borrowing-history', 'Borrowing history', 'history'],
]);

function resetProfile(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) profileOpen.value = false;
}
function closeProfile() {
    if (profileOpen.value) {
        profileOpen.value = false;
        profileButton.value?.focus();
    }
}
function closeMenu() {
    menu.value = false;
    menuButton.value?.focus();
}
function leaveStudy() {
    const transition = studyViewTransition('exit');
    logout.post('/logout', { viewTransition: transition });
}
</script>

<template>
    <Head :title="title" />
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <div class="study-frame min-h-dvh" :data-study-native="nativeMotion" :data-study-arrival="page.props.flash?.studyMotion" :class="{ 'study-leaving': logout.processing }">
        <header class="study-header">
            <div class="study-topbar mx-auto max-w-[1560px] px-4 sm:px-7 lg:px-9">
                <div class="flex items-center gap-1 sm:gap-2">
                    <div v-if="user" class="relative shrink-0" @keydown.esc="closeMenu">
                        <button ref="menuButton" type="button" class="icon-button" :aria-expanded="menu" aria-controls="library-navigation" :aria-label="menu ? 'Close navigation' : 'Open navigation'" @click="menu = !menu"><Icon :name="menu ? 'close' : 'menu'" :size="21" /></button>
                        <nav v-show="menu" id="library-navigation" aria-label="Main navigation" class="study-navigation">
                            <Link v-for="[href, label, icon] in links" :key="href" :href="href" class="nav-link"
                                :class="{ 'nav-active': path === href }" :aria-current="path === href ? 'page' : undefined" @click="menu = false">
                                <Icon :name="icon" />{{ label }}
                            </Link>
                        </nav>
                    </div>
                    <Link href="/" class="study-home">
                        <span class="study-emblem" aria-hidden="true"><Icon name="reading" :size="23" /><Icon name="quill" :size="15" /></span>
                        <span>LIB ME ALONE</span>
                    </Link>
                </div>
                <div class="study-header-tools">
                    <nav class="study-quick-nav" aria-label="Quick navigation">
                        <Link :href="shelves" class="study-quick-link">Shelves</Link>
                        <Link :href="catalog" class="study-quick-link" :aria-current="user && path === catalog ? 'page' : undefined">
                            {{ user?.role === 'admin' ? 'Manage Books' : 'Catalog' }}
                        </Link>
                        <Link href="/ebooks" class="study-quick-link" :aria-current="path === '/ebooks' ? 'page' : undefined">eBooks</Link>
                    </nav>
                    <span class="study-session-badge" :data-active="Boolean(user)">
                        <span aria-hidden="true" />{{ user ? 'Active' : 'Guest' }}
                    </span>
                    <div v-if="user" class="relative shrink-0" @keydown.esc.stop.prevent="closeProfile" @focusout="resetProfile">
                        <button ref="profileButton" type="button" class="icon-button gap-2 px-1.5 sm:px-2.5" :aria-expanded="profileOpen" aria-controls="account-menu" @click="profileOpen = !profileOpen">
                            <span class="sr-only">Account menu</span>
                            <span class="flex size-8 items-center justify-center rounded-full bg-accent-panel text-sm font-bold text-gold" aria-hidden="true">{{ initials }}</span>
                            <span class="hidden text-left text-sm leading-tight sm:block">
                                <span class="block max-w-44 truncate font-semibold">{{ user.name }}</span>
                                <span class="text-xs text-muted">{{ user.role === 'admin' ? 'Administrator' : 'Library member' }}</span>
                            </span>
                            <Icon name="chevron" :size="15" />
                        </button>
                        <div v-show="profileOpen" id="account-menu" class="absolute right-0 z-20 mt-2 w-56 rounded-md border border-line bg-surface p-2 shadow-lg">
                            <div class="border-b border-line px-3 py-2">
                                <p class="wrap-anywhere text-sm font-semibold">{{ user.name }}</p>
                                <p class="text-xs text-muted">{{ user.role === 'admin' ? 'Administrator' : 'Library member' }}</p>
                            </div>
                            <Link :href="base + '/profile'" class="menu-item"><Icon name="settings" :size="17" />Profile</Link>
                        </div>
                    </div>
                    <button v-if="user" type="button" class="button study-auth-control" :disabled="logout.processing" :aria-busy="logout.processing" @click="leaveStudy">
                        <Icon name="logout" :size="16" />{{ logout.processing ? 'Logging out…' : 'Log Out' }}
                    </button>
                    <Link v-else-if="path !== '/login'" href="/login" class="button study-auth-control">Log In</Link>
                </div>
            </div>
        </header>

        <div class="study-mantel" :class="{ 'study-mantel-large': largeBanner }" aria-hidden="true" />

        <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-[1560px] px-4 py-5 sm:px-7 lg:px-9 lg:py-6">
            <slot />
        </main>
    </div>
    <Toast />
</template>
