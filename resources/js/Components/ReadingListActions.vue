<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Icon from './Icon.vue';

const props = defineProps({ url: String, favorite: Boolean, readingList: Boolean });
const busy = ref(false);

function toggle(list, enabled) {
    router.patch(props.url, { list, enabled }, {
        preserveScroll: true,
        onStart: () => busy.value = true,
        onFinish: () => busy.value = false,
    });
}
</script>

<template>
    <div class="flex flex-wrap gap-1">
        <button type="button" class="record-link gap-1.5" :aria-pressed="favorite" :disabled="busy" @click="toggle('favorite', !favorite)">
            <Icon name="heart" :size="16" :class="{ 'fill-current text-gold': favorite }" />
            {{ favorite ? 'Remove favorite' : 'Add to favorites' }}
        </button>
        <button type="button" class="record-link gap-1.5" :aria-pressed="readingList" :disabled="busy" @click="toggle('reading_list', !readingList)">
            <Icon name="bookmark" :size="16" :class="{ 'fill-current text-gold': readingList }" />
            {{ readingList ? 'Remove from reading list' : 'Add to reading list' }}
        </button>
    </div>
</template>
