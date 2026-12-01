<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';

defineProps({ tree: Array, parents: Array });
const show = ref(false);
const editing = ref(null);
const form = useForm({ name: '', parent_id: null, icon: '', sort_order: 0, is_active: true });

function create(parentId = null) {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.parent_id = parentId;
    show.value = true;
}
function edit(c) {
    editing.value = c;
    form.clearErrors();
    Object.assign(form, { name: c.name, parent_id: c.parent_id, icon: c.icon || '', sort_order: c.sort_order, is_active: c.is_active });
    show.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (show.value = false) };
    editing.value ? form.patch(route('admin.categories.update', editing.value.id), opts) : form.post(route('admin.categories.store'), opts);
}
function destroy(c) {
    const count = c.products_count + (c.children || []).reduce((a, s) => a + s.products_count, 0);
    const msg = `Delete “${c.name}”${c.children?.length ? ' and its subcategories' : ''}?` + (count ? ` ${count} product(s) will become uncategorized.` : '');
    if (confirm(msg)) router.delete(route('admin.categories.destroy', c.id), { preserveScroll: true });
}
function toggle(c) {
    router.patch(route('admin.categories.update', c.id), { name: c.name, parent_id: c.parent_id, icon: c.icon, sort_order: c.sort_order, is_active: !c.is_active }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Categories · Admin" />
    <AdminNav />
    <PageHeader title="Categories" subtitle="Database-driven category tree used for products, filters, promo-code scopes and sale alerts.">
        <button class="btn btn-primary" @click="create()"><i class="bi bi-plus-lg me-1"></i>New category</button>
    </PageHeader>

    <div class="row g-3">
        <div v-for="c in tree" :key="c.id" class="col-md-6 col-xxl-4">
            <div class="iw-card h-100" :class="{ 'iw-row-muted': !c.is_active }">
                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <span class="iw-icon-circle iw-icon-soft" style="width: 42px; height: 42px; font-size: 1rem"><i class="bi" :class="`bi-${c.icon || 'tag'}`"></i></span>
                        <div class="min-w-0">
                            <div class="fw-semibold text-truncate">{{ c.name }}</div>
                            <div class="small text-muted">{{ c.products_count }} products · order {{ c.sort_order }}</div>
                        </div>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-soft btn-icon" data-bs-toggle="dropdown" :aria-label="`Actions for ${c.name}`"><i class="bi bi-three-dots"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><button class="dropdown-item" @click="edit(c)"><i class="bi bi-pencil me-2"></i>Edit</button></li>
                            <li><button class="dropdown-item" @click="create(c.id)"><i class="bi bi-plus me-2"></i>Add subcategory</button></li>
                            <li><button class="dropdown-item" @click="toggle(c)"><i class="bi me-2" :class="c.is_active ? 'bi-eye-slash' : 'bi-eye'"></i>{{ c.is_active ? 'Deactivate' : 'Activate' }}</button></li>
                            <li><hr class="dropdown-divider" /></li>
                            <li><button class="dropdown-item text-increase" @click="destroy(c)"><i class="bi bi-trash me-2"></i>Delete</button></li>
                        </ul>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-1">
                    <span v-for="s in c.children" :key="s.id" class="iw-chip" :class="{ 'iw-row-muted': !s.is_active }">
                        <button class="btn btn-link p-0 small text-decoration-none" style="color: inherit" @click="edit(s)">{{ s.name }}</button>
                        <span class="text-subtle">{{ s.products_count }}</span>
                        <button class="btn btn-link p-0 text-muted" :aria-label="`Delete ${s.name}`" @click="destroy(s)"><i class="bi bi-x"></i></button>
                    </span>
                    <span v-if="!c.children.length" class="small text-subtle">No subcategories</span>
                </div>
            </div>
        </div>
    </div>

    <Modal :show="show" :title="editing ? 'Edit category' : 'New category'" @close="show = false">
        <form id="cat-form" class="d-flex flex-column gap-3" @submit.prevent="save">
            <div><label class="form-label" for="c-name">Name</label><input id="c-name" v-model="form.name" class="form-control" required maxlength="120" /><InputError :message="form.errors.name" /></div>
            <div>
                <label class="form-label" for="c-parent">Parent</label>
                <select id="c-parent" v-model="form.parent_id" class="form-select">
                    <option :value="null">— Top level —</option>
                    <option v-for="p in parents.filter((p) => p.id !== editing?.id)" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
                <InputError :message="form.errors.parent_id" />
            </div>
            <div class="row g-2">
                <div class="col-7"><label class="form-label" for="c-icon">Bootstrap icon name</label><input id="c-icon" v-model="form.icon" class="form-control" placeholder="e.g. gem" /><InputError :message="form.errors.icon" /></div>
                <div class="col-5"><label class="form-label" for="c-order">Sort order</label><input id="c-order" v-model="form.sort_order" type="number" min="0" class="form-control" /></div>
            </div>
            <div class="form-check form-switch"><input id="c-active" v-model="form.is_active" class="form-check-input" type="checkbox" /><label class="form-check-label" for="c-active">Active</label></div>
            <p class="small text-muted mb-0">The URL slug is generated automatically from the name.</p>
        </form>
        <template #footer>
            <button class="btn btn-soft" @click="show = false">Cancel</button>
            <button class="btn btn-primary" form="cat-form" :disabled="form.processing">Save</button>
        </template>
    </Modal>
</template>
