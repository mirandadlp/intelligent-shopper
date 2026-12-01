<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ links: Array, meta: Object });
</script>

<template>
    <nav v-if="links && links.length > 3" aria-label="Pagination" class="d-flex justify-content-center mt-4">
        <ul class="pagination gap-1 mb-0">
            <li v-for="(link, i) in links" :key="i" class="page-item" :class="{ active: link.active, disabled: !link.url }">
                <Link v-if="link.url" :href="link.url" class="btn btn-sm" :class="link.active ? 'btn-primary' : 'btn-soft'" preserve-scroll v-html="link.label" />
                <span v-else class="btn btn-sm btn-soft disabled" v-html="link.label"></span>
            </li>
        </ul>
    </nav>
</template>
