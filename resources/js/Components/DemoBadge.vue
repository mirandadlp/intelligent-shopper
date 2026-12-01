<script setup>
defineProps({ show: { type: Boolean, default: true } });
</script>

<template>
    <span v-if="show" class="iw-chip iw-chip-demo" title="Demonstration data — not a real price or retailer">
        <i class="bi bi-cone-striped"></i> Demo data
    </span>
</template>
