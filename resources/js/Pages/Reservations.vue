<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import ActionDialog from '../Components/ActionDialog.vue';
import AppShell from '../Components/AppShell.vue';
import EmptyState from '../Components/EmptyState.vue';
import PageTitle from '../Components/PageTitle.vue';
import Pagination from '../Components/Pagination.vue';
import { cancelReservationAction, timestampLabel } from '../format';

defineProps({ reservations: Object, libraryTimezone: String });
const action = ref(null);
const catalog = '/user/books?show=unavailable';
</script>

<template>
    <AppShell title="My Reservations">
        <PageTitle title="My Reservations" description="Check your place in line and find out when to collect a reserved book.">
            <template #actions>
                <Link href="/notifications" class="button button-secondary">Notifications</Link>
                <Link :href="catalog" class="button button-primary">Browse unavailable books</Link>
            </template>
        </PageTitle>

        <section class="panel">
            <ul v-if="reservations.data.length" class="divide-y divide-line">
                <li v-for="reservation in reservations.data" :key="reservation.id" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 p-4 sm:p-5">
                    <div class="min-w-0">
                        <Link :href="'/user/books/' + reservation.book.id" class="record-link pl-0">{{ reservation.book.title }}</Link>
                        <p class="text-sm text-muted">{{ reservation.book.author }}</p>
                        <p v-if="reservation.status === 'ready'" class="mt-2 text-sm font-semibold text-success">
                            Ready for pickup · Collect by {{ timestampLabel(reservation.pickup_deadline, libraryTimezone) }}
                        </p>
                        <p v-else-if="reservation.status === 'expired'" class="mt-2 text-sm text-muted">Pickup window expired</p>
                        <p v-else class="mt-2 text-sm text-gold">Waiting for a copy · Position {{ reservation.position }} in line</p>
                    </div>
                    <button v-if="reservation.status !== 'expired'" type="button" class="button button-secondary text-danger"
                        @click="action = cancelReservationAction(reservation.book)">Cancel reservation</button>
                </li>
            </ul>
            <EmptyState v-else icon="bookmark" title="No reservations on this page"
                description="Reserve an unavailable book to join its waitlist. We’ll notify you when a copy is ready." />
            <Pagination :page="reservations" />
        </section>
        <ActionDialog :action="action" @close="action = null" />
    </AppShell>
</template>
