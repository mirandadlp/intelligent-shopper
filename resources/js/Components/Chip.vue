<script setup>
defineProps({ tone: { type: String, default: '' }, icon: String, label: String });
</script>

<template>
    <span class="iw-chip" :class="tone ? `iw-chip-${tone}` : ''">
        <i v-if="icon" class="bi" :class="icon" aria-hidden="true"></i>
        <slot>{{ label }}</slot>
    </span>
</template>
