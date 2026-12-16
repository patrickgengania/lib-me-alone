<script setup>
import { onUnmounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Icon from './Icon.vue';

defineProps({ departing: Boolean });
const page = usePage();
const toast = ref(null);
let timer;

watch(() => [page.props.flash, page.props.errors?.action], ([flash, action]) => {
    clearTimeout(timer);
    const error = action || flash?.error;
    const message = error || flash?.success;
    toast.value = message ? { error: Boolean(error), message, studyExit: !error && flash.studyMotion === 'exit' } : null;
    if (message && !error) timer = setTimeout(() => toast.value = null, 5000);
}, { immediate: true });
onUnmounted(() => clearTimeout(timer));
</script>

<template>
    <div class="pointer-events-none fixed inset-x-4 bottom-4 z-50 flex justify-end sm:inset-x-6" aria-live="polite" aria-atomic="true">
        <div v-if="departing || toast" class="pointer-events-auto flex w-full max-w-sm items-center gap-3 rounded-xl border bg-surface p-2 pl-4 shadow-lg"
            :class="(departing || toast?.studyExit) ? 'study-exit-toast border-brass text-gold' : (toast?.error ? 'border-danger/60 text-danger' : 'border-success/60 text-success')">
            <Icon :name="toast?.error ? 'warning' : 'check'" />
            <span class="grow text-sm font-medium">{{ departing ? 'See you again!' : toast.message }}</span>
            <button v-if="!departing" type="button" class="icon-button" aria-label="Dismiss notification" @click="toast = null"><Icon name="close" :size="17" /></button>
        </div>
    </div>
</template>
