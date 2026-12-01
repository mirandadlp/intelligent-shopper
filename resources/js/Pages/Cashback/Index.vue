<script setup>
import { Head, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import StatusChip from '@/Components/StatusChip.vue';
import Chip from '@/Components/Chip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { date, money, relative, titleCase } from '@/utils/format';

const props = defineProps({ offers: Array, providers: Array, filters: Object });
const go = (params) => router.get(route('cashback.index'), { ...props.filters, ...params }, { preserveState: true, preserveScroll: true });
</script>

<template>
    <Head title="Cashback" />
    <PageHeader title="Cashback" subtitle="Compare cashback and rewards for the retailers on your wishlist. Cashback is paid after purchase and is never guaranteed." />

    <div class="row g-3 mb-4">
        <div v-for="p in providers" :key="p.id" class="col-sm-6 col-xl-3">
            <div class="iw-card h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div class="fw-semibold">{{ p.name }}</div>
                    <Chip :tone="p.integration_status === 'connected' ? 'saving' : ''" :label="p.integration_status === 'connected' ? 'Connected' : 'Manual data'" />
                </div>
                <div class="small text-muted mb-2">{{ titleCase(p.type) }}<span v-if="p.payout_terms"> · {{ p.payout_terms }}</span></div>
                <a v-if="p.website" :href="p.website" target="_blank" rel="noopener noreferrer nofollow" class="small">Website <i class="bi bi-box-arrow-up-right"></i></a>
            </div>
        </div>
    </div>

    <div class="iw-card p-3 mb-4 d-flex flex-wrap gap-2 align-items-center">
        <ul class="nav nav-pills gap-1">
            <li class="nav-item"><button class="nav-link" :class="{ active: filters.scope !== 'all' }" @click="go({ scope: 'wishlist' })">My retailers</button></li>
            <li class="nav-item"><button class="nav-link" :class="{ active: filters.scope === 'all' }" @click="go({ scope: 'all' })">All retailers</button></li>
        </ul>
        <select class="form-select rounded-pill w-auto" :value="filters.provider_id || ''" aria-label="Provider" @change="go({ provider_id: $event.target.value || null })">
            <option value="">All providers</option>
            <option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option>
        </select>
        <div class="form-check form-switch mb-0 small ms-auto"><input id="cb-exp" class="form-check-input" type="checkbox" :checked="!!filters.include_expired" @change="go({ include_expired: $event.target.checked ? 1 : null })" /><label class="form-check-label" for="cb-exp">Include expired</label></div>
    </div>

    <div v-if="offers.length" class="iw-card p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table align-middle">
                <thead><tr><th class="ps-4">Provider</th><th>Retailer</th><th class="text-end">Rate</th><th class="text-end">Max</th><th>Eligibility</th><th>Exclusions</th><th>Expires</th><th class="text-end">Est. on your item</th><th class="pe-4">Verified</th></tr></thead>
                <tbody>
                    <tr v-for="o in offers" :key="o.id">
                        <td class="ps-4 fw-medium">{{ o.provider.name }}</td>
                        <td class="small">{{ o.retailer.name }}</td>
                        <td class="text-end fw-semibold text-saving">{{ o.rate }}
                            <div v-if="o.previous_rate !== null && o.previous_rate < o.rate_value" class="small text-saving"><i class="bi bi-arrow-up"></i> from {{ o.previous_rate }}{{ o.rate_type === 'percent' ? '%' : '' }}</div>
                        </td>
                        <td class="text-end tabular">{{ o.max_cashback ? money(o.max_cashback) : '—' }}</td>
                        <td class="small text-muted" style="max-width: 220px">{{ o.requirements || '—' }}</td>
                        <td class="small text-muted" style="max-width: 220px">{{ o.exclusions || '—' }}</td>
                        <td class="small text-nowrap">{{ o.expires_at ? date(o.expires_at) : '—' }}</td>
                        <td class="text-end small"><span v-if="o.estimated_amount !== null" class="fw-semibold">{{ money(o.estimated_amount) }}</span><div class="text-muted text-truncate" style="max-width: 180px">{{ o.estimate_product }}</div></td>
                        <td class="pe-4 small text-nowrap"><StatusChip kind="verification" :value="o.verification_status" /> <DemoBadge :show="o.is_demo" /><div class="text-muted">{{ relative(o.last_verified_at) }}<a v-if="o.source_url" :href="o.source_url" target="_blank" rel="noopener noreferrer nofollow" class="ms-1">source</a></div></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <div v-else class="iw-card"><EmptyState icon="bi-cash-coin" title="No cashback offers" text="Cashback providers do not offer public APIs; offers appear here once an authorized integration or an administrator adds them." /></div>
</template>
