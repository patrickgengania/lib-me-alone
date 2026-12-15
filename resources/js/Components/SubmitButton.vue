<script setup>
import Icon from './Icon.vue';
defineProps({ busy: Boolean, disabled: Boolean, icon: String, danger: Boolean, busyLabel: { type: String, default: 'Working…' } });
</script>

<template>
    <button type="submit" class="button" :class="danger ? 'button-danger' : 'button-primary'" :disabled="busy || disabled" :aria-busy="busy">
        <span v-if="busy" class="spinner" aria-hidden="true" />
        <Icon v-else-if="icon" :name="icon" :size="17" />
        <span v-if="busy">{{ busyLabel }}</span><slot v-else />
    </button>
</template>
