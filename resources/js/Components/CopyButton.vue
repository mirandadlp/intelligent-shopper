<script setup>
import { ref } from 'vue';

const props = defineProps({ text: String, label: { type: String, default: 'Copy' } });
const copied = ref(false);
async function copy() {
    try {
        await navigator.clipboard.writeText(props.text);
    } catch {
        const ta = document.createElement('textarea');
        ta.value = props.text;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
    }
    copied.value = true;
    setTimeout(() => (copied.value = false), 1800);
}
</script>

<template>
    <button type="button" class="btn btn-sm" :class="copied ? 'btn-primary' : 'btn-soft'" @click="copy" :aria-label="`Copy code ${text}`">
        <i class="bi" :class="copied ? 'bi-check2' : 'bi-clipboard'"></i> {{ copied ? 'Copied' : label }}
    </button>
</template>
