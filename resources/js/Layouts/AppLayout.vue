<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import FlashToasts from '@/Components/FlashToasts.vue';
import { initials } from '@/utils/format';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const unread = computed(() => page.props.unreadNotifications || 0);
const collapsed = ref(false);
const mobileOpen = ref(false);
const search = ref('');
const theme = ref('dark');

const groups = computed(() => [
    {
        label: 'Dashboard',
        links: [
            { name: 'Overview', route: 'dashboard', icon: 'bi-grid-1x2' },
            { name: 'My Wishlist', route: 'wishlist.index', icon: 'bi-heart', match: 'wishlist.*' },
            { name: 'Discover Products', route: 'discover', icon: 'bi-compass' },
            { name: 'Best Offers', route: 'offers.index', icon: 'bi-tags' },
            { name: 'Price History', route: 'price-history.index', icon: 'bi-graph-up' },
        ],
    },
    {
        label: 'Savings',
        links: [
            { name: 'Promotional Codes', route: 'promotions.index', icon: 'bi-ticket-perforated' },
            { name: 'Cashback', route: 'cashback.index', icon: 'bi-cash-coin' },
            { name: 'Sale Calendar', route: 'calendar.index', icon: 'bi-calendar3' },
            { name: 'Retailers', route: 'retailers.index', icon: 'bi-shop' },
        ],
    },
    {
        label: null,
        links: [
            { name: 'Notifications', route: 'notifications.index', icon: 'bi-bell', badge: unread.value },
            { name: 'Settings', route: 'settings.index', icon: 'bi-gear', match: ['settings.*', 'profile.*', 'notifications.settings'] },
            ...(user.value?.is_admin ? [{ name: 'Administration', route: 'admin.dashboard', icon: 'bi-shield-lock', match: 'admin.*' }] : []),
        ],
    },
]);

function isActive(link) {
    const patterns = Array.isArray(link.match) ? link.match : [link.match || link.route];
    if (link.route === 'notifications.index' && route().current('notifications.settings')) return false;
    return patterns.some((p) => route().current(p));
}

