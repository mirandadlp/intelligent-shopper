<script setup>
import { reactive } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AdminNav from '@/Layouts/AdminNav.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Chip from '@/Components/Chip.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { date, relative } from '@/utils/format';

const props = defineProps({ users: Object, filters: Object });
const me = usePage().props.auth.user;
const f = reactive({ q: props.filters.q || '', role: props.filters.role || '' });

function search() {
    router.get(route('admin.users.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
}
function setRole(u, role) {
    router.patch(route('admin.users.update', u.id), { role }, { preserveScroll: true });
}
function destroy(u) {
    if (confirm(`Delete ${u.name} (${u.email})? Their wishlist, preferences and notifications will be permanently removed.`)) {
        router.delete(route('admin.users.destroy', u.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Users · Admin" />
    <AdminNav />
    <PageHeader title="Users" subtitle="Manage accounts and administrator access." />

    <div class="iw-card">
        <form class="row g-2 mb-3" @submit.prevent="search">
            <div class="col-md-6"><input v-model="f.q" class="form-control rounded-pill" placeholder="Search name or email" aria-label="Search users" /></div>
            <div class="col-md-3">
                <select v-model="f.role" class="form-select rounded-pill" aria-label="Role" @change="search">
                    <option value="">All roles</option><option value="user">Users</option><option value="admin">Administrators</option>
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-soft w-100">Search</button></div>
        </form>

        <div v-if="users.data.length" class="table-responsive">
            <table class="table table-hover">
                <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Wishlist</th><th>Joined</th><th>Last login</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    <tr v-for="u in users.data" :key="u.id">
                        <td class="fw-medium">{{ u.name }} <Chip v-if="u.id === me.id" label="You" class="ms-1" /></td>
                        <td>
                            {{ u.email }}
                            <i v-if="u.email_verified_at" class="bi bi-patch-check text-saving ms-1" title="Email verified"></i>
                            <i v-else class="bi bi-exclamation-circle text-warning-soft ms-1" title="Email not verified"></i>
                        </td>
                        <td><Chip :tone="u.role === 'admin' ? 'accent' : ''" :label="u.role === 'admin' ? 'Administrator' : 'User'" /></td>
                        <td class="tabular">{{ u.active_items_count }} active <span class="text-muted small">/ {{ u.wishlist_items_count }}</span></td>
                        <td class="text-muted small">{{ date(u.created_at) }}</td>
                        <td class="text-muted small">{{ relative(u.last_login_at) }}</td>
                        <td class="text-end text-nowrap">
                            <template v-if="u.id !== me.id">
                                <button v-if="u.role !== 'admin'" class="btn btn-sm btn-soft me-1" @click="setRole(u, 'admin')">Make admin</button>
                                <button v-else class="btn btn-sm btn-soft me-1" @click="setRole(u, 'user')">Remove admin</button>
                                <button class="btn btn-sm btn-soft btn-icon text-increase" :aria-label="`Delete ${u.name}`" @click="destroy(u)"><i class="bi bi-trash"></i></button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else icon="bi-people" title="No users found" />
        <Pagination :links="users.links" />
    </div>
</template>
