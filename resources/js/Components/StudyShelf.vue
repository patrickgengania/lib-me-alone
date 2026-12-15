<script setup>
import { computed } from 'vue';
import BookCover from './BookCover.vue';
import Icon from './Icon.vue';

const props = defineProps({ books: { type: Array, required: true }, selected: [Number, String], compact: Boolean });
defineEmits(['select']);
const shelves = computed(() => {
    const rows = props.compact ? Math.ceil(props.books.length / 8) : 4;
    const decoration = new Map([[6, 'hourglass'], [13, 'globe'], [21, 'reading'], [30, 'candle']].slice(0, rows * 8 - props.books.length));
    let next = 0;
    return Array.from({ length: rows }, (_, row) => Array.from({ length: 8 }, (_, slot) => {
        const prop = decoration.get(row * 8 + slot);
        return prop ? { prop } : props.books[next++];
    }));
});

function state(book) {
    if (book.accessLabel) return book.accessLabel;
    if (book.borrowings?.length) return book.borrowings[0].status === 'borrowed' ? 'On loan' : 'Request pending';
    const reading = book.reading_entries?.[0]?.status;
    if (reading === 'finished') return 'Finished reading';
    if (reading === 'reading') return 'Currently reading';
    if (reading === 'wishlist') return 'On wishlist';
    return book.status === 'active' && book.available_quantity > 0 ? 'Available' : 'Unavailable';
}
</script>

<template>
    <div id="study-shelf" class="study-case" role="region" tabindex="-1" aria-label="Wooden bookshelf">
        <div v-for="(shelf, row) in shelves" :key="row" class="study-tier">
            <template v-for="(book, slot) in shelf" :key="book?.id ?? 'slot-' + slot">
                <button v-if="book?.id" type="button" class="study-book" :class="{ 'study-book-selected': selected === book.id }"
                    :aria-pressed="selected === book.id" :aria-label="book.title + ', ' + state(book)" :title="book.title + ' · ' + state(book)" @click="$emit('select', book.id)">
                    <span class="study-slot-status" :class="{ 'study-slot-filled': selected === book.id || state(book) === 'Finished reading' }">
                        <Icon v-if="selected === book.id || state(book) === 'Finished reading'" name="check" :size="11" />
                        <span v-else-if="state(book) !== 'Available'" class="study-slot-dot" />
                    </span>
                    <span class="study-book-volume" aria-hidden="true">
                        <span class="study-book-pages" />
                        <BookCover :book="book" class="study-shelf-cover" />
                    </span>
                </button>
                <span v-else class="study-empty-slot" aria-hidden="true">
                    <img v-if="book?.prop" class="study-prop" :src="'/images/study-' + book.prop + '.webp'" alt="" loading="lazy">
                </span>
            </template>
        </div>
    </div>
</template>
