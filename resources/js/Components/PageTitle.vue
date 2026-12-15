<script setup>
defineProps({ title: String, description: String });
</script>

<template>
    <div class="mb-7 flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <h1 class="page-title">{{ title }}</h1>
            <p v-if="description" class="mt-2 max-w-2xl text-muted">{{ description }}</p>
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2"><slot name="actions" /></div>
    </div>
</template>
