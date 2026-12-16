<script setup>
import { useForm } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import FormErrors from '../Components/FormErrors.vue';
import FormField from '../Components/FormField.vue';
import PageTitle from '../Components/PageTitle.vue';
import SubmitButton from '../Components/SubmitButton.vue';

const props = defineProps({ settings: Object });
const form = useForm({ ...props.settings });
</script>

<template>
    <AppShell title="Library settings">
        <PageTitle title="Library settings" />
        <form class="panel max-w-xl space-y-4 p-5" @submit.prevent="form.patch('/admin/settings')">
            <FormErrors :errors="form.errors" />
            <FormField id="loan_days" v-model="form.loan_days" label="Loan length (days)" type="number" min="1" max="365" required />
            <FormField id="max_renewals" v-model="form.max_renewals" label="Maximum renewals per loan" type="number" min="0" max="20" required />
            <FormField id="hold_pickup_hours" v-model="form.hold_pickup_hours" label="Hold pickup window (hours)" type="number" min="1" max="720" required />
            <FormField id="daily_fine_rate" v-model="form.daily_fine_rate" label="Daily overdue fine (USD)" type="number" min="0" max="100" step="0.01" required />
            <FormField id="max_active_loans" v-model="form.max_active_loans" label="Maximum active loans per member" type="number" min="1" max="1000" required />
            <FormField id="max_outstanding_fine" v-model="form.max_outstanding_fine" label="Maximum fine balance for checkout (USD)" type="number" min="0" max="999999.99" step="0.01"
                hint="Checkout is blocked when a member’s outstanding fines exceed this amount." required />
            <SubmitButton :busy="form.processing">Save rules</SubmitButton>
        </form>
    </AppShell>
</template>
