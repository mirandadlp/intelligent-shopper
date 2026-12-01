<script setup>
import { Link } from '@inertiajs/vue3';
import { onMounted } from 'vue';

defineProps({ title: String, subtitle: String });
onMounted(() => {
    const saved = localStorage.getItem('iw-theme') || 'dark';
    document.documentElement.setAttribute('data-bs-theme', saved === 'light' ? 'light' : 'dark');
});
</script>

<template>
    <div class="min-vh-100 d-flex align-items-center justify-content-center p-3">
        <div class="w-100" style="max-width: 440px">
            <Link href="/" class="d-flex align-items-center gap-2 mb-4 text-decoration-none justify-content-center">
                <span class="iw-icon-circle" style="width: 44px; height: 44px"><i class="bi bi-heart-pulse"></i></span>
                <span class="fs-5 fw-semibold" style="color: var(--iw-text)">Intelligent Wishlist</span>
            </Link>
            <div class="iw-card p-4 p-md-5">
                <h1 v-if="title" class="h3 mb-1">{{ title }}</h1>
                <p v-if="subtitle" class="text-muted mb-4">{{ subtitle }}</p>
                <slot />
            </div>
        </div>
    </div>
</template>
