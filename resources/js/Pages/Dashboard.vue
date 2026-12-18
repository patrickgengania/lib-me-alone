<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import ActionDialog from '../Components/ActionDialog.vue';
import BookCard from '../Components/BookCard.vue';
import CirculationTable from '../Components/CirculationTable.vue';
import QuickDesk from '../Components/QuickDesk.vue';
import EmptyState from '../Components/EmptyState.vue';
import Icon from '../Components/Icon.vue';
import PageTitle from '../Components/PageTitle.vue';
import StatusBadge from '../Components/StatusBadge.vue';
import { dateLabel, loanStatus, moneyLabel, returnRequestAction, timestampLabel } from '../format';

const props = defineProps({ admin: Boolean, stats: Object, recent: Array, books: Array, categories: Array, today: String, activity: Array, oldestPending: String, oldestReturn: String, records: Object, filters: Object, librarySettings: Object, libraryTimezone: String, readyPickups: Array, needsAttention: Object });
const page = usePage();
const loanAction = ref(null);
const attentionLoans = computed(() => [...(props.needsAttention?.overdue ?? []), ...(props.needsAttention?.dueSoon ?? [])]);
const name = computed(() => page.props.auth.user.name.trim().split(/\s+/)[0]);
const metrics = computed(() => props.admin ? [
    ['return_requested', 'Returns to Check In', 'clipboard', '/admin/borrowings?status=return_requested&sort=oldest'],
    ['overdue', 'Overdue loans', 'warning', '/admin/borrowings?status=overdue&sort=due'],
    ['due_soon', 'Due soon · next 48 hours', 'calendar', '/admin/borrowings?status=due_soon&sort=due'],
    ['pending', 'Oldest pending requests', 'clock', '/admin/borrowings?status=pending&sort=oldest'],
    ['low_stock', 'Low-stock titles', 'reading', '/admin/books?show=low_stock'],
] : [
    ['loans', 'Books on loan', 'reading', '/user/borrowings?status=borrowed'],
    ['pending', 'Pending requests', 'clock', '/user/borrowings?status=pending'],
    ['overdue', 'Overdue books', 'calendar', '/user/borrowings?status=overdue'],
]);
const largestCategory = computed(() => Math.max(1, ...(props.categories || []).map((category) => category.books_count)));

function renewLoan(loan) {
    loanAction.value = {
        title: 'Renew this loan?',
        description: `Extend the due date for “${loan.book.title}”.`,
        label: 'Renew loan',
        url: `/user/borrowings/${loan.id}/renew`,
    };
}
</script>

