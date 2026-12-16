<script setup>
import { computed } from 'vue';
const props = defineProps({ status: String });
const styles = {
    active: ['Active', 'green'], available: ['Available', 'green'], returned: ['Returned', 'green'],
    returned_early: ['Returned Early', 'green'], returned_on_time: ['Returned On Time', 'green'], returned_late: ['Returned Late', 'red'],
    return_requested: ['Return requested', 'amber'],
    borrowed: ['On loan', 'blue'], pending: ['Pending', 'amber'], overdue: ['Overdue', 'red'],
    rejected: ['Rejected', 'red'], lost: ['Lost', 'red'], cancelled: ['Cancelled', 'gray'], inactive: ['Inactive', 'gray'],
    Missing: ['Missing', 'amber'], Lost: ['Lost', 'red'], Retired: ['Retired', 'gray'],
    unavailable: ['Unavailable', 'gray'],
};
const display = computed(() => styles[props.status] || [props.status, 'gray']);
</script>

<template>
    <span class="badge" :data-tone="display[1]"><span class="size-1.5 rounded-full bg-current" aria-hidden="true" />{{ display[0] }}</span>
</template>
