<script setup>
defineProps({ message: String });
</script>

<template>
    <div v-show="message" class="small text-increase mt-1">{{ message }}</div>
</template>
