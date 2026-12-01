<script setup>
import { onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import ProductCard from '@/Components/ProductCard.vue';
import ProductImage from '@/Components/ProductImage.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import StatusChip from '@/Components/StatusChip.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { money, pct } from '@/utils/format';
import { postJson } from '@/utils/http';

const props = defineProps({ query: String, wishlistMatches: Array, catalogMatches: Array, providers: Array });
const q = ref(props.query || '');
const results = ref([]);
const sources = ref([]);
const loading = ref(false);
const error = ref('');
const sort = ref('relevance');
const maxPrice = ref(null);
const onlyDiscounted = ref(false);

async function searchProviders() {
    if (!props.query) return;
    loading.value = true; error.value = '';
    try {
        const data = await postJson(route('lookup.search'), { query: props.query });
        results.value = data.results; sources.value = data.sources;
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}
function submit() { router.get(route('discover'), { q: q.value }, { preserveState: false }); }
function filtered() {
    let r = results.value.filter((x) => (!maxPrice.value || (x.price ?? 0) <= maxPrice.value) && (!onlyDiscounted.value || x.discount_pct));
    if (sort.value === 'price') r = [...r].sort((a, b) => (a.price ?? 1e9) - (b.price ?? 1e9));
    if (sort.value === 'discount') r = [...r].sort((a, b) => (b.discount_pct ?? 0) - (a.discount_pct ?? 0));
    return r;
}
function add(r) {
    // Hand the server-side token to the add flow; the server resolves the cached provider data.
    router.post(route('wishlist.store'), { method: 'search', candidate_token: r.token, monitoring_frequency: 'daily' });
}
onMounted(searchProviders);
</script>

<template>
    <Head title="Discover Products" />
    <PageHeader title="Discover Products" subtitle="Search connected product sources, the shared catalog and your own wishlist." />

    <form class="iw-card p-3 mb-4 d-flex gap-2" @submit.prevent="submit">
        <label class="visually-hidden" for="d-q">Search</label>
        <input id="d-q" v-model="q" class="form-control rounded-pill" placeholder="Product name, brand or description" autofocus />
        <button class="btn btn-primary px-4">Search</button>
    </form>
    <div class="d-flex flex-wrap gap-2 mb-4 small">
        <span class="text-muted">Sources:</span>
        <span v-for="p in providers" :key="p.key" class="iw-chip"><i class="bi bi-plug"></i> {{ p.name }}<DemoBadge :show="p.is_demo" class="ms-1" /></span>
        <Link :href="route('retailers.index')" class="small">Integration status</Link>
    </div>

    <EmptyState v-if="!query" icon="bi-compass" title="Find something new" text="Search for a product to compare offers across connected sources." />

    <template v-else>
        <section v-if="wishlistMatches.length" class="mb-5">
            <h2 class="h5 mb-3">Already in your wishlist</h2>
            <div class="row g-3"><div v-for="i in wishlistMatches" :key="i.id" class="col-sm-6 col-lg-4 col-xxl-3"><ProductCard :item="i" /></div></div>
        </section>

        <section v-if="catalogMatches.length" class="mb-5">
            <h2 class="h5 mb-3">Monitored by the community</h2>
            <p class="small text-muted">Products already tracked by Intelligent Wishlist (prices only — other users' wishlists are never shared).</p>
            <div class="row g-3">
                <div v-for="p in catalogMatches" :key="p.id" class="col-sm-6 col-lg-4">
                    <div class="iw-card d-flex gap-3 align-items-center">
                        <div class="iw-thumb"><ProductImage :src="p.image_url" :alt="p.name" /></div>
                        <div class="min-w-0 flex-grow-1"><div class="fw-medium text-truncate">{{ p.name }}</div><div class="small text-muted">{{ p.brand }} · {{ p.retailer }}</div></div>
                        <div class="fw-bold tabular">{{ money(p.lowest_price, p.currency) }}</div>
                    </div>
                </div>
            </div>
        </section>

        <section>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h5 mb-0">Results from data sources</h2>
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    <div class="form-check form-switch mb-0 small"><input id="disc" v-model="onlyDiscounted" class="form-check-input" type="checkbox" /><label class="form-check-label" for="disc">Discounted only</label></div>
                    <input v-model="maxPrice" type="number" min="0" class="form-control form-control-sm rounded-pill" placeholder="Max price" style="width: 120px" aria-label="Maximum price" />
                    <select v-model="sort" class="form-select form-select-sm rounded-pill w-auto" aria-label="Sort results">
                        <option value="relevance">Relevance</option><option value="price">Lowest price</option><option value="discount">Highest discount</option>
                    </select>
                </div>
            </div>
            <div v-if="sources.some((s) => s.status !== 'ok')" class="small text-warning-soft mb-2">
                <div v-for="s in sources.filter((s) => s.status !== 'ok')" :key="s.key"><i class="bi bi-exclamation-triangle me-1"></i>{{ s.name }}: {{ s.message }}</div>
            </div>
            <div v-if="loading" class="row g-3"><div v-for="n in 6" :key="n" class="col-md-6 col-xl-4"><div class="iw-skeleton" style="height: 120px"></div></div></div>
            <div v-else-if="error" class="iw-card text-warning-soft">{{ error }}</div>
            <div v-else-if="filtered().length" class="row g-3">
                <div v-for="r in filtered()" :key="r.token" class="col-md-6 col-xl-4">
                    <div class="iw-card h-100 d-flex gap-3">
                        <div class="iw-thumb" style="width: 84px; height: 84px"><ProductImage :src="r.imageUrl" :alt="r.name" /></div>
                        <div class="min-w-0 flex-grow-1 d-flex flex-column">
                            <div class="small text-muted text-truncate">{{ r.brand || '—' }} · {{ r.retailerName }}</div>
                            <div class="fw-medium mb-1" style="line-height: 1.3">{{ r.name }}</div>
                            <div class="d-flex align-items-baseline gap-2">
                                <span class="fw-bold fs-5 tabular">{{ money(r.price, r.currency) }}</span>
                                <span v-if="r.discount_pct" class="small text-saving">−{{ pct(r.discount_pct) }}</span>
                            </div>
                            <div class="d-flex gap-1 flex-wrap mt-1"><StatusChip kind="availability" :value="r.availability" /><DemoBadge :show="r.isDemo" /></div>
                            <div class="mt-auto pt-2 d-flex gap-2">
                                <button class="btn btn-primary btn-sm" @click="add(r)"><i class="bi bi-heart me-1"></i>Save</button>
                                <a v-if="r.url && !r.isDemo" :href="r.url" target="_blank" rel="noopener noreferrer nofollow" class="btn btn-soft btn-sm">View</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <EmptyState v-else icon="bi-search" title="No results" text="No connected source returned a match. Try different words or add the product manually.">
                <Link :href="route('wishlist.create', { method: 'manual' })" class="btn btn-soft">Add manually</Link>
            </EmptyState>
        </section>
    </template>
</template>
