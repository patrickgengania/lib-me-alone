<script setup>
import { computed, ref, watch, watchEffect } from 'vue';
import ModalDialog from './ModalDialog.vue';

const props = defineProps({ source: String });
const emit = defineEmits(['close', 'apply']);
const canvas = ref(null);
const image = ref(null);
const zoom = ref(1);
const horizontal = ref(50);
const vertical = ref(50);
const rendering = ref(false);
const error = ref('');
let drag = null;

function resetCrop() {
    zoom.value = 1;
    horizontal.value = 50;
    vertical.value = 50;
}

watch(() => props.source, () => {
    image.value = null;
    error.value = '';
    rendering.value = false;
    drag = null;
    resetCrop();
});

const crop = computed(() => {
    if (!image.value) return null;

    const { naturalWidth, naturalHeight } = image.value;
    const size = Math.min(naturalWidth, naturalHeight) / zoom.value;
    const horizontalRoom = naturalWidth - size;
    const verticalRoom = naturalHeight - size;

    return { size, horizontalRoom, verticalRoom };
});

watchEffect(() => {
    if (!canvas.value || !crop.value) return;

    const { size, horizontalRoom, verticalRoom } = crop.value;
    const { width, height } = canvas.value;
    const context = canvas.value.getContext('2d');
    context.clearRect(0, 0, width, height);
    context.drawImage(image.value, horizontalRoom * horizontal.value / 100, verticalRoom * vertical.value / 100,
        size, size, 0, 0, width, height);
});

function loadImage(event) {
    image.value = event.target;
}

function startDrag(event) {
    if (!crop.value || rendering.value || event.button !== 0 || drag) return;

    event.currentTarget.setPointerCapture(event.pointerId);
    drag = {
        id: event.pointerId,
        x: event.clientX,
        y: event.clientY,
        horizontal: horizontal.value,
        vertical: vertical.value,
        sourcePixelsPerDisplayPixel: crop.value.size / event.currentTarget.clientWidth,
    };
}

function moveDrag(event) {
    if (drag?.id !== event.pointerId) return;

    const { horizontalRoom, verticalRoom } = crop.value;
    if (horizontalRoom > 0) {
        const offset = (event.clientX - drag.x) * drag.sourcePixelsPerDisplayPixel;
        horizontal.value = Math.round(Math.min(100, Math.max(0, drag.horizontal - offset / horizontalRoom * 100)));
    }
    if (verticalRoom > 0) {
        const offset = (event.clientY - drag.y) * drag.sourcePixelsPerDisplayPixel;
        vertical.value = Math.round(Math.min(100, Math.max(0, drag.vertical - offset / verticalRoom * 100)));
    }
}

function stopDrag(event) {
    if (drag?.id === event.pointerId) drag = null;
}

function applyCrop() {
    const source = props.source;
    rendering.value = true;
    canvas.value.toBlob((blob) => {
        if (source !== props.source) return;

        rendering.value = false;
        if (!blob) {
            error.value = 'Could not crop this picture. Choose another image.';
            return;
        }

        emit('apply', new File([blob], blob.type === 'image/webp' ? 'avatar.webp' : 'avatar.png', { type: blob.type }));
    }, 'image/webp', 0.92);
}
</script>

<template>
    <ModalDialog :open="Boolean(source)" title="Crop profile picture" :busy="rendering" @close="emit('close')">
        <img v-if="source" :key="source" :src="source" alt="" hidden @load="loadImage"
            @error="error = 'Could not open this picture. Choose another image.'">
        <p v-if="error" role="alert" class="text-sm text-danger">{{ error }}</p>
        <template v-if="crop">
            <p class="mb-3 text-sm text-muted">Drag to position your photo, or use the sliders. The circle shows how it will appear on your profile.</p>
            <canvas ref="canvas" width="512" height="512" role="img" aria-label="Cropped profile picture preview"
                class="mx-auto block aspect-square w-full max-w-56 cursor-grab touch-none rounded-full border border-brass bg-workspace active:cursor-grabbing"
                @pointerdown="startDrag" @pointermove="moveDrag" @pointerup="stopDrag" @pointercancel="stopDrag" @lostpointercapture="stopDrag" />
            <fieldset class="mt-4 grid gap-3" :disabled="rendering">
                <label class="grid gap-1 text-sm font-semibold">
                    Zoom
                    <input v-model.number="zoom" class="w-full accent-brass" type="range" min="1" max="3" step="0.05">
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="grid gap-1 text-sm font-semibold">
                        Horizontal position
                        <input v-model.number="horizontal" class="w-full accent-brass disabled:opacity-50" type="range" min="0" max="100"
                            :disabled="crop.horizontalRoom === 0">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">
                        Vertical position
                        <input v-model.number="vertical" class="w-full accent-brass disabled:opacity-50" type="range" min="0" max="100"
                            :disabled="crop.verticalRoom === 0">
                    </label>
                </div>
            </fieldset>
        </template>
        <p v-else-if="!error" role="status" class="text-sm text-muted">Opening picture…</p>
        <div class="mt-5 flex flex-wrap justify-end gap-2">
            <button v-if="crop" type="button" class="button button-secondary" :disabled="rendering" @click="resetCrop">Reset crop</button>
            <button type="button" class="button button-secondary" :disabled="rendering" @click="emit('close')">Cancel</button>
            <button type="button" class="button button-primary" :disabled="!crop || rendering" @click="applyCrop">Use photo</button>
        </div>
    </ModalDialog>
</template>
