<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import ActionDialog from '../Components/ActionDialog.vue';
import AppShell from '../Components/AppShell.vue';
import DataTable from '../Components/DataTable.vue';
import EmptyState from '../Components/EmptyState.vue';
import FilterBar from '../Components/FilterBar.vue';
import PageTitle from '../Components/PageTitle.vue';
import Pagination from '../Components/Pagination.vue';
import StatusBadge from '../Components/StatusBadge.vue';
import { dateLabel, loanStatus, sortByDate } from '../format';

const props = defineProps({ admin: Boolean, history: Boolean, records: Object, filters: Object, today: String });
const action = ref(null);
const base = computed(() => props.admin ? '/admin' : '/user');
const path = computed(() => base.value + (props.history ? '/borrowing-history' : '/borrowings'));
const title = computed(() => props.history ? 'Borrowing history' : (props.admin ? 'Borrowing requests' : 'My borrowed books'));
const description = computed(() => {
    if (props.history) return 'Review returned books, declined requests, and cancellations.';
    return props.admin ? 'Review requests, start loans, and check in returned books.' : 'Track pending requests, active loans, and their due dates.';
});
const statusOptions = computed(() => props.history
    ? [['returned', 'Returned'], ['rejected', 'Rejected'], ['cancelled', 'Cancelled']]
    : [['pending', 'Pending'], ['borrowed', 'On loan'], ['overdue', 'Overdue']]);
const fields = computed(() => [
    { key: 'status', label: 'Status', options: [['', 'All statuses'], ...statusOptions.value] },
    { key: 'sort', label: 'Sort by', default: 'newest', options: [...sortByDate, ['due', 'Due soonest']] },
]);
const columns = computed(() => [
    ['book', 'Book'],
    ...(props.admin ? [['member', 'Member']] : []),
    ['requested', 'Requested', props.filters.sort === 'due' ? undefined : (props.filters.sort === 'oldest' ? 'ascending' : 'descending')],
    ['due', 'Due date', props.filters.sort === 'due' ? 'ascending' : undefined],
    ['status', 'Status'],
    ...(props.history ? [['outcome', 'Outcome']] : [['actions', 'Actions']]),
]);

const dialogActions = {
    approve: { title: 'Approve borrowing request?', description: 'Start a 14-day loan and assign one available copy of', label: 'Approve request' },
    reject: { title: 'Reject borrowing request?', description: 'Tell the member why the library is declining the request for', label: 'Reject request', danger: true, reason: true },
    return: { title: 'Mark book as returned?', description: 'End the loan and make one copy available again for', label: 'Mark returned' },
    cancel: { title: 'Cancel borrowing request?', description: 'Withdraw your pending request for', label: 'Cancel request', danger: true },
};
function open(record, kind) {
    const config = dialogActions[kind];
    action.value = { ...config, description: config.description + ' “' + record.book.title + '”.', url: base.value + '/borrowings/' + record.id + '/' + kind };
}
</script>

<template>
    <AppShell :title="title">
        <PageTitle :title="title" :description="description">
            <template #actions>
                <Link :href="base + (history ? '/borrowings' : '/borrowing-history')" class="button button-secondary">{{ history ? 'View current records' : 'View history' }}</Link>
            </template>
        </PageTitle>
        <section class="panel">
            <FilterBar :url="path" :filters="filters" :fields="fields" :placeholder="admin ? 'Book title, ISBN, or member' : 'Book title, author, or ISBN'" />
            <DataTable :columns="columns" :rows="records.data" :label="title">
                <template #book="{ row }"><p class="font-semibold">{{ row.book.title }}</p><p class="mt-0.5 text-xs text-muted">{{ row.book.author }}</p></template>
                <template #member="{ row }"><p class="font-semibold">{{ row.user.name }}</p><p class="mt-0.5 text-xs text-muted">{{ row.user.email }}</p></template>
                <template #requested="{ row }">{{ dateLabel(row.request_date) }}</template>
                <template #due="{ row }"><span :class="{ 'font-semibold text-danger': loanStatus(row, today) === 'overdue' }">{{ dateLabel(row.due_date) }}</span></template>
                <template #status="{ row }"><StatusBadge :status="loanStatus(row, today)" /></template>
                <template #outcome="{ row }"><span class="wrap-anywhere text-muted">{{ row.returned_date ? 'Returned ' + dateLabel(row.returned_date) : (row.rejection_reason || 'Withdrawn by member') }}</span></template>
                <template #actions="{ row }">
                    <div class="record-actions">
                        <template v-if="admin && row.status === 'pending'">
                            <button type="button" class="record-link" :aria-label="'Approve ' + row.book.title" @click="open(row, 'approve')">Approve</button>
                            <button type="button" class="record-link text-danger" :aria-label="'Reject ' + row.book.title" @click="open(row, 'reject')">Reject</button>
                        </template>
                        <button v-else-if="admin && row.status === 'borrowed'" type="button" class="record-link" :aria-label="'Mark ' + row.book.title + ' returned'" @click="open(row, 'return')">Mark returned</button>
                        <button v-else-if="row.status === 'pending'" type="button" class="record-link text-danger" :aria-label="'Cancel ' + row.book.title + ' request'" @click="open(row, 'cancel')">Cancel request</button>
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
    </AppShell>
</template>
