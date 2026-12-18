<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import ActionDialog from '../Components/ActionDialog.vue';
import AppShell from '../Components/AppShell.vue';
import BookCover from '../Components/BookCover.vue';
import CopyEditor from '../Components/CopyEditor.vue';
import FilterBar from '../Components/FilterBar.vue';
import Pagination from '../Components/Pagination.vue';
import ReadingListActions from '../Components/ReadingListActions.vue';
import { cancelReservationAction, timestampLabel } from '../format';
import Icon from '../Components/Icon.vue';
import PageTitle from '../Components/PageTitle.vue';
import StatusBadge from '../Components/StatusBadge.vue';

const props = defineProps({ book: { type: Object, required: true }, admin: Boolean, openLoan: Boolean, onLoan: Boolean, copies: Object, copyFilters: Object, copyDispositions: Object, staffHolds: Object, hold: Object, saved: Object, libraryTimezone: String });
const action = ref(null);
const processing = ref(false);
const base = computed(() => props.admin ? '/admin/books' : '/user/books');
const bookPath = computed(() => base.value + '/' + props.book.id);
const available = computed(() => props.book.available_quantity > 0 && props.book.status === 'active');
const details = computed(() => [
    ['ISBN', props.book.isbn], ['Publisher', props.book.publisher], ['Publication year', props.book.publication_year],
    ['Category', props.book.category.name], ['Copies available', props.book.available_quantity + ' of ' + props.book.quantity],
]);

function borrow() {
    action.value = {
        title: 'Request this book?', description: 'Send a request for “' + props.book.title + '” to the library desk. Pending requests do not reserve a physical copy until approved.',
        label: 'Send request', url: bookPath.value + '/borrow', method: 'post',
    };
}
function toggleSave(list) {
    router.patch(bookPath.value + '/saved', { list, enabled: !Number(props.saved?.[list]) }, {
        preserveScroll: true, onStart: () => processing.value = true, onFinish: () => processing.value = false,
    });
}

function reserve() {
    router.post(bookPath.value + '/hold', {}, {
        preserveScroll: true,
        onStart: () => processing.value = true, onFinish: () => processing.value = false,
    });
}

function cancelStaffHold(hold) {
    action.value = {
        title: 'Cancel this hold?', description: 'Release the hold for ' + hold.user.name + ' and offer the copy to the next member in line if available.',
        label: 'Cancel hold', url: bookPath.value + '/holds/' + hold.id, method: 'delete', danger: true,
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
                    <StatusBadge v-if="hold?.status !== 'ready'" :status="available ? 'available' : 'unavailable'" />
                </div>
                <p class="mt-2 text-sm text-muted">{{ book.available_quantity }} {{ book.available_quantity === 1 ? 'copy' : 'copies' }} available</p>
                <template v-if="!admin">
                    <button v-if="(available || hold?.status === 'ready') && !openLoan" type="button" class="button button-primary mt-4 w-full" @click="borrow"><Icon name="bookmark" :size="17" />Request to borrow</button>
                    <Link v-else-if="openLoan" href="/user/borrowings" class="button button-secondary mt-4 w-full">View your request or loan</Link>
                    <p v-if="hold?.status === 'ready'" class="mt-3 text-sm text-success">Ready for pickup by {{ timestampLabel(hold.pickup_deadline, libraryTimezone) }}</p>
                    <p v-else-if="hold?.status === 'expired'" class="mt-3 text-sm text-muted">Pickup window expired</p>
                    <p v-else-if="hold" class="mt-3 text-sm text-muted">Waitlist position {{ hold.position }}. We’ll notify you when your copy is ready.</p>
                    <button v-if="hold" type="button" class="button button-secondary mt-3 w-full" @click="action = cancelReservationAction(book)">Cancel reservation</button>
                    <button v-else-if="!available && !onLoan" type="button" class="button button-primary mt-3 w-full" :disabled="processing" @click="reserve">Reserve book</button>
                    <button v-if="(!available && !hold) || Number(saved?.availability_alert)" type="button" class="record-link mt-2" :aria-pressed="Boolean(Number(saved?.availability_alert))" :disabled="processing" @click="toggleSave('availability_alert')">{{ Number(saved?.availability_alert) ? 'Turn off availability alert' : 'Notify me when available' }}</button>
                </template>
                <ReadingListActions class="mt-3 justify-center" :url="bookPath + '/saved'"
                    :favorite="Boolean(Number(saved?.favorite))" :reading-list="Boolean(Number(saved?.reading_list))" />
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
        <section v-if="admin && copies" id="physical-copies" class="panel mt-5 p-5">
            <h2 class="section-title mb-3">Physical copies</h2>
            <FilterBar v-if="copies.total || copyFilters?.q" :url="bookPath" :filters="copyFilters" :fields="[]" placeholder="Barcode or shelf location" />
            <p v-if="!copies.data.length" class="py-3 text-sm text-muted">{{ copyFilters?.q ? 'No copies match this search.' : 'This title has no physical copies.' }}</p>
            <CopyEditor v-for="copy in copies.data" :key="copy.id" :copy="copy" :book-path="bookPath" :statuses="copyDispositions[copy.status] || []" />
            <Pagination :page="copies" />
        </section>
        <section v-if="admin && staffHolds?.total" id="book-holds" class="panel mt-5 p-5">
            <h2 class="section-title mb-3">Holds and pickup queue</h2>
            <ul class="divide-y divide-line">
                <li v-for="entry in staffHolds.data" :key="entry.id" class="flex flex-wrap items-center gap-2 py-2">
                    <Link :href="'/admin/users/' + entry.user.id" class="record-link">{{ entry.user.name }}</Link>
                    <span class="text-sm text-muted">{{ entry.pickup_deadline ? entry.copy?.barcode + ' · Pick up by ' + timestampLabel(entry.pickup_deadline, libraryTimezone) : 'Waiting for a copy' }}</span>
                    <button type="button" class="record-link text-danger" @click="cancelStaffHold(entry)">Cancel hold</button>
                </li>
            </ul>
            <Pagination :page="staffHolds" />
        </section>
        <ActionDialog :action="action" @close="action = null" />
    </AppShell>
</template>
