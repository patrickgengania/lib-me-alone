<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ActionDialog from '../Components/ActionDialog.vue';
import AppShell from '../Components/AppShell.vue';
import DataTable from '../Components/DataTable.vue';
import EmptyState from '../Components/EmptyState.vue';
import FilterBar from '../Components/FilterBar.vue';
import FormErrors from '../Components/FormErrors.vue';
import FormField from '../Components/FormField.vue';
import Icon from '../Components/Icon.vue';
import ModalDialog from '../Components/ModalDialog.vue';
import PageTitle from '../Components/PageTitle.vue';
import Pagination from '../Components/Pagination.vue';
import SubmitButton from '../Components/SubmitButton.vue';
import { sortByDate } from '../format';

defineProps({ categories: Object, filters: Object });
const editing = ref(null);
const showEditor = ref(false);
const action = ref(null);
const form = useForm({ name: '', description: '' });
const fields = [{ key: 'sort', label: 'Sort by', default: 'name', options: [['name', 'Name A–Z'], ...sortByDate] }];

function open(category = null) {
    editing.value = category;
    form.defaults({ name: category?.name || '', description: category?.description || '' });
    form.reset();
    form.clearErrors();
    showEditor.value = true;
}
function save() {
    form.submit(editing.value ? 'patch' : 'post', editing.value ? '/admin/categories/' + editing.value.id : '/admin/categories', {
        preserveScroll: true,
        onSuccess: () => showEditor.value = false,
    });
}
function remove(category) {
    action.value = {
        title: 'Delete category?', description: 'Delete “' + category.name + '” from the catalog categories?',
        label: 'Delete category', url: '/admin/categories/' + category.id, method: 'delete', danger: true,
    };
}
</script>

<template>
    <AppShell title="Categories">
        <PageTitle title="Categories" description="Organize the collection so members can find related titles.">
            <template #actions><button type="button" class="button button-primary" @click="open()"><Icon name="plus" :size="18" />Add category</button></template>
        </PageTitle>
        <section class="panel">
            <FilterBar url="/admin/categories" :filters="filters" :fields="fields" placeholder="Category name or description" />
            <DataTable :columns="[['name', 'Name', !filters.sort || filters.sort === 'name' ? 'ascending' : undefined], ['description', 'Description'], ['books_count', 'Titles'], ['actions', 'Actions']]" :rows="categories.data" label="Categories">
                <template #name="{ row }"><span class="font-semibold">{{ row.name }}</span></template>
                <template #actions="{ row }">
                    <div class="record-actions">
                        <button type="button" class="record-link" :aria-label="'Edit ' + row.name" @click="open(row)">Edit</button>
                        <button type="button" class="record-link text-danger" :aria-label="'Delete ' + row.name" @click="remove(row)">Delete</button>
                    </div>
                </template>
                <template #empty><EmptyState icon="folder" title="No categories found" description="Try another search or create a category to organize the catalog." /></template>
            </DataTable>
            <Pagination :page="categories" />
        </section>
        <ModalDialog :open="showEditor" :title="editing ? 'Edit category' : 'Add category'" :busy="form.processing" @close="showEditor = false">
            <form novalidate @submit.prevent="save">
                <FormErrors :errors="form.errors" />
                <div class="space-y-4">
                    <FormField id="name" v-model="form.name" label="Category name" maxlength="100" :error="form.errors.name" required />
                    <FormField id="description" v-model="form.description" label="Description" type="textarea" maxlength="500" :error="form.errors.description" />
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="button button-secondary" :disabled="form.processing" @click="showEditor = false">Cancel</button>
                    <SubmitButton :busy="form.processing">{{ editing ? 'Save changes' : 'Add category' }}</SubmitButton>
                </div>
            </form>
        </ModalDialog>
        <ActionDialog :action="action" @close="action = null" />
    </AppShell>
</template>
