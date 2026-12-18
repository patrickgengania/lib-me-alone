<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import ActionDialog from '../Components/ActionDialog.vue';
import AppShell from '../Components/AppShell.vue';
import DataTable from '../Components/DataTable.vue';
import EmptyState from '../Components/EmptyState.vue';
import FormErrors from '../Components/FormErrors.vue';
import FormField from '../Components/FormField.vue';
import PageTitle from '../Components/PageTitle.vue';
import Pagination from '../Components/Pagination.vue';
import SubmitButton from '../Components/SubmitButton.vue';
import { timestampLabel } from '../format';

const props = defineProps({
    sessions: Object, shelves: Array, stocktake: Object, items: Object,
    findings: Object, counts: Object, finding: String, libraryTimezone: String,
});
const indexUrl = '/admin/stocktakes';
const reportUrl = computed(() => indexUrl + '/' + props.stocktake?.id);
const title = computed(() => props.stocktake ? (props.stocktake.shelf_location ?? 'Unassigned copies') : 'Inventory stocktake');
const isOpen = computed(() => props.stocktake && !props.stocktake.completed_at);
const start = useForm({ shelf_location: '' });
const scan = useForm({ barcode: '' });
const scanForm = ref(null);
const action = ref(null);
const sessionColumns = [['shelf', 'Shelf'], ['created', 'Started'], ['started_by_name', 'Staff'], ['status', 'Status']];
const itemColumns = [
    ['title', 'Book'], ['barcode', 'Barcode'], ['catalog_shelf', 'Catalog shelf'],
    ['copy', 'Catalog status'], ['finding', 'Finding'], ['resolution', 'Resolution'],
];
const resolutions = { missing: 'Marked missing', shelf_updated: 'Shelf updated' };
const findingTones = { found: 'green', misplaced: 'amber', not_seen: 'amber', excluded: 'gray' };

function recordScan() {
    scan.post(reportUrl.value + '/scan', {
        preserveScroll: true,
        onSuccess: () => scan.reset('barcode'),
        onFinish: () => {
            const input = scanForm.value?.querySelector('input');
            input?.focus();
            input?.select();
        },
    });
}

function confirmResolution(row) {
    const missing = row.finding === 'not_seen';
    action.value = {
        title: missing ? 'Mark this copy missing?' : 'Update the catalog shelf?',
        description: missing
            ? `Confirm that “${row.title}” (${row.barcode}) was absent from the shelf. This removes the copy from available stock.`
            : `Set the catalog shelf for “${row.title}” (${row.barcode}) to ${props.stocktake.shelf_location}.`,
        label: missing ? 'Mark missing' : 'Update shelf',
        danger: missing,
        data: { resolution: missing ? 'missing' : 'shelf_updated' },
        url: reportUrl.value + '/items/' + row.id,
    };
}

function confirmFinish() {
    action.value = {
        title: 'Finish this stocktake?',
        description: 'This closes scanning and corrections for this report. Any unresolved discrepancies stay in the report for follow-up.',
        label: 'Finish stocktake',
        url: reportUrl.value + '/finish',
    };
}
</script>

