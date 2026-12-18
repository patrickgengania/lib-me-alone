<script setup>
import { nextTick, ref, watch } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({ errors: Object, prefix: { type: String, default: '' } });
const summary = ref(null);

watch(() => props.errors, async (errors) => {
    if (!Object.keys(errors || {}).length) return;
    await nextTick();
    summary.value?.focus();
});
</script>

<template>
    <div v-if="Object.keys(errors || {}).length" ref="summary" tabindex="-1" role="alert" class="mb-4 rounded-lg border border-danger/45 bg-danger-panel p-3 text-sm text-danger">
        <p class="flex items-center gap-2 font-semibold"><Icon name="warning" :size="17" /> Review the following</p>
        <ul class="mt-1 list-inside list-disc">
            <li v-for="(message, field) in errors" :key="field">
                <a v-if="!['action', 'token'].includes(field)" :href="'#' + prefix + field" class="underline decoration-danger underline-offset-2">{{ message }}</a>
                <span v-else>{{ message }}</span>
            </li>
        </ul>
        <slot />
    </div>
</template>
