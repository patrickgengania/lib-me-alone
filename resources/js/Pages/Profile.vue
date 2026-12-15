<script setup>
import { computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import FormErrors from '../Components/FormErrors.vue';
import FormField from '../Components/FormField.vue';
import PageTitle from '../Components/PageTitle.vue';
import SubmitButton from '../Components/SubmitButton.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const path = computed(() => '/' + user.value.role + '/profile');
const profile = useForm({ name: user.value.name });
const credentials = useForm({ current_password: '', password: '', password_confirmation: '' });

function changePassword() {
    credentials.patch(path.value + '/password', {
        preserveScroll: true,
        onSuccess: () => credentials.reset(),
        onError: () => credentials.reset('current_password'),
    });
}
</script>

<template>
    <AppShell title="Account settings">
        <PageTitle title="Account settings" description="Manage your display name and password." />
        <div class="grid max-w-5xl items-start gap-5 xl:grid-cols-2">
            <form class="panel space-y-4 p-5 sm:p-6" novalidate @submit.prevent="profile.patch(path, { preserveScroll: true })">
                <h2 class="section-title">Profile</h2>
                <FormErrors :errors="profile.errors" />
                <FormField id="name" v-model="profile.name" label="Full name" autocomplete="name" maxlength="120" :error="profile.errors.name" required />
                <dl class="space-y-3 rounded-lg bg-workspace px-4 py-3 text-sm">
                    <div><dt class="font-semibold">Email address</dt><dd class="mt-0.5 wrap-anywhere text-muted">{{ user.email }}</dd></div>
                    <div><dt class="font-semibold">Role</dt><dd class="mt-0.5 text-muted">{{ user.role === 'admin' ? 'Administrator' : 'Library member' }}</dd></div>
                </dl>
                <SubmitButton :busy="profile.processing">Save profile</SubmitButton>
            </form>
            <form class="panel space-y-4 p-5 sm:p-6" novalidate @submit.prevent="changePassword">
                <h2 class="section-title">Change password</h2>
                <FormErrors :errors="credentials.errors" />
                <FormField id="current_password" v-model="credentials.current_password" label="Current password" type="password" autocomplete="current-password" :error="credentials.errors.current_password" required />
                <FormField id="password" v-model="credentials.password" label="New password" type="password" autocomplete="new-password" hint="Use at least 8 characters." maxlength="72" :error="credentials.errors.password" required />
                <FormField id="password_confirmation" v-model="credentials.password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" maxlength="72" :error="credentials.errors.password_confirmation" required />
                <SubmitButton :busy="credentials.processing">Update password</SubmitButton>
            </form>
        </div>
    </AppShell>
</template>
