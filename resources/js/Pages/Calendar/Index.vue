<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import DemoBadge from '@/Components/DemoBadge.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import { date } from '@/utils/format';

const props = defineProps({ month: String, events: Array, upcoming: Array, subscriptions: Array, retailers: Array, categories: Array, items: Array });

const [y, m] = props.month.split('-').map(Number);
const first = new Date(y, m - 1, 1);
const label = first.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
const todayKey = new Date().toISOString().slice(0, 10);
const selected = ref(null);
const showDeadline = ref(false);
const deadlineForm = useForm({ name: '', starts_on: todayKey, wishlist_item_id: null, description: '' });
const subForm = useForm({ sale_event_id: null, retailer_id: null, category_id: null, notify_days_before: 2 });

const key = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const days = computed(() => {
    const start = new Date(first);
    start.setDate(1 - first.getDay());
    return Array.from({ length: 42 }, (_, i) => {
        const d = new Date(start);
        d.setDate(start.getDate() + i);
        const k = key(d);
        return {
            key: k, day: d.getDate(), other: d.getMonth() !== m - 1, today: k === todayKey,
            events: props.events.filter((e) => e.starts_on <= k && (e.ends_on || e.starts_on) >= k),
        };
    }).filter((d, i, all) => i < 35 || !all.slice(35).every((x) => x.other));
});
function cls(e) {
    if (e.type === 'user_deadline') return 'ev-deadline';
    return e.is_confirmed ? 'ev-confirmed' : 'ev-seasonal';
}
function shift(delta) {
    const d = new Date(y, m - 1 + delta, 1);
    router.get(route('calendar.index'), { month: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}` }, { preserveScroll: true });
}
function saveDeadline() {
    deadlineForm.post(route('calendar.deadlines.store'), { preserveScroll: true, onSuccess: () => { showDeadline.value = false; deadlineForm.reset(); } });
}
function deleteDeadline(e) {
    if (confirm('Remove this deadline?')) router.delete(route('calendar.deadlines.destroy', e.id), { preserveScroll: true, onSuccess: () => (selected.value = null) });
}
function subscribe(extra = {}) {
    Object.assign(subForm, extra);
    subForm.post(route('calendar.subscriptions.store'), { preserveScroll: true, onSuccess: () => subForm.reset() });
}
function unsubscribe(s) { router.delete(route('calendar.subscriptions.destroy', s.id), { preserveScroll: true }); }
</script>

<template>
    <Head title="Sale Calendar" />
    <PageHeader title="Sale Calendar" subtitle="Confirmed retailer promotions, general seasonal events and your own purchase deadlines.">
        <button class="btn btn-soft" @click="showDeadline = true"><i class="bi bi-flag me-1"></i> Add deadline</button>
    </PageHeader>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="iw-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <button class="btn btn-soft btn-icon" aria-label="Previous month" @click="shift(-1)"><i class="bi bi-chevron-left"></i></button>
                    <h2 class="h4 mb-0">{{ label }}</h2>
                    <button class="btn btn-soft btn-icon" aria-label="Next month" @click="shift(1)"><i class="bi bi-chevron-right"></i></button>
                </div>
                <div class="d-flex flex-wrap gap-3 small text-muted mb-3">
                    <span><span class="iw-legend-dot me-1" style="background: var(--iw-accent)"></span>Confirmed retailer promotion</span>
                    <span><span class="iw-legend-dot me-1" style="background: var(--iw-surface-3); border: 1px solid var(--iw-subtle)"></span>General seasonal event (participation varies)</span>
                    <span><span class="iw-legend-dot me-1" style="background: var(--iw-warning)"></span>Your deadlines</span>
                </div>
                <div class="iw-calendar" role="grid" :aria-label="label">
                    <div v-for="d in ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']" :key="d" class="iw-cal-head" role="columnheader">{{ d }}</div>
                    <div v-for="d in days" :key="d.key" class="iw-cal-day" :class="{ 'is-other': d.other, 'is-today': d.today }" role="gridcell">
                        <div class="iw-cal-date">{{ d.day }}</div>
                        <button v-for="e in d.events.slice(0, 3)" :key="`${e.id}-${d.key}`" class="iw-cal-event" :class="cls(e)" :title="e.name" @click="selected = e">{{ e.name }}</button>
                        <div v-if="d.events.length > 3" class="small text-muted">+{{ d.events.length - 3 }} more</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4 d-flex flex-column gap-4">
            <div class="iw-card">
                <h2 class="iw-card-title mb-3">Coming up</h2>
                <ul class="list-unstyled d-flex flex-column gap-3 mb-0">
                    <li v-for="e in upcoming" :key="e.id" class="d-flex gap-3 align-items-center">
                        <div class="iw-surface-2 text-center px-2 py-1" style="min-width: 54px">
                            <div class="small-caps" style="font-size: .62rem">{{ date(e.starts_on, { month: 'short' }) }}</div>
                            <div class="fw-bold">{{ date(e.starts_on, { day: 'numeric' }) }}</div>
                        </div>
                        <div class="min-w-0 flex-grow-1">
                            <div class="small fw-medium">{{ e.name }}</div>
                            <div class="small"><Chip v-if="e.is_confirmed" tone="saving" label="Confirmed" /><Chip v-else label="Seasonal" /> <DemoBadge :show="e.is_demo" /></div>
                        </div>
                        <button class="btn btn-soft btn-sm btn-icon" :aria-label="`Alert me about ${e.name}`" title="Alert me" @click="subscribe({ sale_event_id: e.id })"><i class="bi bi-bell"></i></button>
                    </li>
                </ul>
            </div>

            <div class="iw-card">
                <h2 class="iw-card-title mb-3">Sale alerts</h2>
                <ul class="list-unstyled small d-flex flex-column gap-2">
                    <li v-for="s in subscriptions" :key="s.id" class="d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-bell me-1 text-accent"></i>{{ s.event || s.retailer || s.category }} <span class="text-muted">· {{ s.notify_days_before }}d before</span></span>
                        <button class="btn btn-link btn-sm text-muted p-0" aria-label="Remove alert" @click="unsubscribe(s)"><i class="bi bi-x-lg"></i></button>
                    </li>
                    <li v-if="!subscriptions.length" class="text-muted">No alerts yet.</li>
                </ul>
                <form class="row g-2" @submit.prevent="subscribe()">
                    <div class="col-12">
                        <select v-model="subForm.retailer_id" class="form-select form-select-sm" aria-label="Retailer">
                            <option :value="null">Any retailer</option><option v-for="r in retailers" :key="r.id" :value="r.id">{{ r.name }}</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <select v-model="subForm.category_id" class="form-select form-select-sm" aria-label="Category">
                            <option :value="null">Any category</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                    <div class="col-6"><input v-model="subForm.notify_days_before" type="number" min="0" max="30" class="form-control form-control-sm" aria-label="Days before" /></div>
                    <div class="col-6"><button class="btn btn-primary btn-sm w-100" :disabled="!subForm.retailer_id && !subForm.category_id">Alert me</button></div>
                </form>
            </div>
        </div>
    </div>

    <Modal :show="!!selected" :title="selected?.name" @close="selected = null">
        <div v-if="selected" class="small">
            <div class="d-flex gap-1 mb-2">
                <Chip v-if="selected.type === 'user_deadline'" tone="warning" label="Your deadline" />
                <Chip v-else-if="selected.is_confirmed" tone="saving" icon="bi-patch-check" label="Confirmed retailer promotion" />
                <Chip v-else label="General seasonal event — not confirmed by a retailer" />
                <DemoBadge :show="selected.is_demo" />
            </div>
            <p class="mb-1"><strong>{{ date(selected.starts_on) }}</strong><span v-if="selected.ends_on && selected.ends_on !== selected.starts_on"> – {{ date(selected.ends_on) }}</span></p>
            <p v-if="selected.retailer" class="mb-1">Retailer: {{ selected.retailer }}</p>
            <p v-if="selected.discount_summary" class="mb-1">{{ selected.discount_summary }}</p>
            <p v-if="selected.description" class="text-muted">{{ selected.description }}</p>
            <a v-if="selected.source_url" :href="selected.source_url" target="_blank" rel="noopener noreferrer nofollow">Source</a>
        </div>
        <template #footer>
            <button v-if="selected?.is_personal" class="btn btn-soft text-increase" @click="deleteDeadline(selected)">Delete</button>
            <button v-if="selected && selected.type !== 'user_deadline'" class="btn btn-primary" @click="subscribe({ sale_event_id: selected.id }); selected = null">Alert me</button>
        </template>
    </Modal>

    <Modal :show="showDeadline" title="Add a purchase deadline" @close="showDeadline = false">
        <div class="row g-3">
            <div class="col-12"><label class="form-label" for="dl-name">Label</label><input id="dl-name" v-model="deadlineForm.name" class="form-control" placeholder="e.g. Buy anniversary gift" /><InputError :message="deadlineForm.errors.name" /></div>
            <div class="col-6"><label class="form-label" for="dl-date">Date</label><input id="dl-date" v-model="deadlineForm.starts_on" type="date" class="form-control" /></div>
            <div class="col-6">
                <label class="form-label" for="dl-item">Product (optional)</label>
                <select id="dl-item" v-model="deadlineForm.wishlist_item_id" class="form-select"><option :value="null">None</option><option v-for="i in items" :key="i.id" :value="i.id">{{ i.name }}</option></select>
            </div>
        </div>
        <template #footer>
            <button class="btn btn-soft" @click="showDeadline = false">Cancel</button>
            <button class="btn btn-primary" :disabled="deadlineForm.processing" @click="saveDeadline">Add</button>
        </template>
    </Modal>
</template>
