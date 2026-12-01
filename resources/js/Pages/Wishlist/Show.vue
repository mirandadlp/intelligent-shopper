<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import ProductImage from '@/Components/ProductImage.vue';
import StatusChip from '@/Components/StatusChip.vue';
import Chip from '@/Components/Chip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import LineChart from '@/Components/LineChart.vue';
import CopyButton from '@/Components/CopyButton.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { date, dateTime, money, pct, relative, titleCase } from '@/utils/format';
import { FREQUENCIES, RECOMMENDATION } from '@/utils/labels';

const props = defineProps({
    item: Object, comparison: Array, excludedOffers: Array, excludedRetailerIds: Array, stats: Object, allTimeStats: Object,
    indicator: Object, recommendation: Object, history: Object, codes: Array, cashback: Array, alerts: Array,
    listings: Array, monitoring: Array, collections: Array, labels: Object,
});

const p = computed(() => props.item.product);
const cur = computed(() => props.comparison[0]?.currency || props.item.currency);
const best = computed(() => props.comparison.find((o) => o.purchasable));
const rec = computed(() => RECOMMENDATION[props.recommendation.code] || {});
const perRetailer = ref(false);
const ranges = { 7: '7D', 30: '30D', 90: '90D', 182: '6M', 365: '1Y', 0: 'All' };

const chartData = computed(() => (perRetailer.value
    ? props.history.retailers.map((r) => ({ label: r.retailer, points: r.points.map((pt) => ({ x: pt.date, y: pt.price })) }))
    : [{ label: 'Lowest price', points: props.history.series.map((pt) => ({ x: pt.date, y: pt.price })) }]));
const refLines = computed(() => (props.item.target_price ? [{ label: 'Your target', value: props.item.target_price }] : []));
const historyIsDemo = computed(() => props.allTimeStats.includes_demo);

// Forms
const showPurchase = ref(false);
const purchaseForm = useForm({ price_paid: null, retailer_id: null, purchased_on: new Date().toISOString().slice(0, 10), promo_code_used: '', notes: '' });
const listingForm = useForm({ url: '' });
const alertForm = useForm({ type: 'percent_drop', threshold_price: null, threshold_pct: 10 });
const reportForm = useForm({ reason: 'wrong_price', comment: '' });
const reporting = ref(null);

function openPurchase() {
    purchaseForm.price_paid = best.value?.checkout_price ?? props.item.best_checkout_price;
    purchaseForm.retailer_id = best.value?.retailer?.id ?? null;
    purchaseForm.promo_code_used = best.value?.applied_codes?.[0]?.code ?? '';
    showPurchase.value = true;
}
function submitPurchase() {
    purchaseForm.post(route('wishlist.purchase', props.item.id), { preserveScroll: true, onSuccess: () => (showPurchase.value = false) });
}
function refresh() { router.post(route('wishlist.refresh', props.item.id), {}, { preserveScroll: true }); }
function toggleMonitoring() { router.post(route('wishlist.monitoring', props.item.id), {}, { preserveScroll: true }); }
function remove() { if (confirm('Remove this product from your wishlist?')) router.delete(route('wishlist.destroy', props.item.id)); }
function setRetailerPref(retailerId, preference) {
    router.post(route('retailers.preference', retailerId), { preference }, { preserveScroll: true });
}
function setRange(r) {
    router.get(route('wishlist.show', props.item.id), { range: r }, { preserveScroll: true, preserveState: true, only: ['history'] });
}
function saveAlert() { alertForm.post(route('alerts.store', props.item.id), { preserveScroll: true }); }
function toggleAlert(a) { router.patch(route('alerts.update', a.id), { is_active: !a.is_active }, { preserveScroll: true }); }
function deleteAlert(a) { router.delete(route('alerts.destroy', a.id), { preserveScroll: true }); }
function addListing() { listingForm.post(route('wishlist.listings.store', props.item.id), { preserveScroll: true, onSuccess: () => listingForm.reset() }); }
function submitReport() {
    reportForm.post(route('offers.report', reporting.value.offer_id), { preserveScroll: true, onSuccess: () => (reporting.value = null) });
}
function reportCode(c) {
    if (confirm(`Report code ${c.code} as invalid or expired?`)) router.post(route('promotions.report', c.id), { reason: 'invalid' }, { preserveScroll: true });
}
const alertLabel = { target_price: 'Target price', percent_drop: 'Price drops by', restock: 'Back in stock', any_drop: 'Any price drop' };

