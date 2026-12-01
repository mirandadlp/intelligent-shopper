<script setup>
import { Head, router } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import StatusChip from '@/Components/StatusChip.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { relative, titleCase } from '@/utils/format';

const props = defineProps({ reports: Object, filters: Object, counts: Object });
const tabs = ['open', 'resolved', 'dismissed', 'all'];

function tab(s) { router.get(route('admin.reports.index'), { status: s }, { preserveState: true, replace: true }); }
function act(r, status, verification = null) {
    router.patch(route('admin.reports.update', r.id), { status, verification_status: verification }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Reports · Admin" />
    <AdminNav />
    <PageHeader title="Reported offers" subtitle="User reports of invalid codes and inaccurate offers. Resolving can update the item's verification status." />

    <ul class="nav nav-pills gap-1 mb-3">
        <li v-for="t in tabs" :key="t" class="nav-item">
            <button class="nav-link" :class="{ active: filters.status === t }" @click="tab(t)">
                {{ titleCase(t) }} <span v-if="t !== 'all' && counts[t]" class="ms-1 small">({{ counts[t] }})</span>
            </button>
        </li>
    </ul>

    <div class="iw-card">
        <div v-if="reports.data.length" class="table-responsive">
            <table class="table">
                <thead><tr><th>Item</th><th>Reason</th><th>Reported by</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    <tr v-for="r in reports.data" :key="r.id">
                        <td>
                            <div class="small text-muted">{{ r.target.kind }} · {{ r.target.retailer || '—' }}</div>
                            <div class="fw-medium">{{ r.target.label }}</div>
                            <div class="d-flex gap-2 align-items-center mt-1">
                                <StatusChip kind="verification" :value="r.target.verification_status" />
                                <a v-if="r.target.url" :href="r.target.url" target="_blank" rel="noopener noreferrer nofollow" class="small">Source <i class="bi bi-box-arrow-up-right"></i></a>
                            </div>
                        </td>
                        <td><Chip tone="warning" :label="titleCase(r.reason)" /><div v-if="r.comment" class="small text-muted mt-1" style="max-width: 260px">“{{ r.comment }}”</div></td>
                        <td class="small">{{ r.user?.name }}<div class="text-muted">{{ relative(r.created_at) }}</div></td>
                        <td><Chip :tone="r.status === 'open' ? 'warning' : (r.status === 'resolved' ? 'saving' : '')" :label="r.status" /></td>
                        <td class="text-end">
                            <div v-if="r.status === 'open' && r.target.exists" class="dropdown">
                                <button class="btn btn-sm btn-soft" data-bs-toggle="dropdown">Resolve <i class="bi bi-chevron-down small"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><button class="dropdown-item" @click="act(r, 'resolved', 'expired')">Mark item expired</button></li>
                                    <li><button class="dropdown-item" @click="act(r, 'resolved', 'unavailable')">Mark item unavailable</button></li>
                                    <li><button class="dropdown-item" @click="act(r, 'resolved', 'verified')">Item is valid — mark verified</button></li>
                                    <li><button class="dropdown-item" @click="act(r, 'resolved')">Resolve without change</button></li>
                                    <li><hr class="dropdown-divider" /></li>
                                    <li><button class="dropdown-item" @click="act(r, 'dismissed')">Dismiss report</button></li>
                                </ul>
                            </div>
                            <button v-else-if="r.status === 'open'" class="btn btn-sm btn-soft" @click="act(r, 'dismissed')">Dismiss</button>
                            <button v-else class="btn btn-sm btn-soft" @click="act(r, 'open')">Reopen</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else icon="bi-flag" title="No reports here" />
        <Pagination :links="reports.links" />
    </div>
</template>
