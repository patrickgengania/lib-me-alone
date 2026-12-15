<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';

const props = defineProps({ status: Number });
const messages = {
    403: ['Access restricted', 'Your account does not have access to this page.'],
    404: ['Page not found', 'The page or catalog record may have been moved or removed.'],
    419: ['Session expired', 'Return to the library and sign in again if prompted.'],
    429: ['Too many attempts', 'Wait a minute and try again.'],
    503: ['Library temporarily unavailable', 'Please try again shortly.'],
};
const message = computed(() => messages[props.status] || ['Something went wrong', 'Return to the library and try again.']);
</script>

<template>
    <AppShell :title="message[0]">
        <section class="panel mx-auto my-4 max-w-lg p-6 sm:my-8 sm:p-8">
            <h1 class="page-title">{{ message[0] }}</h1>
            <p class="mt-2 mb-6 text-muted">{{ message[1] }}</p>
            <Link href="/" class="button button-primary">Return to the library</Link>
        </section>
    </AppShell>
</template>
