<script setup>
import { reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import StatusChip from '@/Components/StatusChip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import { date, money } from '@/utils/format';

const props = defineProps({ codes: Object, filters: Object, retailers: Array, categories: Array, brands: Array, statuses: Array });
const f = reactive({ q: props.filters.q || '', status: props.filters.status || '' });
const show = ref(false);
const editing = ref(null);
const blank = {
    retailer_id: null, code: '', title: '', discount_type: 'percent', discount_value: null, currency: 'USD', max_discount: null, min_purchase: null,
    scope: 'sitewide', eligible_category_ids: [], eligible_brand_ids: [], eligible_product_ids: '', excluded_category_ids: [], excluded_brand_ids: [],
    excluded_product_ids: '', restrictions: '', countries: '', stackable: false, requires_membership: false, first_time_customer_only: false,
    excludes_sale_items: false, starts_at: '', expires_at: '', verification_status: 'unverified', source_url: '',
};
const form = useForm({ ...blank });
const flags = [['stackable', 'Stackable with other codes'], ['requires_membership', 'Requires membership'], ['first_time_customer_only', 'First-time customers only'], ['excludes_sale_items', 'Excludes sale items']];

function search() { router.get(route('admin.promo-codes.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true }); }
function create() { editing.value = null; form.defaults({ ...blank }); form.reset(); form.clearErrors(); show.value = true; }
function edit(c) {
    editing.value = c;
    form.clearErrors();
    for (const k of Object.keys(blank)) form[k] = c[k] ?? blank[k];
    show.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (show.value = false) };
    form.transform((d) => ({ ...d, starts_at: d.starts_at || null, expires_at: d.expires_at || null }));
    editing.value ? form.patch(route('admin.promo-codes.update', editing.value.id), opts) : form.post(route('admin.promo-codes.store'), opts);
}
function destroy(c) {
    if (confirm(`Delete code ${c.code} for ${c.retailer}?`)) router.delete(route('admin.promo-codes.destroy', c.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Promo codes · Admin" />
    <AdminNav />
    <PageHeader title="Promotional codes" subtitle="Codes are matched against wishlist offers by the deal engine. Never combine codes unless marked stackable by the offer terms.">
        <button class="btn btn-primary" @click="create"><i class="bi bi-plus-lg me-1"></i>New code</button>
    </PageHeader>

    <div class="iw-card">
        <form class="row g-2 mb-3" @submit.prevent="search">
            <div class="col-md-6"><input v-model="f.q" class="form-control rounded-pill" placeholder="Search code, title or retailer" aria-label="Search codes" /></div>
            <div class="col-md-3">
                <select v-model="f.status" class="form-select rounded-pill" aria-label="Verification status" @change="search">
                    <option value="">Any status</option><option v-for="s in statuses" :key="s" :value="s">{{ s }}</option>
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-soft w-100">Search</button></div>
        </form>
        <div v-if="codes.data.length" class="table-responsive">
            <table class="table table-hover">
                <thead><tr><th>Code</th><th>Retailer</th><th>Discount</th><th>Conditions</th><th>Validity</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    <tr v-for="c in codes.data" :key="c.id">
                        <td><span class="iw-code">{{ c.code }}</span><div v-if="c.title" class="small text-muted mt-1 text-truncate" style="max-width: 220px">{{ c.title }}</div></td>
                        <td class="small">{{ c.retailer }}</td>
                        <td class="fw-medium">{{ c.description }}<div v-if="c.max_discount" class="small text-muted">max {{ money(c.max_discount, c.currency) }}</div></td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                <Chip :label="c.scope" />
                                <Chip v-if="c.min_purchase" :label="`Min ${money(c.min_purchase, c.currency)}`" />
                                <Chip v-if="c.stackable" tone="info" label="Stackable" />
                                <Chip v-if="c.requires_membership" label="Members" />
                                <Chip v-if="c.first_time_customer_only" label="First order" />
                                <Chip v-if="c.excludes_sale_items" label="No sale items" />
                            </div>
                        </td>
                        <td class="small text-muted text-nowrap">{{ c.starts_at ? date(c.starts_at) : 'Now' }} → {{ c.expires_at ? date(c.expires_at) : 'No expiry' }}</td>
                        <td>
                            <StatusChip kind="verification" :value="c.verification_status" />
                            <div v-if="c.report_count" class="small text-warning-soft mt-1">{{ c.report_count }} report(s)</div>
                            <DemoBadge :show="c.is_demo" class="mt-1" />
                        </td>
                        <td class="text-end text-nowrap">
                            <button class="btn btn-sm btn-soft btn-icon me-1" :aria-label="`Edit ${c.code}`" @click="edit(c)"><i class="bi bi-pencil"></i></button>
                            <button class="btn btn-sm btn-soft btn-icon text-increase" :aria-label="`Delete ${c.code}`" @click="destroy(c)"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else icon="bi-ticket-perforated" title="No promotional codes" text="Add codes from authorized feeds or retailer communications." />
        <Pagination :links="codes.links" />
    </div>

    <Modal :show="show" :title="editing ? `Edit ${editing.code}` : 'New promotional code'" size="lg" @close="show = false">
        <form id="code-form" class="row g-3" @submit.prevent="save">
            <div class="col-md-6">
                <label class="form-label" for="pc-ret">Retailer</label>
                <select id="pc-ret" v-model="form.retailer_id" class="form-select" required><option :value="null" disabled>Choose…</option><option v-for="r in retailers" :key="r.id" :value="r.id">{{ r.name }}</option></select>
                <InputError :message="form.errors.retailer_id" />
            </div>
            <div class="col-md-6"><label class="form-label" for="pc-code">Code</label><input id="pc-code" v-model="form.code" class="form-control text-uppercase" required maxlength="80" /><InputError :message="form.errors.code" /></div>
            <div class="col-12"><label class="form-label" for="pc-title">Title</label><input id="pc-title" v-model="form.title" class="form-control" /></div>
            <div class="col-md-4">
                <label class="form-label" for="pc-type">Discount type</label>
                <select id="pc-type" v-model="form.discount_type" class="form-select"><option value="percent">Percent</option><option value="fixed">Fixed amount</option><option value="free_shipping">Free shipping</option></select>
            </div>
            <div class="col-md-4"><label class="form-label" for="pc-val">Value</label><input id="pc-val" v-model="form.discount_value" type="number" step="0.01" min="0" class="form-control" :disabled="form.discount_type === 'free_shipping'" /><InputError :message="form.errors.discount_value" /></div>
            <div class="col-md-4"><label class="form-label" for="pc-cur">Currency</label><input id="pc-cur" v-model="form.currency" maxlength="3" class="form-control text-uppercase" /><InputError :message="form.errors.currency" /></div>
            <div class="col-md-4"><label class="form-label" for="pc-min">Minimum purchase</label><input id="pc-min" v-model="form.min_purchase" type="number" step="0.01" min="0" class="form-control" /></div>
            <div class="col-md-4"><label class="form-label" for="pc-max">Maximum discount</label><input id="pc-max" v-model="form.max_discount" type="number" step="0.01" min="0" class="form-control" /></div>
            <div class="col-md-4"><label class="form-label" for="pc-countries">Countries</label><input id="pc-countries" v-model="form.countries" class="form-control text-uppercase" placeholder="US, CA (blank = any)" /><InputError :message="form.errors.countries" /></div>
            <div class="col-md-4">
                <label class="form-label" for="pc-scope">Scope</label>
                <select id="pc-scope" v-model="form.scope" class="form-select"><option value="sitewide">Sitewide</option><option value="category">Categories</option><option value="brand">Brands</option><option value="product">Products</option></select>
            </div>
            <div class="col-md-8" v-if="form.scope === 'category'">
                <label class="form-label" for="pc-ecat">Eligible categories</label>
                <select id="pc-ecat" v-model="form.eligible_category_ids" class="form-select" multiple size="4"><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
            </div>
            <div class="col-md-8" v-if="form.scope === 'brand'">
                <label class="form-label" for="pc-ebr">Eligible brands</label>
                <select id="pc-ebr" v-model="form.eligible_brand_ids" class="form-select" multiple size="4"><option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option></select>
            </div>
            <div class="col-md-8" v-if="form.scope === 'product'">
                <label class="form-label" for="pc-eprod">Eligible product IDs</label><input id="pc-eprod" v-model="form.eligible_product_ids" class="form-control" placeholder="12, 48" /><InputError :message="form.errors.eligible_product_ids" />
            </div>
            <div class="col-md-4">
                <label class="form-label" for="pc-xcat">Excluded categories</label>
                <select id="pc-xcat" v-model="form.excluded_category_ids" class="form-select" multiple size="3"><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="pc-xbr">Excluded brands</label>
                <select id="pc-xbr" v-model="form.excluded_brand_ids" class="form-select" multiple size="3"><option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option></select>
            </div>
            <div class="col-md-4"><label class="form-label" for="pc-xprod">Excluded product IDs</label><input id="pc-xprod" v-model="form.excluded_product_ids" class="form-control" placeholder="7, 9" /><InputError :message="form.errors.excluded_product_ids" /></div>
            <div class="col-md-6"><label class="form-label" for="pc-start">Starts</label><input id="pc-start" v-model="form.starts_at" type="datetime-local" class="form-control" /></div>
            <div class="col-md-6"><label class="form-label" for="pc-exp">Expires</label><input id="pc-exp" v-model="form.expires_at" type="datetime-local" class="form-control" /><InputError :message="form.errors.expires_at" /></div>
            <div class="col-md-6">
                <label class="form-label" for="pc-status">Verification status</label>
                <select id="pc-status" v-model="form.verification_status" class="form-select"><option v-for="s in statuses" :key="s" :value="s">{{ s }}</option></select>
            </div>
            <div class="col-md-6"><label class="form-label" for="pc-src">Source URL</label><input id="pc-src" v-model="form.source_url" type="url" class="form-control" placeholder="https://" /><InputError :message="form.errors.source_url" /></div>
            <div class="col-12"><label class="form-label" for="pc-restr">Restrictions</label><textarea id="pc-restr" v-model="form.restrictions" rows="2" class="form-control"></textarea></div>
            <div class="col-12 d-flex flex-wrap gap-3">
                <div v-for="[key, label] in flags" :key="key" class="form-check form-switch"><input :id="`pc-${key}`" v-model="form[key]" class="form-check-input" type="checkbox" /><label class="form-check-label small" :for="`pc-${key}`">{{ label }}</label></div>
            </div>
        </form>
        <template #footer>
            <button class="btn btn-soft" @click="show = false">Cancel</button>
            <button class="btn btn-primary" form="code-form" :disabled="form.processing">Save</button>
        </template>
    </Modal>
</template>