function applyTheme(value) {
    const resolved = value === 'system' ? (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark') : value;
    document.documentElement.setAttribute('data-bs-theme', resolved);
    theme.value = resolved;
}

function toggleTheme() {
    const next = theme.value === 'dark' ? 'light' : 'dark';
    localStorage.setItem('iw-theme', next);
    applyTheme(next);
    window.dispatchEvent(new CustomEvent('iw-theme-change', { detail: next }));
}

function submitSearch() {
    const q = search.value.trim();
    if (q) router.get(route('discover'), { q });
}

function toggleCollapse() {
    collapsed.value = !collapsed.value;
    localStorage.setItem('iw-sidebar-collapsed', collapsed.value ? '1' : '0');
}

onMounted(() => {
    collapsed.value = localStorage.getItem('iw-sidebar-collapsed') === '1';
    applyTheme(localStorage.getItem('iw-theme') || page.props.preferences?.theme || 'dark');
    search.value = new URLSearchParams(window.location.search).get('q') || '';
});

watch(() => page.url, () => { mobileOpen.value = false; });
</script>

<template>
    <a href="#main" class="visually-hidden-focusable">Skip to content</a>
    <div class="iw-shell" :class="{ 'iw-collapsed': collapsed, 'iw-mobile-open': mobileOpen }">
        <aside class="iw-sidebar" aria-label="Main navigation" @click.self="mobileOpen = false">
            <div class="iw-brand">
                <div class="iw-avatar" aria-hidden="true">{{ initials(user?.name) }}</div>
                <div class="iw-greeting min-w-0">
                    <small>Hello!</small>
                    <strong class="text-truncate d-block">{{ user?.name }}</strong>
                </div>
            </div>

            <form class="iw-search-pill mb-2" role="search" @submit.prevent="submitSearch">
                <label class="visually-hidden" for="sidebar-search">Search</label>
                <div class="position-relative">
                    <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted" style="left: 1.1rem"></i>
                    <input id="sidebar-search" v-model="search" class="form-control rounded-pill ps-5" placeholder="Search" />
                </div>
            </form>

            <nav>
                <template v-for="(group, gi) in groups" :key="gi">
                    <div v-if="gi > 0" class="iw-divider"></div>
                    <div v-if="group.label" class="iw-nav-label">{{ group.label }}</div>
                    <Link
                        v-for="link in group.links"
                        :key="link.route"
                        :href="route(link.route)"
                        class="iw-nav-link"
                        :class="{ active: isActive(link) }"
                        :aria-current="isActive(link) ? 'page' : undefined"
                        :title="link.name"
                    >
                        <i class="bi" :class="link.icon" aria-hidden="true"></i>
                        <span class="iw-nav-text">{{ link.name }}</span>
                        <span v-if="link.badge" class="iw-badge">{{ link.badge > 99 ? '99+' : link.badge }}</span>
                    </Link>
                </template>
            </nav>
        </aside>

        <main id="main" class="iw-main">
            <div class="iw-topbar">
                <button class="btn btn-soft btn-icon d-lg-none" aria-label="Open menu" @click="mobileOpen = true"><i class="bi bi-list"></i></button>
                <button class="btn btn-soft btn-icon d-none d-lg-inline-grid" :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'" @click="toggleCollapse">
                    <i class="bi" :class="collapsed ? 'bi-layout-sidebar' : 'bi-layout-sidebar-inset'"></i>
                </button>
                <form class="iw-search" role="search" @submit.prevent="submitSearch">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <label class="visually-hidden" for="top-search">Search products, brands or retailers</label>
                    <input id="top-search" v-model="search" class="form-control rounded-pill" placeholder="Search products, brands or paste a product name…" />
                </form>
                <div class="ms-auto d-flex align-items-center gap-2">
                    <span v-if="page.props.demoMode" class="iw-chip iw-chip-demo d-none d-md-inline-flex" title="Demonstration data provider is enabled">
                        <i class="bi bi-cone-striped"></i> Demo data on
                    </span>
                    <button class="btn btn-soft btn-icon" :aria-label="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'" @click="toggleTheme">
                        <i class="bi" :class="theme === 'dark' ? 'bi-sun' : 'bi-moon-stars'"></i>
                    </button>
                    <Link :href="route('notifications.index')" class="btn btn-soft btn-icon position-relative" aria-label="Notifications">
                        <i class="bi bi-bell"></i>
                        <span v-if="unread" class="position-absolute top-0 start-100 translate-middle iw-badge">{{ unread }}</span>
                    </Link>
                    <div class="dropdown">
                        <button class="btn btn-soft btn-icon" data-bs-toggle="dropdown" aria-label="Account menu" aria-expanded="false">
                            <i class="bi bi-person"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li class="px-3 py-2 small text-muted">{{ user?.email }}</li>
                            <li><Link class="dropdown-item" :href="route('settings.index')"><i class="bi bi-gear me-2"></i>Settings</Link></li>
                            <li v-if="user?.is_admin"><Link class="dropdown-item" :href="route('admin.dashboard')"><i class="bi bi-shield-lock me-2"></i>Administration</Link></li>
                            <li><hr class="dropdown-divider" /></li>
                            <li><Link class="dropdown-item" :href="route('logout')" method="post" as="button"><i class="bi bi-box-arrow-right me-2"></i>Log out</Link></li>
                        </ul>
                    </div>
                    <Link :href="route('wishlist.create')" class="btn btn-primary d-none d-sm-inline-flex align-items-center gap-2">
                        <i class="bi bi-plus-lg"></i> Add Product
                    </Link>
                </div>
            </div>

            <slot />
        </main>
        <FlashToasts />
    </div>
</template>
