<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import ActionDialog from '../Components/ActionDialog.vue';
import AppShell from '../Components/AppShell.vue';
import DataTable from '../Components/DataTable.vue';
import EmptyState from '../Components/EmptyState.vue';
import FineReceiptLinks from '../Components/FineReceiptLinks.vue';
import FormErrors from '../Components/FormErrors.vue';
import FormField from '../Components/FormField.vue';
import ModalDialog from '../Components/ModalDialog.vue';
import PageTitle from '../Components/PageTitle.vue';
import Pagination from '../Components/Pagination.vue';
import StatusBadge from '../Components/StatusBadge.vue';
import SubmitButton from '../Components/SubmitButton.vue';
import { dateLabel, loanStatus, moneyLabel } from '../format';

const props = defineProps({ member: Object, loans: Object, today: String, balance: Number, paymentKey: String });
const action = ref(null);
const memberPath = computed(() => '/admin/users/' + props.member.id);
const paymentLoan = ref(null);
const payment = useForm({ amount: '', method: 'cash', reference: '', submission_key: '' });
const methods = [
    { value: 'cash', label: 'Cash' }, { value: 'card', label: 'Card' },
    { value: 'transfer', label: 'Bank transfer' }, { value: 'other', label: 'Other' },
];
function changeStatus() {
    const active = !props.member.is_active;
    action.value = {
        title: active ? 'Restore member access?' : 'Suspend member access?',
        description: active ? 'This member will be able to sign in again.' : 'This member will be signed out and lose account access.',
        label: active ? 'Restore access' : 'Suspend access', url: memberPath.value, data: { is_active: active }, danger: !active,
    };
}
function waive(loan) {
    action.value = {
        title: 'Waive this balance?', description: 'Waive the remaining ' + moneyLabel(loan.balance_cents) + ' for ' + loan.book.title + '.',
        label: 'Waive fine', url: '/admin/borrowings/' + loan.id + '/waive',
    };
}
function openPayment(loan) {
    payment.reset();
    payment.clearErrors();
    payment.amount = (loan.balance_cents / 100).toFixed(2);
    payment.submission_key = props.paymentKey;
    paymentLoan.value = loan;
}
function recordPayment() {
    payment.post('/admin/borrowings/' + paymentLoan.value.id + '/payments');
}
</script>

<template>
    <AppShell :title="member.name">
        <Link href="/admin/users" class="record-link">Back to users</Link>
        <PageTitle :title="member.name" :description="member.library_card_number + ' · ' + member.email">
            <template #actions>
                <StatusBadge :status="member.is_active ? 'active' : 'inactive'" />
                <button type="button" class="button button-secondary" @click="changeStatus">{{ member.is_active ? 'Suspend access' : 'Restore access' }}</button>
            </template>
        </PageTitle>
        <section class="panel mb-5 p-4">
            <p class="text-sm text-muted">Outstanding fine balance</p>
            <p class="text-2xl font-semibold tabular-nums">{{ moneyLabel(balance) }}</p>
        </section>
        <section id="member-loans" class="panel">
            <h2 class="section-title p-4">Active loans, overdue history, and fines</h2>
            <DataTable :columns="[['book', 'Book'], ['due', 'Due'], ['returned', 'Closed'], ['status', 'Status'], ['fine', 'Fine balance']]" :rows="loans.data" label="Member loans">
                <template #book="{ row }"><p class="font-semibold">{{ row.book.title }}</p><p class="text-xs text-muted">{{ row.copy?.barcode || row.book.isbn }}</p></template>
                <template #due="{ row }">{{ dateLabel(row.due_date) }}</template>
                <template #returned="{ row }">{{ dateLabel(row.lost_date || row.returned_date) }}</template>
                <template #status="{ row }"><StatusBadge :status="loanStatus(row, today)" /></template>
                <template #fine="{ row }">
                    <span>{{ moneyLabel(row.balance_cents) }}</span>
                    <p v-if="row.waived_cents > 0" class="text-xs text-muted">{{ moneyLabel(row.waived_cents) }} waived</p>
                    <div v-if="row.balance_cents > 0" class="flex flex-wrap gap-1">
                        <button type="button" class="record-link" @click="openPayment(row)">Record payment</button>
                        <button type="button" class="record-link" @click="waive(row)">Waive fine</button>
                    </div>
                    <FineReceiptLinks :payments="row.fine_payments" />
                </template>
                <template #empty><EmptyState icon="clipboard" title="No active loans or overdue history" /></template>
            </DataTable>
            <Pagination :page="loans" />
        </section>
        <ModalDialog :open="Boolean(paymentLoan)" title="Record a fine payment" :busy="payment.processing" @close="paymentLoan = null">
            <form v-if="paymentLoan" class="space-y-4" @submit.prevent="recordPayment">
                <p class="text-sm text-muted">{{ paymentLoan.book.title }} · {{ moneyLabel(paymentLoan.balance_cents) }} outstanding</p>
                <FormErrors :errors="payment.errors" />
                <FormField id="fine-payment-amount" v-model="payment.amount" label="Amount received (USD)" type="number" min="0.01" :max="paymentLoan.balance_cents / 100" step="0.01" required />
                <FormField id="fine-payment-method" v-model="payment.method" label="Payment method" :options="methods" required />
                <FormField id="fine-payment-reference" v-model="payment.reference" label="Payment reference" maxlength="100" />
                <SubmitButton :busy="payment.processing">Record payment and open receipt</SubmitButton>
            </form>
        </ModalDialog>
        <ActionDialog :action="action" @close="action = null" />
    </AppShell>
</template>
