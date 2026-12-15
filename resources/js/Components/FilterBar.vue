<script setup>
import { reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Icon from './Icon.vue';

const props = defineProps({ url: String, filters: Object, fields: Array, placeholder: String });
const values = reactive({});
const loading = ref(false);

watch(() => props.filters, (incoming) => {
    values.q = incoming?.q || '';
    for (const field of props.fields || []) values[field.key] = incoming?.[field.key] ?? field.default ?? '';
}, { immediate: true });

function visit(reset = false) {
    const filters = reset ? {} : Object.fromEntries(Object.entries(values).filter(([, value]) => value !== '' && value !== null));
    router.get(props.url, filters, {
        preserveState: true, preserveScroll: true,
        onStart: () => loading.value = true,
        onFinish: () => loading.value = false,
    });
}
</script>

<template>
    <form class="flex flex-wrap items-end gap-3 border-b border-line p-4 sm:p-5" aria-label="Filter records" @submit.prevent="visit()">
        <div class="min-w-0 basis-full sm:min-w-48 sm:flex-[2_1_200px]">
            <label for="query" class="field-label">Search</label>
            <div class="relative">
                <Icon name="search" :size="18" class="pointer-events-none absolute top-3.5 left-3 text-muted" />
                <input id="query" v-model.trim="values.q" type="search" maxlength="160" class="field pl-9" :placeholder="placeholder">
            </div>
        </div>
        <div v-for="field in fields" :key="field.key" class="min-w-32 flex-1">
            <label :for="'filter-' + field.key" class="field-label">{{ field.label }}</label>
            <select :id="'filter-' + field.key" v-model="values[field.key]" class="field">
                <option v-for="option in field.options" :key="option[0]" :value="option[0]">{{ option[1] }}</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="button button-secondary" :disabled="loading" :aria-busy="loading"><span v-if="loading" class="spinner" aria-hidden="true" />{{ loading ? 'Applying…' : 'Apply' }}</button>
            <button v-if="Object.keys(filters || {}).some((key) => key !== 'page')" type="button" class="button button-plain" :disabled="loading" @click="visit(true)">Clear</button>
        </div>
    </form>
</template>
