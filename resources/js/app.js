import '../css/app.css';
import { createApp, h, nextTick } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';

let currentPath = window.location.pathname;
router.on('navigate', () => {
    const path = window.location.pathname;
    if (path !== currentPath) {
        currentPath = path;
        nextTick(() => document.getElementById('main-content')?.focus({ preventScroll: true }));
    }
});

createInertiaApp({
    title: (title) => title ? title + ' · Lib Me Alone' : 'Lib Me Alone',
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/*.vue');
        return pages['./Pages/' + name + '.vue']();
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
    progress: { color: '#c5a059', showSpinner: false },
});
