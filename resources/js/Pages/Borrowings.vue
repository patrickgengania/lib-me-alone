<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import CirculationTable from '../Components/CirculationTable.vue';
import PageTitle from '../Components/PageTitle.vue';
import { timestampLabel } from '../format';

const props = defineProps({
    admin: Boolean, history: Boolean, records: Object, filters: Object, today: String, librarySettings: Object, holds: Array, libraryTimezone: String,
});
const base = computed(() => props.admin ? '/admin' : '/user');
const title = computed(() => props.history ? 'Borrowing history' : (props.admin ? 'Borrowing requests' : 'My borrowed books'));
</script>

<template>
    <AppShell :title="title">
        <PageTitle :title="title">
            <template #actions>
                <a v-if="admin && history" href="/admin/exports/borrowing-history" class="button button-secondary">Export borrowing history CSV</a>
                <a v-if="admin && !history" href="/admin/exports/overdue" class="button button-secondary">Export overdue CSV</a>
                <Link v-if="!admin" href="/user/reservations" class="button button-secondary">My Reservations</Link>
                <Link :href="base + (history ? '/borrowings' : '/borrowing-history')" class="button button-secondary">{{ history ? 'View current records' : 'View history' }}</Link>
            </template>
        </PageTitle>

        <section v-if="holds?.length" class="panel mb-5 p-4">
            <h2 class="section-title">Your reservations</h2>
            <ul class="mt-2 divide-y divide-line">
                <li v-for="hold in holds" :key="hold.id" class="flex flex-wrap items-center gap-3 py-2">
                    <Link :href="'/user/books/' + hold.book.id" class="record-link">{{ hold.book.title }}</Link>
                    <span v-if="hold.status === 'ready'" class="text-success">Ready for pickup by {{ timestampLabel(hold.pickup_deadline, libraryTimezone) }}</span>
                    <span v-else-if="hold.status === 'expired'" class="text-muted">Pickup window expired</span>
                    <span v-else class="text-muted">Waitlist position {{ hold.position }}</span>
                </li>
            </ul>
        </section>

        <p v-if="!admin && !history" class="mb-4 text-sm text-muted">Pending requests do not reserve a physical copy until approved.</p>
        <CirculationTable :admin="admin" :history="history" :records="records" :filters="filters" :today="today" :library-settings="librarySettings" :library-timezone="libraryTimezone" :url="base + (history ? '/borrowing-history' : '/borrowings')" />
    </AppShell>
</template>
