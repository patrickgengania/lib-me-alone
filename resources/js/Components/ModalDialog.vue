<script setup>
import { onMounted, ref, useId, watch } from 'vue';
import Icon from './Icon.vue';
const props = defineProps({ open: Boolean, title: String, busy: Boolean });
const emit = defineEmits(['close']);
const dialog = ref(null);
const titleId = useId();
let trigger;

function sync() {
    if (props.open && !dialog.value.open) {
        trigger = document.activeElement;
        dialog.value.showModal();
    } else if (!props.open && dialog.value.open) {
        dialog.value.close();
        if (trigger?.isConnected) trigger.focus();
    }
}
onMounted(sync);
watch(() => props.open, sync, { flush: 'post' });
function close() {
    if (!props.busy) emit('close');
}
</script>

<template>
    <dialog ref="dialog" class="modal-dialog" :aria-labelledby="titleId" @cancel.prevent="close" @click.self="close">
        <div class="p-5 sm:p-6">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 :id="titleId" class="text-xl font-semibold">{{ title }}</h2>
                <button type="button" class="icon-button" :disabled="busy" aria-label="Close dialog" autofocus @click="close"><Icon name="close" /></button>
            </div>
            <slot />
        </div>
    </dialog>
</template>
