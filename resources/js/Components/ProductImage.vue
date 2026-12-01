<script setup>
import { ref } from 'vue';

defineProps({ src: String, alt: { type: String, default: '' }, icon: { type: String, default: 'bi-bag' } });
const failed = ref(false);
</script>

<template>
    <img v-if="src && !failed" :src="src" :alt="alt" loading="lazy" referrerpolicy="no-referrer" @error="failed = true" />
    <div v-else class="iw-placeholder" role="img" :aria-label="alt || 'No image available'"><i class="bi" :class="icon"></i></div>
</template>
