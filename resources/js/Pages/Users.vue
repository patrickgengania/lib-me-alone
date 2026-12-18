<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import ActionDialog from '../Components/ActionDialog.vue';
import AppShell from '../Components/AppShell.vue';
import DataTable from '../Components/DataTable.vue';
import EmptyState from '../Components/EmptyState.vue';
import FilterBar from '../Components/FilterBar.vue';
import PageTitle from '../Components/PageTitle.vue';
import Pagination from '../Components/Pagination.vue';
import StatusBadge from '../Components/StatusBadge.vue';
import { accountStatuses, dateLabel, sortByDate } from '../format';

defineProps({ users: Object, filters: Object, libraryTimezone: String });
const action = ref(null);
const fields = [
    { key: 'status', label: 'Status', options: accountStatuses },
    { key: 'sort', label: 'Sort by', default: 'newest', options: [...sortByDate, ['name', 'Name A–Z']] },
];
function toggle(user) {
    action.value = {
        title: user.is_active ? 'Deactivate member?' : 'Activate member?',
        description: user.is_active ? user.name + ' will be signed out and lose access until reactivated. Existing loans stay on record.' : user.name + ' will be able to sign in and request books again.',
        label: user.is_active ? 'Deactivate' : 'Activate',
        url: '/admin/users/' + user.id,
        data: { is_active: !user.is_active },
        danger: user.is_active,
    };
}
</script>

<template>
    <AppShell title="Users">
        <PageTitle title="Users" description="Find library accounts and control member access." />
        <section class="panel">
            <FilterBar url="/admin/users" :filters="filters" :fields="fields" placeholder="Name, email, or library card number" />
            <DataTable :columns="[['account', 'Account', filters.sort === 'name' ? 'ascending' : undefined], ['role', 'Role'], ['state', 'Status'], ['active_loans', 'Active loans'], ['joined', 'Joined'], ['actions', 'Actions']]" :rows="users.data" label="Library users">
                <template #account="{ row }">
                    <Link v-if="row.role === 'user'" :href="'/admin/users/' + row.id" class="record-link">{{ row.name }}</Link>
                    <p v-else class="font-semibold">{{ row.name }}</p>
                    <p class="mt-0.5 text-xs text-muted"><span v-if="row.library_card_number">{{ row.library_card_number }} · </span>{{ row.email }}</p>
                </template>
                <template #role="{ row }">{{ row.role === 'admin' ? 'Administrator' : 'Library member' }}</template>
                <template #state="{ row }"><StatusBadge :status="row.is_active ? 'active' : 'inactive'" /></template>
                <template #joined="{ row }">{{ dateLabel(row.created_at, libraryTimezone) }}</template>
                <template #actions="{ row }"><button v-if="row.role === 'user'" type="button" class="record-link" :class="{ 'text-danger': row.is_active }" :aria-label="(row.is_active ? 'Deactivate ' : 'Activate ') + row.name" @click="toggle(row)">{{ row.is_active ? 'Deactivate' : 'Activate' }}</button><span v-else class="text-muted">—</span></template>
                <template #empty><EmptyState icon="users" title="No matching users" description="Try another search or clear the selected filters." /></template>
            </DataTable>
            <Pagination :page="users" />
        </section>
        <ActionDialog :action="action" @close="action = null" />
    </AppShell>
</template>
