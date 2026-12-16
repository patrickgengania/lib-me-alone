<script setup>
import { useForm } from '@inertiajs/vue3';
import FormErrors from './FormErrors.vue';
import FormField from './FormField.vue';
import SubmitButton from './SubmitButton.vue';

const desk = useForm({ code: '', member_id: '', direction: 'out' });
function submit() {
    desk.post('/admin/desk', { preserveScroll: true, onSuccess: () => desk.reset('code') });
}
</script>

<template>
    <section class="panel mb-5 p-4 sm:p-5">
        <h2 class="section-title mb-3">Quick desk</h2>
        <form @submit.prevent="submit">
            <FormErrors :errors="desk.errors" />
            <div class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <FormField id="desk-code" v-model="desk.code" label="ISBN or barcode" maxlength="80" required />
                <FormField id="desk-member" v-model="desk.member_id" label="Member ID" type="number" min="1" required />
                <FormField id="desk-direction" v-model="desk.direction" label="Action" :options="[{ value: 'out', label: 'Check out' }, { value: 'in', label: 'Check in' }]" />
                <SubmitButton :busy="desk.processing">{{ desk.direction === 'in' ? 'Check in' : 'Check out' }}</SubmitButton>
            </div>
        </form>
    </section>
</template>
