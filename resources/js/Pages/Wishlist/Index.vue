<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import ProductCard from '@/Components/ProductCard.vue';
import ProductImage from '@/Components/ProductImage.vue';
import StatusChip from '@/Components/StatusChip.vue';
import Chip from '@/Components/Chip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import TrendIndicator from '@/Components/TrendIndicator.vue';
import FilterPanel from '@/Components/FilterPanel.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import { money, pct, relative } from '@/utils/format';

const props = defineProps({
    items: Object, filters: Object, sorts: Object, collections: Array, counts: Object,
    filterOptions: Object, savedFilters: Array, view: String,
});

const view = ref(localStorage.getItem('iw-wishlist-view') || props.view || 'cards');
const search = ref(props.filters.q || '');
const showCollection = ref(false);
const editing = ref(null);
const collectionForm = useForm({ name: '' });
const panel = ref(null);

const activeFilterCount = computed(() => Object.keys(props.filters).filter((k) => !['sort', 'status', 'q', 'wishlist_id'].includes(k)).length);

function go(params) {
    router.get(route('wishlist.index'), { ...props.filters, ...params }, { preserveState: true, preserveScroll: true });
}
function setView(v) {
    view.value = v;
    localStorage.setItem('iw-wishlist-view', v);
}
function openCollection(c = null) {
    editing.value = c;
    collectionForm.name = c?.name || '';
    showCollection.value = true;
}
function saveCollection() {
    const opts = { preserveScroll: true, onSuccess: () => { showCollection.value = false; collectionForm.reset(); } };
    editing.value ? collectionForm.patch(route('collections.update', editing.value.id), opts) : collectionForm.post(route('collections.store'), opts);
}
function deleteCollection(c) {
    if (confirm(`Delete the “${c.name}” collection? Items stay in your wishlist.`)) router.delete(route('collections.destroy', c.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="My Wishlist" />
    <PageHeader title="My Wishlist" :subtitle="`${counts.active} products monitored · ${counts.paused} paused · ${counts.purchased} purchased`">
        <Link :href="route('wishlist.create')" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add Product</Link>
    </PageHeader>

    <!-- Collections -->
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <ul class="nav nav-pills gap-1">
            <li class="nav-item"><button class="nav-link" :class="{ active: !filters.wishlist_id }" @click="go({ wishlist_id: null, page: null })">All</button></li>
            <li v-for="c in collections" :key="c.id" class="nav-item d-flex align-items-center">
                <button class="nav-link" :class="{ active: Number(filters.wishlist_id) === c.id }" @click="go({ wishlist_id: c.id, page: null })">
                    {{ c.name }} <span class="opacity-75 small">{{ c.items_count }}</span>
                </button>
            </li>
        </ul>
        <div class="dropdown">
            <button class="btn btn-soft btn-sm" data-bs-toggle="dropdown" aria-label="Manage collections"><i class="bi bi-folder-plus"></i> Collections</button>
            <ul class="dropdown-menu">
                <li><button class="dropdown-item" @click="openCollection()"><i class="bi bi-plus me-2"></i>New collection</button></li>
                <template v-if="collections.length">
                    <li><hr class="dropdown-divider" /></li>
                    <li v-for="c in collections" :key="c.id" class="d-flex align-items-center">
                        <button class="dropdown-item flex-grow-1" @click="openCollection(c)"><i class="bi bi-pencil me-2"></i>{{ c.name }}</button>
                        <button class="btn btn-sm text-increase" :aria-label="`Delete ${c.name}`" @click="deleteCollection(c)"><i class="bi bi-trash"></i></button>
                    </li>
                </template>
            </ul>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="iw-card p-3 mb-4 d-flex flex-wrap gap-2 align-items-center">
        <ul class="nav nav-pills gap-1 me-2">
            <li v-for="s in ['active', 'paused', 'purchased']" :key="s" class="nav-item">
                <button class="nav-link text-capitalize" :class="{ active: (filters.status || 'active') === s }" @click="go({ status: s, page: null })">{{ s }}</button>
            </li>
        </ul>
        <form class="flex-grow-1" style="min-width: 200px" @submit.prevent="go({ q: search || null, page: null })">
            <label class="visually-hidden" for="wl-search">Search wishlist</label>
            <input id="wl-search" v-model="search" class="form-control rounded-pill" placeholder="Search name, brand, model or SKU" />
        </form>
        <select class="form-select rounded-pill w-auto" :value="filters.sort || 'added'" aria-label="Sort" @change="go({ sort: $event.target.value })">
            <option v-for="(label, key) in sorts" :key="key" :value="key">{{ label }}</option>
        </select>
        <button class="btn btn-soft" data-bs-toggle="offcanvas" data-bs-target="#wishlistFilters">
            <i class="bi bi-sliders me-1"></i> Filters <span v-if="activeFilterCount" class="iw-chip iw-chip-accent ms-1">{{ activeFilterCount }}</span>
        </button>
        <div class="btn-group" role="group" aria-label="View">
            <button class="btn btn-icon" :class="view === 'cards' ? 'btn-primary' : 'btn-soft'" aria-label="Card view" @click="setView('cards')"><i class="bi bi-grid"></i></button>
            <button class="btn btn-icon" :class="view === 'table' ? 'btn-primary' : 'btn-soft'" aria-label="Table view" @click="setView('table')"><i class="bi bi-list-ul"></i></button>
        </div>
    </div>

    <div v-if="activeFilterCount" class="d-flex flex-wrap gap-2 mb-3 align-items-center small text-muted">
        <i class="bi bi-funnel"></i> {{ activeFilterCount }} filter{{ activeFilterCount > 1 ? 's' : '' }} applied ·
        <button class="btn btn-link btn-sm p-0" @click="router.get(route('wishlist.index'), { status: filters.status, sort: filters.sort })">Clear filters</button>
    </div>

    <template v-if="items.data.length">
        <div v-if="view === 'cards'" class="row g-3 g-xl-4">
            <div v-for="item in items.data" :key="item.id" class="col-sm-6 col-lg-4 col-xxl-3">
                <ProductCard :item="item" />
            </div>
        </div>
        <div v-else class="iw-card p-0 overflow-hidden">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Product</th><th class="text-end">Checkout</th><th class="text-end">Original</th><th class="text-end">Discount</th>
                            <th>Best retailer</th><th class="text-end">Effective</th><th class="text-end">Cashback</th><th class="text-end">Target</th>
                            <th class="text-end">Lowest recorded</th><th>Status</th><th>Trend</th><th>Checked</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in items.data" :key="item.id">
                            <td style="min-width: 260px">
                                <div class="d-flex gap-3 align-items-center">
                                    <div class="iw-thumb"><ProductImage :src="item.product.image_url" :alt="item.product.name" /></div>
                                    <div class="min-w-0">
                                        <Link :href="route('wishlist.show', item.id)" class="fw-medium text-decoration-none d-block text-truncate" style="color: var(--iw-text); max-width: 260px">{{ item.product.name }}</Link>
                                        <div class="small text-muted">{{ item.product.brand }} <DemoBadge :show="item.product.is_demo" /></div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-end fw-semibold tabular">{{ money(item.best_checkout_price, item.currency) }}</td>
                            <td class="text-end text-muted tabular">{{ money(item.reference_price, item.currency) }}</td>
                            <td class="text-end tabular" :class="{ 'text-saving': item.discount_pct > 0 }">{{ item.discount_pct ? pct(item.discount_pct) : '—' }}</td>
                            <td class="small">{{ item.best_retailer || '—' }} <i v-if="item.has_promo_code" class="bi bi-ticket-perforated text-muted" title="Promotional code applied"></i></td>
                            <td class="text-end text-saving tabular">{{ money(item.best_effective_price, item.currency) }}</td>
                            <td class="text-end tabular">{{ item.best_cashback_amount ? money(item.best_cashback_amount, item.currency) : '—' }}</td>
                            <td class="text-end tabular" :class="{ 'text-saving': item.below_target }">{{ money(item.target_price, item.currency) }}</td>
                            <td class="text-end tabular">{{ money(item.product.lowest_recorded_price, item.product.currency) }}</td>
                            <td><StatusChip kind="availability" :value="item.product.availability" /></td>
                            <td><TrendIndicator :trend="item.trend" :pct="item.product.last_price_change_pct" /></td>
                            <td class="small text-muted text-nowrap">{{ relative(item.product.last_checked_at) }}</td>
                            <td><Link :href="route('wishlist.show', item.id)" class="btn btn-soft btn-sm">Compare</Link></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <Pagination :links="items.links" />
    </template>
    <div v-else class="iw-card">
        <EmptyState icon="bi-heart" :title="activeFilterCount || filters.q ? 'No products match your filters' : 'Your wishlist is empty'"
            :text="activeFilterCount || filters.q ? 'Try removing a filter or searching for something else.' : 'Add a product by searching, pasting a URL or entering it manually.'">
            <Link :href="route('wishlist.create')" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add Product</Link>
        </EmptyState>
    </div>

    <FilterPanel id="wishlistFilters" ref="panel" :filters="filters" :options="filterOptions" :sorts="sorts" :saved-filters="savedFilters"
        context="wishlist" route-name="wishlist.index" />

    <Modal :show="showCollection" :title="editing ? 'Rename collection' : 'New collection'" @close="showCollection = false">
        <form @submit.prevent="saveCollection">
            <label class="form-label" for="collection-name">Name</label>
            <input id="collection-name" v-model="collectionForm.name" class="form-control" maxlength="120" placeholder="e.g. Holiday Shopping" required />
            <InputError :message="collectionForm.errors.name" />
        </form>
        <template #footer>
            <button class="btn btn-soft" @click="showCollection = false">Cancel</button>
            <button class="btn btn-primary" :disabled="collectionForm.processing" @click="saveCollection">Save</button>
        </template>
    </Modal>
</template>
