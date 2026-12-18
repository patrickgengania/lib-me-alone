<script setup>
import { Link, router } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import EmptyState from '../Components/EmptyState.vue';
import PageTitle from '../Components/PageTitle.vue';
import Pagination from '../Components/Pagination.vue';
import { timestampLabel } from '../format';

defineProps({ notifications: Object, libraryTimezone: String });
</script>

<template>
    <AppShell title="Notifications">
        <PageTitle title="Notifications">
            <template #actions>
                <button v-if="$page.props.unreadNotifications" type="button" class="button button-secondary" @click="router.patch('/notifications', {}, { preserveScroll: true })">Mark all as read</button>
            </template>
        </PageTitle>
        <section class="panel">
            <ul v-if="notifications.data.length" class="divide-y divide-line">
                <li v-for="entry in notifications.data" :key="entry.id" class="px-4 py-3" :class="{ 'bg-accent-panel': !entry.read_at }">
                    <Link :href="entry.url" class="record-link">{{ entry.message }}</Link>
                    <p class="text-xs text-muted"><span v-if="!entry.read_at">Unread · </span>{{ timestampLabel(entry.created_at, libraryTimezone) }}</p>
                </li>
            </ul>
            <EmptyState v-else icon="bell" title="No notifications yet" />
            <Pagination :page="notifications" />
        </section>
    </AppShell>
</template>
