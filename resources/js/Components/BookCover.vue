<script setup>
import { computed, ref, watch } from 'vue';
import Icon from './Icon.vue';
const props = defineProps({ book: { type: Object, required: true }, small: Boolean });
const failed = ref(false);
watch(() => props.book.cover_url, () => failed.value = false);
const tone = computed(() => (props.book.category_id || props.book.id || 0) % 6);
</script>

<template>
    <span class="book-cover" :class="{ 'cover-small': small }" :data-cover="tone" aria-hidden="true">
        <img v-if="book.cover_url && !failed" :src="book.cover_url" loading="lazy" alt="" @error="failed = true">
        <template v-else>
            <Icon name="reading" :size="small ? 18 : 27" />
            <span v-if="!small" class="cover-title">{{ book.title }}</span>
            <span v-if="!small" class="cover-author">{{ book.author }}</span>
        </template>
    </span>
</template>
