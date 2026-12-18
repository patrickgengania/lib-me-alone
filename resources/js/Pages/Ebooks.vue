<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import BookCover from '../Components/BookCover.vue';
import EmptyState from '../Components/EmptyState.vue';
import Icon from '../Components/Icon.vue';
import StudyShelf from '../Components/StudyShelf.vue';
import { loadGoogleEditions } from '../googleBooks';

const props = defineProps({ books: Array, filters: Object, notice: String, hasMore: Boolean, canSearchGoogle: Boolean, chart: Object, curatedShelf: Boolean });
const filters = reactive({ q: '', mode: 'free' });
const activeId = ref(null);
const loading = ref(false);
const availability = ref({});
const checking = ref(false);
const checkFailed = ref(false);
const labels = {
    full: 'Full book available',
    preview: 'Limited preview',
    none: 'No online preview',
};
const shelves = [
    ['trending', 'Trending Free', '/ebooks'],
    ['kids', 'Kids’ Books', '/ebooks?shelf=kids'],
    ['bestsellers', 'Bestsellers', '/ebooks?shelf=bestsellers'],
    ['classics', 'Classics', '/ebooks?shelf=classics'],
];
const activeShelf = computed(() => props.curatedShelf || !props.filters.query ? props.filters.shelf : null);
const editions = computed(() => props.books.map((book, index) => {
    const details = availability.value[book.id];
    const access = book.access || details?.access;
    return {
        ...book,
        category_id: index + 1,
        cover_url: book.cover_url || details?.cover_url,
        access,
        accessLabel: book.provider ? 'Free full book' : (labels[access?.state] || (checking.value ? 'Checking online access' : 'Access unconfirmed')),
        editionUrl: access?.details || (book.isbn
            ? 'https://books.google.com/books?vid=ISBN' + book.isbn
            : 'https://books.google.com/books?id=' + book.id),
    };
}));
const selected = computed(() => editions.value.find((book) => book.id === activeId.value));

watch(() => props.filters, (incoming) => {
    filters.q = incoming.query;
    filters.mode = incoming.mode;
}, { immediate: true });
watch(() => props.books, async (books, _previous, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    if (!books.some((book) => book.id === activeId.value)) activeId.value = books[0]?.id ?? null;
    availability.value = {};
    checkFailed.value = false;
    const ids = books.filter((book) => !book.access).map((book) => book.id);
    checking.value = ids.length > 0;
    if (!checking.value) return;

    try {
        const matches = await loadGoogleEditions(ids, { signal: controller.signal });
        if (!controller.signal.aborted) availability.value = matches;
    } catch {
        if (!controller.signal.aborted) checkFailed.value = true;
    } finally {
        if (!controller.signal.aborted) checking.value = false;
    }
}, { immediate: true });

function search() {
    router.get('/ebooks', { q: filters.q, mode: filters.mode, shelf: props.filters.shelf }, {
        preserveState: true,
        onStart: () => loading.value = true,
        onFinish: () => loading.value = false,
    });
}

function pageUrl(page) {
    return '/ebooks?' + new URLSearchParams({ q: props.filters.query, mode: props.filters.mode, shelf: props.filters.shelf, page });
}

async function select(id) {
    activeId.value = id;
    if (window.matchMedia('(max-width: 1023px)').matches) {
        await nextTick();
        document.getElementById('ebook-title')?.focus();
    }
}
</script>

