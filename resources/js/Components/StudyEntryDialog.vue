<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormErrors from './FormErrors.vue';
import FormField from './FormField.vue';
import ModalDialog from './ModalDialog.vue';
import SubmitButton from './SubmitButton.vue';

const props = defineProps({ mode: String, book: Object, base: String, statuses: Object });
const emit = defineEmits(['close']);
const reading = useForm({ status: '', rating: '', started_on: '', finished_on: '', review: '' });
const notes = useForm({ librarian_notes: '' });
const isNotes = computed(() => props.mode === 'notes');
const form = computed(() => isNotes.value ? notes : reading);
const statusOptions = computed(() => [{ value: '', label: 'No status' }, ...Object.entries(props.statuses).map(([value, label]) => ({ value, label }))]);
const stars = [{ value: '', label: 'Unrated' }, ...[5, 4, 3, 2, 1].map((value) => ({ value, label: value + (value === 1 ? ' star' : ' stars') }))];

watch(() => props.mode, (mode) => {
    if (!mode || !props.book) return;
    const entry = props.book.reading_entries[0];
    reading.defaults({
        status: entry?.status || '', rating: entry?.rating ?? '',
        started_on: entry?.started_on || '', finished_on: entry?.finished_on || '', review: entry?.review || '',
    });
    notes.defaults({ librarian_notes: props.book.librarian_notes || '' });
    form.value.reset();
    form.value.clearErrors();
});

function save() {
    form.value.patch(props.base + '/' + props.book.id + (isNotes.value ? '/notes' : '/reading'), {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
</script>

<template>
    <ModalDialog :open="Boolean(mode)" :title="isNotes ? 'Edit librarian notes' : 'Edit reading details'" :busy="form.processing" @close="$emit('close')">
        <form v-if="mode" novalidate @submit.prevent="save">
            <FormErrors :errors="form.errors" />
            <FormField v-if="isNotes" id="librarian_notes" v-model="notes.librarian_notes" label="Librarian notes" type="textarea" :rows="5" maxlength="2000" :error="form.errors.librarian_notes" />
            <div v-else class="grid gap-4 sm:grid-cols-2">
                <FormField id="status" v-model="reading.status" label="Reading status" :options="statusOptions" :error="form.errors.status" />
                <FormField id="rating" v-model="reading.rating" label="Your rating" :options="stars" :error="form.errors.rating" />
                <FormField id="started_on" v-model="reading.started_on" label="Started on" type="date" :error="form.errors.started_on" />
                <FormField id="finished_on" v-model="reading.finished_on" label="Finished on" type="date" :error="form.errors.finished_on" />
                <FormField id="review" v-model="reading.review" label="Your review" type="textarea" maxlength="2000" :error="form.errors.review" class="sm:col-span-2" />
            </div>
            <div class="mt-5 flex justify-end gap-2">
                <button class="study-button study-button-quiet" type="button" :disabled="form.processing" @click="$emit('close')">Cancel</button>
                <SubmitButton :busy="form.processing">Save changes</SubmitButton>
            </div>
        </form>
    </ModalDialog>
</template>
