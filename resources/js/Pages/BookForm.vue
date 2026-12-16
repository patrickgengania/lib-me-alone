<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import BookCover from '../Components/BookCover.vue';
import FormErrors from '../Components/FormErrors.vue';
import FormField from '../Components/FormField.vue';
import Icon from '../Components/Icon.vue';
import PageTitle from '../Components/PageTitle.vue';
import SubmitButton from '../Components/SubmitButton.vue';

const props = defineProps({ book: Object, categories: Array });
const editing = computed(() => Boolean(props.book));
const returnTo = computed(() => editing.value ? '/admin/books/' + props.book.id : '/admin/books');
const categoryOptions = computed(() => [{ value: '', label: 'Choose a category' }, ...props.categories.map((category) => ({ value: category.id, label: category.name }))]);
const statusOptions = [{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }];
const formatOptions = [
    { value: '', label: 'Unspecified' },
    { value: 'hardcover', label: 'Hardcover' }, { value: 'paperback', label: 'Paperback' },
    { value: 'ebook', label: 'eBook' }, { value: 'audiobook', label: 'Audiobook' },
];
const form = useForm({
    title: props.book?.title || '',
    author: props.book?.author || '',
    isbn: props.book?.isbn || '',
    category_id: props.book?.category_id || '',
    publisher: props.book?.publisher || '',
    publication_year: props.book?.publication_year ?? '',
    quantity: props.book?.quantity ?? 1,
    description: props.book?.description || '',
    status: props.book?.status || 'active',
    cover_image: null,
    format: props.book?.format || '',
    pages: props.book?.pages ?? '',
    call_number: props.book?.call_number || '',
    acquisition_source: props.book?.acquisition_source || '',
    acquisition_price: props.book?.acquisition_price ?? '',
    tags: props.book?.tags || '',
    catalog_rating: props.book?.catalog_rating ?? '',
});
const lookupState = ref('');
const lookingUp = ref(false);
let lastLookup = '';
async function lookup(force = false) {
    const isbn = form.isbn.replace(/[\s-]+/g, '').toUpperCase();
    if (!/^(?:\d{9}[\dX]|\d{13})$/.test(isbn) || lookingUp.value || (!force && isbn === lastLookup)) return;

    lastLookup = isbn;
    lookingUp.value = true;
    lookupState.value = 'Looking up ISBN…';
    try {
        const response = await fetch('/admin/books/isbn-lookup?' + new URLSearchParams({ isbn }), {
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error();
        const metadata = await response.json();
        if (form.isbn.replace(/[\s-]+/g, '').toUpperCase() !== isbn) return;
        for (const key of ['title', 'author', 'publisher', 'publication_year', 'description', 'pages']) {
            if (!form[key] && metadata[key]) form[key] = metadata[key];
        }
        lookupState.value = 'Metadata found. Review the details before saving.';
    } catch {
        lookupState.value = 'ISBN lookup found no metadata. Enter the details manually or retry.';
    } finally {
        lookingUp.value = false;
    }
}

function submit() {
    form.transform((data) => {
        if (!editing.value) return data;
        const { quantity, ...details } = data;
        return Number(quantity) === props.book.quantity
            ? { ...details, _method: 'patch' }
            : { ...details, quantity, expected_quantity: props.book.quantity, _method: 'patch' };
    }).post(editing.value ? returnTo.value : '/admin/books', { forceFormData: true, preserveScroll: true });
}
</script>

<template>
    <AppShell :title="editing ? 'Edit book' : 'Add book'">
        <Link :href="returnTo" class="record-link mb-2 gap-2 pl-0"><Icon name="left" :size="16" />{{ editing ? 'Back to book details' : 'Back to books' }}</Link>
        <PageTitle :title="editing ? 'Edit book' : 'Add a book'" description="Enter the catalog details and the number of copies the library owns." />
        <form class="grid max-w-5xl items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]" novalidate @submit.prevent="submit">
            <section class="panel p-5 sm:p-6">
                <FormErrors :errors="form.errors" />
                <h2 class="section-title mb-4">Bibliographic details</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField id="title" v-model="form.title" label="Title" maxlength="180" :error="form.errors.title" required class="sm:col-span-2" />
                    <FormField id="author" v-model="form.author" label="Author" maxlength="160" :error="form.errors.author" required />
                    <div @focusout="!editing && lookup()">
                        <FormField id="isbn" v-model="form.isbn" label="ISBN" maxlength="25" hint="ISBN-10 or ISBN-13. Hyphens are accepted." :error="form.errors.isbn" required />
                        <button type="button" class="record-link" :disabled="lookingUp" @click="lookup(true)">Look up ISBN</button>
                        <p v-if="lookupState" class="text-sm text-muted" role="status">{{ lookupState }}</p>
                    </div>
                    <FormField id="publisher" v-model="form.publisher" label="Publisher" maxlength="160" :error="form.errors.publisher" required />
                    <FormField id="publication_year" v-model="form.publication_year" type="number" label="Publication year" min="1" :max="new Date().getFullYear() + 1" :error="form.errors.publication_year" required />
                    <div class="sm:col-span-2">
                        <FormField id="category_id" v-model="form.category_id" label="Category" :options="categoryOptions" :error="form.errors.category_id" required />
                        <Link v-if="!categories.length" href="/admin/categories" class="record-link pl-0">Create a category first</Link>
                    </div>
                    <FormField id="description" v-model="form.description" type="textarea" label="Description" maxlength="8000" :error="form.errors.description" required class="sm:col-span-2" />
                    <h2 class="section-title mt-2 sm:col-span-2">Edition and acquisition</h2>
                    <FormField id="format" v-model="form.format" label="Format" :options="formatOptions" :error="form.errors.format" />
                    <FormField id="pages" v-model="form.pages" type="number" label="Pages" min="1" max="50000" :error="form.errors.pages" />
                    <FormField id="call_number" v-model="form.call_number" label="Call number" maxlength="48" :error="form.errors.call_number" />
                    <FormField id="catalog_rating" v-model="form.catalog_rating" type="number" label="Catalog rating" min="1" max="5" :error="form.errors.catalog_rating" />
                    <FormField id="acquisition_source" v-model="form.acquisition_source" label="Acquisition source" maxlength="100" :error="form.errors.acquisition_source" />
                    <FormField id="acquisition_price" v-model="form.acquisition_price" type="number" label="Acquisition cost (USD)" min="0" step="0.01" :error="form.errors.acquisition_price" />
                    <FormField id="tags" v-model="form.tags" label="Tags" maxlength="250" :error="form.errors.tags" class="sm:col-span-2" />
                </div>
            </section>
            <div class="grid gap-5">
                <section class="panel space-y-4 p-5 sm:p-6">
                    <h2 class="section-title">Inventory</h2>
                    <FormField id="quantity" v-model="form.quantity" type="number" label="Total copies" :min="book?.quantity ?? 0" max="100000" :error="form.errors.quantity" required />
                    <Link v-if="editing" :href="returnTo" class="record-link">Retire specific barcodes in book details</Link>
                    <FormField id="status" v-model="form.status" label="Catalog status" :options="statusOptions" hint="Inactive titles are hidden from the member catalog." :error="form.errors.status" required />
                </section>
                <section class="panel space-y-4 p-5 sm:p-6">
                    <h2 class="section-title">Cover</h2>
                    <BookCover v-if="book?.cover_url" :book="book" class="w-20" />
                    <FormField id="cover_image" type="file" label="Cover image" accept="image/jpeg,image/png,image/webp" hint="Optional. JPG, PNG or WebP, up to 2 MB." :error="form.errors.cover_image" @file="form.cover_image = $event" />
                    <progress v-if="form.progress" class="w-full accent-brass" :value="form.progress.percentage" max="100" aria-label="Cover upload progress" />
                </section>
                <div class="flex flex-wrap justify-end gap-2">
                    <Link :href="returnTo" class="button button-secondary">Cancel</Link>
                    <SubmitButton :busy="form.processing" :disabled="!categories.length">{{ editing ? 'Save changes' : 'Add book' }}</SubmitButton>
                </div>
            </div>
        </form>
    </AppShell>
</template>
