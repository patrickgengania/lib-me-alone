<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import ActionDialog from './ActionDialog.vue';
import DataTable from './DataTable.vue';
import BookCover from './BookCover.vue';
import EmptyState from './EmptyState.vue';
import FilterBar from './FilterBar.vue';
import Pagination from './Pagination.vue';
import StatusBadge from './StatusBadge.vue';
import { dateLabel, isOverdue, loanStatus, returnRequestAction, sortByDate, timestampLabel } from '../format';

const props = defineProps({ admin: Boolean, history: Boolean, records: Object, filters: Object, today: String, url: String, librarySettings: Object, libraryTimezone: String });
const action = ref(null);
const base = computed(() => props.admin ? '/admin' : '/user');
const path = computed(() => props.url);
const title = computed(() => props.history ? 'Borrowing history' : (props.admin ? 'Borrowing requests' : 'My borrowed books'));
const returnQueue = computed(() => !props.history && props.filters.status === 'return_requested');
const defaultSort = computed(() => returnQueue.value ? 'oldest' : 'newest');
const sort = computed(() => props.filters.sort ?? defaultSort.value);

const statusOptions = computed(() => props.history
    ? [['returned', 'Returned'], ['lost', 'Lost'], ['rejected', 'Rejected'], ['cancelled', 'Cancelled']]
    : [['pending', 'Pending'], ['borrowed', 'On loan'], ['return_requested', 'Return requested'], ['overdue', 'Overdue'], ['due_soon', 'Due in the next 48 hours']]);
const fields = computed(() => [
    { key: 'status', label: 'Status', options: [['', 'All statuses'], ...statusOptions.value] },
    { key: 'sort', label: 'Sort by', default: defaultSort.value, options: [...sortByDate, ['due', 'Due soonest']] },
]);
const columns = computed(() => [
    ['book', 'Book'],
    ...(props.admin ? [['member', 'Member']] : []),
    ['requested', returnQueue.value ? 'Return requested' : 'Requested', sort.value === 'due' ? undefined : (sort.value === 'oldest' ? 'ascending' : 'descending')],
    ...(props.history ? [['borrowed', 'Borrowed'], ['originalDue', 'Original due date']] : []),
    ['due', 'Due date', props.filters.sort === 'due' ? 'ascending' : undefined],
    ['status', 'Status'],
    ...(!props.admin && !props.history ? [['next', 'Next step']] : []),
    ...(props.history ? [['outcome', 'Outcome']] : [['actions', 'Actions']]),
]);

const dialogActions = {
    renew: { title: 'Renew this loan?', description: 'Extend the due date for', label: 'Renew loan' },
    approve: { title: 'Approve borrowing request?', description: 'Start a loan and assign a copy of', label: 'Approve request' },
    reject: { title: 'Reject borrowing request?', description: 'Tell the member why the library is declining the request for', label: 'Reject request', danger: true, reason: true },
    return: { title: 'Confirm physical receipt?', description: 'Check in the copy received at the library desk for', label: 'Mark returned' },
    cancel: { title: 'Cancel borrowing request?', description: 'Withdraw your pending request for', label: 'Cancel request', danger: true },
};
function open(record, kind) {
    const config = dialogActions[kind];
    action.value = { ...config, description: config.description + ' “' + record.book.title + '”.', url: base.value + '/borrowings/' + record.id + '/' + kind };
}
</script>

