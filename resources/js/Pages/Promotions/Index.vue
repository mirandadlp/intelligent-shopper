<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import StatusChip from '@/Components/StatusChip.vue';
import Chip from '@/Components/Chip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import CopyButton from '@/Components/CopyButton.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import Modal from '@/Components/Modal.vue';
import { date, daysUntil, money, relative, titleCase } from '@/utils/format';

const props = defineProps({ codes: Object, filters: Object });
const q = ref(props.filters.q || '');
const reporting = ref(null);
const reportForm = useForm({ reason: 'invalid', comment: '' });
const go = (params) => router.get(route('promotions.index'), { ...props.filters, ...params, page: null }, { preserveState: true, preserveScroll: true });
function submitReport() {
    reportForm.post(route('promotions.report', reporting.value.id), { preserveScroll: true, onSuccess: () => { reporting.value = null; reportForm.reset(); } });
}
</script>

<template>
    <Head title="Promotional Codes" />
    <PageHeader title="Promotional Codes" subtitle="Codes for retailers that sell products on your wishlist, checked against each item's eligibility rules." />

    <div class="iw-card p-3 mb-4 d-flex flex-wrap gap-2 align-items-center">
        <ul class="nav nav-pills gap-1">
            <li class="nav-item"><button class="nav-link" :class="{ active: filters.scope !== 'all' }" @click="go({ scope: 'wishlist' })">My retailers</button></li>
            <li class="nav-item"><button class="nav-link" :class="{ active: filters.scope === 'all' }" @click="go({ scope: 'all' })">All codes</button></li>
        </ul>
        <form class="flex-grow-1" @submit.prevent="go({ q: q || null })"><input v-model="q" class="form-control rounded-pill" placeholder="Search code, retailer or description" aria-label="Search codes" /></form>
        <button class="btn btn-sm" :class="filters.expiring === 'week' ? 'btn-primary' : 'btn-soft'" @click="go({ expiring: filters.expiring === 'week' ? null : 'week' })">Expiring this week</button>
        <div class="form-check form-switch mb-0 small"><input id="exp" class="form-check-input" type="checkbox" :checked="!!filters.include_expired" @change="go({ include_expired: $event.target.checked ? 1 : null })" /><label class="form-check-label" for="exp">Include expired</label></div>
    </div>

    <div v-if="codes.data.length" class="row g-3">
        <div v-for="c in codes.data" :key="c.id" class="col-lg-6">
            <article class="iw-card h-100">
                <div class="d-flex justify-content-between gap-3 mb-2">
                    <div>
                        <div class="small text-muted">{{ c.retailer?.name }}</div>
                        <h2 class="h5 mb-1">{{ c.title || c.description }}</h2>
                        <div class="d-flex flex-wrap gap-1">
                            <StatusChip kind="verification" :value="c.verification_status" />
                            <Chip v-if="c.expires_at" :tone="daysUntil(c.expires_at) <= 2 ? 'warning' : ''" icon="bi-hourglass-split" :label="`Expires ${relative(c.expires_at)}`" />
                            <Chip v-if="c.stackable" icon="bi-layers" label="Stackable" />
                            <Chip v-if="c.first_time_customer_only" label="First order only" />
                            <Chip v-if="c.requires_membership" label="Members only" />
                            <DemoBadge :show="c.is_demo" />
                        </div>
                    </div>
                    <div class="text-end"><span class="iw-code d-inline-block mb-2">{{ c.code }}</span><div><CopyButton :text="c.code" /></div></div>
                </div>
                <dl class="row small mb-2 g-1">
                    <dt class="col-5 text-muted fw-normal">Discount</dt><dd class="col-7 mb-0">{{ c.description }}<span v-if="c.max_discount"> (max {{ money(c.max_discount, c.currency) }})</span></dd>
                    <dt class="col-5 text-muted fw-normal">Eligible products</dt><dd class="col-7 mb-0">{{ titleCase(c.scope) }}</dd>
                    <dt class="col-5 text-muted fw-normal">Minimum purchase</dt><dd class="col-7 mb-0">{{ c.min_purchase ? money(c.min_purchase, c.currency) : 'None' }}</dd>
                    <dt class="col-5 text-muted fw-normal">Valid in</dt><dd class="col-7 mb-0">{{ c.countries?.length ? c.countries.join(', ') : 'Retailer default' }}</dd>
                    <dt class="col-5 text-muted fw-normal">Dates</dt><dd class="col-7 mb-0">{{ c.starts_at ? date(c.starts_at) : '—' }} → {{ c.expires_at ? date(c.expires_at) : 'no expiry listed' }}</dd>
                    <dt v-if="c.restrictions" class="col-5 text-muted fw-normal">Restrictions</dt><dd v-if="c.restrictions" class="col-7 mb-0">{{ c.restrictions }}</dd>
                    <dt class="col-5 text-muted fw-normal">Last checked</dt><dd class="col-7 mb-0">{{ relative(c.last_checked_at) }}<a v-if="c.source_url" :href="c.source_url" target="_blank" rel="noopener noreferrer nofollow" class="ms-2">Source</a></dd>
                </dl>
                <div v-if="c.applies_to?.length" class="iw-surface-2 p-3 small mb-2">
                    <div class="small-caps mb-1">On your wishlist</div>
                    <div v-for="a in c.applies_to" :key="a.item_id" class="d-flex justify-content-between gap-2">
                        <span class="text-truncate">{{ a.product }}</span>
                        <span v-if="a.eligible" class="text-saving text-nowrap">saves {{ money(a.amount, c.currency) }}</span>
                        <span v-else class="text-muted text-nowrap" :title="a.reasons.join(' ')">not eligible <i class="bi bi-info-circle"></i></span>
                    </div>
                </div>
                <button class="btn btn-link btn-sm p-0 text-muted" @click="reporting = c"><i class="bi bi-flag me-1"></i>Report invalid or expired</button>
            </article>
        </div>
    </div>
    <div v-else class="iw-card"><EmptyState icon="bi-ticket-perforated" title="No codes found" text="Codes appear when an authorized feed or an administrator adds them for your retailers." /></div>
    <Pagination :links="codes.links" />

    <Modal :show="!!reporting" :title="`Report ${reporting?.code}`" @close="reporting = null">
        <select v-model="reportForm.reason" class="form-select mb-2" aria-label="Reason">
            <option value="invalid">Code doesn't work</option><option value="expired">Code has expired</option><option value="other">Other</option>
        </select>
        <textarea v-model="reportForm.comment" class="form-control" rows="2" maxlength="1000" placeholder="Optional details" aria-label="Details"></textarea>
        <template #footer>
            <button class="btn btn-soft" @click="reporting = null">Cancel</button>
            <button class="btn btn-primary" :disabled="reportForm.processing" @click="submitReport">Report</button>
        </template>
    </Modal>
</template>