<template>
    <AppShell :title="title">
        <PageTitle :title="title" :description="stocktake ? (isOpen ? 'Scan copies on this shelf and review discrepancies.' : 'Completed stocktake report.') : 'Check physical copies by shelf and review what needs follow-up.'">
            <template v-if="stocktake" #actions>
                <Link :href="indexUrl" class="button button-secondary">All stocktakes</Link>
                <a :href="reportUrl + '/export'" class="button button-secondary">Export CSV</a>
                <button v-if="isOpen" type="button" class="button button-primary" @click="confirmFinish">Finish stocktake</button>
            </template>
        </PageTitle>

        <template v-if="!stocktake">
            <form class="panel mb-5 p-4 sm:p-5" @submit.prevent="start.post(indexUrl)">
                <h2 class="section-title mb-3">Start a stocktake</h2>
                <div class="flex flex-wrap items-start gap-3">
                    <FormField id="stocktake-shelf" v-model="start.shelf_location" class="w-full sm:w-72" label="Shelf location" list="stocktake-shelves"
                        maxlength="100" hint="Leave blank to count copies without a catalog shelf." :error="start.errors.shelf_location" />
                    <datalist id="stocktake-shelves"><option v-for="shelf in shelves" :key="shelf" :value="shelf" /></datalist>
                    <SubmitButton class="sm:mt-7" :busy="start.processing">Start stocktake</SubmitButton>
                </div>
            </form>
            <section class="panel">
                <DataTable :columns="sessionColumns" :rows="sessions.data" label="Stocktake reports">
                    <template #shelf="{ row }"><Link :href="indexUrl + '/' + row.id" class="record-link">{{ row.shelf_location ?? 'Unassigned copies' }}</Link></template>
                    <template #created="{ row }">{{ timestampLabel(row.created_at, libraryTimezone) }}</template>
                    <template #status="{ row }"><span class="badge" :data-tone="row.completed_at ? 'green' : 'amber'">{{ row.completed_at ? 'Completed' : 'In progress' }}</span></template>
                    <template #empty><EmptyState icon="clipboard" title="No stocktakes yet" /></template>
                </DataTable>
                <Pagination :page="sessions" />
            </section>
        </template>

        <template v-else>
            <form v-if="isOpen" ref="scanForm" class="panel mb-5 p-4 sm:p-5" @submit.prevent="recordScan">
                <FormErrors v-if="scan.errors.action" :errors="{ action: scan.errors.action }" />
                <div class="flex flex-wrap items-start gap-3">
                    <FormField id="stocktake-barcode" v-model="scan.barcode" class="w-full sm:w-72" label="Copy barcode" maxlength="80"
                        autocomplete="off" autofocus required :error="scan.errors.barcode" />
                    <SubmitButton class="sm:mt-7" :busy="scan.processing">Record scan</SubmitButton>
                </div>
            </form>
            <nav class="mb-5 flex flex-wrap gap-2" aria-label="Stocktake findings">
                <Link :href="reportUrl" class="button button-secondary" :aria-current="!finding ? 'page' : undefined">All findings</Link>
                <Link v-for="(label, key) in findings" :key="key" :href="reportUrl + '?finding=' + key" class="button button-secondary"
                    :class="{ 'border-brass bg-accent-panel': finding === key }" :aria-current="finding === key ? 'page' : undefined">
                    {{ label }} <span class="text-gold">{{ counts[key] ?? 0 }}</span>
                </Link>
            </nav>
            <section class="panel">
                <DataTable :columns="itemColumns" :rows="items.data" label="Copy findings">
                    <template #catalog_shelf="{ row }">{{ row.catalog_shelf ?? 'Unassigned' }}</template>
                    <template #copy="{ row }">{{ row.copy_status }} <span class="text-muted">· {{ row.condition }}</span></template>
                    <template #finding="{ row }">
                        <span class="badge" :data-tone="findingTones[row.finding]">{{ findings[row.finding] }}</span>
                        <p v-if="row.scanned_at" class="mt-1 text-xs text-muted">{{ timestampLabel(row.scanned_at, libraryTimezone) }}</p>
                    </template>
                    <template #resolution="{ row }">
                        <span v-if="row.resolution">{{ resolutions[row.resolution] }}</span>
                        <button v-else-if="isOpen && row.finding === 'not_seen'" type="button" class="record-link text-danger" @click="confirmResolution(row)">Mark missing</button>
                        <button v-else-if="isOpen && row.finding === 'misplaced' && stocktake.shelf_location" type="button" class="record-link" @click="confirmResolution(row)">Update shelf</button>
                        <span v-else-if="row.finding === 'not_seen' || row.finding === 'misplaced'" class="text-muted">Needs review</span>
                    </template>
                    <template #empty><EmptyState icon="clipboard" title="No copies for this view" /></template>
                </DataTable>
                <Pagination :page="items" />
            </section>
            <ActionDialog :action="action" @close="action = null" />
        </template>
    </AppShell>
</template>
