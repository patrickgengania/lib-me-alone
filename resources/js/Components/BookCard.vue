<script setup>
import { Link } from '@inertiajs/vue3';
import BookCover from './BookCover.vue';
import StatusBadge from './StatusBadge.vue';
import Icon from './Icon.vue';
defineProps({ book: { type: Object, required: true }, heading: { type: String, default: 'h2' } });
</script>

<template>
    <article class="panel flex min-w-0 flex-col overflow-hidden">
        <div class="flex h-52 items-center justify-center bg-workspace p-4"><BookCover :book="book" class="h-full w-auto" /></div>
        <div class="flex grow flex-col items-start p-4">
            <p class="text-xs font-semibold text-gold">{{ book.category?.name }}</p>
            <component :is="heading" class="mt-1 text-lg leading-snug font-semibold wrap-anywhere">{{ book.title }}</component>
            <p class="mt-1 mb-3 text-sm text-muted">{{ book.author }}</p>
            <StatusBadge :status="book.available_quantity > 0 ? 'available' : 'unavailable'" />
            <Link :href="'/user/books/' + book.id" class="button button-plain mt-auto -ml-2.5 translate-y-1 text-gold" :aria-label="'View ' + book.title">View details <Icon name="arrow" :size="16" /></Link>
        </div>
    </article>
</template>
