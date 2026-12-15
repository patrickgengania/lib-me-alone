<script setup>
import { ref } from 'vue';
import Icon from './Icon.vue';

defineProps({
    id: { type: String, required: true }, label: { type: String, required: true },
    type: { type: String, default: 'text' }, error: String, hint: String,
    required: Boolean, options: Array, rows: { type: Number, default: 4 },
});
defineOptions({ inheritAttrs: false });
defineEmits(['file']);
const model = defineModel();
const visible = ref(false);
</script>

<template>
    <div class="min-w-0" :class="$attrs.class">
        <label :for="id" class="field-label">{{ label }} <span v-if="required" class="text-gold" aria-hidden="true">*</span></label>
        <div :class="{ relative: type === 'password' }">
            <select v-if="options" :id="id" v-model="model" class="field" :aria-invalid="Boolean(error)" :aria-required="required" :aria-describedby="[hint && id + '-hint', error && id + '-error'].filter(Boolean).join(' ') || undefined" v-bind="$attrs">
                <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
            <textarea v-else-if="type === 'textarea'" :id="id" v-model="model" :rows="rows" class="field" :aria-invalid="Boolean(error)" :aria-required="required" :aria-describedby="[hint && id + '-hint', error && id + '-error'].filter(Boolean).join(' ') || undefined" v-bind="$attrs" />
            <input v-else-if="type === 'file'" :id="id" type="file" class="field" :aria-invalid="Boolean(error)" :aria-describedby="[hint && id + '-hint', error && id + '-error'].filter(Boolean).join(' ') || undefined" v-bind="$attrs" @change="$emit('file', $event.target.files[0] ?? null)">
            <input v-else :id="id" v-model="model" :type="type === 'password' && visible ? 'text' : type" class="field" :class="{ 'pr-12': type === 'password' }" :aria-invalid="Boolean(error)" :aria-required="required" :aria-describedby="[hint && id + '-hint', error && id + '-error'].filter(Boolean).join(' ') || undefined" v-bind="$attrs">
            <button v-if="type === 'password'" type="button" class="icon-button absolute top-0 right-0 text-muted" :aria-label="visible ? 'Hide ' + label.toLowerCase() : 'Show ' + label.toLowerCase()" :aria-pressed="visible" @click="visible = !visible"><Icon :name="visible ? 'hidden' : 'eye'" :size="18" /></button>
        </div>
        <p v-if="hint" :id="id + '-hint'" class="mt-1.5 text-sm text-muted">{{ hint }}</p>
        <p v-if="error" :id="id + '-error'" class="mt-1.5 text-sm font-medium text-danger">{{ error }}</p>
    </div>
</template>
