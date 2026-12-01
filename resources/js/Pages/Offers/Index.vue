<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import ProductImage from '@/Components/ProductImage.vue';
import StatusChip from '@/Components/StatusChip.vue';
import Chip from '@/Components/Chip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import FilterPanel from '@/Components/FilterPanel.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { money, pct, relative } from '@/utils/format';
import { OFFER_TAGS } from '@/utils/labels';

const props = defineProps({ offers: Object, filters: Object, sorts: Object, filterOptions: Object, savedFilters: Array });
const search = ref(props.filters.q || '');
const activeCount = computed(() => Object.keys(props.filters).filter((k) => !['sort', 'q'].includes(k)).length);
const go = (params) => router.get(route('offers.index'), { ...props.filters, ...params, page: null }, { preserveState: true, preserveScroll: true });
</script>

<template>
    <Head title="Best Offers" />
    <PageHeader title="Best Offers" subtitle="Every current retailer offer for products on your wishlist." />

    <div class="iw-card p-3 mb-4 d-flex flex-wrap gap-2 align-items-center">
        <form class="flex-grow-1" @submit.prevent="go({ q: search || null })"><input v-model="search" class="form-control rounded-pill" placeholder="Filter by product name" aria-label="Filter by product name" /></form>
        <button class="btn btn-sm" :class="filters.expiring === 'week' ? 'btn-primary' : 'btn-soft'" @click="go({ expiring: filters.expiring === 'week' ? null : 'week' })"><i class="bi bi-hourglass-split me-1"></i>Expiring this week</button>
        <button class="btn btn-sm" :class="filters.has_promo ? 'btn-primary' : 'btn-soft'" @click="go({ has_promo: filters.has_promo ? null : 1 })"><i class="bi bi-ticket-perforated me-1"></i>With codes</button>
        <button class="btn btn-sm" :class="filters.free_shipping ? 'btn-primary' : 'btn-soft'" @click="go({ free_shipping: filters.free_shipping ? null : 1 })"><i class="bi bi-truck me-1"></i>Free shipping</button>
        <select class="form-select rounded-pill w-auto" :value="filters.sort || 'price'" aria-label="Sort" @change="go({ sort: $event.target.value })">
            <option v-for="(label, key) in sorts" :key="key" :value="key">{{ label }}</option>
        </select>
        <button class="btn btn-soft" data-bs-toggle="offcanvas" data-bs-target="#offerFilters"><i class="bi bi-sliders me-1"></i>Filters <span v-if="activeCount" class="iw-chip iw-chip-accent ms-1">{{ activeCount }}</span></button>
    </div>

    <div v-if="offers.data.length" class="iw-card p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th class="ps-4">Product</th><th>Retailer</th><th class="text-end">Price</th><th class="text-end">Original</th><th class="text-end">Discount</th><th class="text-end">Shipping</th><th>Stock</th><th>Offer</th><th>Expires</th><th>Verified</th><th class="pe-4"></th></tr></thead>
                <tbody>
                    <tr v-for="o in offers.data" :key="o.id">
                        <td class="ps-4" style="min-width: 240px">
                            <div class="d-flex gap-3 align-items-center">
                                <div class="iw-thumb"><ProductImage :src="o.product?.image_url" :alt="o.product?.name" /></div>
                                <div class="min-w-0"><div class="fw-medium text-truncate" style="max-width: 240px">{{ o.product?.name }}</div><div class="small text-muted">{{ o.product?.brand }}</div></div>
                            </div>
                        </td>
                        <td class="small">{{ o.retailer?.name }} <i v-if="o.retailer && !o.retailer.is_authorized" class="bi bi-exclamation-diamond text-warning-soft" title="Marketplace / not an authorized seller"></i></td>
                        <td class="text-end fw-semibold tabular">{{ money(o.price, o.currency) }}
                            <div v-if="o.previous_price && o.previous_price !== o.price" class="small" :class="o.price < o.previous_price ? 'text-saving' : 'text-increase'">was {{ money(o.previous_price, o.currency) }}</div>
                        </td>
                        <td class="text-end text-muted tabular">{{ money(o.original_price, o.currency) }}</td>
                        <td class="text-end tabular" :class="{ 'text-saving': o.discount_pct }">{{ o.discount_pct ? pct(o.discount_pct) : '—' }}</td>
                        <td class="text-end tabular small">{{ o.shipping_cost === null ? 'Varies' : o.shipping_cost == 0 ? 'Free' : money(o.shipping_cost, o.currency) }}</td>
                        <td><StatusChip kind="availability" :value="o.availability" /></td>
                        <td class="small"><Chip v-for="t in o.tags" :key="t" :label="OFFER_TAGS[t] || t" class="me-1" /><span v-if="!o.tags.length" class="text-subtle">—</span></td>
                        <td class="small text-nowrap">{{ o.expires_at ? relative(o.expires_at) : '—' }}</td>
                        <td class="small text-nowrap"><StatusChip kind="verification" :value="o.verification_status" /> <DemoBadge :show="o.is_demo" /><div class="text-muted">{{ relative(o.last_verified_at) }}</div></td>
                        <td class="pe-4 text-nowrap"><a v-if="o.url" :href="o.url" target="_blank" rel="noopener noreferrer nofollow" class="btn btn-soft btn-sm">Shop</a></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <div v-else class="iw-card"><EmptyState icon="bi-tags" title="No offers match" text="Offers appear here once monitoring has found retailer prices for your wishlist." /></div>
    <Pagination :links="offers.links" />

    <FilterPanel id="offerFilters" :filters="filters" :options="filterOptions" :sorts="sorts" :saved-filters="savedFilters" context="offers" route-name="offers.index" />
</template>
