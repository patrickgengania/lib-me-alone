<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormErrors from './FormErrors.vue';
import FormField from './FormField.vue';
import StatusBadge from './StatusBadge.vue';
import SubmitButton from './SubmitButton.vue';

const props = defineProps({ copy: Object, bookPath: String, statuses: Array });
const path = computed(() => props.bookPath + '/copies/' + props.copy.id);
const form = useForm({
    barcode: props.copy.barcode,
    shelf_location: props.copy.shelf_location || '',
    condition: props.copy.condition,
});
const disposition = useForm({ status: '', reason: '' });
const statusPanel = ref(null);
const conditions = ['Good', 'Damaged', 'Repair'].map((value) => ({ label: value, value }));
const labels = { Available: 'Return to shelf', Missing: 'Mark missing', Lost: 'Record lost', Retired: 'Retire copy' };
const options = computed(() => [
    { value: '', label: 'Choose status' },
    ...props.statuses.map((value) => ({ value, label: labels[value] })),
]);

function saveStatus() {
    disposition.patch(path.value + '/status', {
        preserveScroll: true,
        onSuccess: () => {
            disposition.reset();
            if (statusPanel.value) statusPanel.value.open = false;
        },
    });
}
</script>

<template>
    <article class="border-t border-line py-3">
        <div class="mb-2 flex flex-wrap items-center gap-2">
            <StatusBadge :status="copy.status" />
            <p v-if="copy.status_reason" class="wrap-anywhere text-sm text-muted">{{ copy.status_reason }}</p>
        </div>
        <form @submit.prevent="form.patch(path, { preserveScroll: true })">
            <FormErrors :errors="form.errors" />
            <div class="grid items-end gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <FormField :id="'barcode-' + copy.id" v-model="form.barcode" label="Barcode" maxlength="80" required />
                <FormField :id="'shelf-' + copy.id" v-model="form.shelf_location" label="Shelf location" maxlength="100" />
                <FormField :id="'condition-' + copy.id" v-model="form.condition" label="Condition" :options="conditions" />
                <SubmitButton :busy="form.processing" class="justify-self-start">Save copy</SubmitButton>
            </div>
        </form>
        <details v-if="statuses.length" ref="statusPanel" class="mt-3">
            <summary class="record-link cursor-pointer">Change status for {{ copy.barcode }}</summary>
            <form class="mt-2 space-y-3 rounded-lg bg-workspace p-3" @submit.prevent="saveStatus">
                <FormErrors :errors="disposition.errors" />
                <div class="grid gap-2 sm:grid-cols-2">
                    <FormField :id="'status-' + copy.id" v-model="disposition.status" label="New copy status" :options="options" required />
                    <FormField :id="'reason-' + copy.id" v-model="disposition.reason" label="Status reason" maxlength="250" required />
                </div>
                <p v-if="disposition.status === 'Lost' && copy.status === 'On Loan'" class="text-sm text-muted">This closes the active loan and records overdue fines through today.</p>
                <p v-if="disposition.status === 'Retired'" class="text-sm text-muted">This removes the copy from active inventory and preserves its history.</p>
                <SubmitButton :busy="disposition.processing" :disabled="!disposition.status || !disposition.reason.trim()" :danger="disposition.status === 'Retired'">Update copy status</SubmitButton>
            </form>
        </details>
    </article>
</template>
