<script setup>
import { Head, router } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { relative, titleCase } from '@/utils/format';

const props = defineProps({ listings: Object, filters: Object, counts: Object });
const tabs = ['needs_review', 'rejected', 'all'];

function tab(s) { router.get(route('admin.matching.index'), { status: s }, { preserveState: true, replace: true }); }
function decide(l, status) { router.patch(route('admin.matching.update', l.id), { match_status: status }, { preserveScroll: true }); }
</script>

<template>
    <Head title="Product matching · Admin" />
    <AdminNav />
    <PageHeader title="Product matching" subtitle="Listings excluded from comparisons because they may not be the same product, size, quantity or condition." />

    <ul class="nav nav-pills gap-1 mb-3">
        <li v-for="t in tabs" :key="t" class="nav-item">
            <button class="nav-link" :class="{ active: filters.status === t }" @click="tab(t)">
                {{ titleCase(t) }} <span v-if="counts[t]" class="ms-1 small">({{ counts[t] }})</span>
            </button>
        </li>
    </ul>

    <div class="iw-card">
        <div v-if="listings.data.length" class="table-responsive">
            <table class="table">
                <thead><tr><th>Saved product</th><th>Retailer listing</th><th>Confidence</th><th>Notes</th><th class="text-end">Decision</th></tr></thead>
                <tbody>
                    <tr v-for="l in listings.data" :key="l.id">
                        <td style="max-width: 260px">
                            <div class="fw-medium">{{ l.product }}</div>
                            <div v-if="l.product_gtin" class="small text-muted">GTIN {{ l.product_gtin }}</div>
                        </td>
                        <td style="max-width: 300px">
                            <div class="small text-muted">{{ l.retailer }} · {{ l.source_provider }}</div>
                            <div>{{ l.title || '—' }}</div>
                            <a v-if="l.url" :href="l.url" target="_blank" rel="noopener noreferrer nofollow" class="small">Open listing <i class="bi bi-box-arrow-up-right"></i></a>
                        </td>
                        <td>
                            <div class="iw-progress mb-1" style="width: 90px"><div :style="{ width: `${Math.round(l.match_confidence * 100)}%` }"></div></div>
                            <span class="small tabular">{{ Math.round(l.match_confidence * 100) }}%</span>
                            <div><Chip :tone="l.match_status === 'rejected' ? 'danger' : 'warning'" :label="titleCase(l.match_status)" class="mt-1" /></div>
                        </td>
                        <td class="small text-muted" style="max-width: 260px">{{ l.match_notes }}<div class="text-subtle">{{ relative(l.updated_at) }}</div></td>
                        <td class="text-end text-nowrap">
                            <button class="btn btn-sm btn-primary me-1" @click="decide(l, 'matched')"><i class="bi bi-check2"></i> Same product</button>
                            <button v-if="l.match_status !== 'rejected'" class="btn btn-sm btn-soft" @click="decide(l, 'rejected')"><i class="bi bi-x"></i> Reject</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else icon="bi-intersect" title="Nothing to review" text="Uncertain matches found during monitoring or URL imports will appear here." />
        <Pagination :links="listings.links" />
    </div>
</template>
