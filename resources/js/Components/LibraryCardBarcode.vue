<script setup>
import { computed } from 'vue';

const props = defineProps({ number: { type: String, required: true } });

// Code 128 symbol widths, indexed by codeword. Each starts with a dark bar.
const patterns = [
    '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
    '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
    '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
    '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
    '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
    '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
    '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
    '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
    '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
    '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
    '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
];
const startB = 104;
const stop = 106;
const quietZone = 10;
const height = 48;

const barcode = computed(() => {
    const characters = Array.from(props.number, (character) => character.charCodeAt(0) - 32);
    const checksum = characters.reduce((sum, code, index) => sum + code * (index + 1), startB) % 103;
    const bars = [];
    let x = quietZone;
    for (const code of [startB, ...characters, checksum, stop]) {
        Array.from(patterns[code], Number).forEach((width, index) => {
            if (index % 2 === 0) bars.push({ x, width });
            x += width;
        });
    }
    return { bars, width: x + quietZone };
});
</script>

<template>
    <svg :viewBox="`0 0 ${barcode.width} ${height}`" preserveAspectRatio="none" shape-rendering="crispEdges"
        role="img" aria-label="Library card barcode" class="block h-14 w-full max-w-80 rounded-sm">
        <rect :width="barcode.width" :height="height" fill="white" />
        <rect v-for="bar in barcode.bars" :key="bar.x" :x="bar.x" y="5" :width="bar.width" :height="height - 10" fill="black" />
    </svg>
</template>
