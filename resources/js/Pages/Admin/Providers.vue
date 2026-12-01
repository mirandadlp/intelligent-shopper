<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import { relative, titleCase } from '@/utils/format';

defineProps({ providers: Array, recentErrors: Array });
const editing = ref(null);
const form = useForm({ requests_per_minute: 30, daily_quota: null, cost_per_request: 0, priority: 100 });
const statusTone = { connected: 'saving', demo: 'warning', error: 'danger', not_configured: '', disabled: '' };

function toggle(p) { router.patch(route('admin.providers.update', p.id), { is_enabled: !p.is_enabled }, { preserveScroll: true }); }
function sync() { router.post(route('admin.providers.sync'), {}, { preserveScroll: true }); }
function edit(p) {
    editing.value = p;
    form.clearErrors();
    Object.assign(form, { requests_per_minute: p.requests_per_minute, daily_quota: p.daily_quota, cost_per_request: p.cost_per_request, priority: p.priority });
}
function save() {
    form.transform((d) => ({ ...d, daily_quota: d.daily_quota === '' ? null : d.daily_quota }))
        .patch(route('admin.providers.update', editing.value.id), { preserveScroll: true, onSuccess: () => (editing.value = null) });
}
</script>

<template>
    <Head title="Data providers · Admin" />
    <AdminNav />
    <PageHeader title="Data providers" subtitle="Connection status, quotas and costs for every external data source.">
        <button class="btn btn-soft" @click="sync"><i class="bi bi-arrow-repeat me-1"></i>Sync status</button>
    </PageHeader>

    <div class="iw-card mb-4 d-flex gap-3 align-items-start">
        <i class="bi bi-shield-lock fs-4 text-accent" aria-hidden="true"></i>
        <p class="mb-0 small text-muted">
            API credentials are read from environment variables only (<code>.env</code>) and are never stored in the database or shown here.
            A provider must be enabled in <code>.env</code> (e.g. <code>EBAY_ENABLED=true</code>) <em>and</em> here to be used. Automated access always respects
            retailer terms, robots.txt and rate limits — CAPTCHAs and access controls are never bypassed.
        </p>
    </div>

    <div class="row g-4 mb-4">
        <div v-for="p in providers" :key="p.id" class="col-md-6 col-xxl-4">
            <div class="iw-card h-100 d-flex flex-column" :class="{ 'iw-row-muted': !p.is_enabled }">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div class="min-w-0">
                        <div class="fw-semibold">{{ p.name }}</div>
                        <div class="small text-subtle"><code>{{ p.key }}</code> · priority {{ p.priority }}</div>
                    </div>
                    <Chip :tone="statusTone[p.status]" :label="titleCase(p.status)" />
                </div>
                <div class="d-flex flex-wrap gap-1 mb-3">
                    <Chip v-for="c in p.capabilities" :key="c" :label="titleCase(c)" />
                </div>
                <p v-if="p.status_message" class="small mb-2" :class="p.status === 'error' ? 'text-increase' : 'text-muted'">{{ p.status_message }}</p>
                <p v-if="!p.configured && p.hint" class="small text-warning-soft mb-2"><i class="bi bi-key me-1"></i>{{ p.hint }}</p>
                <p v-if="!p.env_enabled" class="small text-muted mb-2"><i class="bi bi-toggle-off me-1"></i>Disabled in environment configuration.</p>
                <dl class="row small mb-3 mt-auto">
                    <dt class="col-7 text-muted fw-normal">Requests today</dt><dd class="col-5 text-end mb-1 tabular">{{ p.usage_today }}<span v-if="p.daily_quota"> / {{ p.daily_quota }}</span></dd>
                    <dt class="col-7 text-muted fw-normal">Failures today</dt><dd class="col-5 text-end mb-1 tabular" :class="{ 'text-increase': p.failures_today }">{{ p.failures_today }}</dd>
                    <dt class="col-7 text-muted fw-normal">Rate limit</dt><dd class="col-5 text-end mb-1 tabular">{{ p.requests_per_minute }}/min</dd>
                    <dt class="col-7 text-muted fw-normal">Cost per request</dt><dd class="col-5 text-end mb-1 tabular">${{ p.cost_per_request.toFixed(4) }}</dd>
                    <dt class="col-7 text-muted fw-normal">Last success</dt><dd class="col-5 text-end mb-1">{{ relative(p.last_success_at) }}</dd>
                    <dt class="col-7 text-muted fw-normal">Last failure</dt><dd class="col-5 text-end mb-0">{{ relative(p.last_failure_at) }}</dd>
                </dl>
                <div class="d-flex gap-2 align-items-center">
                    <div class="form-check form-switch mb-0">
                        <input :id="`prov-${p.id}`" class="form-check-input" type="checkbox" :checked="p.is_enabled" @change="toggle(p)" />
                        <label class="form-check-label small" :for="`prov-${p.id}`">Enabled</label>
                    </div>
                    <button class="btn btn-sm btn-soft ms-auto" @click="edit(p)"><i class="bi bi-sliders me-1"></i>Limits</button>
                </div>
            </div>
        </div>
    </div>

    <div class="iw-card" v-if="recentErrors.length">
        <h2 class="iw-card-title mb-3">Recent provider errors</h2>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead><tr><th>When</th><th>Provider</th><th>Operation</th><th>Status</th><th>Error</th></tr></thead>
                <tbody>
                    <tr v-for="e in recentErrors" :key="e.id">
                        <td class="small text-muted text-nowrap">{{ relative(e.created_at) }}</td>
                        <td class="small"><code>{{ e.provider_key }}</code></td>
                        <td class="small">{{ e.operation }}</td>
                        <td class="small">{{ e.http_status || '—' }}</td>
                        <td class="small text-increase text-truncate" style="max-width: 420px" :title="e.error">{{ e.error }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal :show="!!editing" :title="editing ? `Limits · ${editing.name}` : ''" @close="editing = null">
        <form id="prov-form" class="row g-3" @submit.prevent="save">
            <div class="col-6"><label class="form-label" for="pv-rpm">Requests per minute</label><input id="pv-rpm" v-model="form.requests_per_minute" type="number" min="1" class="form-control" /><InputError :message="form.errors.requests_per_minute" /></div>
            <div class="col-6"><label class="form-label" for="pv-quota">Daily quota</label><input id="pv-quota" v-model="form.daily_quota" type="number" min="0" class="form-control" placeholder="Unlimited" /><InputError :message="form.errors.daily_quota" /></div>
            <div class="col-6"><label class="form-label" for="pv-cost">Cost per request (USD)</label><input id="pv-cost" v-model="form.cost_per_request" type="number" min="0" step="0.0001" class="form-control" /><InputError :message="form.errors.cost_per_request" /></div>
            <div class="col-6"><label class="form-label" for="pv-prio">Priority (lower first)</label><input id="pv-prio" v-model="form.priority" type="number" min="0" class="form-control" /><InputError :message="form.errors.priority" /></div>
        </form>
        <template #footer>
            <button class="btn btn-soft" @click="editing = null">Cancel</button>
            <button class="btn btn-primary" form="prov-form" :disabled="form.processing">Save</button>
        </template>
    </Modal>
</template>
