<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, useForm, usePage, usePoll } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import ModalDialog from './ModalDialog.vue';
import Toast from './Toast.vue';
import { defaultLibraryTimezone } from '../format';
import { studyViewTransition } from '../studyMotion';

defineProps({ title: String, largeBanner: Boolean });
const page = usePage();
const now = ref(new Date());
const clockFormats = computed(() => {
    const timeZone = page.props.libraryTimezone || defaultLibraryTimezone;
    return {
        date: new Intl.DateTimeFormat('en-US', { timeZone, month: 'short', day: 'numeric', year: 'numeric' }),
        time: new Intl.DateTimeFormat('en-US', { timeZone, hour: 'numeric', minute: '2-digit', second: '2-digit', timeZoneName: 'short' }),
    };
});
let clockTimer;
onMounted(() => {
    clockTimer = window.setInterval(() => { now.value = new Date(); }, 1000);
});
onUnmounted(() => window.clearInterval(clockTimer));
const nativeMotion = typeof document !== 'undefined' && typeof document.startViewTransition === 'function';
const user = computed(() => page.props.auth?.user);
const base = computed(() => user.value?.role === 'admin' ? '/admin' : '/user');
const path = computed(() => page.url.split(/[?#]/)[0]);
const readingShelf = computed(() => new URLSearchParams(page.url.split('#')[0].split('?')[1]).get('shelf') || 'reading');
const readingLinks = [
    ['reading', 'Reading Room', 'reading'],
    ['favorites', 'Favorites', 'heart'],
    ['reading_list', 'Reading list', 'bookmark'],
    ['finished', 'Done reading', 'check'],
];
const shelves = computed(() => {
    const url = ['/', base.value + '/books'].includes(path.value) ? page.url.split('#')[0] : '/';
    return url + '#study-shelf';
});
const catalog = computed(() => {
    if (!user.value) return '/#study-search';
    return base.value + '/books';
});
const menu = ref(false);
const profileOpen = ref(false);
const profileButton = ref(null);
const lightMode = ref(typeof document !== 'undefined' && document.documentElement.dataset.theme === 'light');
const themeAction = computed(() => lightMode.value ? 'Switch to dark mode' : 'Switch to light mode');
const logout = useForm({});
const { start: startNotificationPoll, stop: stopNotificationPoll } = usePoll(30000, { only: ['unreadNotifications'] }, { autoStart: false });
watch(user, (account) => account ? startNotificationPoll() : stopNotificationPoll(), { immediate: true });
const initials = computed(() => user.value?.name.trim().split(/\s+/).slice(0, 2).map((name) => name[0]).join('').toUpperCase());
const links = computed(() => [
    ['/', 'Library', 'reading'],
    [base.value + '/dashboard', 'Dashboard', 'dashboard'],
    ...(user.value?.role === 'admin' ? [
        ['/admin/categories', 'Categories', 'folder'],
        ['/admin/stocktakes', 'Inventory stocktake', 'clipboard'],
        ['/admin/users', 'Users', 'users'],
        ['/admin/settings', 'Settings', 'settings'],
    ] : []),
    [base.value + '/borrowings', user.value?.role === 'admin' ? 'Borrowing requests' : 'My borrowed books', 'clipboard'],
    [base.value + '/borrowing-history', 'Borrowing history', 'history'],
    ...(user.value?.role === 'user' ? [
        ['/user/reservations', 'My Reservations', 'bookmark'],
        ['/user/fines', 'Fines and receipts', 'clipboard'],
    ] : []),
]);

function toggleTheme() {
    lightMode.value = !lightMode.value;
    const theme = lightMode.value ? 'light' : 'dark';
    document.documentElement.dataset.theme = theme;
    document.querySelector('meta[name="theme-color"]').content = lightMode.value ? '#f7f1e7' : '#1C1512';
    try {
        localStorage.setItem('folio-theme', theme);
    } catch {
        // The selected mode still applies to this visit.
    }
}

function resetProfile(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) profileOpen.value = false;
}
function closeProfile() {
    if (profileOpen.value) {
        profileOpen.value = false;
        profileButton.value?.focus();
    }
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
                    <button type="button" class="icon-button" :aria-expanded="menu" aria-haspopup="dialog"
                        aria-controls="library-navigation" aria-label="Open navigation" @click="menu = true">
                        <Icon name="menu" :size="21" />
                    </button>
                    <Link href="/" class="study-home">
                        <span class="study-emblem" aria-hidden="true"><Icon name="reading" :size="23" /><Icon name="quill" :size="15" /></span>
                        <span>LIB ME ALONE</span>
                    </Link>
                </div>
                <div class="study-header-tools">
                    <time :datetime="now.toISOString()" class="inline-flex shrink-0 flex-col whitespace-nowrap px-2 py-1 text-xs leading-tight tabular-nums">
                        <span class="font-semibold text-ink">{{ clockFormats.time.format(now) }}</span>
                        <span class="text-muted">{{ clockFormats.date.format(now) }}</span>
                    </time>
                    <span class="study-session-badge" :data-active="Boolean(user)">
                        <span aria-hidden="true" />{{ user ? 'Active' : 'Guest' }}
                    </span>
                    <button type="button" class="icon-button" :aria-label="themeAction" :title="themeAction" @click="toggleTheme">
                        <Icon :name="lightMode ? 'moon' : 'sun'" :size="18" />
                    </button>
                    <Link v-if="user" href="/notifications" class="icon-button relative" :aria-label="'Notifications' + (page.props.unreadNotifications ? ' (' + page.props.unreadNotifications + ' unread)' : '')">
                        <Icon name="bell" :size="18" />
                        <span v-if="page.props.unreadNotifications" class="absolute right-0.5 top-0.5 min-w-4 rounded-full bg-accent-panel px-1 text-center text-xs text-gold" aria-hidden="true">{{ Math.min(99, page.props.unreadNotifications) }}</span>
                    </Link>
                    <div v-if="user" class="relative shrink-0" @keydown.esc.stop.prevent="closeProfile" @focusout="resetProfile">
                        <button ref="profileButton" type="button" class="icon-button" aria-label="Account menu" :aria-expanded="profileOpen" aria-controls="account-menu" @click="profileOpen = !profileOpen">
                            <img v-if="user.avatar_url" :src="user.avatar_url" alt="" width="32" height="32" class="size-8 shrink-0 rounded-full object-cover">
                            <span v-else class="flex size-8 items-center justify-center rounded-full bg-accent-panel text-sm font-bold text-gold" aria-hidden="true">{{ initials }}</span>
                        </button>
                        <div v-show="profileOpen" id="account-menu" class="absolute right-0 z-20 mt-2 w-56 rounded-md border border-line bg-surface p-2 shadow-lg">
                            <div class="border-b border-line px-3 py-2">
                                <p class="wrap-anywhere text-sm font-semibold">{{ user.name }}</p>
                                <p class="text-xs text-muted">{{ user.role === 'admin' ? 'Administrator' : 'Library member' }}</p>
                            </div>
                            <Link href="/profile" class="menu-item"><Icon name="settings" :size="17" />Profile</Link>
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

        <ModalDialog id="library-navigation" class="study-navigation" :open="menu" title="Library navigation" @close="menu = false">
            <nav aria-label="Main navigation" class="grid gap-1">
                <Link :href="shelves" class="nav-link" @click="menu = false"><Icon name="library" />Shelves</Link>
                <Link :href="catalog" class="nav-link" :class="{ 'nav-active': path === catalog }"
                    :aria-current="path === catalog ? 'page' : undefined" @click="menu = false">
                    <Icon name="book" />{{ user?.role === 'admin' ? 'Manage Books' : 'Catalog' }}
                </Link>
                <Link href="/ebooks" class="nav-link" :class="{ 'nav-active': path === '/ebooks' }"
                    :aria-current="path === '/ebooks' ? 'page' : undefined" @click="menu = false"><Icon name="globe" />eBooks</Link>
                <Link href="/faq" class="nav-link" :class="{ 'nav-active': path === '/faq' }"
                    :aria-current="path === '/faq' ? 'page' : undefined" @click="menu = false"><Icon name="clipboard" />FAQ</Link>
                <div v-if="user" class="mt-2 grid gap-1 border-t border-line pt-2">
                    <Link v-for="[href, label, icon] in links" :key="href" :href="href" class="nav-link"
                        :class="{ 'nav-active': path === href }" :aria-current="path === href ? 'page' : undefined" @click="menu = false">
                        <Icon :name="icon" />{{ label }}
                    </Link>
                </div>
                <div v-if="user?.role === 'user'" class="mt-2 grid gap-1 border-t border-line pt-2">
                    <Link v-for="[shelf, label, icon] in readingLinks" :key="shelf"
                        :href="shelf === 'reading' ? '/reading-room' : '/reading-room?shelf=' + shelf" class="nav-link"
                        :class="{ 'nav-active': path === '/reading-room' && readingShelf === shelf }"
                        :aria-current="path === '/reading-room' && readingShelf === shelf ? 'page' : undefined" @click="menu = false">
                        <Icon :name="icon" />{{ label }}
                    </Link>
                </div>
            </nav>
        </ModalDialog>
    </div>
    <Toast :departing="logout.processing" />
</template>
