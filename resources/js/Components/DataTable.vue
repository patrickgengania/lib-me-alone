<script setup>
defineProps({ columns: { type: Array, required: true }, rows: { type: Array, required: true }, label: String });
</script>

<template>
    <table v-if="rows.length" class="data-table" role="table" :aria-label="label">
        <thead role="rowgroup">
            <tr role="row"><th v-for="column in columns" :key="column[0]" :id="label.replaceAll(' ', '-').toLowerCase() + '-' + column[0]" scope="col" role="columnheader" :aria-sort="column[2]">{{ column[1] }}</th></tr>
        </thead>
        <tbody role="rowgroup">
            <tr v-for="row in rows" :key="row.id" role="row">
                <td v-for="column in columns" :key="column[0]" role="cell" :headers="label.replaceAll(' ', '-').toLowerCase() + '-' + column[0]">
                    <span class="mobile-cell-label" aria-hidden="true">{{ column[1] }}</span>
                    <div class="min-w-0 wrap-anywhere"><slot :name="column[0]" :row="row">{{ row[column[0]] ?? '—' }}</slot></div>
                </td>
            </tr>
        </tbody>
    </table>
    <slot v-else name="empty" />
</template>
