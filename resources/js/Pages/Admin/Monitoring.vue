<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import Chip from '@/Components/Chip.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { dateTime, relative } from '@/utils/format';

const props = defineProps({ jobs: Object, failed: Array, filters: Object, summary: Object, errorProducts: Array });
const status = ref(props.filters.status || '');
const tone = { succeeded: 'saving', partial: 'warning', failed: 'danger', skipped: '', queued: 'info', running: 'info' };

function filter() { router.get(route('admin.monitoring.index'), status.value ? { status: status.value } : {}, { preserveState: true, replace: true }); }
function run(id) { router.post(route('admin.monitoring.run', id), {}, { preserveScroll: true }); }
function retry(f) { router.post(route('admin.monitoring.retry-failed', f.uuid), {}, { preserveScroll: true }); }
function forget(f) { if (confirm('Remove this failed job permanently?')) router.delete(route('admin.monitoring.forget-failed', f.uuid), { preserveScroll: true }); }
</script>

<template>
    <Head title="Monitoring · Admin" />
    <AdminNav />
    <PageHeader title="Monitoring" subtitle="Scheduled product checks, retries and queue failures." />

    <div class="row g-4 mb-4">
        <div class="col-6 col-xl-2"><StatCard label="Due now" :value="summary.due" /></div>
        <div class="col-6 col-xl-2"><StatCard label="Overdue > 1h" :value="summary.overdue" /></div>
        <div class="col-6 col-xl-2"><StatCard label="In error" :value="summary.in_error" /></div>
        <div class="col-6 col-xl-2"><StatCard label="Queued" :value="summary.queued" /></div>
        <div class="col-6 col-xl-2"><StatCard label="Running" :value="summary.running" /></div>
        <div class="col-6 col-xl-2"><StatCard label="Queue backlog" :value="summary.queue_backlog" /></div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-7">
            <div class="iw-card h-100">
                <h2 class="iw-card-title mb-3">Failed queue jobs</h2>
                <div v-if="failed.length" class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>Job</th><th>Failed</th><th>Exception</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <tr v-for="f in failed" :key="f.uuid">
                                <td class="small">{{ f.job }}<div class="text-subtle">{{ f.queue }}</div></td>
                                <td class="small text-muted text-nowrap">{{ relative(f.failed_at) }}</td>
                                <td class="small text-increase text-truncate" style="max-width: 280px" :title="f.exception">{{ f.exception }}</td>
                                <td class="text-end text-nowrap">
                                    <button class="btn btn-sm btn-soft me-1" @click="retry(f)">Retry</button>
                                    <button class="btn btn-sm btn-soft btn-icon text-increase" aria-label="Forget failed job" @click="forget(f)"><i class="bi bi-x-lg"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else icon="bi-check2-circle" title="No failed jobs" />
            </div>
        </div>
        <div class="col-xl-5">
            <div class="iw-card h-100">
                <h2 class="iw-card-title mb-3">Products in error</h2>
                <ul v-if="errorProducts.length" class="list-unstyled mb-0 d-flex flex-column gap-2">
                    <li v-for="p in errorProducts" :key="p.id" class="d-flex justify-content-between align-items-center gap-2">
                        <div class="min-w-0">
                            <div class="text-truncate fw-medium">{{ p.name }}</div>
                            <div class="small text-muted">{{ p.consecutive_failures }} consecutive failure(s) · next {{ relative(p.next_check_at) }}</div>
                        </div>
                        <button class="btn btn-sm btn-soft" @click="run(p.id)"><i class="bi bi-arrow-clockwise"></i> Run</button>
                    </li>
                </ul>
                <EmptyState v-else icon="bi-emoji-smile" title="All products healthy" />
            </div>
        </div>
    </div>

    <div class="iw-card">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="iw-card-title">Monitoring runs</h2>
            <select v-model="status" class="form-select rounded-pill" style="max-width: 220px" aria-label="Filter by status" @change="filter">
                <option value="">All statuses</option>
                <option v-for="s in ['queued', 'running', 'succeeded', 'partial', 'failed', 'skipped']" :key="s" :value="s">{{ s }}</option>
            </select>
        </div>
        <div v-if="jobs.data.length" class="table-responsive">
            <table class="table table-hover">
                <thead><tr><th>#</th><th>Product</th><th>Trigger</th><th>Status</th><th>Checked / updated</th><th>Observations</th><th>Alerts</th><th>Started</th><th>Duration</th></tr></thead>
                <tbody>
                    <tr v-for="j in jobs.data" :key="j.id">
                        <td class="small text-subtle">{{ j.id }}</td>
                        <td class="text-truncate" style="max-width: 240px">{{ j.product || '—' }}
                            <div v-if="j.error" class="small text-increase text-truncate" :title="j.error">{{ j.error }}</div>
                        </td>
                        <td class="small">{{ j.trigger }}</td>
                        <td><Chip :tone="tone[j.status]" :label="j.status" /><span v-if="j.attempts > 1" class="small text-muted ms-1">×{{ j.attempts }}</span></td>
                        <td class="tabular small">{{ j.offers_checked }} / {{ j.offers_updated }}</td>
                        <td class="tabular small">{{ j.observations_recorded }}</td>
                        <td class="tabular small">{{ j.notifications_created }}</td>
                        <td class="small text-muted text-nowrap">{{ dateTime(j.started_at || j.created_at) }}</td>
                        <td class="small text-muted">{{ j.duration_s !== null ? `${j.duration_s}s` : '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else icon="bi-activity" title="No monitoring runs" />
        <Pagination :links="jobs.links" />
    </div>
</template>
