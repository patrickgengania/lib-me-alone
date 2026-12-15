<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Icon from './Icon.vue';
const props = defineProps({ page: { type: Object, required: true } });
const pages = computed(() => props.page.links.slice(1, -1));
</script>

<template>
    <div v-if="page.total > 0" class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3 text-sm sm:px-5">
        <p v-if="page.from" class="text-muted" aria-live="polite">Showing <strong class="text-ink">{{ page.from }}–{{ page.to }}</strong> of <strong class="text-ink">{{ page.total }}</strong></p>
        <p v-else class="text-muted">This page no longer has records.</p>
        <Link v-if="!page.from" :href="page.last_page_url" class="button button-secondary">Go to last page</Link>
        <nav v-else-if="page.last_page > 1" aria-label="Pagination" class="flex flex-wrap items-center gap-1">
            <Link v-if="page.prev_page_url" :href="page.prev_page_url" class="icon-button" aria-label="Previous page" preserve-scroll><Icon name="previous" :size="17" /></Link>
            <template v-for="(item, index) in pages" :key="index">
                <Link v-if="item.url" :href="item.url" class="icon-button hidden sm:inline-flex" :class="{ 'bg-accent-panel font-bold text-gold': item.active }" :aria-current="item.active ? 'page' : undefined" :aria-label="'Page ' + item.label" preserve-scroll>{{ item.label }}</Link>
                <span v-else class="hidden px-2 text-muted sm:inline">{{ item.label }}</span>
            </template>
            <span class="px-2 sm:hidden">Page {{ page.current_page }} of {{ page.last_page }}</span>
            <Link v-if="page.next_page_url" :href="page.next_page_url" class="icon-button" aria-label="Next page" preserve-scroll><Icon name="next" :size="17" /></Link>
        </nav>
    </div>
</template>
