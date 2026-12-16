<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import ActionDialog from '../Components/ActionDialog.vue';
import AppShell from '../Components/AppShell.vue';
import EmptyState from '../Components/EmptyState.vue';
import Icon from '../Components/Icon.vue';
import FormErrors from '../Components/FormErrors.vue';
import StudyEntryDialog from '../Components/StudyEntryDialog.vue';
import StudyInspector from '../Components/StudyInspector.vue';
import StudyShelf from '../Components/StudyShelf.vue';

const props = defineProps({
    admin: Boolean, books: { type: Object, required: true }, categories: Array,
    filters: Object, formats: Object, readingStatuses: Object, year: Number, catalogUrl: String, savedSearches: Array,
});
const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth?.user));
const base = computed(() => props.admin ? '/admin/books' : '/user/books');
const filters = reactive({ show: '', category: '', format: '', stars: '', q: '' });
const processing = ref(false);
const activeId = ref(null);
const editing = ref(null);
const action = ref(null);
const selected = computed(() => props.books.data.find((book) => book.id === activeId.value));
const shows = computed(() => [
    ['', 'All books'], ...(signedIn.value ? Object.entries(props.readingStatuses) : []),
    ['newly_added', 'Newly added (30 days)'],
    ...(signedIn.value ? [['favorites', 'Favorites'], ['reading_list', 'Reading list']] : []),
    ...(props.admin ? [['low_stock', 'Low stock']] : []),
    ['checked_out', 'Checked out'], ['available', 'Available'], ['unavailable', 'Unavailable'],
]);
const searchName = useForm({ name: '' });
const imported = useForm({ catalog: null });
const importInput = ref(null);

function saveSearch() {
    searchName.transform((data) => ({ ...filters, ...data })).post('/user/saved-searches', {
        preserveScroll: true, onSuccess: () => searchName.reset(),
    });
}
function importCatalog() {
    imported.post('/admin/books/import', {
        preserveScroll: true,
        onSuccess: () => {
            imported.reset();
            if (importInput.value) importInput.value.value = '';
        },
    });
}

const hasFilters = computed(() => Object.entries(props.filters).some(([key, value]) => key !== 'page' && value));

watch(() => props.filters, (incoming) => {
    for (const key of Object.keys(filters)) filters[key] = incoming[key] ?? '';
    if (!filters.show && incoming.availability) filters.show = incoming.availability;
}, { immediate: true });

watch(() => props.books.data, (books) => {
    if (!books.some((book) => book.id === activeId.value)) {
        activeId.value = (books.find((book) => book.title === 'Beach Read') || books[0])?.id ?? null;
    }
}, { immediate: true });

function filter(clear = false) {
    const values = clear ? {} : Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
    router.get(props.catalogUrl, values, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => processing.value = true,
        onFinish: () => processing.value = false,
    });
}

async function select(id) {
    activeId.value = id;
    if (window.matchMedia('(max-width: 1023px)').matches) {
        await nextTick();
        const card = document.getElementById('book-inspector');
        card?.focus({ preventScroll: true });
        card?.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
    }
}

function openAction(kind) {
    const book = selected.value;
    action.value = kind === 'borrow' ? {
        title: 'Request this book?',
        description: 'Send a borrowing request for “' + book.title + '” to the library desk. Pending requests do not reserve a physical copy until approved.',
        label: 'Send request', url: base.value + '/' + book.id + '/borrow', method: 'post',
    } : {
        title: 'Remove book?',
        description: 'Remove “' + book.title + '” from the catalog? Completed loan history will remain available.',
        label: 'Remove book', url: base.value + '/' + book.id, method: 'delete', danger: true,
    };
}
</script>

