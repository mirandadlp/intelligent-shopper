<script setup>
import { computed, reactive, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { CHANNELS, CONDITIONS, OFFER_TAGS } from '@/utils/labels';

/**
 * Advanced filter panel shared by the wishlist, offers and discovery pages.
 * `sections` controls which groups are shown for a page.
 */
const props = defineProps({
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    sorts: { type: Object, default: () => ({}) },
    savedFilters: { type: Array, default: () => [] },
    context: { type: String, required: true },
    routeName: { type: String, required: true },
    sections: { type: Array, default: () => ['pricing', 'dates', 'geography', 'channel', 'product', 'offer'] },
    id: { type: String, default: 'filterPanel' },
});

const listKeys = ['brand_ids', 'retailer_ids', 'condition', 'availability', 'offer_tags', 'verification'];
const state = reactive(Object.fromEntries(Object.entries(props.filters).map(([k, v]) => [k, listKeys.includes(k) && !Array.isArray(v) ? [v] : v])));
for (const k of listKeys) state[k] ??= [];
const open = reactive({ pricing: true, dates: false, geography: false, channel: false, product: false, offer: false });
const presetName = ref('');
const presetForm = useForm({ context: props.context, name: '', filters: {} });

const activeCount = computed(() => Object.entries(state).filter(([k, v]) => !['sort', 'status', 'q', 'wishlist_id', 'scope'].includes(k)
    && v !== null && v !== '' && v !== false && !(Array.isArray(v) && v.length === 0)).length);

function clean(obj) {
    return Object.fromEntries(Object.entries(obj).filter(([, v]) => v !== null && v !== '' && v !== false && !(Array.isArray(v) && v.length === 0)));
}

function apply() {
    router.get(route(props.routeName), clean(state), { preserveState: true, preserveScroll: true, replace: true });
}
function reset() {
    const keep = { sort: state.sort, status: state.status, wishlist_id: state.wishlist_id };
    Object.keys(state).forEach((k) => (state[k] = listKeys.includes(k) ? [] : null));
    Object.assign(state, keep);
    apply();
}
function loadPreset(p) {
    router.get(route(props.routeName), p.filters, { preserveScroll: true });
}
function savePreset() {
    if (!presetName.value.trim()) return;
    presetForm.name = presetName.value.trim();
    presetForm.filters = clean(state);
    presetForm.post(route('saved-filters.store'), { preserveScroll: true, onSuccess: () => (presetName.value = '') });
}
function deletePreset(p) {
    if (confirm(`Delete preset “${p.name}”?`)) router.delete(route('saved-filters.destroy', p.id), { preserveScroll: true });
}

defineExpose({ apply, state, activeCount });
const has = (s) => props.sections.includes(s);
</script>

<template>
    <div class="offcanvas offcanvas-end" tabindex="-1" :id="id" :aria-labelledby="`${id}Label`" style="width: 420px">
        <div class="offcanvas-header px-4 pt-4">
            <h2 class="offcanvas-title h4 mb-0" :id="`${id}Label`">Filters <span v-if="activeCount" class="iw-chip iw-chip-accent ms-1">{{ activeCount }}</span></h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body px-4">
            <div v-if="savedFilters.length || true" class="mb-3">
                <div class="small-caps mb-2">Saved presets</div>
                <div class="d-flex flex-wrap gap-2 mb-2">
                    <span v-for="p in savedFilters" :key="p.id" class="iw-chip">
                        <button class="btn btn-link p-0 small text-decoration-none" style="color: inherit" @click="loadPreset(p)">{{ p.name }}</button>
                        <button class="btn btn-link p-0 text-muted" :aria-label="`Delete preset ${p.name}`" @click="deletePreset(p)"><i class="bi bi-x"></i></button>
                    </span>
                    <span v-if="!savedFilters.length" class="small text-muted">No presets yet.</span>
                </div>
                <div class="input-group input-group-sm">
                    <input v-model="presetName" class="form-control" placeholder="Save current filters as…" maxlength="120" @keyup.enter="savePreset" />
                    <button class="btn btn-soft" :disabled="!presetName.trim() || presetForm.processing" @click="savePreset"><i class="bi bi-bookmark-plus"></i></button>
                </div>
            </div>

            <div v-if="Object.keys(sorts).length" class="mb-2">
                <label class="form-label" :for="`${id}-sort`">Sort by</label>
                <select :id="`${id}-sort`" v-model="state.sort" class="form-select">
                    <option v-for="(label, key) in sorts" :key="key" :value="key">{{ label }}</option>
                </select>
            </div>

            <!-- Pricing -->
            <div v-if="has('pricing')" class="iw-filter-section">
                <button type="button" @click="open.pricing = !open.pricing" :aria-expanded="open.pricing">Pricing <i class="bi" :class="open.pricing ? 'bi-chevron-up' : 'bi-chevron-down'"></i></button>
                <div v-show="open.pricing" class="pt-3 row g-2">
                    <div class="col-6"><label class="form-label">Min price</label><input v-model="state.price_min" type="number" min="0" step="0.01" class="form-control" /></div>
                    <div class="col-6"><label class="form-label">Max price</label><input v-model="state.price_max" type="number" min="0" step="0.01" class="form-control" /></div>
                    <div v-if="context === 'wishlist'" class="col-12">
                        <label class="form-label">Price basis</label>
                        <select v-model="state.price_basis" class="form-select">
                            <option :value="null">Checkout price (incl. shipping & est. tax)</option>
                            <option value="price">Retailer price only</option>
                            <option value="effective">Effective price after eligible discounts & cashback</option>
                        </select>
                    </div>
                    <div class="col-6"><label class="form-label">Min discount %</label><input v-model="state.discount_min" type="number" min="0" max="100" class="form-control" /></div>
                    <div class="col-6"><label class="form-label">Min $ saved</label><input v-model="state.savings_min" type="number" min="0" class="form-control" /></div>
                    <div class="col-6"><label class="form-label">Min cashback %</label><input v-model="state.cashback_min" type="number" min="0" max="100" step="0.5" class="form-control" /></div>
                    <div v-if="context === 'wishlist'" class="col-6"><label class="form-label">Max effective price</label><input v-model="state.effective_max" type="number" min="0" class="form-control" /></div>
                    <div v-if="context === 'wishlist'" class="col-6"><label class="form-label">Target price ≤</label><input v-model="state.target_max" type="number" min="0" class="form-control" /></div>
                    <div v-if="context === 'wishlist'" class="col-6"><label class="form-label">Lowest recorded ≤</label><input v-model="state.lowest_recorded_max" type="number" min="0" class="form-control" /></div>
                    <div class="col-12 d-flex flex-column gap-1 mt-2">
                        <div class="form-check form-switch"><input id="f-fs" v-model="state.free_shipping" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-fs">Free shipping</label></div>
                        <div class="form-check form-switch"><input id="f-bt" v-model="state.below_target" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-bt">Below my target price</label></div>
                        <div v-if="context === 'wishlist'" class="form-check form-switch"><input id="f-low" v-model="state.at_lowest_recorded" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-low">At lowest recorded price</label></div>
                    </div>
                </div>
            </div>

            <!-- Dates -->
            <div v-if="has('dates')" class="iw-filter-section">
                <button type="button" @click="open.dates = !open.dates" :aria-expanded="open.dates">Dates <i class="bi" :class="open.dates ? 'bi-chevron-up' : 'bi-chevron-down'"></i></button>
                <div v-show="open.dates" class="pt-3 row g-2">
                    <div class="col-12">
                        <label class="form-label">Offers expiring</label>
                        <select v-model="state.expiring" class="form-select">
                            <option :value="null">Any time</option><option value="today">Today</option><option value="week">This week</option>
                        </select>
                    </div>
                    <template v-for="[key, label] in (context === 'wishlist'
                        ? [['added', 'Date added'], ['checked', 'Last checked'], ['changed', 'Last price change'], ['discovered', 'Offer discovered'], ['desired', 'Desired purchase date']]
                        : [['discovered', 'Offer discovered'], ['checked', 'Last verified'], ['changed', 'Last price change']])" :key="key">
                        <div class="col-12 small text-muted mt-2">{{ label }}</div>
                        <div class="col-6"><input v-model="state[`${key}_from`]" type="date" class="form-control form-control-sm" :aria-label="`${label} from`" /></div>
                        <div class="col-6"><input v-model="state[`${key}_to`]" type="date" class="form-control form-control-sm" :aria-label="`${label} to`" /></div>
                    </template>
                    <div v-if="context === 'wishlist'" class="col-12 mt-2 form-check form-switch ms-2"><input id="f-up" v-model="state.upcoming_sales" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-up">Has an upcoming sale (30 days)</label></div>
                </div>
            </div>

            <!-- Geography -->
            <div v-if="has('geography')" class="iw-filter-section">
                <button type="button" @click="open.geography = !open.geography" :aria-expanded="open.geography">Location <i class="bi" :class="open.geography ? 'bi-chevron-up' : 'bi-chevron-down'"></i></button>
                <div v-show="open.geography" class="pt-3 row g-2">
                    <div class="col-6"><label class="form-label">Retailer country</label><input v-model="state.country" maxlength="2" class="form-control text-uppercase" placeholder="US" /></div>
                    <div class="col-6"><label class="form-label">State / province</label><input v-model="state.region" class="form-control" placeholder="CA" /></div>
                    <div class="col-6"><label class="form-label">City</label><input v-model="state.city" class="form-control" /></div>
                    <div class="col-6"><label class="form-label">ZIP / postal code</label><input v-model="state.postal_code" class="form-control" /></div>
                    <div class="col-6"><label class="form-label">Within (km)</label><input v-model="state.distance_km" type="number" min="1" class="form-control" title="Requires your location in Settings" /></div>
                    <div class="col-6"><label class="form-label">Currency</label><input v-model="state.currency" maxlength="3" class="form-control text-uppercase" placeholder="USD" /></div>
                    <div class="col-12">
                        <label class="form-label">Retailers</label>
                        <select v-model="state.retailer_scope" class="form-select">
                            <option :value="null">Domestic and international</option><option value="domestic">Domestic only</option><option value="international">International only</option>
                        </select>
                    </div>
                    <div class="col-12 form-check form-switch ms-2"><input id="f-ship" v-model="state.ships_to_me" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-ship">Ships to my location</label></div>
                </div>
            </div>

            <!-- Channel -->
            <div v-if="has('channel')" class="iw-filter-section">
                <button type="button" @click="open.channel = !open.channel" :aria-expanded="open.channel">Shopping channel <i class="bi" :class="open.channel ? 'bi-chevron-up' : 'bi-chevron-down'"></i></button>
                <div v-show="open.channel" class="pt-3">
                    <div class="form-check" v-for="(label, key) in { '': 'Any channel', ...CHANNELS }" :key="key">
                        <input :id="`f-ch-${key}`" v-model="state.channel" class="form-check-input" type="radio" :value="key || null" name="channel" />
                        <label class="form-check-label" :for="`f-ch-${key}`">{{ label }}</label>
                    </div>
                </div>
            </div>

            <!-- Product -->
            <div v-if="has('product')" class="iw-filter-section">
                <button type="button" @click="open.product = !open.product" :aria-expanded="open.product">Product <i class="bi" :class="open.product ? 'bi-chevron-up' : 'bi-chevron-down'"></i></button>
                <div v-show="open.product" class="pt-3 row g-2">
                    <div class="col-12">
                        <label class="form-label">Category</label>
                        <select v-model="state.category_id" class="form-select">
                            <option :value="null">All categories</option>
                            <template v-for="c in options.categories || []" :key="c.id">
                                <option :value="c.id">{{ c.name }}</option>
                                <option v-for="s in c.children" :key="s.id" :value="s.id">&nbsp;&nbsp;— {{ s.name }}</option>
                            </template>
                        </select>
                    </div>
                    <div class="col-12" v-if="(options.brands || []).length">
                        <label class="form-label">Brands</label>
                        <select v-model="state.brand_ids" class="form-select" multiple size="4">
                            <option v-for="b in options.brands" :key="b.id" :value="String(b.id)">{{ b.name }}</option>
                        </select>
                    </div>
                    <div class="col-12" v-if="(options.retailers || []).length">
                        <label class="form-label">Retailers</label>
                        <select v-model="state.retailer_ids" class="form-select" multiple size="4">
                            <option v-for="r in options.retailers" :key="r.id" :value="String(r.id)">{{ r.name }}</option>
                        </select>
                    </div>
                    <template v-if="context === 'wishlist'">
                        <div class="col-6"><label class="form-label">Size</label><input v-model="state.size" class="form-control" /></div>
                        <div class="col-6"><label class="form-label">Color</label><input v-model="state.color" class="form-control" /></div>
                        <div class="col-12"><label class="form-label">Model</label><input v-model="state.model" class="form-control" /></div>
                    </template>
                    <div class="col-12">
                        <div class="form-label">Condition</div>
                        <div class="d-flex flex-wrap gap-3">
                            <div class="form-check" v-for="(label, key) in CONDITIONS" :key="key">
                                <input :id="`f-c-${key}`" v-model="state.condition" class="form-check-input" type="checkbox" :value="key" /><label class="form-check-label" :for="`f-c-${key}`">{{ label }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-label">Availability</div>
                        <div class="d-flex flex-wrap gap-3">
                            <div class="form-check" v-for="(label, key) in { in_stock: 'In stock', low_stock: 'Low stock', out_of_stock: 'Out of stock', preorder: 'Pre-order' }" :key="key">
                                <input :id="`f-a-${key}`" v-model="state.availability" class="form-check-input" type="checkbox" :value="key" /><label class="form-check-label" :for="`f-a-${key}`">{{ label }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 d-flex flex-column gap-1">
                        <div class="form-check form-switch"><input id="f-auth" v-model="state.authorized_only" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-auth">Authorized retailers only</label></div>
                        <div class="form-check form-switch"><input id="f-pref" v-model="state.preferred_only" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-pref">My preferred retailers only</label></div>
                        <div v-if="context === 'wishlist'" class="form-check form-switch"><input id="f-new" v-model="state.new_products" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-new">Newly added products (14 days)</label></div>
                    </div>
                </div>
            </div>

            <!-- Offer -->
            <div v-if="has('offer')" class="iw-filter-section">
                <button type="button" @click="open.offer = !open.offer" :aria-expanded="open.offer">Offer type <i class="bi" :class="open.offer ? 'bi-chevron-up' : 'bi-chevron-down'"></i></button>
                <div v-show="open.offer" class="pt-3">
                    <div class="form-check form-switch"><input id="f-promo" v-model="state.has_promo" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-promo">Promotional code available</label></div>
                    <div class="form-check form-switch mb-2"><input id="f-cb" v-model="state.has_cashback" class="form-check-input" type="checkbox" :true-value="'1'" :false-value="null" /><label class="form-check-label" for="f-cb">Cashback available</label></div>
                    <div class="d-flex flex-wrap gap-2">
                        <template v-for="(label, key) in OFFER_TAGS" :key="key">
                            <input :id="`f-t-${key}`" v-model="state.offer_tags" class="btn-check" type="checkbox" :value="key" autocomplete="off" />
                            <label class="btn btn-sm btn-outline-soft" :for="`f-t-${key}`">{{ label }}</label>
                        </template>
                    </div>
                </div>
            </div>
        </div>
        <div class="p-4 border-top d-flex gap-2" style="border-color: var(--iw-border) !important">
            <button class="btn btn-soft flex-grow-1" @click="reset">Reset</button>
            <button class="btn btn-primary flex-grow-1" data-bs-dismiss="offcanvas" @click="apply">Show results</button>
        </div>
    </div>
</template>
