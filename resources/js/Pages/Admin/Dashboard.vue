<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import Chip from '@/Components/Chip.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { relative } from '@/utils/format';

const props = defineProps({
    health: Object, counts: Object, monitoring: Object, providerUsage: Array, dailyRequests: Array, failingProducts: Array,
});

const statusTone = { succeeded: 'saving', partial: 'warning', failed: 'danger', skipped: '', queued: 'info', running: 'info' };
const monitoringTotal = computed(() => Object.values(props.monitoring || {}).reduce((a, b) => a + Number(b), 0));
const totalCostMonth = computed(() => props.providerUsage.reduce((a, p) => a + p.month_cost, 0));
const n = (v) => new Intl.NumberFormat().format(v ?? 0);
const usd = (v) => new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD', maximumFractionDigits: 4 }).format(v ?? 0);
// Daily request totals across providers (bar chart; counts, not currency)
const dailyTotals = computed(() => {
    const map = new Map();
    for (const series of props.dailyRequests) for (const pt of series.points) map.set(pt.x, (map.get(pt.x) || 0) + pt.y);
    const days = [];
    for (let i = 29; i >= 0; i--) {
        const d = new Date(); d.setDate(d.getDate() - i);
        const key = d.toISOString().slice(0, 10);
        days.push({ date: key, total: map.get(key) || 0 });
    }
    return days;
});
const maxDaily = computed(() => Math.max(1, ...dailyTotals.value.map((d) => d.total)));
const scheduledStale = computed(() => !props.health.last_scheduled_run || (Date.now() - new Date(props.health.last_scheduled_run).getTime()) > 2 * 3600 * 1000);
</script>

