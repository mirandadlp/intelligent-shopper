<script setup>
import { Link } from '@inertiajs/vue3';

const links = [
    { name: 'Overview', route: 'admin.dashboard', icon: 'bi-speedometer2' },
    { name: 'Users', route: 'admin.users.index', icon: 'bi-people' },
    { name: 'Products', route: 'admin.products.index', icon: 'bi-box-seam' },
    { name: 'Categories', route: 'admin.categories.index', icon: 'bi-diagram-3' },
    { name: 'Retailers', route: 'admin.retailers.index', icon: 'bi-shop' },
    { name: 'Promo codes', route: 'admin.promo-codes.index', icon: 'bi-ticket-perforated' },
    { name: 'Cashback', route: 'admin.cashback.index', icon: 'bi-cash-coin' },
    { name: 'Sale events', route: 'admin.sale-events.index', icon: 'bi-calendar3' },
    { name: 'Providers', route: 'admin.providers.index', icon: 'bi-plug' },
    { name: 'Monitoring', route: 'admin.monitoring.index', icon: 'bi-activity' },
    { name: 'Reports', route: 'admin.reports.index', icon: 'bi-flag' },
    { name: 'Matching', route: 'admin.matching.index', icon: 'bi-intersect' },
];
</script>

<template>
    <nav class="mb-4 overflow-auto" aria-label="Administration sections">
        <ul class="nav nav-pills flex-nowrap gap-1 pb-1">
            <li v-for="l in links" :key="l.route" class="nav-item">
                <Link :href="route(l.route)" class="nav-link d-flex align-items-center gap-2 text-nowrap"
                    :class="{ active: route().current(l.route) }" :aria-current="route().current(l.route) ? 'page' : undefined">
                    <i class="bi" :class="l.icon" aria-hidden="true"></i>{{ l.name }}
                </Link>
            </li>
        </ul>
    </nav>
</template>
