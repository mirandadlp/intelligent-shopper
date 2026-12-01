<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { dateTime, relative } from '@/utils/format';

const props = defineProps({ notifications: Object, types: Object, filters: Object });
const icons = {
    price_drop: 'bi-arrow-down-right', target_reached: 'bi-bullseye', new_promo_code: 'bi-ticket-perforated', cashback_increase: 'bi-cash-coin',
    restock: 'bi-box-seam', new_offer: 'bi-shop', upcoming_sale: 'bi-calendar-event', expiring_promotion: 'bi-hourglass-split',
    lowest_recorded: 'bi-graph-down-arrow', purchase_deadline: 'bi-flag',
};
const go = (params) => router.get(route('notifications.index'), { ...props.filters, ...params }, { preserveState: true });
const open = (n) => router.post(route('notifications.read', n.id), { follow: 1 });
const markRead = (n) => router.post(route('notifications.read', n.id), {}, { preserveScroll: true });
const remove = (n) => router.delete(route('notifications.destroy', n.id), { preserveScroll: true });
</script>

<template>
    <Head title="Notifications" />
    <PageHeader title="Notifications" subtitle="Price drops, targets, codes, restocks and deadlines — deduplicated so you only hear about real changes.">
        <button class="btn btn-soft" @click="router.post(route('notifications.read-all'), {}, { preserveScroll: true })"><i class="bi bi-check2-all me-1"></i>Mark all read</button>
        <Link :href="route('notifications.settings')" class="btn btn-soft"><i class="bi bi-gear me-1"></i>Preferences</Link>
    </PageHeader>

    <div class="d-flex flex-wrap gap-2 mb-4">
        <button class="btn btn-sm" :class="!filters.type && !filters.unread ? 'btn-primary' : 'btn-soft'" @click="go({ type: null, unread: null })">All</button>
        <button class="btn btn-sm" :class="filters.unread ? 'btn-primary' : 'btn-soft'" @click="go({ unread: filters.unread ? null : 1 })">Unread</button>
        <button v-for="(label, key) in types" :key="key" class="btn btn-sm" :class="filters.type === key ? 'btn-primary' : 'btn-soft'" @click="go({ type: filters.type === key ? null : key })">{{ label }}</button>
    </div>

    <div v-if="notifications.data.length" class="iw-card p-2">
        <div v-for="n in notifications.data" :key="n.id" class="d-flex gap-3 align-items-start p-3 rounded-4" :style="!n.read_at ? 'background: var(--iw-surface-2)' : ''">
            <span class="iw-icon-circle" :class="{ 'iw-icon-soft': n.read_at || n.severity !== 'success' }" style="width: 42px; height: 42px; font-size: 1rem">
                <i class="bi" :class="icons[n.type] || 'bi-bell'"></i>
            </span>
            <div class="flex-grow-1 min-w-0">
                <button class="btn btn-link p-0 text-start text-decoration-none" style="color: var(--iw-text)" @click="open(n)">
                    <span :class="{ 'fw-semibold': !n.read_at }">{{ n.title }}</span>
                </button>
                <div v-if="n.body" class="small text-muted">{{ n.body }}</div>
                <div class="small text-subtle mt-1" :title="dateTime(n.created_at)">{{ relative(n.created_at) }} · {{ types[n.type] }}<span v-if="n.emailed_at"> · emailed</span></div>
            </div>
            <div class="d-flex gap-1">
                <button v-if="!n.read_at" class="btn btn-sm btn-soft btn-icon" aria-label="Mark as read" @click="markRead(n)"><i class="bi bi-check2"></i></button>
                <button class="btn btn-sm btn-soft btn-icon" aria-label="Delete notification" @click="remove(n)"><i class="bi bi-x-lg"></i></button>
            </div>
        </div>
    </div>
    <div v-else class="iw-card"><EmptyState icon="bi-bell" title="No notifications" text="You'll see alerts here when prices move, targets are reached or offers change." /></div>
    <Pagination :links="notifications.links" />
</template>
