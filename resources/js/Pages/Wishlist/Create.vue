<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import ProductImage from '@/Components/ProductImage.vue';
import StatusChip from '@/Components/StatusChip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import Chip from '@/Components/Chip.vue';
import InputError from '@/Components/InputError.vue';
import { money, pct } from '@/utils/format';
import { postJson } from '@/utils/http';
import { FREQUENCIES } from '@/utils/labels';

const props = defineProps({
    collections: Array, categories: Array, retailers: Array, defaults: Object, frequencies: Array,
    initialQuery: String, initialMethod: String,
});

const method = ref(['search', 'url', 'manual'].includes(props.initialMethod) ? props.initialMethod : 'search');
const query = ref(props.initialQuery || '');
const url = ref('');
const loading = ref(false);
const error = ref('');
const results = ref([]);
const sources = ref([]);
const selected = ref(null);
const suggestManual = ref(false);

const form = useForm({
    method: 'search',
    candidate_token: null,
    // manual
    name: '', brand: '', model: '', sku: '', gtin: '', description: '', category_id: null, image_url: '', product_url: '',
    // preferences
    wishlist_id: props.collections[0]?.id ?? null,
    preferred_size: '', preferred_color: '', preferred_condition: 'new', quantity: 1,
    known_price: null, target_price: null, max_price: null, currency: props.defaults.currency,
    desired_purchase_date: null, preferred_retailer_ids: [], country_code: props.defaults.country_code,
    monitoring_frequency: props.defaults.monitoring_frequency || 'daily', notes: '',
});

const canSubmit = computed(() => (method.value === 'manual' ? form.name.trim().length > 0 : !!selected.value));