<template>
    <AppShell title="Dashboard">
        <PageTitle :title="admin ? 'Library dashboard' : 'Welcome, ' + name" :description="admin ? 'Monitor circulation and manage your collection.' : 'Find your next book and keep track of your loans.'">
            <template #actions><span class="inline-flex min-h-11 items-center gap-2 text-sm text-muted"><Icon name="calendar" :size="17" />{{ dateLabel(today) }}</span></template>
        </PageTitle>

        <section v-if="!admin && readyPickups?.length" class="panel mb-6 border-success/50" aria-labelledby="pickup-heading">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3 sm:px-5">
                <h2 id="pickup-heading" class="section-title flex items-center gap-2"><Icon name="bookmark" :size="19" class="text-success" />Ready for Pickup</h2>
                <Link href="/user/reservations" class="record-link gap-2">My Reservations <Icon name="arrow" :size="16" /></Link>
            </div>
            <ul class="divide-y divide-line">
                <li v-for="pickup in readyPickups" :key="pickup.id" class="flex flex-wrap items-center justify-between gap-x-4 px-4 py-2 sm:px-5">
                    <Link :href="'/user/books/' + pickup.book.id" class="record-link pl-0 wrap-anywhere">{{ pickup.book.title }}</Link>
                    <p class="text-sm text-success">Pick up by <time :datetime="pickup.pickup_deadline" class="font-semibold">{{ timestampLabel(pickup.pickup_deadline, libraryTimezone) }}</time></p>
                </li>
            </ul>
        </section>

        <section v-if="!admin && (attentionLoans.length || needsAttention?.fineBalance > 0)" class="panel mb-6" aria-labelledby="attention-heading">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3 sm:px-5">
                <h2 id="attention-heading" class="section-title flex items-center gap-2"><Icon name="warning" class="text-gold" />Needs Attention</h2>
                <Link v-if="attentionLoans.length" href="/user/borrowings" class="record-link gap-2">My Borrowed Books <Icon name="arrow" :size="16" /></Link>
            </div>
            <ul class="divide-y divide-line">
                <li v-for="loan in attentionLoans" :key="loan.id" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-5">
                    <div class="min-w-0">
                        <p class="font-semibold wrap-anywhere">{{ loan.book.title }}</p>
                        <p class="mt-1 text-sm" :class="loan.overdue_days ? 'text-danger' : 'text-gold'">
                            {{ loan.overdue_days ? `${loan.overdue_days} ${loan.overdue_days === 1 ? 'day' : 'days'} overdue · ` : 'Due soon · ' }}
                            <time :datetime="loan.due_date">{{ dateLabel(loan.due_date) }}</time>
                        </p>
                    </div>
                    <p v-if="loan.return_requested_at" class="text-sm text-muted">Bring the book to the library desk</p>
                    <button v-else-if="loan.overdue_days" type="button" class="button button-secondary" @click="loanAction = returnRequestAction(loan, today)">Return Book</button>
                    <button v-else-if="loan.can_renew" type="button" class="button button-secondary" @click="renewLoan(loan)">Renew loan</button>
                </li>
                <li v-if="needsAttention.fineBalance > 0" class="flex flex-wrap items-center justify-between gap-x-4 px-4 py-2 sm:px-5">
                    <p class="text-sm font-semibold">{{ moneyLabel(needsAttention.fineBalance) }} in outstanding fines</p>
                    <Link href="/user/fines" class="record-link gap-2">Fines and receipts <Icon name="arrow" :size="16" /></Link>
                </li>
            </ul>
        </section>

        <section v-if="!admin" class="panel mb-6 overflow-hidden bg-forest">
            <div class="flex flex-col items-start justify-center px-6 py-8 sm:px-8 lg:px-10 lg:py-10">
                <h2 class="max-w-xl font-display text-3xl leading-tight sm:text-4xl">{{ admin ? 'Collection & circulation' : 'Explore the collection' }}</h2>
                <p class="mt-2 max-w-md text-sm leading-relaxed text-muted sm:text-base">{{ admin ? 'Review borrowing requests, check in returns, and keep the catalog current.' : 'Search by title, author, or ISBN and request an available copy for pickup.' }}</p>
                <Link :href="admin ? '/admin/borrowings' : '/'" class="button button-primary mt-5">{{ admin ? 'Review requests' : 'Browse the catalog' }} <Icon name="arrow" :size="17" /></Link>
            </div>
        </section>

        <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4" :class="{ 'xl:grid-cols-5': admin }">
            <Link v-for="[key, label, icon, url] in metrics" :key="key" :href="url" class="panel group p-3.5 motion-safe:transition-colors hover:border-brass sm:p-4" :class="{ 'border-danger/60': admin && key === 'overdue' }">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <span class="flex size-10 items-center justify-center rounded-lg bg-accent-panel" :class="admin && key === 'overdue' ? 'text-danger' : 'text-gold'"><Icon :name="icon" /></span>
                    <Icon name="external" :size="16" class="text-muted group-hover:text-gold" />
                </div>
                <p class="text-2xl leading-none font-semibold tabular-nums sm:text-3xl">{{ stats[key] }}</p>
                <p class="mt-2 text-sm text-muted">{{ label }}</p>
                <p v-if="key === 'return_requested' && oldestReturn" class="mt-1 text-xs text-muted">Oldest · {{ timestampLabel(oldestReturn, libraryTimezone) }}</p>
                <p v-if="admin && key === 'pending' && oldestPending" class="mt-1 text-xs text-muted">Oldest · {{ timestampLabel(oldestPending, libraryTimezone) }}</p>
            </Link>
        </div>

        <QuickDesk v-if="admin" />
        <section v-if="admin" class="mb-5">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="section-title">Circulation</h2>
                <div class="flex flex-wrap gap-2">
                    <Link href="/admin/stocktakes" class="record-link">Inventory stocktake</Link>
                    <a href="/admin/exports/inventory" class="record-link">Inventory CSV</a>
                    <a href="/admin/exports/overdue" class="record-link">Overdue CSV</a>
                    <a href="/admin/exports/borrowing-history" class="record-link">Borrowing history CSV</a>
                </div>
            </div>
            <CirculationTable admin :records="records" :filters="filters" :today="today" :library-settings="librarySettings" :library-timezone="libraryTimezone" url="/admin/dashboard" />
        </section>

        <div class="grid items-start gap-5" :class="{ 'xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]': admin }">
            <section v-if="admin" class="panel min-w-0">
                <div class="border-b border-line px-4 py-3 sm:px-5"><h2 class="section-title">Recent activity</h2></div>
                <ul v-if="activity.length" class="divide-y divide-line">
                    <li v-for="entry in activity" :key="entry.id" class="px-4 py-3 sm:px-5">
                        <p class="text-sm font-semibold">{{ entry.description }}</p>
                        <p class="text-xs text-muted">{{ entry.actor?.name || 'Library desk' }} · {{ timestampLabel(entry.created_at, libraryTimezone) }}</p>
                    </li>
                </ul>
                <EmptyState v-else icon="history" title="No activity recorded yet" />
            </section>
            <section v-else class="panel min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3 sm:px-5">
                    <h2 class="section-title">{{ admin ? 'Recent borrowing activity' : 'Current requests and loans' }}</h2>
                    <Link :href="admin ? '/admin/borrowings' : '/user/borrowings'" class="record-link gap-2">View current records <Icon name="arrow" :size="16" /></Link>
                </div>
                <ul v-if="recent.length" class="divide-y divide-line">
                    <li v-for="record in recent" :key="record.id" class="flex flex-wrap items-center gap-3 px-4 py-3.5 sm:px-5">
                        <span class="hidden size-9 shrink-0 items-center justify-center rounded-lg bg-workspace text-gold sm:flex"><Icon name="book" :size="17" /></span>
                        <div class="min-w-0 flex-[1_1_9rem]">
                            <p class="text-sm font-semibold wrap-anywhere">{{ record.book.title }}</p>
                            <p class="mt-0.5 text-xs text-muted wrap-anywhere">{{ admin ? record.user.name : record.book.author }} <span v-if="record.due_date">· Due {{ dateLabel(record.due_date) }}</span></p>
                        </div>
                        <StatusBadge :status="record.return_requested_at ? 'return_requested' : loanStatus(record, today)" />
                        <button v-if="record.status === 'borrowed' && !record.return_requested_at" type="button" class="button button-secondary" @click="loanAction = returnRequestAction(record, today)">Return Book</button>
                    </li>
                </ul>
                <EmptyState v-else icon="clipboard" :title="admin ? 'No borrowing activity yet' : 'No current loans or requests'" :description="admin ? 'New borrowing requests will appear here when members request a title.' : 'Request an available title from the catalog to get started.'">
                    <Link v-if="!admin" href="/user/books" class="button button-secondary">Browse books</Link>
                </EmptyState>
            </section>

            <section v-if="admin" class="panel min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3 sm:px-5">
                    <h2 class="section-title">Collection by category</h2>
                    <Link href="/admin/categories" class="record-link gap-2">Categories <Icon name="arrow" :size="16" /></Link>
                </div>
                <ul v-if="categories.length" class="space-y-4 px-4 py-5 sm:px-5">
                    <li v-for="category in categories" :key="category.id">
                        <div class="mb-1.5 flex justify-between gap-2 text-sm">
                            <Link :href="'/admin/books?category=' + category.id" class="font-medium hover:underline">{{ category.name }}</Link>
                            <span class="text-muted tabular-nums">{{ category.books_count }} <span class="sr-only">titles</span></span>
                        </div>
                        <div class="h-1.5 overflow-hidden rounded-full bg-workspace" aria-hidden="true"><div class="h-full rounded-full bg-brass" :style="{ width: 100 * category.books_count / largestCategory + '%' }" /></div>
                    </li>
                </ul>
                <EmptyState v-else icon="folder" title="No categories yet" description="Add a category before entering the first title." />
            </section>
        </div>

        <section v-if="!admin && books?.length" class="mt-7">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h2 class="section-title">Available in the collection</h2>
                <Link href="/user/books?availability=available" class="record-link">See all available books</Link>
            </div>
            <div class="grid gap-4 min-[480px]:grid-cols-2 xl:grid-cols-4"><BookCard v-for="book in books" :key="book.id" :book="book" heading="h3" /></div>
        </section>
        <ActionDialog v-if="!admin" :action="loanAction" @close="loanAction = null" />
    </AppShell>
</template>