<template>
    <Head title="Administration" />
    <AdminNav />
    <PageHeader title="Administration" subtitle="Application health, monitoring and data-provider usage at a glance." />

    <div class="row g-4 mb-4">
        <div class="col-6 col-xl-3"><StatCard label="Users" :value="n(counts.users)" icon="bi-people" /></div>
        <div class="col-6 col-xl-3"><StatCard label="Products monitored" :value="n(counts.products)" :hint="`${n(counts.active_items)} active wishlist items`" icon="bi-box-seam" /></div>
        <div class="col-6 col-xl-3"><StatCard label="Current offers" :value="n(counts.offers)" :hint="`${n(counts.retailers)} retailers`" icon="bi-tags" /></div>
        <div class="col-6 col-xl-3"><StatCard label="Price observations" :value="n(counts.observations)" icon="bi-graph-up" accent /></div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="iw-card h-100">
                <h2 class="iw-card-title mb-3">Application health</h2>
                <ul class="list-unstyled mb-0 d-flex flex-column gap-3">
                    <li class="d-flex justify-content-between"><span class="text-muted">Database</span>
                        <Chip :tone="health.database ? 'saving' : 'danger'" :icon="health.database ? 'bi-check-circle' : 'bi-x-circle'" :label="health.database ? 'Connected' : 'Unavailable'" /></li>
                    <li class="d-flex justify-content-between"><span class="text-muted">Queue backlog <small class="text-subtle">({{ health.queue_driver }})</small></span>
                        <Chip :tone="health.queue_backlog > 500 ? 'warning' : ''" :label="`${n(health.queue_backlog)} jobs`" /></li>
                    <li class="d-flex justify-content-between"><span class="text-muted">Failed queue jobs</span>
                        <Link :href="route('admin.monitoring.index')"><Chip :tone="health.failed_jobs ? 'danger' : 'saving'" :label="n(health.failed_jobs)" /></Link></li>
                    <li class="d-flex justify-content-between"><span class="text-muted">Last scheduled monitoring</span>
                        <Chip :tone="scheduledStale ? 'warning' : 'saving'" icon="bi-clock" :label="relative(health.last_scheduled_run)" /></li>
                    <li class="d-flex justify-content-between"><span class="text-muted">Cache driver</span><span>{{ health.cache_driver }}</span></li>
                    <li class="d-flex justify-content-between"><span class="text-muted">Demo data provider</span>
                        <Chip :tone="health.demo_mode ? 'warning' : ''" :label="health.demo_mode ? 'Enabled' : 'Disabled'" /></li>
                    <li class="d-flex justify-content-between"><span class="text-muted">Runtime</span><span class="small">PHP {{ health.php }} · Laravel {{ health.laravel }}</span></li>
                </ul>
                <p v-if="scheduledStale" class="small text-warning-soft mt-3 mb-0"><i class="bi bi-exclamation-triangle me-1"></i>No scheduled run in the last 2 hours — check that <code>php artisan schedule:work</code> (or cron) and a queue worker are running.</p>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="iw-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="iw-card-title">Needs attention</h2>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-4">
                        <Link :href="route('admin.reports.index')" class="d-block iw-surface-2 p-3 text-decoration-none" style="color: var(--iw-text)">
                            <div class="small text-muted">Open reports</div><div class="fs-3 fw-bold">{{ n(counts.open_reports) }}</div>
                        </Link>
                    </div>
                    <div class="col-4">
                        <Link :href="route('admin.matching.index')" class="d-block iw-surface-2 p-3 text-decoration-none" style="color: var(--iw-text)">
                            <div class="small text-muted">Match reviews</div><div class="fs-3 fw-bold">{{ n(counts.needs_review) }}</div>
                        </Link>
                    </div>
                    <div class="col-4">
                        <Link :href="route('admin.monitoring.index')" class="d-block iw-surface-2 p-3 text-decoration-none" style="color: var(--iw-text)">
                            <div class="small text-muted">Failing products</div><div class="fs-3 fw-bold" :class="{ 'text-increase': counts.failing_products }">{{ n(counts.failing_products) }}</div>
                        </Link>
                    </div>
                </div>
                <div class="small-caps mb-2">Monitoring runs · last 24 hours ({{ n(monitoringTotal) }})</div>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <Chip v-for="(total, status) in monitoring" :key="status" :tone="statusTone[status]" :label="`${status} · ${total}`" />
                    <span v-if="!monitoringTotal" class="small text-muted">No monitoring runs in the last 24 hours.</span>
                </div>
                <table v-if="failingProducts.length" class="table table-sm">
                    <thead><tr><th>Product</th><th>Failures</th><th>Last checked</th></tr></thead>
                    <tbody>
                        <tr v-for="p in failingProducts" :key="p.id">
                            <td class="text-truncate" style="max-width: 260px">{{ p.name }}</td>
                            <td class="text-increase">{{ p.consecutive_failures }}</td>
                            <td class="text-muted small">{{ relative(p.last_checked_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="iw-card">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
                <h2 class="iw-card-title">API usage & estimated cost</h2>
                <p class="text-muted small mb-0">Requests logged by the provider registry over the last 30 days. Estimated cost uses each provider's configured cost per request.</p>
            </div>
            <div class="text-end"><div class="small text-muted">30-day estimated cost</div><div class="fs-4 fw-bold tabular">{{ usd(totalCostMonth) }}</div></div>
        </div>
        <div v-if="dailyRequests.length" class="mb-4">
            <div class="d-flex align-items-end gap-1" style="height: 160px" role="img" :aria-label="`Daily provider requests, last 30 days, peak ${maxDaily}`">
                <div v-for="d in dailyTotals" :key="d.date" class="flex-grow-1 rounded-top"
                    :style="{ height: `${Math.max(2, (d.total / maxDaily) * 100)}%`, background: d.total ? 'var(--iw-accent-2)' : 'var(--iw-surface-2)' }"
                    :title="`${d.date}: ${d.total} requests`"></div>
            </div>
            <div class="d-flex justify-content-between small text-subtle mt-1"><span>30 days ago</span><span>Peak {{ n(maxDaily) }}/day</span><span>Today</span></div>
        </div>
        <EmptyState v-else icon="bi-plug" title="No provider requests yet" text="Requests appear here once products are looked up or monitored." />
        <div class="table-responsive" v-if="providerUsage.length">
            <table class="table">
                <thead><tr><th>Provider</th><th class="text-end">Today</th><th class="text-end">Failures today</th><th class="text-end">Cost today</th><th class="text-end">30 days</th><th class="text-end">Failures</th><th class="text-end">Cost</th></tr></thead>
                <tbody>
                    <tr v-for="p in providerUsage" :key="p.provider">
                        <td class="fw-medium">{{ p.provider }}</td>
                        <td class="text-end tabular">{{ n(p.today_requests) }}</td>
                        <td class="text-end tabular" :class="{ 'text-increase': p.today_failures }">{{ n(p.today_failures) }}</td>
                        <td class="text-end tabular">{{ usd(p.today_cost) }}</td>
                        <td class="text-end tabular">{{ n(p.month_requests) }}</td>
                        <td class="text-end tabular" :class="{ 'text-increase': p.month_failures }">{{ n(p.month_failures) }}</td>
                        <td class="text-end tabular">{{ usd(p.month_cost) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
