<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import InputError from '@/Components/InputError.vue';
import { FREQUENCIES } from '@/utils/labels';

const props = defineProps({ item: Object, collections: Array, retailers: Array, selectedRetailers: Array, frequencies: Array });
const i = props.item;
const form = useForm({
    wishlist_id: i.wishlist_id, preferred_size: i.preferred_size, preferred_color: i.preferred_color, preferred_condition: i.preferred_condition,
    quantity: i.quantity, known_price: i.known_price, target_price: i.target_price, max_price: i.max_price, currency: i.currency,
    desired_purchase_date: i.desired_purchase_date, preferred_retailer_ids: props.selectedRetailers, monitoring_frequency: i.monitoring_frequency,
    notes: i.notes,
});
const submit = () => form.patch(route('wishlist.update', i.id));
</script>

<template>
    <Head :title="`Edit · ${item.product.name}`" />
    <PageHeader title="Edit preferences" :subtitle="item.product.name">
        <Link :href="route('wishlist.show', item.id)" class="btn btn-soft"><i class="bi bi-arrow-left me-1"></i> Back</Link>
    </PageHeader>
    <form class="iw-card" style="max-width: 860px" @submit.prevent="submit">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="e-col">Collection</label>
                <select id="e-col" v-model="form.wishlist_id" class="form-select">
                    <option :value="null">Unsorted</option>
                    <option v-for="c in collections" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="e-freq">Monitoring frequency</label>
                <select id="e-freq" v-model="form.monitoring_frequency" class="form-select">
                    <option v-for="f in frequencies" :key="f" :value="f">{{ FREQUENCIES[f] }}</option>
                </select>
            </div>
            <div class="col-md-4"><label class="form-label" for="e-target">Target price</label><input id="e-target" v-model="form.target_price" type="number" min="0" step="0.01" class="form-control" /><InputError :message="form.errors.target_price" /></div>
            <div class="col-md-4"><label class="form-label" for="e-max">Maximum price</label><input id="e-max" v-model="form.max_price" type="number" min="0" step="0.01" class="form-control" /></div>
            <div class="col-md-4"><label class="form-label" for="e-known">Known price</label><input id="e-known" v-model="form.known_price" type="number" min="0" step="0.01" class="form-control" /></div>
            <div class="col-md-4"><label class="form-label" for="e-size">Preferred size</label><input id="e-size" v-model="form.preferred_size" class="form-control" /></div>
            <div class="col-md-4"><label class="form-label" for="e-color">Preferred color</label><input id="e-color" v-model="form.preferred_color" class="form-control" /></div>
            <div class="col-md-4">
                <label class="form-label" for="e-cond">Condition</label>
                <select id="e-cond" v-model="form.preferred_condition" class="form-select">
                    <option value="new">New</option><option value="refurbished">Refurbished</option><option value="used">Secondhand</option><option value="any">Any</option>
                </select>
            </div>
            <div class="col-md-4"><label class="form-label" for="e-qty">Quantity</label><input id="e-qty" v-model="form.quantity" type="number" min="1" max="99" class="form-control" /></div>
            <div class="col-md-4"><label class="form-label" for="e-date">Desired purchase date</label><input id="e-date" v-model="form.desired_purchase_date" type="date" class="form-control" /><InputError :message="form.errors.desired_purchase_date" /></div>
            <div class="col-md-4"><label class="form-label" for="e-cur">Currency</label><input id="e-cur" v-model="form.currency" maxlength="3" class="form-control text-uppercase" /><InputError :message="form.errors.currency" /></div>
            <div class="col-12">
                <label class="form-label" for="e-ret">Preferred retailers</label>
                <select id="e-ret" v-model="form.preferred_retailer_ids" class="form-select" multiple size="4">
                    <option v-for="r in retailers" :key="r.id" :value="r.id">{{ r.name }}</option>
                </select>
            </div>
            <div class="col-12"><label class="form-label" for="e-notes">Notes</label><textarea id="e-notes" v-model="form.notes" rows="3" class="form-control"></textarea></div>
        </div>
        <div class="d-flex gap-2 mt-4">
            <button class="btn btn-primary" :disabled="form.processing">Save preferences</button>
            <Link :href="route('wishlist.show', item.id)" class="btn btn-soft">Cancel</Link>
        </div>
    </form>
</template>
