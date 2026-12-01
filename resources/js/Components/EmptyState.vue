<script setup>
defineProps({ icon: { type: String, default: 'bi-inbox' }, title: String, text: String });
</script>

<template>
    <div class="iw-empty">
        <i class="bi d-block mb-3" :class="icon" aria-hidden="true"></i>
        <h2 class="h5 mb-1" style="color: var(--iw-text)">{{ title }}</h2>
        <p v-if="text" class="mb-3">{{ text }}</p>
        <slot />
    </div>
</template>
