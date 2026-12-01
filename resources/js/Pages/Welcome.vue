<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { onMounted } from 'vue';

defineProps({ canLogin: Boolean, canRegister: Boolean });
onMounted(() => document.documentElement.setAttribute('data-bs-theme', localStorage.getItem('iw-theme') === 'light' ? 'light' : 'dark'));

const features = [
    { icon: 'bi-graph-down-arrow', title: 'Real price history', text: 'Every observation is timestamped and stored. Charts show only collected data — never invented history.' },
    { icon: 'bi-calculator', title: 'True checkout price', text: 'Price, eligible codes, shipping thresholds and estimated tax combined — with cashback kept separate.' },
    { icon: 'bi-lightbulb', title: 'Buy or wait', text: 'Plain-language advice based on your target, your deadline and confirmed promotions.' },
    { icon: 'bi-shield-check', title: 'Private & honest', text: 'Your wishlist is yours alone. Unverified offers are labelled, demo data is always marked.' },
];
</script>

<template>
    <Head title="Shopping intelligence" />
    <div class="container py-4 py-md-5" style="max-width: 1120px">
        <nav class="d-flex justify-content-between align-items-center mb-5">
            <div class="d-flex align-items-center gap-2">
                <span class="iw-icon-circle" style="width: 42px; height: 42px"><i class="bi bi-heart-pulse"></i></span>
                <span class="fw-semibold fs-5">Intelligent Wishlist</span>
            </div>
            <div v-if="canLogin" class="d-flex gap-2">
                <Link :href="route('login')" class="btn btn-soft">Log in</Link>
                <Link v-if="canRegister" :href="route('register')" class="btn btn-primary">Get started</Link>
            </div>
        </nav>

        <section class="row align-items-center g-5 mb-5">
            <div class="col-lg-6">
                <span class="iw-chip iw-chip-saving mb-3"><i class="bi bi-stars"></i> Shopping intelligence, not coupons</span>
                <h1 class="display-4 fw-bold mb-3">Know where to buy, when to buy, and what you'll really pay.</h1>
                <p class="fs-5 text-muted mb-4">Save the products you want. We monitor retailers, promotions, cashback and stock — and tell you, honestly, when it's the right moment.</p>
                <div class="d-flex gap-2">
                    <Link :href="route('register')" class="btn btn-primary btn-lg">Start your wishlist</Link>
                    <Link :href="route('login')" class="btn btn-soft btn-lg">I have an account</Link>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="iw-card p-4">
                    <div class="small text-muted">Best checkout price</div>
                    <div class="display-5 fw-bold text-accent mb-1">$194.65</div>
                    <div class="small text-muted mb-4">Linen duvet set · includes code HOME15 and free shipping</div>
                    <div class="row g-3">
                        <div class="col-6"><div class="iw-surface-2 p-3"><div class="small text-muted">vs. 90-day average</div><div class="fs-4 fw-bold text-saving">−12%</div></div></div>
                        <div class="col-6"><div class="iw-surface-2 p-3"><div class="small text-muted">Est. cashback</div><div class="fs-4 fw-bold">$14.60</div></div></div>
                    </div>
                    <div class="mt-3 small text-muted"><i class="bi bi-cone-striped me-1"></i>Illustrative example using demo data.</div>
                </div>
            </div>
        </section>

        <section class="row g-3">
            <div v-for="f in features" :key="f.title" class="col-md-6 col-lg-3">
                <div class="iw-card h-100">
                    <span class="iw-icon-circle iw-icon-soft mb-3"><i class="bi" :class="f.icon"></i></span>
                    <h2 class="h6 fw-semibold">{{ f.title }}</h2>
                    <p class="small text-muted mb-0">{{ f.text }}</p>
                </div>
            </div>
        </section>
    </div>
</template>
