<script setup>
import { Link } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import PageTitle from '../Components/PageTitle.vue';
import { moneyLabel, timestampLabel } from '../format';

defineProps({ receipt: Object, title: String, member: Object, recordedBy: String, admin: Boolean, libraryTimezone: String });
const methods = { cash: 'Cash', card: 'Card', transfer: 'Bank transfer', other: 'Other' };

function printReceipt() {
    window.print();
}
</script>

<template>
    <AppShell :title="'Fine receipt #' + receipt.id">
        <PageTitle :title="'Fine receipt #' + receipt.id">
            <template #actions>
                <Link :href="admin ? '/admin/users/' + member.id : '/user/fines'" class="button button-secondary print:hidden">{{ admin ? 'Back to member record' : 'Back to fines' }}</Link>
                <button type="button" class="button button-primary print:hidden" @click="printReceipt">Print receipt</button>
            </template>
        </PageTitle>
        <dl class="panel grid max-w-2xl grid-cols-[minmax(0,1fr)_minmax(0,2fr)] gap-4 p-5 wrap-anywhere">
            <dt>Library</dt><dd>Lib Me Alone</dd>
            <dt>Recorded at</dt><dd>{{ timestampLabel(receipt.created_at, libraryTimezone) }}</dd>
            <dt>Member</dt><dd>{{ member.name }} · #{{ member.id }}</dd>
            <dt>Title</dt><dd>{{ title }}</dd>
            <dt>Recorded by</dt><dd>{{ recordedBy }}</dd>
            <dt>Payment method</dt><dd>{{ methods[receipt.method] }}</dd>
            <template v-if="receipt.reference"><dt>Reference</dt><dd>{{ receipt.reference }}</dd></template>
            <dt>Amount paid</dt><dd class="font-semibold">{{ moneyLabel(receipt.amount_cents) }}</dd>
            <dt>Loan balance after payment</dt><dd>{{ moneyLabel(receipt.balance_after_cents) }}</dd>
        </dl>
    </AppShell>
</template>
