<script setup>
import { reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import ProductImage from '@/Components/ProductImage.vue';
import { money, relative } from '@/utils/format';
import { FREQUENCIES } from '@/utils/labels';

const props = defineProps({ products: Object, filters: Object, categories: Array, frequencies: Array });
const f = reactive({ q: props.filters.q || '', status: props.filters.status || '', demo: props.filters.demo || '' });
const editing = ref(null);
const form = useForm({ name: '', category_id: null, monitoring_frequency: 'daily' });
const statusTone = { ok: 'saving', error: 'danger', running: 'info', pending: '' };

function search() {
    router.get(route('admin.products.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
}
function edit(p) {
    editing.value = p;
    form.name = p.name;
    form.category_id = p.category_id;
    form.monitoring_frequency = p.monitoring_frequency;
    form.clearErrors();
}
function save() {
    form.patch(route('admin.products.update', editing.value.id), { preserveScroll: true, onSuccess: () => (editing.value = null) });
}
function run(p) {
    router.post(route('admin.monitoring.run', p.id), {}, { preserveScroll: true });
}
function destroy(p) {
    if (confirm(`Delete “${p.name}”? This removes its listings, offers, price history and ${p.watchers_count} user wishlist entr${p.watchers_count === 1 ? 'y' : 'ies'}.`)) {
        router.delete(route('admin.products.destroy', p.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Products · Admin" />
    <AdminNav />
    <PageHeader title="Products" subtitle="Canonical products shared across users. Monitoring runs once per product, regardless of how many users watch it." />

    <div class="iw-card">
        <form class="row g-2 mb-3" @submit.prevent="search">
            <div class="col-md-6"><input v-model="f.q" class="form-control rounded-pill" placeholder="Search name, brand or GTIN" aria-label="Search products" /></div>
            <div class="col-md-3">
                <select v-model="f.status" class="form-select rounded-pill" aria-label="Monitoring status" @change="search">
                    <option value="">Any status</option><option value="ok">OK</option><option value="error">Error</option><option value="pending">Pending</option><option value="running">Running</option>
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-soft w-100">Search</button></div>
        </form>

        <div v-if="products.data.length" class="table-responsive">
            <table class="table table-hover">
                <thead><tr><th>Product</th><th>Category</th><th>Lowest</th><th>Monitoring</th><th>Last checked</th><th>Next check</th><th>Watchers</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    <tr v-for="p in products.data" :key="p.id">
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="iw-thumb"><ProductImage :src="p.image_url" :alt="p.name" /></div>
                                <div class="min-w-0">
                                    <div class="fw-medium text-truncate" style="max-width: 280px">{{ p.name }}</div>
                                    <div class="small text-muted">{{ p.brand || '—' }} · {{ p.listings_count }} listing{{ p.listings_count === 1 ? '' : 's' }} <DemoBadge :show="p.is_demo" class="ms-1" /></div>
                                </div>
                            </div>
                        </td>
                        <td class="small">{{ p.category || '—' }}</td>
                        <td class="tabular">{{ money(p.lowest_price, p.currency) }}</td>
                        <td>
                            <Chip :tone="statusTone[p.monitoring_status]" :label="p.monitoring_status" />
                            <div class="small text-muted mt-1">{{ FREQUENCIES[p.monitoring_frequency] || p.monitoring_frequency }}<span v-if="p.consecutive_failures" class="text-increase"> · {{ p.consecutive_failures }} failures</span></div>
                        </td>
                        <td class="small text-muted">{{ relative(p.last_checked_at) }}</td>
                        <td class="small text-muted">{{ p.next_check_at ? relative(p.next_check_at) : 'Manual' }}</td>
                        <td class="tabular">{{ p.watchers_count }}</td>
                        <td class="text-end text-nowrap">
                            <button class="btn btn-sm btn-soft btn-icon me-1" :aria-label="`Run monitoring for ${p.name}`" title="Run monitoring now" @click="run(p)"><i class="bi bi-arrow-clockwise"></i></button>
                            <button class="btn btn-sm btn-soft btn-icon me-1" :aria-label="`Edit ${p.name}`" @click="edit(p)"><i class="bi bi-pencil"></i></button>
                            <button class="btn btn-sm btn-soft btn-icon text-increase" :aria-label="`Delete ${p.name}`" @click="destroy(p)"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else icon="bi-box-seam" title="No products found" />
        <Pagination :links="products.links" />
    </div>

    <Modal :show="!!editing" title="Edit product" @close="editing = null">
        <form id="product-form" @submit.prevent="save" class="d-flex flex-column gap-3">
            <div><label class="form-label" for="p-name">Name</label><input id="p-name" v-model="form.name" class="form-control" required maxlength="255" /><InputError :message="form.errors.name" /></div>
            <div>
                <label class="form-label" for="p-cat">Category</label>
                <select id="p-cat" v-model="form.category_id" class="form-select">
                    <option :value="null">Uncategorized</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.parent_id ? '— ' : '' }}{{ c.name }}</option>
                </select>
                <InputError :message="form.errors.category_id" />
            </div>
            <div>
                <label class="form-label" for="p-freq">Monitoring frequency</label>
                <select id="p-freq" v-model="form.monitoring_frequency" class="form-select">
                    <option v-for="fr in frequencies" :key="fr" :value="fr">{{ FREQUENCIES[fr] || fr }}</option>
                </select>
                <div class="small text-muted mt-1">Recomputed from watchers' preferences on the next monitoring run.</div>
            </div>
        </form>
        <template #footer>
            <button class="btn btn-soft" @click="editing = null">Cancel</button>
            <button class="btn btn-primary" form="product-form" :disabled="form.processing">Save</button>
        </template>
    </Modal>
</template>
