<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import ActionDialog from '../Components/ActionDialog.vue';
import AppShell from '../Components/AppShell.vue';
import BookCover from '../Components/BookCover.vue';
import Icon from '../Components/Icon.vue';
import PageTitle from '../Components/PageTitle.vue';
import StatusBadge from '../Components/StatusBadge.vue';

const props = defineProps({ book: { type: Object, required: true }, admin: Boolean, openLoan: Boolean });
const action = ref(null);
const base = computed(() => props.admin ? '/admin/books' : '/user/books');
const bookPath = computed(() => base.value + '/' + props.book.id);
const available = computed(() => props.book.available_quantity > 0 && props.book.status === 'active');
const details = computed(() => [
    ['ISBN', props.book.isbn], ['Publisher', props.book.publisher], ['Publication year', props.book.publication_year],
    ['Category', props.book.category.name], ['Copies available', props.book.available_quantity + ' of ' + props.book.quantity],
]);

function borrow() {
    action.value = {
        title: 'Request this book?', description: 'Send a request for “' + props.book.title + '” to the library desk. Once approved, the loan is due in 14 days.',
        label: 'Send request', url: bookPath.value + '/borrow', method: 'post',
    };
}
function remove() {
    action.value = {
        title: 'Remove book?', description: 'Remove “' + props.book.title + '” from the catalog? Completed loan history will remain available.',
        label: 'Remove book', url: bookPath.value, method: 'delete', danger: true,
    };
}
</script>

<template>
    <AppShell :title="book.title">
        <Link :href="base" class="record-link mb-2 gap-2 pl-0"><Icon name="left" :size="16" /> Back to {{ admin ? 'books' : 'catalog' }}</Link>
        <PageTitle :title="book.title" :description="'By ' + book.author">
            <template v-if="admin" #actions>
                <Link :href="bookPath + '/edit'" class="button button-primary">Edit book</Link>
                <button type="button" class="button button-secondary text-danger" @click="remove">Remove book</button>
            </template>
        </PageTitle>
        <div class="grid items-start gap-5 md:grid-cols-[minmax(13rem,1fr)_minmax(0,2fr)]">
            <section class="panel flex flex-col items-center p-5 text-center">
                <div class="grid min-h-61 w-full place-items-center rounded-lg bg-workspace p-4"><BookCover :book="book" class="w-36" /></div>
                <div class="mt-4 flex flex-wrap justify-center gap-2">
                    <StatusBadge v-if="admin" :status="book.status" />
                    <StatusBadge :status="available ? 'available' : 'unavailable'" />
                </div>
                <p class="mt-2 text-sm text-muted">{{ book.available_quantity }} {{ book.available_quantity === 1 ? 'copy' : 'copies' }} available</p>
                <template v-if="!admin">
                    <button v-if="available && !openLoan" type="button" class="button button-primary mt-4 w-full" @click="borrow"><Icon name="bookmark" :size="17" />Request to borrow</button>
                    <Link v-else-if="openLoan" href="/user/borrowings" class="button button-secondary mt-4 w-full">View your request or loan</Link>
                    <p v-else class="mt-3 text-sm text-muted">All copies are currently checked out or out of stock.</p>
                </template>
            </section>
            <section class="panel p-5 sm:p-6">
                <h2 class="section-title">About this book</h2>
                <p class="mt-3 leading-relaxed whitespace-pre-line wrap-anywhere text-muted">{{ book.description }}</p>
                <dl class="mt-6 divide-y divide-line border-y border-line">
                    <div v-for="[label, value] in details" :key="label" class="grid grid-cols-[minmax(7rem,1fr)_minmax(0,2fr)] gap-3 py-3 text-sm">
                        <dt class="font-semibold">{{ label }}</dt><dd class="wrap-anywhere text-muted">{{ value }}</dd>
                    </div>
                </dl>
            </section>
        </div>
        <ActionDialog :action="action" @close="action = null" />
    </AppShell>
</template>