<template>
    <div>
        <section class="panel">
            <FilterBar :url="path" :filters="filters" :fields="fields" :placeholder="admin ? 'Title, ISBN, barcode, or member ID' : 'Book title, author, or ISBN'" />
            <DataTable :columns="columns" :rows="records.data" :label="title">
                <template #book="{ row }">
                    <div class="flex items-center gap-3">
                        <BookCover v-if="admin" :book="row.book" class="circulation-cover w-8 shrink-0" />
                        <div><p class="font-semibold">{{ row.book.title }}</p><p class="mt-0.5 text-xs text-muted">{{ row.copy?.barcode || row.book.author }}</p></div>
                    </div>
                </template>
                <template #member="{ row }"><Link :href="'/admin/users/' + row.user.id" class="record-link">{{ row.user.name }}</Link><p class="text-xs text-muted">#{{ row.user.id }} · {{ row.user.email }}</p></template>
                <template #requested="{ row }">
                    {{ returnQueue ? timestampLabel(row.return_requested_at, libraryTimezone) : (row.requested_at ? timestampLabel(row.requested_at, libraryTimezone) : dateLabel(row.request_date)) }}
                </template>
                <template #borrowed="{ row }">{{ dateLabel(row.borrowed_date) }}</template>
                <template #originalDue="{ row }">{{ dateLabel(row.original_due_date ?? (row.renewals === 0 ? row.due_date : null)) }}</template>
                <template #due="{ row }"><span :class="{ 'font-semibold text-danger': isOverdue(row, today) }">{{ dateLabel(row.due_date) }}</span></template>
                <template #status="{ row }">
                    <StatusBadge :status="loanStatus(row, today)" />
                    <StatusBadge v-if="row.status === 'borrowed' && row.return_requested_at" status="return_requested" class="mt-1" />
                </template>
                <template #next="{ row }">
                    <span class="rounded-full bg-accent-panel px-2 py-1 text-xs text-gold">{{ row.status === 'pending' ? 'Await staff approval' : (row.return_requested_at ? 'Bring book to the library desk' : (isOverdue(row, today) ? 'Return as soon as possible' : 'Return by due date')) }}</span>
                </template>
                <template #outcome="{ row }">
                    <span class="wrap-anywhere text-muted" v-if="row.lost_date">Reported lost {{ dateLabel(row.lost_date) }}</span>
                    <span class="wrap-anywhere text-muted" v-else-if="row.status === 'returned'">Returned {{ row.returned_at ? timestampLabel(row.returned_at, libraryTimezone) : dateLabel(row.returned_date) }}</span>
                    <span class="wrap-anywhere text-muted" v-else>{{ row.rejection_reason || 'Withdrawn by member' }}</span>
                </template>
                <template #actions="{ row }">
                    <div class="record-actions">
                        <template v-if="admin && row.status === 'pending'">
                            <button type="button" class="record-link" :aria-label="'Approve ' + row.book.title" @click="open(row, 'approve')">Approve</button>
                            <button type="button" class="record-link text-danger" :aria-label="'Reject ' + row.book.title" @click="open(row, 'reject')">Reject</button>
                        </template>
                        <button v-else-if="admin && row.status === 'borrowed'" type="button" class="record-link" :aria-label="'Mark ' + row.book.title + ' returned'" @click="open(row, 'return')">Mark returned</button>
                        <button v-else-if="row.status === 'pending'" type="button" class="record-link text-danger" :aria-label="'Cancel ' + row.book.title + ' request'" @click="open(row, 'cancel')">Cancel request</button>
                        <template v-else-if="!admin && row.status === 'borrowed'">
                            <button v-if="!row.return_requested_at" type="button" class="record-link" @click="action = returnRequestAction(row, today)">Return Book</button>
                            <button v-if="!isOverdue(row, today) && row.renewals < Number(librarySettings.max_renewals)" type="button" class="record-link" @click="open(row, 'renew')">Renew loan</button>
                        </template>
                        <span v-else class="text-muted">—</span>
                    </div>
                </template>
                <template #empty>
                    <EmptyState icon="clipboard" :title="history ? 'No borrowing history found' : 'No requests or loans found'" :description="Object.keys(filters).length ? 'Try changing or clearing the filters.' : (history ? 'Completed records will appear here.' : (admin ? 'New member requests will appear here.' : 'Find an available title in the collection to request a loan.'))">
                        <Link v-if="Object.keys(filters).length" :href="path" class="button button-secondary">Clear filters</Link>
                        <Link v-else-if="!admin && !history" href="/user/books" class="button button-secondary">Browse books</Link>
                    </EmptyState>
                </template>
            </DataTable>
            <Pagination :page="records" />
        </section>
        <ActionDialog :action="action" @close="action = null" />
    </div>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .circulation-cover {
        animation: circulation-cover-float 3s ease-in-out infinite;
        animation-play-state: paused;
    }

    tr:hover .circulation-cover, tr:focus-within .circulation-cover {
        animation-play-state: running;
    }
}

@keyframes circulation-cover-float {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-3px); }
}
</style>