<template>
    <AppShell title="Library" large-banner>
        <div class="study-titleline">
            <div>
                <h1>Library</h1>
                <p aria-live="polite">{{ books.total }} {{ books.total === 1 ? 'book' : 'books' }} on the shelf <span aria-hidden="true">·</span> Year: {{ year }}</p>
            </div>
            <Link v-if="admin" href="/admin/books/create" class="study-button"><Icon name="plus" :size="16" />Add book</Link>
        </div>

        <details v-if="admin" class="panel mb-4 p-4">
            <summary class="cursor-pointer font-semibold">Import catalog CSV</summary>
            <form class="mt-3 space-y-3" @submit.prevent="importCatalog">
                <p class="text-sm text-muted">Use up to 500 rows with columns isbn, title, author, publisher, publication_year, description, category_id, and quantity.</p>
                <p class="text-xs text-muted">Category IDs · {{ categories.map((category) => category.id + ' ' + category.name).join(', ') }}</p>
                <FormErrors :errors="imported.errors" />
                <label for="catalog-import" class="sr-only">Catalog CSV file</label>
                <input id="catalog-import" ref="importInput" type="file" accept=".csv,text/csv" class="field" required @change="imported.catalog = $event.target.files[0] || null">
                <button class="button button-primary" type="submit" :disabled="imported.processing">Import CSV</button>
            </form>
        </details>

        <details v-else-if="signedIn" class="panel mb-4 p-4">
            <summary class="cursor-pointer font-semibold">Saved searches</summary>
            <form class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="saveSearch">
                <div>
                    <label for="saved-search-name" class="text-sm text-muted">Name this search</label>
                    <input id="saved-search-name" v-model.trim="searchName.name" class="field" maxlength="100" required>
                </div>
                <button type="submit" class="button button-secondary" :disabled="searchName.processing">Save current search</button>
                <FormErrors :errors="searchName.errors" />
            </form>
            <ul v-if="savedSearches?.length" class="mt-2 divide-y divide-line">
                <li v-for="search in savedSearches" :key="search.id" class="flex flex-wrap items-center gap-2">
                    <Link :href="catalogUrl" :data="search.filters" class="record-link">{{ search.name }}</Link>
                    <button type="button" class="record-link text-danger" :aria-label="'Remove saved search ' + search.name" @click="router.delete('/user/saved-searches/' + search.id, { preserveScroll: true })">Remove</button>
                </li>
            </ul>
        </details>

        <form class="study-controls" aria-label="Filter library books" @submit.prevent="filter()">
            <div class="study-filters">
                <div>
                    <label for="study-show">Show</label>
                    <select id="study-show" v-model="filters.show" :disabled="processing" @change="filter()">
                        <option v-for="[value, label] in shows" :key="value" :value="value">{{ label }}</option>
                    </select>
                </div>
                <div>
                    <label for="study-genre">Genre</label>
                    <select id="study-genre" v-model="filters.category" :disabled="processing" @change="filter()">
                        <option value="">All genres</option>
                        <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                    </select>
                </div>
                <div>
                    <label for="study-format">Format</label>
                    <select id="study-format" v-model="filters.format" :disabled="processing" @change="filter()">
                        <option value="">All formats</option>
                        <option v-for="(label, value) in formats" :key="value" :value="value">{{ label }}</option>
                    </select>
                </div>
                <div>
                    <label for="study-stars">Stars</label>
                    <select id="study-stars" v-model="filters.stars" :disabled="processing" @change="filter()">
                        <option value="">Any rating</option>
                        <option v-for="stars in [5, 4, 3, 2, 1]" :key="stars" :value="stars">{{ stars }} {{ stars === 1 ? 'star' : 'stars' }}</option>
                    </select>
                </div>
            </div>
            <div class="study-search-controls">
                <div>
                    <label for="study-search">Search</label>
                    <div class="study-search-box">
                        <input id="study-search" v-model.trim="filters.q" type="search" maxlength="160" placeholder="Title, author, or ISBN">
                        <button type="submit" :disabled="processing" aria-label="Apply search" title="Apply search">
                            <span v-if="processing" class="spinner" aria-hidden="true" />
                            <Icon v-else name="search" :size="18" />
                        </button>
                    </div>
                </div>
                <div>
                    <label for="study-selected">Book</label>
                    <select id="study-selected" v-model="activeId" :disabled="!books.data.length" @change="select(activeId)">
                        <option v-if="!books.data.length" :value="null">No matching books</option>
                        <option v-for="book in books.data" :key="book.id" :value="book.id">{{ book.title }}</option>
                    </select>
                </div>
            </div>
        </form>

        <div class="study-workspace">
            <section aria-label="Books on the shelf" :aria-busy="processing">
                <StudyShelf v-if="books.data.length" :books="books.data" :selected="activeId" @select="select" />
                <div v-else class="study-blank">
                    <EmptyState icon="search" title="No books found" description="Try a different search or change the shelf filters.">
                        <button v-if="hasFilters" type="button" class="study-button" @click="filter(true)">Clear filters</button>
                    </EmptyState>
                </div>

                <div class="study-pagination">
                    <span v-if="books.from">{{ books.from }}–{{ books.to }} of {{ books.total }}</span>
                    <span v-else>{{ books.total }} titles</span>
                    <nav aria-label="Shelf pages">
                        <Link v-if="books.prev_page_url" :href="books.prev_page_url" class="study-button" preserve-scroll><Icon name="previous" :size="17" />Back</Link>
                        <button v-else type="button" class="study-button" disabled><Icon name="previous" :size="17" />Back</button>
                        <Link v-if="books.next_page_url" :href="books.next_page_url" class="study-button" preserve-scroll>More<Icon name="next" :size="17" /></Link>
                        <button v-else type="button" class="study-button" disabled>More<Icon name="next" :size="17" /></button>
                    </nav>
                    <button v-if="hasFilters && books.data.length" type="button" class="study-clear" @click="filter(true)">Clear filters</button>
                </div>
            </section>

            <section :aria-label="selected ? 'Selected book' : 'Book details'">
                <a v-if="selected" href="#study-shelf" class="study-back-to-shelf"><Icon name="left" :size="15" />Back to shelf</a>
                <StudyInspector v-if="selected" :book="selected" :base="base" :admin="admin" :signed-in="signedIn" :formats="formats" :statuses="readingStatuses"
                    @edit="editing = $event" @borrow="openAction('borrow')" @remove="openAction('remove')" />
                <div v-else class="study-inspector study-empty-inspector"><p>Select a book to view its details.</p></div>
            </section>
        </div>

        <StudyEntryDialog v-if="signedIn" :mode="editing" :book="selected" :base="base" :statuses="readingStatuses" @close="editing = null" />
        <ActionDialog v-if="signedIn" :action="action" @close="action = null" />
    </AppShell>
</template>
