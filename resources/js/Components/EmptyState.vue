<script setup>
import Icon from './Icon.vue';
defineProps({ icon: { type: String, default: 'reading' }, title: String, description: String });
</script>

<template>
    <div class="px-5 py-11 text-center">
        <span class="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-accent-panel text-gold"><Icon :name="icon" :size="23" /></span>
        <p class="font-semibold">{{ title }}</p>
        <p class="mx-auto mt-1 max-w-md text-sm text-muted">{{ description }}</p>
        <div v-if="$slots.default" class="mt-4"><slot /></div>
    </div>
</template>
