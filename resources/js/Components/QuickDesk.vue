<script setup>
import { nextTick, ref, watch } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import FormErrors from './FormErrors.vue';
import FormField from './FormField.vue';
import ModalDialog from './ModalDialog.vue';
import SubmitButton from './SubmitButton.vue';
import { dateLabel } from '../format';

const desk = useForm({ code: '', member_id: '', direction: 'out' });
const deskForm = ref(null);
const loading = ref(false);
const preview = ref(null);
const resolution = ref(null);
const page = usePage();
const checkinResult = ref(null);
watch(() => [desk.code, desk.member_id, desk.direction], () => {
    resolution.value = null;
    desk.clearErrors();
});

async function review() {
    if (loading.value) return;
    desk.clearErrors();
    resolution.value = null;
    checkinResult.value = null;
    loading.value = true;
    try {
        const response = await fetch('/admin/desk/preview?' + new URLSearchParams(desk.data()), {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        if (response.status === 422) {
            const { errors, resolution: followUp } = await response.json();
            desk.setError(Object.fromEntries(Object.entries(errors).map(([key, messages]) => [key, messages[0]])));
            resolution.value = followUp ?? null;
        } else if (response.ok) {
            preview.value = await response.json();
        } else {
            desk.setError('action', 'Could not load the transaction preview. Try again.');
        }
    } catch {
        desk.setError('action', 'Could not load the transaction preview. Try again.');
    } finally {
        loading.value = false;
    }
}

function closePreview() {
    preview.value = null;
    resolution.value = null;
    desk.clearErrors();
}

function confirm() {
    const { copy_id, barcode, due_date, loan_id } = preview.value;
    desk.transform((data) => ({ ...data, preview: { copy_id, barcode, due_date, loan_id } }))
        .post('/admin/desk', {
            preserveScroll: true,
            onError: () => { resolution.value = page.props.flash?.checkoutResolution ?? null; },
            onSuccess: async () => {
                checkinResult.value = page.props.flash?.checkinResult ?? null;
                closePreview();
                desk.reset('code');
                await nextTick();
                deskForm.value?.querySelector('#desk-code')?.focus({ preventScroll: true });
            },
        });
}
</script>

<template>
    <section class="panel mb-5 p-4 sm:p-5">
        <h2 class="section-title mb-3">Quick desk</h2>
        <form ref="deskForm" @submit.prevent="review">
            <FormErrors v-if="!preview" :errors="desk.errors" prefix="desk-">
                <Link v-if="resolution" :href="resolution.url" class="record-link">{{ resolution.label }}</Link>
            </FormErrors>
            <div class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <FormField id="desk-code" v-model="desk.code" label="ISBN or barcode" maxlength="80" :disabled="loading" required />
                <FormField id="desk-member_id" v-model="desk.member_id" label="Library card number" placeholder="LBMA0001" maxlength="23"
                    autocapitalize="characters" autocomplete="off" spellcheck="false" :disabled="loading" required />
                <FormField id="desk-direction" v-model="desk.direction" label="Action" :disabled="loading" :options="[{ value: 'out', label: 'Check out' }, { value: 'in', label: 'Check in' }]" />
                <SubmitButton :busy="loading" busy-label="Loading preview…">Preview transaction</SubmitButton>
            </div>
        </form>
        <div v-if="checkinResult" role="status" class="mt-4 rounded-lg border border-success/50 bg-forest p-3 text-sm">
            <p class="font-semibold text-success">{{ checkinResult.destination }}</p>
            <p class="mt-1 wrap-anywhere text-muted">{{ checkinResult.book_title }}<span v-if="checkinResult.barcode"> · {{ checkinResult.barcode }}</span></p>
        </div>
        <ModalDialog :open="Boolean(preview)" :title="desk.direction === 'in' ? 'Preview check-in' : 'Preview checkout'" :busy="desk.processing" @close="closePreview">
            <form v-if="preview" @submit.prevent="confirm">
                <FormErrors :errors="desk.errors" prefix="desk-">
                    <Link v-if="resolution" :href="resolution.url" class="record-link">{{ resolution.label }}</Link>
                </FormErrors>
                <dl class="divide-y divide-line border-y border-line text-sm">
                    <div class="grid grid-cols-[6rem_minmax(0,1fr)] gap-3 py-3"><dt class="text-muted">Book</dt><dd class="font-semibold wrap-anywhere">{{ preview.book_title }}</dd></div>
                    <div class="grid grid-cols-[6rem_minmax(0,1fr)] gap-3 py-3"><dt class="text-muted">Copy barcode</dt><dd class="font-mono wrap-anywhere">{{ preview.barcode }}</dd></div>
                    <div class="grid grid-cols-[6rem_minmax(0,1fr)] gap-3 py-3"><dt class="text-muted">Member</dt><dd class="wrap-anywhere">{{ preview.member_name }} <span class="text-muted">({{ preview.library_card_number }})</span></dd></div>
                    <div class="grid grid-cols-[6rem_minmax(0,1fr)] gap-3 py-3"><dt class="text-muted">Due date</dt><dd>{{ dateLabel(preview.due_date) }}</dd></div>
                </dl>
                <div class="mt-5 flex flex-wrap justify-end gap-2">
                    <button type="button" class="button button-secondary" :disabled="desk.processing" @click="closePreview">Cancel</button>
                    <SubmitButton :busy="desk.processing">{{ desk.direction === 'in' ? 'Confirm check-in' : 'Confirm checkout' }}</SubmitButton>
                </div>
            </form>
        </ModalDialog>
    </section>
</template>
