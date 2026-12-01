<script setup>
import { ref } from 'vue';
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

const props = defineProps({ offers: Object, providers: Array, retailers: Array, filters: Object, statuses: Array });
const providerFilter = ref(props.filters.provider_id || '');
const show = ref(false);
const editing = ref(null);
const blank = {
    cashback_provider_id: null, retailer_id: null, rate_type: 'percent', rate: null, max_cashback: null, currency: 'USD', requirements: '',
    exclusions: '', requires_membership: true, new_members_only: false, starts_at: '', expires_at: '', verification_status: 'unverified', source_url: '',
};
const form = useForm({ ...blank });
const providerForm = useForm({ name: '', type: 'portal', website: '', payout_terms: '' });
const integrationTone = { connected: 'saving', not_configured: '', error: 'danger', disabled: '' };

function filter() { router.get(route('admin.cashback.index'), providerFilter.value ? { provider_id: providerFilter.value } : {}, { preserveState: true, replace: true }); }
function create() { editing.value = null; form.defaults({ ...blank }); form.reset(); form.clearErrors(); show.value = true; }
function edit(o) { editing.value = o; form.clearErrors(); for (const k of Object.keys(blank)) form[k] = o[k] ?? blank[k]; show.value = true; }
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (show.value = false) };
    form.transform((d) => ({ ...d, starts_at: d.starts_at || null, expires_at: d.expires_at || null }));
    editing.value ? form.patch(route('admin.cashback.update', editing.value.id), opts) : form.post(route('admin.cashback.store'), opts);
}
function destroy(o) { if (confirm(`Delete ${o.provider} cashback for ${o.retailer}?`)) router.delete(route('admin.cashback.destroy', o.id), { preserveScroll: true }); }
function addProvider() { providerForm.post(route('admin.cashback-providers.store'), { preserveScroll: true, onSuccess: () => providerForm.reset() }); }
</script>

