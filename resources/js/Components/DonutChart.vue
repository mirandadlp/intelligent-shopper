<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Chart, cssVar, palette } from '@/utils/chart';

const props = defineProps({
    items: { type: Array, default: () => [] }, // [{ name, value }]
    size: { type: Number, default: 240 },
    currency: { type: String, default: 'USD' },
});
const canvas = ref(null);
let chart = null;

function build() {
    chart?.destroy();
    const colors = palette();
    chart = new Chart(canvas.value, {
        type: 'doughnut',
        data: {
            labels: props.items.map((i) => i.name),
            datasets: [{
                data: props.items.map((i) => i.value),
                backgroundColor: props.items.map((_, i) => colors[i % colors.length]),
                borderColor: cssVar('--iw-surface'),
                borderWidth: 0,
                spacing: 0,
            }],
        },
        options: {
            cutout: '50%',
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: cssVar('--iw-surface-3'), titleColor: cssVar('--iw-text'), bodyColor: cssVar('--iw-text'),
                    callbacks: { label: (c) => ` ${new Intl.NumberFormat(undefined, { style: 'currency', currency: props.currency }).format(c.parsed)}` },
                },
            },
        },
    });
}
const rebuild = () => build();
onMounted(() => { build(); window.addEventListener('iw-theme-change', rebuild); });
onBeforeUnmount(() => { chart?.destroy(); window.removeEventListener('iw-theme-change', rebuild); });
watch(() => props.items, build, { deep: true });

defineExpose({ colors: palette });
</script>

<template>
    <div :style="{ width: `${size}px`, maxWidth: '100%' }">
        <canvas ref="canvas" role="img" aria-label="Breakdown chart"></canvas>
    </div>
</template>
