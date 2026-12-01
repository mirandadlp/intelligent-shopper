<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import { money } from '@/utils/format';

const props = defineProps({ retailers: Object, filters: Object, currencies: Array });
const q = ref(props.filters.q || '');
const show = ref(false);
const editing = ref(null);
const blank = {
    name: '', domain: '', country_code: 'US', currency: 'USD', is_authorized: true, is_marketplace: false, has_online: true,
    has_in_store: false, offers_pickup: false, offers_same_day: false, ships_internationally: false, ships_to: '',
    free_shipping_threshold: null, standard_shipping_cost: null, loyalty_program: '', affiliate_network: '', is_active: true,
};
const form = useForm({ ...blank });
const flags = [
    ['is_authorized', 'Authorized seller'], ['is_marketplace', 'Marketplace'], ['has_online', 'Online store'], ['has_in_store', 'Physical stores'],
    ['offers_pickup', 'Local pickup'], ['offers_same_day', 'Same-day delivery'], ['ships_internationally', 'Ships internationally'], ['is_active', 'Active'],
];

function search() { router.get(route('admin.retailers.index'), q.value ? { q: q.value } : {}, { preserveState: true, replace: true }); }
function create() { editing.value = null; form.defaults({ ...blank }); form.reset(); form.clearErrors(); show.value = true; }
function edit(r) {
    editing.value = r;
    form.clearErrors();
    for (const k of Object.keys(blank)) form[k] = r[k] ?? blank[k];
    show.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (show.value = false) };
    editing.value ? form.patch(route('admin.retailers.update', editing.value.id), opts) : form.post(route('admin.retailers.store'), opts);
}
function destroy(r) {
    if (confirm(`Delete ${r.name}? All of its listings (${r.offers_count} offers) and ${r.promotional_codes_count} promo codes will be removed.`)) {
        router.delete(route('admin.retailers.destroy', r.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Retailers · Admin" />
    <AdminNav />
    <PageHeader title="Retailers" subtitle="Retailer profiles drive shipping estimates, channel filters and comparisons.">
        <button class="btn btn-primary" @click="create"><i class="bi bi-plus-lg me-1"></i>New retailer</button>
    </PageHeader>

    <div class="iw-card">
        <form class="d-flex gap-2 mb-3" @submit.prevent="search">
            <input v-model="q" class="form-control rounded-pill" placeholder="Search name or domain" aria-label="Search retailers" />
            <button class="btn btn-soft">Search</button>
        </form>
        <div v-if="retailers.data.length" class="table-responsive">
            <table class="table table-hover">
                <thead><tr><th>Retailer</th><th>Region</th><th>Channels</th><th>Shipping</th><th>Offers</th><th>Codes</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    <tr v-for="r in retailers.data" :key="r.id" :class="{ 'iw-row-muted': !r.is_active }">
                        <td>
                            <div class="fw-medium">{{ r.name }} <DemoBadge :show="r.is_demo" class="ms-1" /></div>
                            <div class="small text-muted">{{ r.domain }}</div>
                        </td>
                        <td class="small">{{ r.country_code }} · {{ r.currency }}<div v-if="r.ships_to" class="text-muted">Ships to {{ r.ships_to }}</div></td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                <Chip v-if="r.is_authorized" tone="saving" icon="bi-patch-check" label="Authorized" />
                                <Chip v-if="r.is_marketplace" label="Marketplace" />
                                <Chip v-if="r.has_online" label="Online" />
                                <Chip v-if="r.has_in_store" label="In-store" />
                                <Chip v-if="r.offers_pickup" label="Pickup" />
                            </div>
                        </td>
                        <td class="small">
                            {{ r.standard_shipping_cost !== null ? money(r.standard_shipping_cost, r.currency) : '—' }}
                            <div v-if="r.free_shipping_threshold !== null" class="text-muted">Free over {{ money(r.free_shipping_threshold, r.currency) }}</div>
                        </td>
                        <td class="tabular">{{ r.offers_count }}</td>
                        <td class="tabular">{{ r.promotional_codes_count }}</td>
                        <td class="text-end text-nowrap">
                            <button class="btn btn-sm btn-soft btn-icon me-1" :aria-label="`Edit ${r.name}`" @click="edit(r)"><i class="bi bi-pencil"></i></button>
                            <button class="btn btn-sm btn-soft btn-icon text-increase" :aria-label="`Delete ${r.name}`" @click="destroy(r)"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else icon="bi-shop" title="No retailers found" />
        <Pagination :links="retailers.links" />
    </div>

    <Modal :show="show" :title="editing ? `Edit ${editing.name}` : 'New retailer'" size="lg" @close="show = false">
        <form id="retailer-form" class="row g-3" @submit.prevent="save">
            <div class="col-md-6"><label class="form-label" for="r-name">Name</label><input id="r-name" v-model="form.name" class="form-control" required /><InputError :message="form.errors.name" /></div>
            <div class="col-md-6"><label class="form-label" for="r-domain">Domain</label><input id="r-domain" v-model="form.domain" class="form-control" placeholder="example.com" required /><InputError :message="form.errors.domain" /></div>
            <div class="col-4"><label class="form-label" for="r-country">Country</label><input id="r-country" v-model="form.country_code" maxlength="2" class="form-control text-uppercase" required /><InputError :message="form.errors.country_code" /></div>
            <div class="col-4">
                <label class="form-label" for="r-cur">Currency</label>
                <select id="r-cur" v-model="form.currency" class="form-select"><option v-for="c in currencies" :key="c">{{ c }}</option></select>
            </div>
            <div class="col-4"><label class="form-label" for="r-ships">Ships to</label><input id="r-ships" v-model="form.ships_to" class="form-control text-uppercase" placeholder="US, CA" /><InputError :message="form.errors.ships_to" /></div>
            <div class="col-md-6"><label class="form-label" for="r-std">Standard shipping cost</label><input id="r-std" v-model="form.standard_shipping_cost" type="number" step="0.01" min="0" class="form-control" /><InputError :message="form.errors.standard_shipping_cost" /></div>
            <div class="col-md-6"><label class="form-label" for="r-free">Free shipping threshold</label><input id="r-free" v-model="form.free_shipping_threshold" type="number" step="0.01" min="0" class="form-control" /><InputError :message="form.errors.free_shipping_threshold" /></div>
            <div class="col-md-6"><label class="form-label" for="r-loyal">Loyalty programme</label><input id="r-loyal" v-model="form.loyalty_program" class="form-control" /></div>
            <div class="col-md-6"><label class="form-label" for="r-aff">Affiliate network</label><input id="r-aff" v-model="form.affiliate_network" class="form-control" placeholder="e.g. awin, cj, impact" /></div>
            <div class="col-12">
                <div class="row g-2">
                    <div v-for="[key, label] in flags" :key="key" class="col-6 col-md-3">
                        <div class="form-check form-switch"><input :id="`r-${key}`" v-model="form[key]" class="form-check-input" type="checkbox" /><label class="form-check-label small" :for="`r-${key}`">{{ label }}</label></div>
                    </div>
                </div>
            </div>
        </form>
        <template #footer>
            <button class="btn btn-soft" @click="show = false">Cancel</button>
            <button class="btn btn-primary" form="retailer-form" :disabled="form.processing">Save</button>
        </template>
    </Modal>
</template>
