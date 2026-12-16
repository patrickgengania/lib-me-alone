<script setup>
import AppShell from '../Components/AppShell.vue';
import DataTable from '../Components/DataTable.vue';
import EmptyState from '../Components/EmptyState.vue';
import FineReceiptLinks from '../Components/FineReceiptLinks.vue';
import PageTitle from '../Components/PageTitle.vue';
import Pagination from '../Components/Pagination.vue';
import { dateLabel, moneyLabel } from '../format';

defineProps({ loans: Object, balance: Number });
</script>

<template>
    <AppShell title="Fines and receipts">
        <PageTitle title="Fines and receipts" description="Review fine balances and receipts. Payments are recorded at the library desk." />
        <section class="panel mb-5 p-4">
            <p class="text-sm text-muted">Outstanding balance</p>
            <p class="text-2xl font-semibold tabular-nums">{{ moneyLabel(balance) }}</p>
        </section>
        <section class="panel">
            <DataTable :columns="[['book', 'Book'], ['due', 'Due date'], ['charged', 'Charged'], ['paid', 'Paid'], ['waived', 'Waived'], ['balance', 'Balance']]" :rows="loans.data" label="Your fine history">
                <template #book="{ row }">{{ row.book.title }}</template>
                <template #due="{ row }">{{ dateLabel(row.due_date) }}</template>
                <template #charged="{ row }">{{ moneyLabel(row.charged_cents) }}</template>
                <template #paid="{ row }">{{ moneyLabel(row.paid_cents) }}<FineReceiptLinks :payments="row.fine_payments" /></template>
                <template #waived="{ row }">{{ moneyLabel(row.waived_cents) }}</template>
                <template #balance="{ row }">{{ moneyLabel(row.balance_cents) }}</template>
                <template #empty><EmptyState icon="clipboard" title="You have no fines or receipts" /></template>
            </DataTable>
            <Pagination :page="loans" />
        </section>
    </AppShell>
</template>
