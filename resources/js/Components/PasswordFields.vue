<script setup>
import { computed } from 'vue';
import FormField from './FormField.vue';
import Icon from './Icon.vue';

const props = defineProps({
    label: { type: String, default: 'Password' },
    confirmationLabel: { type: String, default: 'Confirm password' },
    errors: Object,
});
const password = defineModel('password', { type: String, required: true });
const confirmation = defineModel('confirmation', { type: String, required: true });

const length = computed(() => Array.from(password.value).length);
const requirements = computed(() => [
    { label: 'At least 8 characters', met: length.value >= 8 },
    { label: 'At least 1 uppercase letter (A-Z)', met: /[A-Z]/.test(password.value) },
    { label: 'At least 1 lowercase letter (a-z)', met: /[a-z]/.test(password.value) },
    { label: 'At least 2 numbers (0-9)', met: /[0-9].*[0-9]/s.test(password.value) },
    { label: 'At least 1 special character (!@#$%^&*)', met: /[!@#$%^&*]/.test(password.value) },
]);
const validSize = computed(() => new TextEncoder().encode(password.value).length <= 72);
const strength = computed(() => {
    if (!password.value) return 0;

    const met = requirements.value.filter((requirement) => requirement.met).length;
    if (met === 5 && length.value >= 12 && validSize.value) return 3;
    return met >= 3 && length.value >= 8 && validSize.value ? 2 : 1;
});
const strengthLabels = ['Not rated', 'Weak', 'Medium', 'Strong'];
const strengthColors = ['text-muted', 'text-danger', 'text-gold', 'text-success'];
const passwordsMatch = computed(() => confirmation.value !== '' && confirmation.value === password.value);
const confirmationError = computed(() => confirmation.value && !passwordsMatch.value
    ? 'Passwords must match.'
    : props.errors?.password_confirmation);
</script>

<template>
    <div class="space-y-3">
        <FormField id="password" v-model="password" :label="label" type="password" autocomplete="new-password"
            maxlength="72" :error="errors?.password" :aria-describedby="errors?.password ? 'password-requirements password-error' : 'password-requirements'" required />
        <div id="password-requirements" class="space-y-2 rounded-lg border border-line bg-workspace p-3 text-sm">
            <div class="flex flex-wrap justify-between gap-x-3">
                <p class="font-semibold">Password requirements</p>
                <p role="status" :class="strengthColors[strength]">Strength <strong>{{ strengthLabels[strength] }}</strong></p>
            </div>
            <div class="flex gap-1" aria-hidden="true">
                <span v-for="level in 3" :key="level" class="h-1.5 flex-1 rounded-full"
                    :class="level <= strength ? [strengthColors[strength], 'bg-current'] : 'bg-line'" />
            </div>
            <ul class="space-y-1">
                <li v-for="requirement in requirements" :key="requirement.label" class="flex items-start gap-2"
                    :class="requirement.met ? 'text-success' : 'text-muted'">
                    <Icon :name="requirement.met ? 'check' : 'close'" :size="15" class="mt-0.5" />
                    <span class="sr-only">{{ requirement.met ? 'Met.' : 'Required.' }}</span>
                    {{ requirement.label }}
                </li>
            </ul>
            <p v-if="!validSize" class="text-danger">Password must fit within 72 bytes.</p>
        </div>
        <div>
            <FormField id="password_confirmation" v-model="confirmation" :label="confirmationLabel" type="password" autocomplete="new-password"
                maxlength="72" :error="confirmationError" required />
            <p v-if="passwordsMatch && !confirmationError" role="status" class="mt-1.5 text-sm font-medium text-success">Passwords match.</p>
        </div>
    </div>
</template>