<template>
    <AppShell title="eBooks" large-banner>
        <div class="study-titleline">
            <div><h1>eBooks</h1><p>{{ curatedShelf ? 'Read free full-text books from Project Gutenberg.' : 'Find digital editions and read available books on Google Books.' }}</p></div>
            <a v-if="!curatedShelf" href="https://books.google.com/" target="_blank" rel="noopener noreferrer" class="study-button study-button-quiet">Google Books <Icon name="external" :size="15" /></a>
        </div>

        <form class="study-controls study-ebook-controls" :class="{ 'study-ebook-controls-single': !canSearchGoogle }" aria-label="Search eBooks" @submit.prevent="search">
            <div>
                <label for="ebook-query">{{ curatedShelf ? 'Search this shelf by title or author' : (canSearchGoogle ? 'Search by title, author, or ISBN' : 'Search the shelves or enter an ISBN') }}</label>
                <div class="study-search-box">
                    <input id="ebook-query" v-model.trim="filters.q" type="search" maxlength="150" :placeholder="props.filters.shelf === 'kids' ? 'Peter Rabbit' : 'Pride and Prejudice'">
                    <button type="submit" :disabled="loading" :aria-busy="loading" aria-label="Search eBooks"><span v-if="loading" class="spinner" /><Icon v-else name="search" :size="18" /></button>
                </div>
            </div>
            <div v-if="canSearchGoogle">
                <label for="ebook-mode">Collection</label>
                <select id="ebook-mode" v-model="filters.mode" :disabled="loading" @change="search">
                    <option value="free">Free eBooks</option>
                    <option value="all">All eBooks</option>
                </select>
            </div>
        </form>
        <p v-if="notice" role="status" class="panel mb-4 p-3 text-sm text-muted">{{ notice }}</p>
        <nav aria-label="eBook shelves" class="mb-3 flex flex-wrap gap-2">
            <Link v-for="[shelf, label, url] in shelves" :key="shelf" :href="url" class="button"
                :class="shelf === activeShelf ? 'button-primary' : 'button-secondary'"
                :aria-current="shelf === activeShelf ? 'page' : undefined">{{ label }}</Link>
        </nav>
        <p v-if="chart" class="mb-3 text-sm text-muted">
            {{ chart.date }} · <a :href="chart.url" class="text-gold underline underline-offset-3" target="_blank" rel="noopener noreferrer">{{ chart.source }}</a>
        </p>

        <div class="study-workspace">
            <section aria-label="Digital bookshelf">
                <StudyShelf v-if="editions.length" compact :books="editions" :selected="activeId" @select="select" />
                <div v-else class="study-blank">
                    <EmptyState icon="search" title="No eBooks found" :description="curatedShelf ? 'Try a different title or author.' : 'Try a different title, author, or an exact ISBN.'">
                        <Link :href="shelves.find(([key]) => key === props.filters.shelf)?.[2] || '/ebooks'" class="study-button">Clear search</Link>
                    </EmptyState>
                </div>
                <div v-if="hasMore || props.filters.page > 1" class="study-pagination">
                    <span>Page {{ props.filters.page }}</span>
                    <nav aria-label="eBook pages">
                        <Link v-if="props.filters.page > 1" :href="pageUrl(props.filters.page - 1)" class="study-button">Back</Link>
                        <Link v-if="hasMore" :href="pageUrl(props.filters.page + 1)" class="study-button">More</Link>
                    </nav>
                </div>
            </section>

            <article v-if="selected" class="study-inspector" aria-labelledby="ebook-title">
                <div class="study-overview">
                    <BookCover :book="selected" class="study-detail-cover" />
                    <div class="study-overview-copy">
                        <p class="study-inspector-genre"><template v-if="selected.rank">No. {{ selected.rank }} · </template>{{ selected.provider || 'Google Books edition' }}</p>
                        <h2 id="ebook-title" tabindex="-1">{{ selected.title }}</h2>
                        <p v-if="selected.author" class="study-author">by {{ selected.author }}</p>
                        <p class="study-availability mt-3" :data-available="selected.access?.state === 'full'" aria-live="polite"><span />{{ selected.accessLabel }}</p>
                        <div class="study-overview-meta">
                            <p v-if="selected.publisher">{{ selected.publisher }}</p>
                            <p v-if="selected.publication_year">{{ selected.publication_year }}</p>
                            <p v-if="selected.pages">{{ selected.pages }} pages</p>
                            <p v-if="selected.isbn">ISBN {{ selected.isbn }}</p>
                        </div>
                    </div>
                </div>
                <p v-if="selected.description" class="study-description mt-4">{{ selected.description }}</p>
                <p v-if="checkFailed" class="mt-4 text-sm text-muted">Viewability could not be checked. You can still visit the Google Books edition.</p>
                <div class="study-inspector-actions">
                    <a v-if="selected.access?.state === 'full'" :href="selected.access.reader" target="_blank" rel="noopener noreferrer" class="study-button">{{ selected.provider ? 'Read for free' : 'Read on Google Books' }} <Icon name="external" :size="15" /></a>
                    <a v-else-if="selected.access?.state === 'preview'" :href="selected.access.reader" target="_blank" rel="noopener noreferrer" class="study-google-preview">
                        <img src="https://www.google.com/intl/en/googlebooks/images/gbs_preview_button1.gif" alt="Google Preview">
                    </a>
                    <a v-if="!selected.provider" :href="selected.editionUrl" target="_blank" rel="noopener noreferrer" class="study-button study-button-quiet">Edition on Google Books <Icon name="external" :size="15" /></a>
                </div>
                <p class="mt-4 text-xs text-muted">{{ selected.provider ? 'Check Project Gutenberg’s edition page for copyright information in your country.' : 'Online access can vary by country' }}<span v-if="selected.access?.country">. Search access reported for {{ selected.access.country }}</span><template v-if="!selected.provider">.</template></p>
            </article>
        </div>
    </AppShell>
</template>