<template>
    <Head title="Cashback · Admin" />
    <AdminNav />
    <PageHeader title="Cashback" subtitle="Cashback portals and loyalty programmes rarely offer public APIs. Offers are managed here until an authorized feed is connected.">
        <button class="btn btn-primary" @click="create"><i class="bi bi-plus-lg me-1"></i>New cashback offer</button>
    </PageHeader>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="iw-card">
                <div class="d-flex gap-2 mb-3">
                    <select v-model="providerFilter" class="form-select rounded-pill" style="max-width: 280px" aria-label="Filter by provider" @change="filter">
                        <option value="">All providers</option><option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </div>
                <div v-if="offers.data.length" class="table-responsive">
                    <table class="table table-hover">
                        <thead><tr><th>Provider</th><th>Retailer</th><th>Rate</th><th>Terms</th><th>Expires</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <tr v-for="o in offers.data" :key="o.id">
                                <td class="fw-medium">{{ o.provider }}</td>
                                <td class="small">{{ o.retailer }}</td>
                                <td>
                                    <span class="fw-semibold text-saving">{{ o.rate_label }}</span>
                                    <div v-if="o.previous_rate !== null" class="small text-muted">was {{ o.rate_type === 'percent' ? `${o.previous_rate}%` : money(o.previous_rate, o.currency) }}</div>
                                    <div v-if="o.max_cashback" class="small text-muted">max {{ money(o.max_cashback, o.currency) }}</div>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        <Chip v-if="o.requires_membership" label="Account required" />
                                        <Chip v-if="o.new_members_only" label="New members" />
                                    </div>
                                    <div v-if="o.exclusions" class="small text-muted mt-1 text-truncate" style="max-width: 200px" :title="o.exclusions">{{ o.exclusions }}</div>
                                </td>
                                <td class="small text-muted">{{ o.expires_at ? date(o.expires_at) : '—' }}</td>
                                <td><StatusChip kind="verification" :value="o.verification_status" /> <DemoBadge :show="o.is_demo" /></td>
                                <td class="text-end text-nowrap">
                                    <button class="btn btn-sm btn-soft btn-icon me-1" :aria-label="`Edit ${o.provider} ${o.retailer}`" @click="edit(o)"><i class="bi bi-pencil"></i></button>
                                    <button class="btn btn-sm btn-soft btn-icon text-increase" :aria-label="`Delete ${o.provider} ${o.retailer}`" @click="destroy(o)"><i class="bi bi-trash"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else icon="bi-cash-coin" title="No cashback offers" />
                <Pagination :links="offers.links" />
            </div>
        </div>
        <div class="col-xl-4">
            <div class="iw-card mb-4">
                <h2 class="iw-card-title mb-3">Providers</h2>
                <ul class="list-unstyled mb-0 d-flex flex-column gap-3">
                    <li v-for="p in providers" :key="p.id" class="d-flex justify-content-between align-items-start gap-2">
                        <div class="min-w-0">
                            <div class="fw-medium">{{ p.name }} <span class="small text-muted">· {{ p.type }}</span></div>
                            <div class="small text-muted">{{ p.offers_count }} offer(s)<span v-if="p.website"> · <a :href="p.website" target="_blank" rel="noopener noreferrer">website</a></span></div>
                        </div>
                        <Chip :tone="integrationTone[p.integration_status]" :label="p.integration_status.replace('_', ' ')" />
                    </li>
                </ul>
            </div>
            <div class="iw-card">
                <h2 class="h6 mb-3">Add provider</h2>
                <form class="d-flex flex-column gap-2" @submit.prevent="addProvider">
                    <input v-model="providerForm.name" class="form-control" placeholder="Name" aria-label="Provider name" required />
                    <InputError :message="providerForm.errors.name" />
                    <select v-model="providerForm.type" class="form-select" aria-label="Provider type"><option value="portal">Cashback portal</option><option value="loyalty">Loyalty programme</option><option value="card">Card rewards</option></select>
                    <input v-model="providerForm.website" type="url" class="form-control" placeholder="https://" aria-label="Website" />
                    <InputError :message="providerForm.errors.website" />
                    <input v-model="providerForm.payout_terms" class="form-control" placeholder="Payout terms" aria-label="Payout terms" />
                    <button class="btn btn-soft" :disabled="providerForm.processing">Add provider</button>
                </form>
            </div>
        </div>
    </div>

    <Modal :show="show" :title="editing ? 'Edit cashback offer' : 'New cashback offer'" size="lg" @close="show = false">
        <form id="cb-form" class="row g-3" @submit.prevent="save">
            <div class="col-md-6">
                <label class="form-label" for="cb-prov">Provider</label>
                <select id="cb-prov" v-model="form.cashback_provider_id" class="form-select" required><option :value="null" disabled>Choose…</option><option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                <InputError :message="form.errors.cashback_provider_id" />
            </div>
            <div class="col-md-6">
                <label class="form-label" for="cb-ret">Retailer</label>
                <select id="cb-ret" v-model="form.retailer_id" class="form-select" required><option :value="null" disabled>Choose…</option><option v-for="r in retailers" :key="r.id" :value="r.id">{{ r.name }}</option></select>
                <InputError :message="form.errors.retailer_id" />
            </div>
            <div class="col-md-3">
                <label class="form-label" for="cb-type">Rate type</label>
                <select id="cb-type" v-model="form.rate_type" class="form-select"><option value="percent">Percent</option><option value="fixed">Fixed</option></select>
            </div>
            <div class="col-md-3"><label class="form-label" for="cb-rate">Rate</label><input id="cb-rate" v-model="form.rate" type="number" step="0.01" min="0" class="form-control" required /><InputError :message="form.errors.rate" /></div>
            <div class="col-md-3"><label class="form-label" for="cb-max">Max cashback</label><input id="cb-max" v-model="form.max_cashback" type="number" step="0.01" min="0" class="form-control" /></div>
            <div class="col-md-3"><label class="form-label" for="cb-cur">Currency</label><input id="cb-cur" v-model="form.currency" maxlength="3" class="form-control text-uppercase" /><InputError :message="form.errors.currency" /></div>
            <div class="col-md-6"><label class="form-label" for="cb-req">Requirements</label><textarea id="cb-req" v-model="form.requirements" rows="2" class="form-control"></textarea></div>
            <div class="col-md-6"><label class="form-label" for="cb-exc">Exclusions</label><textarea id="cb-exc" v-model="form.exclusions" rows="2" class="form-control"></textarea></div>
            <div class="col-md-6"><label class="form-label" for="cb-start">Starts</label><input id="cb-start" v-model="form.starts_at" type="datetime-local" class="form-control" /></div>
            <div class="col-md-6"><label class="form-label" for="cb-exp">Expires</label><input id="cb-exp" v-model="form.expires_at" type="datetime-local" class="form-control" /><InputError :message="form.errors.expires_at" /></div>
            <div class="col-md-6">
                <label class="form-label" for="cb-status">Verification status</label>
                <select id="cb-status" v-model="form.verification_status" class="form-select"><option v-for="s in statuses" :key="s" :value="s">{{ s }}</option></select>
            </div>
            <div class="col-md-6"><label class="form-label" for="cb-src">Source URL</label><input id="cb-src" v-model="form.source_url" type="url" class="form-control" placeholder="https://" /><InputError :message="form.errors.source_url" /></div>
            <div class="col-12 d-flex gap-3">
                <div class="form-check form-switch"><input id="cb-mem" v-model="form.requires_membership" class="form-check-input" type="checkbox" /><label class="form-check-label small" for="cb-mem">Requires provider account</label></div>
                <div class="form-check form-switch"><input id="cb-new" v-model="form.new_members_only" class="form-check-input" type="checkbox" /><label class="form-check-label small" for="cb-new">New members only</label></div>
            </div>
        </form>
        <template #footer>
            <button class="btn btn-soft" @click="show = false">Cancel</button>
            <button class="btn btn-primary" form="cb-form" :disabled="form.processing">Save</button>
        </template>
    </Modal>
</template>
