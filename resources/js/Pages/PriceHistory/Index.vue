<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import LineChart from '@/Components/LineChart.vue';
import StatCard from '@/Components/StatCard.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { date, money, pct } from '@/utils/format';

const props = defineProps({ items: Array, selectedId: Number, range: String, ranges: Object, data: Object });
const perRetailer = ref(false);
const cur = computed(() => props.data?.item.product.currency);
const datasets = computed(() => {
    if (!props.data) return [];
    return perRetailer.value
        ? props.data.retailers.map((r) => ({ label: r.retailer, points: r.points.map((p) => ({ x: p.date, y: p.price })) }))
        : [{ label: 'Lowest price', points: props.data.series.map((p) => ({ x: p.date, y: p.price })) }];
});
const refLines = computed(() => (props.data?.item.target_price ? [{ label: 'Target', value: props.data.item.target_price }] : []));
const go = (params) => router.get(route('price-history.index'), { item: props.selectedId, range: props.range, ...params }, { preserveScroll: true });
</script>

<template>
    <Head title="Price History" />
    <PageHeader title="Price History" subtitle="Recorded price observations for your products. Nothing is estimated or back-filled.">
        <select class="form-select rounded-pill" style="min-width: 260px" :value="selectedId" aria-label="Product" @change="go({ item: $event.target.value })">
            <option v-for="i in items" :key="i.id" :value="i.id">{{ i.name }}</option>
        </select>
    </PageHeader>

    <EmptyState v-if="!data" icon="bi-graph-up" title="No products yet" text="Add a product to start building its price history.">
        <Link :href="route('wishlist.create')" class="btn btn-primary">Add Product</Link>
    </EmptyState>

    <template v-else>
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl"><StatCard label="Current lowest" :value="money(data.stats.current, cur)" accent /></div>
            <div class="col-6 col-xl"><StatCard label="Lowest recorded" :value="money(data.stats.min, cur)" :hint="data.stats.min_at ? `on ${date(data.stats.min_at)}` : ''" /></div>
            <div class="col-6 col-xl"><StatCard label="Highest recorded" :value="money(data.stats.max, cur)" /></div>
            <div class="col-6 col-xl"><StatCard label="Average" :value="money(data.stats.avg, cur)" :hint="`${data.stats.count} observations`" /></div>
            <div class="col-12 col-xl"><StatCard label="Change in range" :value="pct(data.stats.change_pct, 1, true)" :hint="data.stats.since ? `since ${date(data.stats.since)}` : 'no data'" /></div>
        </div>

        <div class="iw-card mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h2 class="iw-card-title">{{ data.item.product.name }}</h2>
                    <div class="small text-muted">{{ data.item.product.brand }} <DemoBadge :show="data.stats.includes_demo" class="ms-1" /></div>
                </div>
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    <div class="form-check form-switch mb-0 small"><input id="pr" v-model="perRetailer" class="form-check-input" type="checkbox" /><label class="form-check-label" for="pr">Retailer trends</label></div>
                    <div class="btn-group btn-group-sm">
                        <button v-for="(label, key) in ranges" :key="key" class="btn" :class="range === key ? 'btn-primary' : 'btn-soft'" @click="go({ range: key })">{{ label }}</button>
                    </div>
                    <Link :href="route('wishlist.show', data.item.id)" class="btn btn-soft btn-sm">Compare</Link>
                </div>
            </div>
            <LineChart v-if="data.series.length > 1" :datasets="datasets" :reference-lines="refLines" :currency="cur" :height="360" :legend="perRetailer" :fill="!perRetailer" />
            <EmptyState v-else icon="bi-hourglass-split" title="Not enough data in this range" text="At least two days of recorded prices are needed to draw a chart. Try a longer range." />
        </div>

        <div class="iw-card p-0 overflow-hidden">
            <div class="p-4 pb-2"><h2 class="iw-card-title">By retailer</h2></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th class="ps-4">Retailer</th><th class="text-end">Lowest</th><th>Date of lowest</th><th class="text-end">Highest</th><th class="text-end">Average</th><th class="text-end">Change</th><th class="text-end pe-4">Observations</th></tr></thead>
                    <tbody>
                        <tr v-for="r in data.perRetailerStats" :key="r.retailer">
                            <td class="ps-4">{{ r.retailer }}</td>
                            <td class="text-end tabular">{{ money(r.stats.min, cur) }}</td>
                            <td class="small">{{ r.stats.min_at ? date(r.stats.min_at) : '—' }}</td>
                            <td class="text-end tabular">{{ money(r.stats.max, cur) }}</td>
                            <td class="text-end tabular">{{ money(r.stats.avg, cur) }}</td>
                            <td class="text-end tabular" :class="r.stats.change_pct < 0 ? 'text-saving' : r.stats.change_pct > 0 ? 'text-increase' : ''">{{ pct(r.stats.change_pct, 1, true) }}</td>
                            <td class="text-end pe-4">{{ r.stats.count }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </template>
</template>
