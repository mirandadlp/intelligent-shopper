<script setup>
import { computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import ProductImage from './ProductImage.vue';
import StatusChip from './StatusChip.vue';
import Chip from './Chip.vue';
import DemoBadge from './DemoBadge.vue';
import TrendIndicator from './TrendIndicator.vue';
import { money, pct, relative } from '@/utils/format';

const props = defineProps({ item: { type: Object, required: true } });
const p = computed(() => props.item.product || {});
const cur = computed(() => props.item.currency);

function refresh() { router.post(route('wishlist.refresh', props.item.id), {}, { preserveScroll: true }); }
function toggle() { router.post(route('wishlist.monitoring', props.item.id), {}, { preserveScroll: true }); }
function remove() {
    if (confirm(`Remove “${p.value.name}” from your wishlist?`)) router.delete(route('wishlist.destroy', props.item.id), { preserveScroll: true });
}
</script>

<template>
    <article class="iw-card iw-product-card" :aria-label="p.name">
        <Link :href="route('wishlist.show', item.id)" class="iw-product-media d-block">
            <ProductImage :src="p.image_url" :alt="p.name" />
            <div class="iw-media-badges">
                <span>
                    <Chip v-if="item.discount_pct > 0" tone="accent" :label="`−${pct(item.discount_pct)}`" />
                </span>
                <span class="d-flex gap-1">
                    <Chip v-if="item.status === 'paused'" icon="bi-pause-fill" label="Paused" />
                    <Chip v-if="item.status === 'purchased'" tone="saving" icon="bi-bag-check" label="Purchased" />
                </span>
            </div>
        </Link>

        <div class="d-flex justify-content-between gap-2">
            <div class="min-w-0">
                <div class="iw-meta text-truncate">{{ p.brand || 'Unknown brand' }}<span v-if="item.collection"> · {{ item.collection }}</span></div>
                <Link :href="route('wishlist.show', item.id)" class="iw-product-name text-decoration-none">{{ p.name }}</Link>
            </div>
            <div class="dropdown">
                <button class="btn btn-soft btn-icon btn-sm" data-bs-toggle="dropdown" :aria-label="`Actions for ${p.name}`"><i class="bi bi-three-dots"></i></button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><Link class="dropdown-item" :href="route('wishlist.show', item.id)"><i class="bi bi-eye me-2"></i>View details</Link></li>
                    <li><Link class="dropdown-item" :href="route('wishlist.show', item.id) + '#compare'"><i class="bi bi-layout-three-columns me-2"></i>Compare retailers</Link></li>
                    <li><Link class="dropdown-item" :href="route('wishlist.edit', item.id)"><i class="bi bi-sliders me-2"></i>Edit preferences</Link></li>
                    <li><Link class="dropdown-item" :href="route('wishlist.show', item.id) + '#alerts'"><i class="bi bi-bell me-2"></i>Set price alert</Link></li>
                    <li><button class="dropdown-item" @click="refresh"><i class="bi bi-arrow-clockwise me-2"></i>Refresh pricing</button></li>
                    <li><Link class="dropdown-item" :href="route('wishlist.show', item.id) + '#purchase'"><i class="bi bi-bag-check me-2"></i>Mark as purchased</Link></li>
                    <li><button class="dropdown-item" @click="toggle"><i class="bi me-2" :class="item.status === 'paused' ? 'bi-play' : 'bi-pause'"></i>{{ item.status === 'paused' ? 'Resume monitoring' : 'Pause monitoring' }}</button></li>
                    <li><hr class="dropdown-divider" /></li>
                    <li><button class="dropdown-item text-increase" @click="remove"><i class="bi bi-trash me-2"></i>Remove</button></li>
                </ul>
            </div>
        </div>

        <div class="d-flex align-items-baseline gap-2 flex-wrap">
            <span class="iw-price tabular">{{ money(item.best_checkout_price ?? item.best_price ?? item.known_price, cur) }}</span>
            <span v-if="item.reference_price && item.best_price && item.reference_price > item.best_price" class="iw-price-ref tabular">{{ money(item.reference_price, cur) }}</span>
            <TrendIndicator :trend="item.trend" :pct="p.last_price_change_pct" class="ms-auto" />
        </div>
        <div class="iw-meta mt-n2">
            <template v-if="item.best_retailer">Best checkout at <span class="fw-medium" style="color: var(--iw-text)">{{ item.best_retailer }}</span></template>
            <template v-else-if="item.known_price">Your noted price · awaiting verified offers</template>
            <template v-else>Awaiting first price check</template>
        </div>

        <dl class="iw-meta-grid mb-0">
            <dt>Effective price</dt><dd class="text-saving tabular">{{ money(item.best_effective_price, cur) }}</dd>
            <dt>Target</dt><dd class="tabular" :class="{ 'text-saving': item.below_target }">{{ money(item.target_price, cur) }}</dd>
            <dt>Lowest recorded</dt><dd class="tabular">{{ money(p.lowest_recorded_price, p.currency) }}</dd>
            <dt>Cashback</dt><dd class="tabular">{{ item.best_cashback_amount ? money(item.best_cashback_amount, cur) : '—' }}</dd>
        </dl>

        <div class="d-flex flex-wrap gap-1">
            <StatusChip kind="deal" :value="item.deal_indicator" />
            <StatusChip kind="availability" :value="p.availability" />
            <Chip v-if="item.has_promo_code" tone="info" icon="bi-ticket-perforated" label="Code" />
            <Chip v-if="item.has_free_shipping" icon="bi-truck" label="Free shipping" />
            <DemoBadge :show="p.is_demo" />
        </div>

        <div class="mt-auto pt-3 d-flex flex-column gap-2 iw-meta" style="border-top: 1px solid var(--iw-border)">
            <div><StatusChip kind="recommendation" :value="item.recommendation" /></div>
            <span class="text-subtle"><i class="bi bi-clock me-1"></i>Checked {{ relative(p.last_checked_at) }}</span>
        </div>
    </article>
</template>
