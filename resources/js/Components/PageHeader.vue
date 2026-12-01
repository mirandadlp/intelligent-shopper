<script setup>
defineProps({ title: String, subtitle: String });
</script>

<template>
    <header class="iw-page-header">
        <div class="min-w-0">
            <slot name="eyebrow" />
            <h1>{{ title }}</h1>
            <p v-if="subtitle">{{ subtitle }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center"><slot /></div>
    </header>
</template>
