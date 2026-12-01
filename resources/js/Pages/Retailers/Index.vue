<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { money, relative, titleCase } from '@/utils/format';

const props = defineProps({ retailers: Array, providers: Array, filters: Object });
const q = ref(props.filters.q || '');
const setPref = (r, preference) => router.post(route('retailers.preference', r.id), { preference: r.preference === preference ? null : preference }, { preserveScroll: true });
const statusTone = { connected: 'saving', demo: 'info', error: 'danger', not_configured: '', disabled: '' };
</script>

<template>
    <Head title="Retailers" />
    <PageHeader title="Retailers" subtitle="Choose preferred retailers, exclude ones you don't trust, and see which data sources are connected." />

    <section class="iw-card mb-4">
        <h2 class="iw-card-title mb-3">Data source connections</h2>
        <div class="row g-3">
            <div v-for="p in providers" :key="p.key" class="col-md-6 col-xl-4">
                <div class="iw-surface-2 p-3 h-100">
                    <div class="d-flex justify-content-between gap-2 mb-1">
                        <span class="fw-medium small">{{ p.name }}</span>
                        <Chip :tone="statusTone[p.status]" :label="titleCase(p.status)" />
                    </div>
                    <div class="small text-muted">{{ (p.capabilities || []).map(titleCase).join(' · ') }}</div>
                    <div v-if="p.status_message" class="small text-subtle mt-1">{{ p.status_message }}</div>
                    <div v-if="p.last_success_at" class="small text-subtle mt-1">Last success {{ relative(p.last_success_at) }}</div>
                </div>
            </div>
        </div>
    </section>

    <form class="iw-card p-3 mb-4" @submit.prevent="router.get(route('retailers.index'), { q: q || null }, { preserveState: true })">
        <input v-model="q" class="form-control rounded-pill" placeholder="Search retailers" aria-label="Search retailers" />
    </form>

    <div v-if="retailers.length" class="row g-3">
        <div v-for="r in retailers" :key="r.id" class="col-md-6 col-xl-4">
            <div class="iw-card h-100" :class="{ 'iw-row-muted': r.preference === 'excluded' }">
                <div class="d-flex justify-content-between gap-2">
                    <div class="min-w-0">
                        <div class="fw-semibold text-truncate">{{ r.name }}</div>
                        <div class="small text-muted">{{ r.domain }} · {{ r.country_code }} · {{ r.currency }}</div>
                    </div>
                    <DemoBadge :show="r.is_demo" />
                </div>
                <div class="d-flex flex-wrap gap-1 my-3">
                    <Chip v-if="r.is_authorized" tone="saving" icon="bi-patch-check" label="Authorized" />
                    <Chip v-if="r.is_marketplace" tone="warning" icon="bi-people" label="Marketplace" />
                    <Chip v-if="r.has_online" icon="bi-globe" label="Online" />
                    <Chip v-if="r.has_in_store" icon="bi-shop" label="In store" />
                    <Chip v-if="r.offers_pickup" icon="bi-box-seam" label="Pickup" />
                    <Chip v-if="r.ships_internationally" icon="bi-airplane" label="Intl shipping" />
                </div>
                <div class="small text-muted mb-3">
                    {{ r.wishlist_offers_count }} offers on your wishlist · {{ r.active_codes_count }} active codes
                    <span v-if="r.best_cashback"> · up to {{ r.best_cashback }}% cashback</span>
                    <div v-if="r.free_shipping_threshold">Free shipping over {{ money(r.free_shipping_threshold, r.currency) }}</div>
                    <div v-if="r.loyalty_program">Loyalty: {{ r.loyalty_program }}</div>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-sm flex-grow-1" :class="r.preference === 'preferred' ? 'btn-primary' : 'btn-soft'" @click="setPref(r, 'preferred')"><i class="bi bi-star me-1"></i>{{ r.preference === 'preferred' ? 'Preferred' : 'Prefer' }}</button>
                    <button class="btn btn-sm flex-grow-1" :class="r.preference === 'excluded' ? 'btn-outline-soft text-increase' : 'btn-soft'" @click="setPref(r, 'excluded')"><i class="bi bi-eye-slash me-1"></i>{{ r.preference === 'excluded' ? 'Excluded' : 'Exclude' }}</button>
                </div>
            </div>
        </div>
    </div>
    <div v-else class="iw-card"><EmptyState icon="bi-shop" title="No retailers yet" text="Retailers are added automatically when you save products." /></div>
</template>
