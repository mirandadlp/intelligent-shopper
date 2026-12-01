<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { baseOptions, Chart, cssVar, palette } from '@/utils/chart';

/**
 * datasets: [{ label, points: [{ x: 'YYYY-MM-DD', y: Number }] }]
 * Only real data points are drawn — gaps are left as gaps (spanGaps: false).
 */
const props = defineProps({
    datasets: { type: Array, default: () => [] },
    height: { type: Number, default: 280 },
    currency: { type: String, default: 'USD' },
    fill: { type: Boolean, default: true },
    legend: { type: Boolean, default: false },
    referenceLines: { type: Array, default: () => [] }, // [{ label, value, color }]
});
const canvas = ref(null);
let chart = null;

function fmt(v) {
    try {
        return new Intl.NumberFormat(undefined, { style: 'currency', currency: props.currency, maximumFractionDigits: 0 }).format(v);
    } catch {
        return v;
    }
}

function build() {
    chart?.destroy();
    const colors = palette();
    const labels = [...new Set(props.datasets.flatMap((d) => d.points.map((p) => p.x)))].sort();
    const ctx = canvas.value.getContext('2d');

    const datasets = props.datasets.map((d, i) => {
        const color = d.color || colors[i % colors.length];
        const map = new Map(d.points.map((p) => [p.x, p.y]));
        let background = 'transparent';
        if (props.fill && i === 0) {
            const g = ctx.createLinearGradient(0, 0, 0, props.height);
            g.addColorStop(0, color + '55');
            g.addColorStop(1, color + '00');
            background = g;
        }
        return {
            label: d.label,
            data: labels.map((l) => (map.has(l) ? map.get(l) : null)),
            borderColor: color,
            backgroundColor: background,
            fill: props.fill && i === 0,
            tension: 0.35,
            borderWidth: 2.5,
            pointRadius: labels.length > 40 ? 0 : 3,
            pointHoverRadius: 5,
            pointBackgroundColor: color,
            spanGaps: true,
        };
    });

    for (const ref of props.referenceLines) {
        datasets.push({
            label: ref.label,
            data: labels.map(() => ref.value),
            borderColor: ref.color || cssVar('--iw-warning'),
            borderDash: [6, 6],
            borderWidth: 1.5,
            pointRadius: 0,
            fill: false,
        });
    }

    const options = baseOptions();
    options.plugins.legend.display = props.legend || props.referenceLines.length > 0;
    options.plugins.tooltip.callbacks = { label: (c) => `${c.dataset.label}: ${fmt(c.parsed.y)}` };
    options.scales.y.ticks.callback = (v) => fmt(v);
    options.scales.x.ticks.callback = function (val) {
        const l = this.getLabelForValue(val);
        return new Date(`${l}T00:00:00`).toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
    };

    chart = new Chart(canvas.value, { type: 'line', data: { labels, datasets }, options });
}

const rebuild = () => build();
onMounted(() => {
    build();
    window.addEventListener('iw-theme-change', rebuild);
});
onBeforeUnmount(() => {
    chart?.destroy();
    window.removeEventListener('iw-theme-change', rebuild);
});
watch(() => [props.datasets, props.referenceLines], build, { deep: true });
</script>

<template>
    <div :style="{ height: `${height}px`, position: 'relative' }">
        <canvas ref="canvas" role="img" aria-label="Price history chart"></canvas>
    </div>
</template>
