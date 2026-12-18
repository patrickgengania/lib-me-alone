<script setup>
import { computed, nextTick, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import BookCover from './BookCover.vue';
import Icon from './Icon.vue';
import ReadingListActions from './ReadingListActions.vue';
import { dateLabel } from '../format';

const props = defineProps({ book: { type: Object, required: true }, base: String, admin: Boolean, signedIn: Boolean, formats: Object, statuses: Object });
defineEmits(['edit', 'remove', 'borrow']);
const paper = ref('letter');
const reading = computed(() => props.book.reading_entries?.[0]);
const note = computed(() => props.admin ? props.book.librarian_notes : reading.value?.review);
const loan = computed(() => props.book.borrowings?.[0]);
const rating = computed(() => reading.value?.rating || props.book.catalog_rating || 0);
const available = computed(() => props.book.status === 'active' && props.book.available_quantity > 0);
const dates = computed(() => {
    if (reading.value?.started_on && reading.value?.finished_on) {
        return dateLabel(reading.value.started_on) + ' – ' + dateLabel(reading.value.finished_on);
    }
    if (reading.value?.started_on) return 'Started ' + dateLabel(reading.value.started_on);
    if (reading.value?.finished_on) return 'Finished ' + dateLabel(reading.value.finished_on);
    return loan.value?.due_date ? 'Due ' + dateLabel(loan.value.due_date) : null;
});
const duration = computed(() => {
    if (reading.value?.status !== 'finished' || !reading.value.started_on || !reading.value.finished_on) return null;
    const days = 1 + Math.round((Date.parse(reading.value.finished_on) - Date.parse(reading.value.started_on)) / 86_400_000);
    return 'Finished in ' + days + (days === 1 ? ' day' : ' days');
});
const source = computed(() => [
    props.book.acquisition_source,
    props.book.acquisition_price !== null && props.book.acquisition_price !== undefined
        ? new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(props.book.acquisition_price) : null,
].filter(Boolean).join(' · '));
async function print(size) {
    paper.value = size;
    await nextTick();
    window.print();
}
</script>

<template>
    <div class="study-inspector-area">
        <article id="book-inspector" class="study-inspector" tabindex="-1" :data-paper="paper" aria-labelledby="inspector-book-title">
            <div :key="book.id" class="study-inspector-content">
                <div class="study-overview">
                    <BookCover :book="book" class="study-detail-cover" />
                    <div class="study-overview-copy">
                        <p class="study-inspector-genre">{{ book.category?.name }}</p>
                        <h2 id="inspector-book-title">{{ book.title }}</h2>
                        <p class="study-author">by {{ book.author }}</p>
                        <div class="study-rating">
                            <span class="study-stars" role="img" :aria-label="rating ? (reading?.rating ? 'Your rating: ' : 'Catalog rating: ') + rating + ' of 5 stars' : 'Unrated'">
                                <Icon v-for="star in 5" :key="star" name="star" :size="16" :class="{ 'study-star-filled': star <= rating }" />
                            </span>
                            <button v-if="signedIn" type="button" class="study-quote" aria-label="Edit reading details" title="Edit reading details" @click="$emit('edit', 'reading')"><Icon name="quote" :size="16" /></button>
                        </div>
                        <p class="study-availability" :data-available="available">
                            <span />
                            {{ book.status === 'inactive' ? 'Inactive' : (available ? 'Available' : 'Unavailable') }}
                            <template v-if="book.quantity"> · {{ book.available_quantity }} of {{ book.quantity }} copies</template>
                        </p>
                        <div class="study-overview-meta">
                            <p v-if="admin && loan?.user">Borrowed by {{ loan.user.name }}<span v-if="book.borrowings.length > 1"> +{{ book.borrowings.length - 1 }}</span></p>
                            <p v-else-if="!admin && loan">{{ loan.status === 'pending' ? 'Request pending' : 'On loan to you' }}</p>
                            <p v-if="reading?.status">{{ duration || statuses[reading.status] }}</p>
                            <p v-if="dates">{{ dates }}</p>
                            <p v-if="book.format">{{ formats[book.format] }}</p>
                            <p v-if="source">From: {{ source }}</p>
                            <p v-if="book.call_number">Call no. {{ book.call_number }}</p>
                        </div>
                    </div>
                </div>

                <div v-if="book.tags" class="study-tags">
                    <span v-for="tag in [...new Set(book.tags.split(',').map((value) => value.trim()).filter(Boolean))]" :key="tag">{{ tag }}</span>
                </div>

                <div class="study-detail-grid">
                    <section aria-labelledby="study-about">
                        <h3 id="study-about">About the book</h3>
                        <dl class="study-facts">
                            <div><dt>Published</dt><dd>{{ book.publication_year }}</dd></div>
                            <div v-if="book.pages"><dt>Length</dt><dd>{{ book.pages }} pages</dd></div>
                            <div><dt>Genre</dt><dd>{{ book.category?.name }}</dd></div>
                            <div><dt>ISBN</dt><dd>{{ book.isbn }}</dd></div>
                        </dl>
                        <p class="study-description">{{ book.description }}</p>
                    </section>
                    <section v-if="signedIn" :aria-labelledby="admin ? 'study-notes' : 'study-review'">
                        <h3 :id="admin ? 'study-notes' : 'study-review'">{{ admin ? 'Librarian notes' : 'Your review' }}</h3>
                        <button class="study-note" type="button" @click="$emit('edit', admin ? 'notes' : 'reading')">
                            <span v-if="note">{{ note }}</span>
                            <span v-else>{{ admin ? 'Add a condition or catalog note' : 'Add a private review' }}</span>
                            <span class="study-note-edit">{{ note ? 'Edit' : 'Add' }}</span>
                        </button>
                        <p v-if="note" class="study-print-note">{{ note }}</p>
                    </section>
                    <section v-else aria-labelledby="study-edition">
                        <h3 id="study-edition">Edition</h3>
                        <dl class="study-facts">
                            <div><dt>Publisher</dt><dd>{{ book.publisher }}</dd></div>
                        </dl>
                    </section>
                </div>

                <div class="study-inspector-actions">
                    <Link :href="'/ebooks?q=' + encodeURIComponent(book.isbn)" class="study-button study-button-quiet">Google Books edition</Link>
                    <template v-if="admin">
                        <Link :href="base + '/' + book.id" class="study-button">Manage copies</Link>
                        <Link :href="base + '/' + book.id + '/edit'" class="study-button">Edit details</Link>
                        <Link :href="'/admin/borrowings?q=' + book.isbn" class="study-button study-button-quiet">Circulation</Link>
                        <button class="study-button study-button-quiet" type="button" :aria-label="'Remove ' + book.title" @click="$emit('remove')">Remove</button>
                    </template>
                    <template v-else-if="signedIn">
                        <button v-if="available && !loan" class="study-button" type="button" @click="$emit('borrow')">Request to borrow</button>
                        <Link v-else-if="loan" href="/user/borrowings" class="study-button">View request or loan</Link>
                        <Link :href="base + '/' + book.id" class="study-button study-button-quiet">{{ available ? 'Book details' : 'Reservation options' }}</Link>
                    </template>
                </div>
                <ReadingListActions v-if="signedIn" class="mt-2" :url="base + '/' + book.id + '/saved'"
                    :favorite="book.is_favorite" :reading-list="book.is_on_reading_list" />
            </div>
        </article>
        <footer class="study-print" aria-label="Print book card">
            <Icon name="printer" :size="15" /> <span>Save as PDF</span>
            <button type="button" @click="print('letter')">US Letter</button>
            <button type="button" @click="print('a4')">A4</button>
        </footer>
    </div>
</template>
