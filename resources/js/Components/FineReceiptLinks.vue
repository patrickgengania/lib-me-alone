<script setup>
import { Link } from '@inertiajs/vue3';
import { moneyLabel } from '../format';

defineProps({ payments: Array });
</script>

<template>
    <ul v-if="payments?.length" class="mt-2">
        <li v-for="payment in payments" :key="payment.id">
            <Link :href="'/fine-receipts/' + payment.id" class="record-link">Receipt #{{ payment.id }} · {{ moneyLabel(payment.amount_cents) }}</Link>
        </li>
    </ul>
</template>
