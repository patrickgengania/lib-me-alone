<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormErrors from './FormErrors.vue';
import FormField from './FormField.vue';
import ModalDialog from './ModalDialog.vue';
import SubmitButton from './SubmitButton.vue';

const props = defineProps({ action: Object });
const emit = defineEmits(['close']);
const form = useForm({ rejection_reason: '' });
watch(() => props.action, () => {
    form.reset();
    form.clearErrors();
});
function submit() {
    form.transform((data) => props.action.reason ? data : (props.action.data || {}))
        .submit(props.action.method || 'patch', props.action.url, {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });
}
</script>

<template>
    <ModalDialog :open="Boolean(action)" :title="action?.title" :busy="form.processing" @close="$emit('close')">
        <form v-if="action" novalidate @submit.prevent="submit">
            <FormErrors :errors="form.errors" />
            <p class="mb-4 text-muted">{{ action.description }}</p>
            <FormField v-if="action.reason" id="rejection_reason" v-model="form.rejection_reason" type="textarea" label="Reason for rejection" maxlength="500" :error="form.errors.rejection_reason" required />
            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <button type="button" class="button button-secondary" :disabled="form.processing" @click="$emit('close')">Cancel</button>
                <SubmitButton :busy="form.processing" :danger="action.danger">{{ action.label }}</SubmitButton>
            </div>
        </form>
    </ModalDialog>
</template>
