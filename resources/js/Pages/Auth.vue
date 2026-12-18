<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import FormErrors from '../Components/FormErrors.vue';
import FormField from '../Components/FormField.vue';
import Icon from '../Components/Icon.vue';
import PasswordFields from '../Components/PasswordFields.vue';
import SubmitButton from '../Components/SubmitButton.vue';
import { studyViewTransition } from '../studyMotion';

const props = defineProps({ mode: { type: String, required: true }, token: String, email: String });
const views = {
    login: { title: 'Enter the Study', text: 'Sign in to browse the collection and manage your library account.', action: 'Enter Study', url: '/login' },
    register: { title: 'Create an account', text: 'Register to request books and track your loans.', action: 'Create account', url: '/register' },
    forgot: { title: 'Forgot your password?', text: 'Enter your library account email to request a reset link.', action: 'Send reset link', url: '/forgot-password' },
    reset: { title: 'Set a new password', text: 'Choose a new password for your library account.', action: 'Reset password', url: '/reset-password' },
};
const view = computed(() => views[props.mode]);
const form = useForm({ name: '', email: props.email || '', password: '', password_confirmation: '', remember: false, token: props.token || '' });
function submit() {
    const fields = {
        login: ['email', 'password', 'remember'],
        register: ['name', 'email', 'password', 'password_confirmation'],
        forgot: ['email'],
        reset: ['email', 'password', 'password_confirmation', 'token'],
    };
    form.transform((data) => Object.fromEntries(fields[props.mode].map((key) => [key, data[key]])))
        .post(view.value.url, {
            viewTransition: ['login', 'register'].includes(props.mode) ? studyViewTransition('enter') : false,
            onError: () => {
                if (props.mode === 'login') form.reset('password');
            },
        });
}
</script>

<template>
    <AppShell :title="view.title">
        <section class="panel mx-auto my-4 w-full max-w-lg p-5 sm:my-8 sm:p-8" :class="{ 'study-auth-card': mode === 'login' }">
            <h1 class="page-title">{{ view.title }}</h1>
            <p class="mt-3 mb-7 text-muted">{{ view.text }}</p>
            <form novalidate @submit.prevent="submit">
                <FormErrors :errors="form.errors" />
                <div class="space-y-4">
                    <FormField v-if="mode === 'register'" id="name" v-model="form.name" label="Full name" autocomplete="name" maxlength="120" :error="form.errors.name" required />
                    <FormField id="email" v-model="form.email" type="email" label="Email address" :autocomplete="mode === 'login' ? 'username' : 'email'" maxlength="254" :error="form.errors.email" required />
                    <FormField v-if="mode === 'login'" id="password" v-model="form.password" type="password" label="Password"
                        autocomplete="current-password" maxlength="72" :error="form.errors.password" required />
                    <PasswordFields v-else-if="mode === 'register' || mode === 'reset'" v-model:password="form.password"
                        v-model:confirmation="form.password_confirmation" :label="mode === 'reset' ? 'New password' : 'Password'" :errors="form.errors"
                        @update:password="form.clearErrors('password', 'password_confirmation')" @update:confirmation="form.clearErrors('password_confirmation')" />
                </div>
                <div v-if="mode === 'login'" class="mt-2 flex flex-wrap items-center justify-between gap-x-2 text-sm">
                    <label class="flex min-h-11 cursor-pointer items-center gap-2"><input v-model="form.remember" type="checkbox" class="size-4 accent-brass"> Remember me</label>
                    <Link href="/forgot-password" class="record-link">Forgot password?</Link>
                </div>
                <SubmitButton :busy="form.processing" :busy-label="mode === 'login' ? 'Entering the study…' : 'Submitting…'" :icon="mode === 'login' ? 'quill' : undefined" class="mt-4 w-full">{{ view.action }}</SubmitButton>
            </form>
            <div v-if="mode === 'login' || mode === 'register'" class="mt-4">
                <component :is="$page.props.googleSignIn ? 'a' : 'button'"
                    :href="$page.props.googleSignIn ? '/auth/google' : undefined"
                    :type="$page.props.googleSignIn ? undefined : 'button'"
                    :disabled="!$page.props.googleSignIn" class="google-sign-in">
                    <img :src="'/images/google-g.png'" alt="" width="18" height="18">
                    <span>Continue with Google</span>
                </component>
                <p v-if="!$page.props.googleSignIn" class="mt-2 text-xs text-muted">Google sign-in is awaiting setup.</p>
            </div>
            <div class="mt-5 border-t border-line pt-4 text-sm text-muted">
                <template v-if="mode === 'login'">New to Lib Me Alone? <Link href="/register" class="record-link">Create an account</Link></template>
                <template v-else><Link href="/login" class="record-link gap-2 pl-0"><Icon name="left" :size="16" /> Back to sign in</Link></template>
            </div>
        </section>
    </AppShell>
</template>

<style scoped>
.google-sign-in {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    width: 100%;
    min-height: 44px;
    padding: 0 12px;
    border: 1px solid #8e918f;
    border-radius: 4px;
    background: #131314;
    color: #e3e3e3;
    font: 500 14px/20px "Google Sans", Arial, sans-serif;
}

.google-sign-in[href]:hover { background: #252526; }
.google-sign-in:disabled { opacity: .65; }
</style>
