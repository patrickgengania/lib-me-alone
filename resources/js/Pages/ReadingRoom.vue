<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import BookCover from '../Components/BookCover.vue';
import EmptyState from '../Components/EmptyState.vue';
import Icon from '../Components/Icon.vue';
import PageTitle from '../Components/PageTitle.vue';
import Pagination from '../Components/Pagination.vue';
import ReadingListActions from '../Components/ReadingListActions.vue';
import StudyEntryDialog from '../Components/StudyEntryDialog.vue';
import { dateLabel } from '../format';

defineProps({ books: Object, shelves: Object, shelf: String, readingStatuses: Object, catalogUrl: String });
const selected = ref(null);
const icons = { reading: 'reading', favorites: 'heart', reading_list: 'bookmark', finished: 'check' };
const empty = {
    reading: ['No books in progress', 'Open a book in the catalog and set its status to Currently reading.'],
    favorites: ['No favorites yet', 'Choose Add to favorites on a book you want to keep close.'],
    reading_list: ['Your reading list is empty', 'Save a title to your reading list to find it here later.'],
    finished: ['No finished books yet', 'Set a book’s reading status to Finished and it will appear here.'],
};
</script>

<template>
    <AppShell title="Reading Room">
        <PageTitle title="Reading Room">
            <template #actions>
                <Link :href="catalogUrl" class="button button-secondary">Browse catalog</Link>
            </template>
        </PageTitle>

        <nav aria-label="Reading shelves" class="mb-5 flex flex-wrap gap-2">
            <Link v-for="(label, key) in shelves" :key="key" :href="'/reading-room?shelf=' + key"
                class="button gap-2" :class="key === shelf ? 'button-primary' : 'button-secondary'"
                :aria-current="key === shelf ? 'page' : undefined" preserve-scroll>
                <Icon :name="icons[key]" :size="17" />{{ label }}
            </Link>
        </nav>

        <section :aria-label="shelves[shelf]">
            <ul v-if="books.data.length" class="grid gap-3 lg:grid-cols-2">
                <li v-for="book in books.data" :key="book.id" class="panel flex min-w-0 items-start gap-3 p-3 sm:gap-4 sm:p-4">
                    <Link :href="catalogUrl + '/' + book.id" class="w-14 shrink-0 sm:w-20" :aria-label="'Book details for ' + book.title">
                        <BookCover :book="book" small />
                    </Link>
                    <div class="min-w-0 flex-1">
                        <h2 class="section-title wrap-anywhere">
                            <Link :href="catalogUrl + '/' + book.id" class="hover:underline">{{ book.title }}</Link>
                        </h2>
                        <p class="wrap-anywhere text-sm text-muted">{{ book.author }}</p>
                        <p v-if="book.reading_entries[0]?.finished_on && book.reading_entries[0].status === 'finished'" class="mt-2 text-xs text-muted">
                            Finished {{ dateLabel(book.reading_entries[0].finished_on) }}
                        </p>
                        <div class="mt-2 flex flex-wrap items-center gap-x-2">
                            <button type="button" class="record-link" @click="selected = book">Edit reading details</button>
                            <ReadingListActions :url="catalogUrl + '/' + book.id + '/saved'" :favorite="book.is_favorite" :reading-list="book.is_on_reading_list" />
                        </div>
                    </div>
                </li>
            </ul>
            <div v-else class="panel">
                <EmptyState :icon="icons[shelf]" :title="empty[shelf][0]" :description="empty[shelf][1]" />
            </div>
            <Pagination :page="books" />
        </section>

        <StudyEntryDialog :mode="selected ? 'reading' : null" :book="selected" :base="catalogUrl" :statuses="readingStatuses" @close="selected = null" />
    </AppShell>
</template>