onMounted(() => {
    if (location.hash === '#purchase') openPurchase();
    else if (location.hash) document.querySelector(location.hash)?.scrollIntoView({ behavior: 'smooth' });
});
</script>

<template>
    <Head :title="p.name" />

    <nav aria-label="Breadcrumb" class="small mb-3">
        <Link :href="route('wishlist.index')" class="text-muted">My Wishlist</Link>
        <span class="text-subtle mx-2">/</span><span class="text-muted">{{ item.collection || 'Unsorted' }}</span>
    </nav>

    <!-- Header -->
    <section class="iw-card p-4 p-xl-5 mb-4">
        <div class="row g-4 align-items-center">
            <div class="col-md-4 col-xl-3">
                <div class="iw-product-media rounded-4 overflow-hidden" style="aspect-ratio: 1; background: var(--iw-surface-2)"><ProductImage :src="p.image_url" :alt="p.name" /></div>
            </div>
            <div class="col-md-8 col-xl-5">
                <div class="small text-muted mb-1">{{ p.brand || 'Unknown brand' }}<span v-if="p.category"> · {{ p.category }}</span></div>
                <h1 class="h2 fw-bold mb-2">{{ p.name }}</h1>
                <div class="d-flex flex-wrap gap-1 mb-3">
                    <StatusChip kind="deal" :value="indicator.primary" />
                    <StatusChip kind="availability" :value="p.availability" />
                    <Chip v-if="item.status !== 'active'" :tone="item.status === 'purchased' ? 'saving' : 'warning'" :label="titleCase(item.status)" />
                    <Chip v-if="item.preferred_size" icon="bi-rulers" :label="item.preferred_size" />
                    <Chip v-if="item.preferred_color" icon="bi-palette" :label="item.preferred_color" />
                    <Chip v-if="item.quantity > 1" :label="`Qty ${item.quantity}`" />
                    <DemoBadge :show="p.is_demo" />
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a v-if="best?.url" :href="best.url" target="_blank" rel="noopener noreferrer nofollow" class="btn btn-primary"><i class="bi bi-bag me-1"></i> Shop at {{ best.retailer?.name }}</a>
                    <button class="btn btn-soft" @click="refresh"><i class="bi bi-arrow-clockwise me-1"></i> Refresh</button>
                    <Link :href="route('wishlist.edit', item.id)" class="btn btn-soft"><i class="bi bi-sliders me-1"></i> Preferences</Link>
                    <div class="dropdown">
                        <button class="btn btn-soft btn-icon" data-bs-toggle="dropdown" aria-label="More actions"><i class="bi bi-three-dots"></i></button>
                        <ul class="dropdown-menu">
                            <li><button class="dropdown-item" @click="openPurchase"><i class="bi bi-bag-check me-2"></i>Mark as purchased</button></li>
                            <li><button class="dropdown-item" @click="toggleMonitoring"><i class="bi me-2" :class="item.status === 'paused' ? 'bi-play' : 'bi-pause'"></i>{{ item.status === 'paused' ? 'Resume' : 'Pause' }} monitoring</button></li>
                            <li><hr class="dropdown-divider" /></li>
                            <li><button class="dropdown-item text-increase" @click="remove"><i class="bi bi-trash me-2"></i>Remove</button></li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="col-xl-4">
                <div class="iw-surface-2 p-4">
                    <div class="small text-muted">Best checkout price</div>
                    <div class="display-6 fw-bold text-accent tabular">{{ money(best?.checkout_price, cur) }}</div>
                    <div v-if="best" class="small text-muted mb-3">at {{ best.retailer?.name }} · incl. shipping & est. tax</div>
                    <div class="row g-2 small">
                        <div class="col-6"><div class="text-muted">Effective price</div><div class="fw-semibold text-saving tabular">{{ money(best?.effective_price, cur) }}</div></div>
                        <div class="col-6"><div class="text-muted">Your target</div><div class="fw-semibold tabular">{{ money(item.target_price, item.currency) }}</div></div>
                        <div class="col-6"><div class="text-muted">Lowest recorded</div><div class="fw-semibold tabular">{{ money(allTimeStats.min, p.currency) }}</div></div>
                        <div class="col-6"><div class="text-muted">Last checked</div><div class="fw-semibold">{{ relative(p.last_checked_at) }}</div></div>
                    </div>
                    <div class="small text-subtle mt-3"><i class="bi bi-info-circle me-1"></i>Effective price subtracts estimated cashback, which is paid later and not guaranteed.</div>
                </div>
            </div>
        </div>
    </section>

    <!-- Recommendation -->
    <section class="iw-card mb-4 d-flex gap-3 align-items-start" aria-labelledby="rec-title">
        <span class="iw-icon-circle" :class="{ 'iw-icon-soft': rec.tone !== 'accent' }"><i class="bi" :class="rec.icon"></i></span>
        <div class="flex-grow-1">
            <div class="small-caps">Buy or wait</div>
            <h2 id="rec-title" class="h4 mb-2">{{ recommendation.label }}</h2>
            <ul class="mb-1 ps-3 text-muted">
                <li v-for="(r, i) in recommendation.reasons" :key="i">{{ r }}</li>
            </ul>
            <p class="small text-subtle mb-0">Based only on collected prices, your preferences and confirmed promotions. Future prices are not predicted or guaranteed.</p>
        </div>
    </section>

    <!-- Comparison -->
    <section id="compare" class="iw-card p-0 mb-4 overflow-hidden">
        <div class="p-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h2 class="iw-card-title">Retailer comparison</h2>
                <p class="small text-muted mb-0">Equivalent product, {{ item.preferred_condition === 'any' ? 'any condition' : item.preferred_condition }}{{ item.preferred_size ? `, size ${item.preferred_size}` : '' }}, quantity {{ item.quantity }}. Sorted by checkout price.</p>
            </div>
            <form class="d-flex gap-2" @submit.prevent="addListing">
                <input v-model="listingForm.url" type="url" class="form-control form-control-sm rounded-pill" placeholder="Add another retailer URL" style="min-width: 240px" aria-label="Retailer URL" />
                <button class="btn btn-soft btn-sm" :disabled="listingForm.processing">Add</button>
            </form>
        </div>
        <InputError :message="listingForm.errors.url" class="px-4" />
        <div v-if="comparison.length" class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th class="ps-4">Retailer</th><th>Variant</th><th class="text-end">Price</th><th class="text-end">Original</th><th class="text-end">Discount</th>
                        <th>Promo code</th><th class="text-end">Shipping</th><th class="text-end">Est. tax</th><th class="text-end">Checkout</th>
                        <th class="text-end">Cashback</th><th class="text-end">Effective</th><th>Stock</th><th>Channel</th><th>Expires</th><th>Verified</th><th class="pe-4"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(o, idx) in comparison" :key="o.offer_id" :class="{ 'iw-row-best': best && o.offer_id === best.offer_id, 'iw-row-muted': !o.purchasable }">
                        <td class="ps-4" style="min-width: 190px">
                            <div class="fw-medium">{{ o.retailer?.name }}</div>
                            <div class="d-flex gap-1 mt-1 flex-wrap">
                                <Chip v-if="best && o.offer_id === best.offer_id" tone="accent" icon="bi-trophy" label="Lowest" />
                                <Chip v-if="o.retailer && !o.retailer.is_authorized" tone="warning" label="Marketplace / unauthorized" />
                                <DemoBadge :show="o.is_demo" />
                                <span v-if="o.notes.length" class="iw-chip" :title="o.notes.join(' ')" tabindex="0" :aria-label="o.notes.join(' ')"><i class="bi bi-info-circle"></i> Notes</span>
                            </div>
                        </td>
                        <td class="small">{{ o.variant_label || (o.condition !== 'new' ? titleCase(o.condition) : 'Standard') }}</td>
                        <td class="text-end tabular">{{ money(o.unit_price, o.currency) }}</td>
                        <td class="text-end text-muted tabular">{{ money(o.original_price, o.currency) }}</td>
                        <td class="text-end tabular" :class="{ 'text-saving': o.discount_pct > 0 }">{{ o.discount_pct ? pct(o.discount_pct) : '—' }}</td>
                        <td class="small" style="min-width: 140px">
                            <template v-if="o.applied_codes.length">
                                <div v-for="c in o.applied_codes" :key="c.id"><span class="iw-code small">{{ c.code }}</span> <span class="text-saving">−{{ money(c.amount, o.currency) }}</span></div>
                            </template>
                            <span v-else-if="o.ineligible_codes.length" class="text-muted" :title="o.ineligible_codes.map((c) => `${c.code}: ${c.reasons.join(' ')}`).join('\n')">
                                {{ o.ineligible_codes.length }} not eligible <i class="bi bi-info-circle"></i>
                            </span>
                            <span v-else class="text-subtle">—</span>
                        </td>
                        <td class="text-end tabular">{{ o.shipping === null ? '?' : o.shipping === 0 ? 'Free' : money(o.shipping, o.currency) }}</td>
                        <td class="text-end tabular text-muted" :title="`${o.tax_rate}% estimated`">{{ money(o.tax, o.currency) }}</td>
                        <td class="text-end fw-bold tabular">{{ money(o.checkout_price, o.currency) }}</td>
                        <td class="text-end tabular" :title="o.cashback ? `${o.cashback.provider} · ${o.cashback.rate}` : ''">{{ o.cashback_amount ? money(o.cashback_amount, o.currency) : '—' }}</td>
                        <td class="text-end text-saving fw-semibold tabular">{{ money(o.effective_price, o.currency) }}</td>
                        <td><StatusChip kind="availability" :value="o.availability" /></td>
                        <td class="small text-nowrap">{{ o.is_online && o.is_in_store ? 'Online & store' : o.is_in_store ? 'In store' : 'Online' }}<span v-if="o.pickup_available" class="text-muted"> · pickup</span></td>
                        <td class="small text-nowrap">{{ o.expires_at ? date(o.expires_at) : '—' }}</td>
                        <td class="small text-nowrap"><StatusChip kind="verification" :value="o.verification_status" /><div class="text-muted mt-1" :class="{ 'text-warning-soft': !o.fresh }">{{ relative(o.last_verified_at) }}</div></td>
                        <td class="pe-4 text-nowrap">
                            <a v-if="o.url" :href="o.url" target="_blank" rel="noopener noreferrer nofollow" class="btn btn-sm" :class="idx === 0 ? 'btn-primary' : 'btn-soft'">Shop now</a>
                            <div class="dropdown d-inline-block">
                                <button class="btn btn-sm btn-link text-muted" data-bs-toggle="dropdown" :aria-label="`Options for ${o.retailer?.name}`"><i class="bi bi-three-dots-vertical"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><button class="dropdown-item" @click="setRetailerPref(o.retailer.id, 'excluded')"><i class="bi bi-eye-slash me-2"></i>Exclude this retailer</button></li>
                                    <li><button class="dropdown-item" @click="setRetailerPref(o.retailer.id, 'preferred')"><i class="bi bi-star me-2"></i>Mark as preferred</button></li>
                                    <li><button class="dropdown-item" @click="reporting = o"><i class="bi bi-flag me-2"></i>Report inaccurate offer</button></li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                    <tr v-for="o in excludedOffers" :key="`x-${o.offer_id}`" class="iw-row-muted">
                        <td class="ps-4">{{ o.retailer?.name }} <Chip label="Excluded" /></td>
                        <td colspan="7" class="small text-muted">You excluded this retailer. Checkout would be {{ money(o.checkout_price, o.currency) }}.</td>
                        <td colspan="8" class="pe-4 text-end"><button class="btn btn-sm btn-soft" @click="setRetailerPref(o.retailer.id, null)">Include again</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else icon="bi-shop" title="No retailer offers yet" text="Monitoring will look for offers from the connected data sources. You can also add a retailer URL above." />
    </section>

    <div class="row g-4 mb-4">
        <!-- Price history -->
        <div class="col-xl-8">
            <section class="iw-card h-100" aria-labelledby="hist-title">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 id="hist-title" class="iw-card-title">Price history</h2>
                        <p class="small text-muted mb-0">Only recorded observations are shown.<DemoBadge :show="historyIsDemo" class="ms-2" /></p>
                    </div>
                    <div class="d-flex gap-2 align-items-center flex-wrap">
                        <div class="form-check form-switch small mb-0"><input id="perRetailer" v-model="perRetailer" class="form-check-input" type="checkbox" /><label class="form-check-label" for="perRetailer">By retailer</label></div>
                        <div class="btn-group btn-group-sm">
                            <button v-for="(label, r) in ranges" :key="r" class="btn" :class="String(history.range ?? 90) === String(r) ? 'btn-primary' : 'btn-soft'" @click="setRange(r)">{{ label }}</button>
                        </div>
                    </div>
                </div>
                <LineChart v-if="history.series.length > 1" :datasets="chartData" :reference-lines="refLines" :currency="p.currency" :height="300" :legend="perRetailer" :fill="!perRetailer" />
                <EmptyState v-else icon="bi-graph-up" title="Not enough history yet" text="The chart appears after at least two days of recorded prices." />
                <div class="row g-3 mt-2 small">
                    <div class="col-6 col-md-3"><div class="text-muted">Lowest</div><div class="fw-semibold tabular">{{ money(stats.min, p.currency) }}</div><div class="text-subtle">{{ stats.min_at ? date(stats.min_at) : '' }}</div></div>
                    <div class="col-6 col-md-3"><div class="text-muted">Highest</div><div class="fw-semibold tabular">{{ money(stats.max, p.currency) }}</div></div>
                    <div class="col-6 col-md-3"><div class="text-muted">Average (90 days)</div><div class="fw-semibold tabular">{{ money(stats.avg, p.currency) }}</div></div>
                    <div class="col-6 col-md-3"><div class="text-muted">Change</div><div class="fw-semibold tabular" :class="stats.change_pct < 0 ? 'text-saving' : stats.change_pct > 0 ? 'text-increase' : ''">{{ pct(stats.change_pct, 1, true) }}</div><div class="text-subtle">{{ stats.count }} observations</div></div>
                </div>
            </section>
        </div>

        <!-- Alerts -->
        <div class="col-xl-4">
            <section id="alerts" class="iw-card h-100" aria-labelledby="alerts-title">
                <h2 id="alerts-title" class="iw-card-title mb-3">Price alerts</h2>
                <ul class="list-unstyled d-flex flex-column gap-2 mb-3">
                    <li v-for="a in alerts" :key="a.id" class="iw-surface-2 p-3 d-flex align-items-center gap-2">
                        <div class="flex-grow-1 small">
                            <div class="fw-medium">{{ alertLabel[a.type] }}
                                <span v-if="a.type === 'target_price'">{{ money(a.threshold_price, item.currency) }}</span>
                                <span v-if="a.type === 'percent_drop'">{{ a.threshold_pct }}%</span>
                            </div>
                            <div class="text-muted">{{ a.last_triggered_at ? `Last triggered ${relative(a.last_triggered_at)}` : 'Not triggered yet' }}</div>
                        </div>
                        <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" :checked="a.is_active" :aria-label="`Toggle ${alertLabel[a.type]} alert`" @change="toggleAlert(a)" /></div>
                        <button class="btn btn-sm btn-link text-muted" aria-label="Delete alert" @click="deleteAlert(a)"><i class="bi bi-x-lg"></i></button>
                    </li>
                </ul>
                <form class="row g-2" @submit.prevent="saveAlert">
                    <div class="col-12">
                        <select v-model="alertForm.type" class="form-select form-select-sm" aria-label="Alert type">
                            <option value="target_price">Notify at a target price</option>
                            <option value="percent_drop">Notify when price drops by %</option>
                            <option value="any_drop">Notify on any price drop</option>
                            <option value="restock">Notify when back in stock</option>
                        </select>
                    </div>
                    <div v-if="alertForm.type === 'target_price'" class="col-8"><input v-model="alertForm.threshold_price" type="number" min="0" step="0.01" class="form-control form-control-sm" placeholder="Target price" aria-label="Target price" /></div>
                    <div v-if="alertForm.type === 'percent_drop'" class="col-8"><input v-model="alertForm.threshold_pct" type="number" min="1" max="90" class="form-control form-control-sm" placeholder="Percent" aria-label="Percent drop" /></div>
                    <div class="col"><button class="btn btn-primary btn-sm w-100" :disabled="alertForm.processing">Save alert</button></div>
                    <InputError :message="alertForm.errors.threshold_price || alertForm.errors.threshold_pct" />
                </form>
            </section>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- Codes -->
        <div class="col-lg-6">
            <section class="iw-card h-100">
                <h2 class="iw-card-title mb-3">Promotional codes</h2>
                <ul v-if="codes.length" class="list-unstyled d-flex flex-column gap-3 mb-0">
                    <li v-for="c in codes" :key="c.id" class="d-flex gap-3 align-items-start">
                        <span class="iw-code">{{ c.code }}</span>
                        <div class="flex-grow-1 small">
                            <div class="fw-medium">{{ c.description }} · {{ c.retailer?.name }}</div>
                            <div class="text-muted">
                                <span v-if="c.min_purchase">Min. {{ money(c.min_purchase, c.currency) }} · </span>
                                <span v-if="c.first_time_customer_only">First order only · </span>
                                <span v-if="c.requires_membership">Members only · </span>
                                <span v-if="c.stackable">Stackable · </span>
                                {{ c.expires_at ? `Expires ${relative(c.expires_at)}` : 'No expiry listed' }}
                            </div>
                            <div class="d-flex gap-1 mt-1"><StatusChip kind="verification" :value="c.verification_status" /><DemoBadge :show="c.is_demo" /></div>
                        </div>
                        <div class="d-flex flex-column gap-1 align-items-end">
                            <CopyButton :text="c.code" />
                            <button class="btn btn-link btn-sm p-0 text-muted small" @click="reportCode(c)">Report</button>
                        </div>
                    </li>
                </ul>
                <p v-else class="small text-muted mb-0">No active codes for the retailers selling this product.</p>
            </section>
        </div>

        <!-- Cashback -->
        <div class="col-lg-6">
            <section class="iw-card h-100">
                <h2 class="iw-card-title mb-3">Cashback opportunities</h2>
                <div v-if="cashback.length" class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>Provider</th><th>Retailer</th><th class="text-end">Rate</th><th>Expires</th><th></th></tr></thead>
                        <tbody>
                            <tr v-for="c in cashback" :key="c.id">
                                <td>{{ c.provider }}</td><td class="small">{{ c.retailer }}</td>
                                <td class="text-end fw-semibold text-saving">{{ c.rate }}<span v-if="c.max_cashback" class="text-muted small"> (max {{ money(c.max_cashback) }})</span></td>
                                <td class="small">{{ c.expires_at ? date(c.expires_at) : '—' }}</td>
                                <td><StatusChip kind="verification" :value="c.verification_status" /> <DemoBadge :show="c.is_demo" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="small text-muted mb-0">No cashback offers are known for these retailers.</p>
                <p class="small text-subtle mt-3 mb-0">Cashback is paid by the provider after purchase and can be declined; it is never included in the checkout price.</p>
            </section>
        </div>
    </div>

    <!-- Monitoring -->
    <section class="iw-card mb-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
            <h2 class="iw-card-title">Monitoring</h2>
            <div class="small text-muted">
                {{ FREQUENCIES[item.monitoring_frequency] }} · next check {{ p.next_check_at ? relative(p.next_check_at) : 'manual only' }} · status {{ p.monitoring_status }}
            </div>
        </div>
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="small-caps mb-2">Tracked listings</div>
                <ul class="list-unstyled small d-flex flex-column gap-2 mb-0">
                    <li v-for="l in listings" :key="l.id" class="d-flex justify-content-between gap-2">
                        <span class="text-truncate"><a v-if="l.url" :href="l.url" target="_blank" rel="noopener noreferrer nofollow">{{ l.retailer }}</a><span v-else>{{ l.retailer }}</span> <span class="text-subtle">via {{ l.source_provider }}</span></span>
                        <span class="text-nowrap">
                            <Chip v-if="l.match_status !== 'matched'" tone="warning" :label="titleCase(l.match_status)" :title="l.match_notes" />
                            <span v-if="l.last_error" class="text-warning-soft" :title="l.last_error"><i class="bi bi-exclamation-triangle"></i></span>
                            <span class="text-muted ms-1">{{ relative(l.last_checked_at) }}</span>
                        </span>
                    </li>
                </ul>
            </div>
            <div class="col-lg-6">
                <div class="small-caps mb-2">Recent checks</div>
                <ul class="list-unstyled small d-flex flex-column gap-2 mb-0">
                    <li v-for="m in monitoring" :key="m.id" class="d-flex justify-content-between gap-2">
                        <span><Chip :tone="m.status === 'succeeded' ? 'saving' : m.status === 'failed' ? 'danger' : m.status === 'partial' ? 'warning' : ''" :label="m.status" /> {{ m.trigger }} · {{ m.offers_updated }}/{{ m.offers_checked }} listings</span>
                        <span class="text-muted">{{ dateTime(m.created_at) }}</span>
                    </li>
                    <li v-if="!monitoring.length" class="text-muted">No checks have run yet. Make sure a queue worker is running.</li>
                </ul>
            </div>
        </div>
        <p v-if="item.notes" class="small mt-3 mb-0"><span class="text-muted">Your notes:</span> {{ item.notes }}</p>
    </section>

    <Modal :show="showPurchase" title="Mark as purchased" @close="showPurchase = false">
        <div class="row g-3">
            <div class="col-6"><label class="form-label" for="pp">Price paid ({{ item.currency }})</label><input id="pp" v-model="purchaseForm.price_paid" type="number" min="0" step="0.01" class="form-control" /><InputError :message="purchaseForm.errors.price_paid" /></div>
            <div class="col-6"><label class="form-label" for="pd">Date</label><input id="pd" v-model="purchaseForm.purchased_on" type="date" class="form-control" /></div>
            <div class="col-12">
                <label class="form-label" for="pr">Retailer</label>
                <select id="pr" v-model="purchaseForm.retailer_id" class="form-select">
                    <option :value="null">Other</option>
                    <option v-for="o in comparison" :key="o.offer_id" :value="o.retailer.id">{{ o.retailer.name }}</option>
                </select>
            </div>
            <div class="col-12"><label class="form-label" for="pc">Promo code used</label><input id="pc" v-model="purchaseForm.promo_code_used" class="form-control" /></div>
        </div>
        <template #footer>
            <button class="btn btn-soft" @click="showPurchase = false">Cancel</button>
            <button class="btn btn-primary" :disabled="purchaseForm.processing" @click="submitPurchase">Save purchase</button>
        </template>
    </Modal>

    <Modal :show="!!reporting" title="Report an inaccurate offer" @close="reporting = null">
        <p class="small text-muted">{{ reporting?.retailer?.name }} · {{ money(reporting?.unit_price, reporting?.currency) }}</p>
        <select v-model="reportForm.reason" class="form-select mb-2" aria-label="Reason">
            <option value="wrong_price">Price is wrong</option><option value="wrong_product">Different product or variant</option>
            <option value="expired">Offer has expired</option><option value="invalid">Listing is invalid</option><option value="other">Other</option>
        </select>
        <textarea v-model="reportForm.comment" class="form-control" rows="2" maxlength="1000" placeholder="Optional details" aria-label="Details"></textarea>
        <template #footer>
            <button class="btn btn-soft" @click="reporting = null">Cancel</button>
            <button class="btn btn-primary" :disabled="reportForm.processing" @click="submitReport">Send report</button>
        </template>
    </Modal>
</template>
