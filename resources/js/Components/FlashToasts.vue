<script setup>
import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const toasts = ref([]);
let id = 0;

function push(message, tone) {
    const toast = { id: ++id, message, tone };
    toasts.value.push(toast);
    setTimeout(() => dismiss(toast.id), 5000);
}
function dismiss(tid) {
    toasts.value = toasts.value.filter((t) => t.id !== tid);
}

watch(() => page.props.flash, (flash) => {
    if (!flash) return;
    if (flash.success) push(flash.success, 'success');
    if (flash.error) push(flash.error, 'danger');
    if (flash.info) push(flash.info, 'info');
}, { immediate: true, deep: true });

defineExpose({ push });
</script>

<template>
    <div class="iw-toast-stack" aria-live="polite" role="status">
        <div v-for="t in toasts" :key="t.id" class="iw-toast">
            <i class="bi mt-1" :class="{ 'bi-check-circle-fill text-saving': t.tone === 'success', 'bi-exclamation-triangle-fill text-increase': t.tone === 'danger', 'bi-info-circle-fill text-muted': t.tone === 'info' }"></i>
            <div class="flex-grow-1 small">{{ t.message }}</div>
            <button class="btn-close btn-close-sm" aria-label="Dismiss" @click="dismiss(t.id)"></button>
        </div>
    </div>
</template>
