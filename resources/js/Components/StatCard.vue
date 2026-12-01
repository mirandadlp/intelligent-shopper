<script setup>
defineProps({ label: String, value: [String, Number], hint: String, accent: Boolean, icon: String });
</script>

<template>
    <div class="iw-card iw-stat h-100">
        <div class="d-flex justify-content-between align-items-start">
            <div class="iw-stat-label">{{ label }}</div>
            <i v-if="icon" class="bi text-muted" :class="icon" aria-hidden="true"></i>
        </div>
        <div class="iw-stat-value tabular" :class="{ 'text-accent': accent }">{{ value }}</div>
        <div v-if="hint || $slots.default" class="iw-stat-hint"><slot>{{ hint }}</slot></div>
    </div>
</template>
