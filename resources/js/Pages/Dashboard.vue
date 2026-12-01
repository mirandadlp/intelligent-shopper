<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import DonutChart from '@/Components/DonutChart.vue';
import LineChart from '@/Components/LineChart.vue';
import ProductImage from '@/Components/ProductImage.vue';
import Chip from '@/Components/Chip.vue';
import StatusChip from '@/Components/StatusChip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import CopyButton from '@/Components/CopyButton.vue';
import { date, daysUntil, money, pct, relative } from '@/utils/format';
import { palette } from '@/utils/chart';

const props = defineProps({
    stats: Object, atTarget: Array, priceDrops: Array, restocked: Array, recentOffers: Array,
    expiringCodes: Array, upcomingEvents: Array, byCollection: Array, trend: Array, recentNotifications: Array,
});
const cur = computed(() => props.stats.currency);
const colors = computed(() => (typeof window !== 'undefined' ? palette() : []));
const trendSeries = computed(() => [{ label: 'Total lowest price', points: props.trend.map((t) => ({ x: t.date, y: t.value })) }]);
const latestTrend = computed(() => props.trend.at(-1)?.value);
const thumbs = computed(() => [...props.atTarget, ...props.priceDrops].slice(0, 3));
</script>

<template>
    <Head title="Overview" />
    <PageHeader title="Dashboard Overview" subtitle="Here's your shopping intelligence for today.">
        <Link :href="route('wishlist.index')" class="btn btn-primary"><i class="bi bi-heart me-1"></i> My Wishlist <i class="bi bi-chevron-right ms-1"></i></Link>
    </PageHeader>

    <div v-if="stats.monitored === 0" class="iw-card mb-4">
        <EmptyState icon="bi-stars" title="Start monitoring your first product" text="Search for a product, paste a retailer URL or enter it manually. We'll track prices, codes and cashback for you.">
            <Link :href="route('wishlist.create')" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add Product</Link>
        </EmptyState>
    </div>

    <!-- Key figures -->
    <div class="row g-3 g-xl-4 mb-4">
        <div class="col-sm-6 col-xl-4">
            <StatCard label="Total Potential Savings" :value="money(stats.potential_savings, cur)" accent icon="bi-piggy-bank">
                vs. original or reference prices across {{ stats.monitored }} products
            </StatCard>
        </div>
        <div class="col-sm-6 col-xl-4">
            <StatCard label="Products Monitored" :value="stats.monitored" icon="bi-activity">
                {{ stats.on_sale }} currently on sale
            </StatCard>
        </div>
        <div class="col-sm-6 col-xl-4">
            <StatCard label="At or Below Target" :value="stats.at_target" icon="bi-bullseye">
                products have reached your target price
            </StatCard>
        </div>
    </div>

    <div class="row g-3 g-xl-4 mb-4">
        <!-- Wishlist overview donut (reference "Spending Overview") -->
        <div class="col-xl-8">
            <div class="iw-card h-100 p-4 p-xl-5">
                <h2 class="iw-card-title mb-4">Wishlist Overview</h2>
                <div v-if="byCollection.length" class="row align-items-center g-4">
                    <div class="col-md-6 d-flex justify-content-center">
                        <DonutChart :items="byCollection" :currency="cur" :size="260" />
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <span class="iw-icon-circle"><i class="bi bi-bag-heart"></i></span>
                            <div>
                                <div class="text-muted small">Best total checkout</div>
                                <div class="fs-3 fw-bold text-accent tabular">{{ money(stats.total_checkout, cur) }}</div>
                            </div>
                        </div>
                        <hr style="border-color: var(--iw-divider); opacity: 1" />
                        <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                            <li v-for="(c, i) in byCollection" :key="c.name" class="d-flex align-items-center gap-2 small">
                                <span class="iw-legend-dot" :style="{ background: colors[i % colors.length] }"></span>
                                <span>{{ c.name }}</span>
                                <span class="text-muted">({{ money(c.value, cur, { compact: true }) }} · {{ c.count }})</span>
                            </li>
                        </ul>
                        <div v-if="stats.cashback" class="small text-muted mt-3"><i class="bi bi-cash-coin me-1"></i>Plus up to {{ money(stats.cashback, cur) }} estimated cashback (not guaranteed).</div>
                    </div>
                </div>
                <EmptyState v-else icon="bi-pie-chart" title="No data yet" text="Totals appear once your products have verified prices." />
            </div>
        </div>

        <!-- Price trend + quick add (reference "Stocks" + avatar pill) -->
        <div class="col-xl-4 d-flex flex-column gap-3 gap-xl-4">
            <div class="iw-card flex-grow-1">
                <div class="text-muted small">Wishlist total · 30 days</div>
                <div class="fs-3 fw-bold tabular mb-2">{{ money(latestTrend, cur) }}</div>
                <LineChart v-if="trend.length > 1" :datasets="trendSeries" :currency="cur" :height="170" :fill="false" />
                <p v-else class="small text-muted mb-0">The trend appears after at least two days of recorded prices.</p>
                <p v-if="trend.length > 1" class="small text-subtle mt-2 mb-0">Sum of each product’s latest recorded lowest price, per day.</p>
            </div>
            <div class="iw-card d-flex align-items-center justify-content-between py-3" style="border-radius: 2rem">
                <div class="d-flex align-items-center">
                    <Link v-for="(t, i) in thumbs" :key="t.id" :href="route('wishlist.show', t.id)" class="iw-thumb rounded-circle border border-3" :style="{ marginLeft: i ? '-14px' : 0, borderColor: 'var(--iw-surface) !important', width: '56px', height: '56px' }" :title="t.product.name">
                        <ProductImage :src="t.product.image_url" :alt="t.product.name" />
                    </Link>
                    <span v-if="!thumbs.length" class="small text-muted ps-2">Add your next product</span>
                </div>
                <Link :href="route('wishlist.create')" class="btn btn-primary btn-fab" aria-label="Add product"><i class="bi bi-plus-lg"></i></Link>
            </div>
        </div>
    </div>

    <div class="row g-3 g-xl-4">
        <!-- Target reached -->
        <div class="col-lg-6">
            <div class="iw-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="iw-card-title">Target price reached</h2>
                    <Link :href="route('wishlist.index', { below_target: 1 })" class="small">View all</Link>
                </div>
                <div v-if="atTarget.length" class="d-flex flex-column gap-3">
                    <Link v-for="i in atTarget" :key="i.id" :href="route('wishlist.show', i.id)" class="d-flex align-items-center gap-3 text-decoration-none" style="color: inherit">
                        <div class="iw-thumb"><ProductImage :src="i.product.image_url" :alt="i.product.name" /></div>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-medium text-truncate">{{ i.product.name }}</div>
                            <div class="small text-muted">{{ i.best_retailer }} · target {{ money(i.target_price, i.currency) }}</div>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold text-saving tabular">{{ money(i.best_checkout_price, i.currency) }}</div>
                            <DemoBadge :show="i.product.is_demo" />
                        </div>
                    </Link>
                </div>
                <p v-else class="text-muted small mb-0">No products have reached your target price yet.</p>
            </div>
        </div>

        <!-- Significant price drops -->
        <div class="col-lg-6">
            <div class="iw-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="iw-card-title">Significant price drops</h2>
                    <Link :href="route('wishlist.index', { sort: 'price_drop' })" class="small">View all</Link>
                </div>
                <div v-if="priceDrops.length" class="d-flex flex-column gap-3">
                    <Link v-for="i in priceDrops" :key="i.id" :href="route('wishlist.show', i.id)" class="d-flex align-items-center gap-3 text-decoration-none" style="color: inherit">
                        <div class="iw-thumb"><ProductImage :src="i.product.image_url" :alt="i.product.name" /></div>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-medium text-truncate">{{ i.product.name }}</div>
                            <div class="small text-muted">changed {{ relative(i.product.last_price_change_at) }}</div>
                        </div>
                        <Chip tone="saving" icon="bi-arrow-down-right" :label="pct(i.product.last_price_change_pct, 1)" />
                    </Link>
                </div>
                <p v-else class="text-muted small mb-0">No drops of {{ 10 }}% or more in the last 7 days.</p>
            </div>
        </div>

        <!-- Recently discovered offers -->
        <div class="col-lg-6 col-xxl-4">
            <div class="iw-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="iw-card-title">Recently discovered offers</h2>
                    <Link :href="route('offers.index', { sort: 'discovered' })" class="small">Best offers</Link>
                </div>
                <ul v-if="recentOffers.length" class="list-unstyled mb-0 d-flex flex-column gap-3">
                    <li v-for="o in recentOffers" :key="o.id" class="d-flex justify-content-between gap-2">
                        <div class="min-w-0">
                            <div class="small fw-medium text-truncate">{{ o.product?.name }}</div>
                            <div class="small text-muted">{{ o.retailer?.name }} · {{ relative(o.discovered_at) }}</div>
                        </div>
                        <div class="text-end small">
                            <div class="fw-semibold tabular">{{ money(o.price, o.currency) }}</div>
                            <StatusChip kind="verification" :value="o.verification_status" />
                        </div>
                    </li>
                </ul>
                <p v-else class="text-muted small mb-0">No offers yet.</p>
            </div>
        </div>

        <!-- Expiring codes -->
        <div class="col-lg-6 col-xxl-4">
            <div class="iw-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="iw-card-title">Expiring codes</h2>
                    <Link :href="route('promotions.index', { expiring: 'week' })" class="small">All codes</Link>
                </div>
                <ul v-if="expiringCodes.length" class="list-unstyled mb-0 d-flex flex-column gap-3">
                    <li v-for="c in expiringCodes" :key="c.id" class="d-flex align-items-center justify-content-between gap-2">
                        <div class="min-w-0">
                            <span class="iw-code small">{{ c.code }}</span>
                            <div class="small text-muted mt-1">{{ c.description }} · {{ c.retailer?.name }}</div>
                        </div>
                        <div class="text-end">
                            <Chip :tone="daysUntil(c.expires_at) <= 2 ? 'warning' : ''" icon="bi-hourglass-split" :label="relative(c.expires_at)" />
                            <div class="mt-1"><CopyButton :text="c.code" /></div>
                        </div>
                    </li>
                </ul>
                <p v-else class="text-muted small mb-0">No codes for your retailers expire this week.</p>
            </div>
        </div>

        <!-- Upcoming sales -->
        <div class="col-lg-6 col-xxl-4">
            <div class="iw-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="iw-card-title">Upcoming sale events</h2>
                    <Link :href="route('calendar.index')" class="small">Calendar</Link>
                </div>
                <ul v-if="upcomingEvents.length" class="list-unstyled mb-0 d-flex flex-column gap-3">
                    <li v-for="e in upcomingEvents" :key="e.id" class="d-flex gap-3 align-items-center">
                        <div class="iw-surface-2 text-center px-2 py-1" style="min-width: 54px">
                            <div class="small-caps" style="font-size: .62rem">{{ date(e.starts_on, { month: 'short' }) }}</div>
                            <div class="fw-bold">{{ date(e.starts_on, { day: 'numeric' }) }}</div>
                        </div>
                        <div class="min-w-0">
                            <div class="small fw-medium">{{ e.name }}</div>
                            <div class="small text-muted">
                                <Chip v-if="e.is_confirmed" tone="saving" icon="bi-patch-check" label="Confirmed" />
                                <Chip v-else label="Seasonal" />
                                <span v-if="e.retailer"> · {{ e.retailer }}</span>
                            </div>
                        </div>
                    </li>
                </ul>
                <p v-else class="text-muted small mb-0">No upcoming events.</p>
            </div>
        </div>

        <!-- Restocked + notifications -->
        <div class="col-lg-6">
            <div class="iw-card h-100">
                <h2 class="iw-card-title mb-3">Recently restocked</h2>
                <div v-if="restocked.length" class="d-flex flex-column gap-2">
                    <Link v-for="i in restocked" :key="i.id" :href="route('wishlist.show', i.id)" class="d-flex justify-content-between text-decoration-none" style="color: inherit">
                        <span class="text-truncate">{{ i.product.name }}</span><StatusChip kind="availability" :value="i.product.availability" />
                    </Link>
                </div>
                <p v-else class="text-muted small mb-0">No restocks detected in the last 7 days.</p>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="iw-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="iw-card-title">Latest alerts</h2>
                    <Link :href="route('notifications.index')" class="small">Notification center</Link>
                </div>
                <ul v-if="recentNotifications.length" class="list-unstyled mb-0 d-flex flex-column gap-2">
                    <li v-for="n in recentNotifications" :key="n.id" class="d-flex gap-2 small">
                        <i class="bi bi-dot fs-5 lh-1" :class="n.read_at ? 'text-subtle' : 'text-accent'"></i>
                        <span class="flex-grow-1" :class="{ 'fw-medium': !n.read_at }">{{ n.title }}</span>
                        <span class="text-muted text-nowrap">{{ relative(n.created_at) }}</span>
                    </li>
                </ul>
                <p v-else class="text-muted small mb-0">You're all caught up.</p>
            </div>
        </div>
    </div>
</template>