async function runSearch() {
    if (query.value.trim().length < 2) return;
    loading.value = true; error.value = ''; results.value = []; selected.value = null;
    try {
        const data = await postJson(route('lookup.search'), { query: query.value.trim() });
        results.value = data.results;
        sources.value = data.sources;
        if (!data.results.length) error.value = 'No matching products were found in the connected data sources.';
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

async function runUrl() {
    if (!url.value.trim()) return;
    loading.value = true; error.value = ''; selected.value = null; suggestManual.value = false;
    try {
        const data = await postJson(route('lookup.url'), { url: url.value.trim() });
        select(data.result);
    } catch (e) {
        error.value = e.message;
        suggestManual.value = !!e.data?.suggest_manual;
    } finally {
        loading.value = false;
    }
}

function select(candidate) {
    selected.value = candidate;
    form.candidate_token = candidate.token;
    if (candidate.price && !form.target_price) form.target_price = Math.floor(candidate.price * 0.9);
    if (candidate.currency) form.currency = candidate.currency;
}

function switchToManual() {
    form.product_url = url.value;
    method.value = 'manual';
    error.value = '';
}

function submit() {
    form.method = method.value;
    form.transform((d) => (method.value === 'manual' ? { ...d, candidate_token: null } : d)).post(route('wishlist.store'));
}

onMounted(() => { if (query.value) runSearch(); });
</script>

<template>
    <Head title="Add Product" />
    <PageHeader title="Add a Product" subtitle="Search, paste a retailer URL or enter details manually. Saved products enter the monitoring queue immediately.">
        <Link :href="route('wishlist.index')" class="btn btn-soft"><i class="bi bi-arrow-left me-1"></i> Back to wishlist</Link>
    </PageHeader>

    <div class="row g-4">
        <div class="col-xl-7">
            <div class="iw-card">
                <ul class="nav nav-pills gap-1 mb-4" role="tablist">
                    <li class="nav-item"><button class="nav-link" :class="{ active: method === 'search' }" @click="method = 'search'"><i class="bi bi-search me-1"></i> Product search</button></li>
                    <li class="nav-item"><button class="nav-link" :class="{ active: method === 'url' }" @click="method = 'url'"><i class="bi bi-link-45deg me-1"></i> Product URL</button></li>
                    <li class="nav-item"><button class="nav-link" :class="{ active: method === 'manual' }" @click="method = 'manual'"><i class="bi bi-pencil me-1"></i> Manual entry</button></li>
                </ul>

                <!-- A: Search -->
                <div v-if="method === 'search'">
                    <form class="d-flex gap-2 mb-3" @submit.prevent="runSearch">
                        <label class="visually-hidden" for="q">Product name, brand or description</label>
                        <input id="q" v-model="query" class="form-control rounded-pill" placeholder="e.g. Sandalwood classic candle" autofocus />
                        <button class="btn btn-primary px-4" :disabled="loading">Search</button>
                    </form>
                    <div v-if="sources.length" class="d-flex flex-wrap gap-2 mb-3 small">
                        <span v-for="s in sources" :key="s.key" class="iw-chip" :class="s.status === 'ok' ? '' : 'iw-chip-warning'" :title="s.message">
                            <i class="bi" :class="s.status === 'ok' ? 'bi-plug' : 'bi-exclamation-triangle'"></i> {{ s.name }}<template v-if="s.status === 'ok'"> · {{ s.count }}</template>
                        </span>
                    </div>
                    <div v-if="loading" class="d-flex flex-column gap-2"><div v-for="n in 4" :key="n" class="iw-skeleton" style="height: 72px"></div></div>
                    <div v-else class="d-flex flex-column gap-2">
                        <button v-for="r in results" :key="r.token" type="button" class="iw-surface-2 border-0 text-start p-3 d-flex gap-3 align-items-center w-100"
                            :style="selected?.token === r.token ? 'outline: 2px solid var(--iw-accent-2)' : ''" style="color: inherit" @click="select(r)">
                            <div class="iw-thumb"><ProductImage :src="r.imageUrl" :alt="r.name" /></div>
                            <div class="min-w-0 flex-grow-1">
                                <div class="fw-medium text-truncate">{{ r.name }}</div>
                                <div class="small text-muted">{{ r.brand || '—' }} · {{ r.retailerName }} <DemoBadge :show="r.isDemo" /></div>
                            </div>
                            <div class="text-end">
                                <div class="fw-bold tabular">{{ money(r.price, r.currency) }}</div>
                                <div v-if="r.discount_pct" class="small text-saving">−{{ pct(r.discount_pct) }}</div>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- B: URL -->
                <div v-if="method === 'url'">
                    <form class="d-flex gap-2 mb-2" @submit.prevent="runUrl">
                        <label class="visually-hidden" for="url">Retailer product URL</label>
                        <input id="url" v-model="url" type="url" class="form-control rounded-pill" placeholder="https://www.retailer.com/product/…" />
                        <button class="btn btn-primary px-4" :disabled="loading">{{ loading ? 'Reading…' : 'Fetch' }}</button>
                    </form>
                    <p class="small text-muted mb-3">We read the product information the retailer publishes (schema.org / OpenGraph) and respect robots.txt. Pages behind logins, CAPTCHAs or bot protection are not accessed.</p>
                    <div v-if="loading" class="iw-skeleton" style="height: 120px"></div>
                </div>

                <!-- C: Manual -->
                <div v-if="method === 'manual'" class="row g-3">
                    <div class="col-md-8"><label class="form-label" for="m-name">Product name *</label><input id="m-name" v-model="form.name" class="form-control" required maxlength="255" /><InputError :message="form.errors.name" /></div>
                    <div class="col-md-4"><label class="form-label" for="m-brand">Brand</label><input id="m-brand" v-model="form.brand" class="form-control" maxlength="150" /></div>
                    <div class="col-md-4"><label class="form-label" for="m-model">Model / MPN</label><input id="m-model" v-model="form.model" class="form-control" /></div>
                    <div class="col-md-4"><label class="form-label" for="m-sku">SKU</label><input id="m-sku" v-model="form.sku" class="form-control" /></div>
                    <div class="col-md-4"><label class="form-label" for="m-gtin">UPC / EAN</label><input id="m-gtin" v-model="form.gtin" class="form-control" inputmode="numeric" /><InputError :message="form.errors.gtin" /></div>
                    <div class="col-md-6">
                        <label class="form-label" for="m-cat">Category</label>
                        <select id="m-cat" v-model="form.category_id" class="form-select">
                            <option :value="null">Choose…</option>
                            <template v-for="c in categories" :key="c.id">
                                <option :value="c.id">{{ c.name }}</option>
                                <option v-for="s in c.children" :key="s.id" :value="s.id">&nbsp;&nbsp;— {{ s.name }}</option>
                            </template>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label" for="m-known">Current known price</label><input id="m-known" v-model="form.known_price" type="number" min="0" step="0.01" class="form-control" /></div>
                    <div class="col-12"><label class="form-label" for="m-url">Product URL (optional — enables automatic price checks)</label><input id="m-url" v-model="form.product_url" type="url" class="form-control" placeholder="https://" /><InputError :message="form.errors.product_url" /></div>
                    <div class="col-12"><label class="form-label" for="m-img">Image URL</label><input id="m-img" v-model="form.image_url" type="url" class="form-control" placeholder="https://" /><InputError :message="form.errors.image_url" /></div>
                    <div class="col-12"><label class="form-label" for="m-desc">Description</label><textarea id="m-desc" v-model="form.description" rows="2" class="form-control" maxlength="2000"></textarea></div>
                </div>

                <div v-if="error" class="alert mt-3 mb-0 small d-flex justify-content-between align-items-center gap-2" style="background: rgba(245,184,65,.12); color: var(--iw-warning); border: 0; border-radius: 1rem">
                    <span><i class="bi bi-exclamation-triangle me-1"></i>{{ error }}</span>
                    <button v-if="method !== 'manual'" class="btn btn-sm btn-soft text-nowrap" @click="switchToManual">Enter manually</button>
                </div>
                <InputError :message="form.errors.candidate_token" />
            </div>

            <!-- Selected candidate preview -->
            <div v-if="selected && method !== 'manual'" class="iw-card mt-4">
                <div class="d-flex gap-4 flex-column flex-md-row">
                    <div class="iw-product-media rounded-4 overflow-hidden" style="width: 180px; aspect-ratio: 1; background: var(--iw-surface-2)"><ProductImage :src="selected.imageUrl" :alt="selected.name" /></div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="small text-muted">{{ selected.brand || 'Unknown brand' }} · {{ selected.retailerName }}</div>
                        <h2 class="h4 mt-1">{{ selected.name }}</h2>
                        <div class="d-flex align-items-baseline gap-2 mb-2">
                            <span class="fs-3 fw-bold tabular">{{ money(selected.price, selected.currency) }}</span>
                            <span v-if="selected.originalPrice" class="iw-price-ref text-decoration-line-through text-muted">{{ money(selected.originalPrice, selected.currency) }}</span>
                        </div>
                        <div class="d-flex flex-wrap gap-1 mb-2">
                            <StatusChip kind="availability" :value="selected.availability" />
                            <Chip v-if="selected.condition !== 'new'" tone="warning" :label="selected.condition" />
                            <Chip v-if="selected.gtin" icon="bi-upc" :label="selected.gtin" />
                            <Chip v-if="selected.category" icon="bi-folder" :label="selected.category" />
                            <DemoBadge :show="selected.isDemo" />
                        </div>
                        <p v-if="selected.description" class="small text-muted mb-2">{{ selected.description.slice(0, 260) }}{{ selected.description.length > 260 ? '…' : '' }}</p>
                        <div v-if="selected.variants?.length" class="small"><span class="text-muted">Variants:</span> {{ selected.variants.map((v) => [v.size, v.color].filter(Boolean).join(' / ')).filter(Boolean).join(', ') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Preferences -->
        <div class="col-xl-5">
            <form class="iw-card position-sticky" style="top: 1.5rem" @submit.prevent="submit">
                <h2 class="iw-card-title mb-3">Your preferences</h2>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="p-col">Collection</label>
                        <select id="p-col" v-model="form.wishlist_id" class="form-select">
                            <option :value="null">Unsorted</option>
                            <option v-for="c in collections" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                    <div class="col-6"><label class="form-label" for="p-target">Target price</label><input id="p-target" v-model="form.target_price" type="number" min="0" step="0.01" class="form-control" /><InputError :message="form.errors.target_price" /></div>
                    <div class="col-6"><label class="form-label" for="p-max">Maximum price</label><input id="p-max" v-model="form.max_price" type="number" min="0" step="0.01" class="form-control" /></div>
                    <div class="col-6"><label class="form-label" for="p-size">Preferred size</label><input id="p-size" v-model="form.preferred_size" class="form-control" maxlength="60" /></div>
                    <div class="col-6"><label class="form-label" for="p-color">Preferred color</label><input id="p-color" v-model="form.preferred_color" class="form-control" maxlength="60" /></div>
                    <div class="col-6">
                        <label class="form-label" for="p-cond">Condition</label>
                        <select id="p-cond" v-model="form.preferred_condition" class="form-select">
                            <option value="new">New</option><option value="refurbished">Refurbished</option><option value="used">Secondhand</option><option value="any">Any condition</option>
                        </select>
                    </div>
                    <div class="col-6"><label class="form-label" for="p-qty">Quantity</label><input id="p-qty" v-model="form.quantity" type="number" min="1" max="99" class="form-control" /></div>
                    <div class="col-6"><label class="form-label" for="p-date">Desired purchase date</label><input id="p-date" v-model="form.desired_purchase_date" type="date" class="form-control" /><InputError :message="form.errors.desired_purchase_date" /></div>
                    <div class="col-6">
                        <label class="form-label" for="p-freq">Check prices</label>
                        <select id="p-freq" v-model="form.monitoring_frequency" class="form-select">
                            <option v-for="f in frequencies" :key="f" :value="f">{{ FREQUENCIES[f] }}</option>
                        </select>
                    </div>
                    <div class="col-6"><label class="form-label" for="p-country">Country / region</label><input id="p-country" v-model="form.country_code" maxlength="2" class="form-control text-uppercase" /></div>
                    <div class="col-6"><label class="form-label" for="p-cur">Currency</label><input id="p-cur" v-model="form.currency" maxlength="3" class="form-control text-uppercase" /><InputError :message="form.errors.currency" /></div>
                    <div class="col-12" v-if="retailers.length">
                        <label class="form-label" for="p-ret">Preferred retailers</label>
                        <select id="p-ret" v-model="form.preferred_retailer_ids" class="form-select" multiple size="3">
                            <option v-for="r in retailers" :key="r.id" :value="r.id">{{ r.name }}</option>
                        </select>
                    </div>
                    <div class="col-12"><label class="form-label" for="p-notes">Notes</label><textarea id="p-notes" v-model="form.notes" rows="2" class="form-control" maxlength="2000"></textarea></div>
                </div>
                <button class="btn btn-primary w-100 mt-4" :disabled="!canSubmit || form.processing">
                    <i class="bi bi-heart me-1"></i> Save & start monitoring
                </button>
                <p v-if="!canSubmit" class="small text-muted text-center mt-2 mb-0">{{ method === 'manual' ? 'Enter a product name to continue.' : 'Select a product to continue.' }}</p>
            </form>
        </div>
    </div>
</template>
