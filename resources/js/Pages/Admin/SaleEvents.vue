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
import { date, titleCase } from '@/utils/format';

const props = defineProps({ events: Object, filters: Object, types: Array, retailers: Array, categories: Array });
const f = reactive({ type: props.filters.type || '', past: props.filters.past || '' });
const show = ref(false);
const editing = ref(null);
const blank = { name: '', type: 'seasonal', is_confirmed: false, retailer_id: null, category_id: null, starts_on: '', ends_on: '', discount_summary: '', description: '', source_url: '' };
const form = useForm({ ...blank });

function search() { router.get(route('admin.sale-events.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true }); }
function create() { editing.value = null; form.defaults({ ...blank }); form.reset(); form.clearErrors(); show.value = true; }
function edit(e) { editing.value = e; form.clearErrors(); for (const k of Object.keys(blank)) form[k] = e[k] ?? blank[k]; show.value = true; }
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (show.value = false) };
    form.transform((d) => ({ ...d, ends_on: d.ends_on || null }));
    editing.value ? form.patch(route('admin.sale-events.update', editing.value.id), opts) : form.post(route('admin.sale-events.store'), opts);
}
function destroy(e) { if (confirm(`Delete “${e.name}”?`)) router.delete(route('admin.sale-events.destroy', e.id), { preserveScroll: true }); }
</script>

<template>
    <Head title="Sale events · Admin" />
    <AdminNav />
    <PageHeader title="Sale events" subtitle="Mark an event as confirmed only when the retailer has announced it. Seasonal events are general expectations.">
        <button class="btn btn-primary" @click="create"><i class="bi bi-plus-lg me-1"></i>New event</button>
    </PageHeader>

    <div class="iw-card">
        <div class="d-flex flex-wrap gap-2 mb-3">
            <select v-model="f.type" class="form-select rounded-pill" style="max-width: 240px" aria-label="Event type" @change="search">
                <option value="">All types</option><option v-for="t in types" :key="t" :value="t">{{ titleCase(t) }}</option>
            </select>
            <div class="form-check form-switch align-self-center ms-2">
                <input id="se-past" v-model="f.past" class="form-check-input" type="checkbox" true-value="1" false-value="" @change="search" />
                <label class="form-check-label small" for="se-past">Include past events</label>
            </div>
        </div>
        <div v-if="events.data.length" class="table-responsive">
            <table class="table table-hover">
                <thead><tr><th>Event</th><th>Type</th><th>Dates</th><th>Retailer / category</th><th>Offer</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    <tr v-for="e in events.data" :key="e.id">
                        <td class="fw-medium">{{ e.name }} <DemoBadge :show="e.is_demo" class="ms-1" /></td>
                        <td>
                            <Chip :tone="e.is_confirmed ? 'accent' : ''" :icon="e.is_confirmed ? 'bi-patch-check' : 'bi-calendar'" :label="e.is_confirmed ? 'Confirmed' : 'General'" />
                            <div class="small text-muted mt-1">{{ titleCase(e.type) }}</div>
                        </td>
                        <td class="small text-nowrap">{{ date(e.starts_on) }}<span v-if="e.ends_on && e.ends_on !== e.starts_on"> – {{ date(e.ends_on) }}</span></td>
                        <td class="small">{{ e.retailer || '—' }}<div class="text-muted">{{ e.category }}</div></td>
                        <td class="small text-muted text-truncate" style="max-width: 220px">{{ e.discount_summary || '—' }}</td>
                        <td class="text-end text-nowrap">
                            <button class="btn btn-sm btn-soft btn-icon me-1" :aria-label="`Edit ${e.name}`" @click="edit(e)"><i class="bi bi-pencil"></i></button>
                            <button class="btn btn-sm btn-soft btn-icon text-increase" :aria-label="`Delete ${e.name}`" @click="destroy(e)"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else icon="bi-calendar3" title="No sale events" />
        <Pagination :links="events.links" />
    </div>

    <Modal :show="show" :title="editing ? 'Edit sale event' : 'New sale event'" size="lg" @close="show = false">
        <form id="se-form" class="row g-3" @submit.prevent="save">
            <div class="col-md-8"><label class="form-label" for="se-name">Name</label><input id="se-name" v-model="form.name" class="form-control" required maxlength="160" /><InputError :message="form.errors.name" /></div>
            <div class="col-md-4">
                <label class="form-label" for="se-type">Type</label>
                <select id="se-type" v-model="form.type" class="form-select"><option v-for="t in types" :key="t" :value="t">{{ titleCase(t) }}</option></select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="se-ret">Retailer</label>
                <select id="se-ret" v-model="form.retailer_id" class="form-select"><option :value="null">— None —</option><option v-for="r in retailers" :key="r.id" :value="r.id">{{ r.name }}</option></select>
                <InputError :message="form.errors.retailer_id" />
            </div>
            <div class="col-md-6">
                <label class="form-label" for="se-cat">Category</label>
                <select id="se-cat" v-model="form.category_id" class="form-select"><option :value="null">— All —</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
            </div>
            <div class="col-md-6"><label class="form-label" for="se-start">Starts on</label><input id="se-start" v-model="form.starts_on" type="date" class="form-control" required /><InputError :message="form.errors.starts_on" /></div>
            <div class="col-md-6"><label class="form-label" for="se-end">Ends on</label><input id="se-end" v-model="form.ends_on" type="date" class="form-control" /><InputError :message="form.errors.ends_on" /></div>
            <div class="col-12"><label class="form-label" for="se-sum">Discount summary</label><input id="se-sum" v-model="form.discount_summary" class="form-control" placeholder="e.g. Up to 30% off outerwear" /></div>
            <div class="col-12"><label class="form-label" for="se-desc">Description</label><textarea id="se-desc" v-model="form.description" rows="2" class="form-control"></textarea></div>
            <div class="col-md-8"><label class="form-label" for="se-src">Source URL</label><input id="se-src" v-model="form.source_url" type="url" class="form-control" placeholder="https://" /><InputError :message="form.errors.source_url" /></div>
            <div class="col-md-4 d-flex align-items-end">
                <div class="form-check form-switch mb-2"><input id="se-conf" v-model="form.is_confirmed" class="form-check-input" type="checkbox" /><label class="form-check-label small" for="se-conf">Confirmed by retailer</label></div>
            </div>
        </form>
        <template #footer>
            <button class="btn btn-soft" @click="show = false">Cancel</button>
            <button class="btn btn-primary" form="se-form" :disabled="form.processing">Save</button>
        </template>
    </Modal>
</template>
