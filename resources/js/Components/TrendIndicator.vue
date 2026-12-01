<script setup>
defineProps({ trend: String, pct: Number });
</script>

<template>
    <span v-if="trend === 'down'" class="text-saving small fw-medium" title="Price dropped recently">
        <i class="bi bi-arrow-down-right"></i><span v-if="pct !== null && pct !== undefined"> {{ Math.abs(pct).toFixed(1) }}%</span>
    </span>
    <span v-else-if="trend === 'up'" class="text-increase small fw-medium" title="Price increased recently">
        <i class="bi bi-arrow-up-right"></i><span v-if="pct !== null && pct !== undefined"> {{ Math.abs(pct).toFixed(1) }}%</span>
    </span>
    <span v-else class="text-subtle small" title="No recent change"><i class="bi bi-dash"></i></span>
</template>
