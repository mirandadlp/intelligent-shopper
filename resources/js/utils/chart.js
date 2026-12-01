import {
    ArcElement, CategoryScale, Chart, DoughnutController, Filler, Legend, LinearScale, LineController,
    LineElement, PointElement, TimeScale, Tooltip,
} from 'chart.js';

Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, TimeScale, Filler, Tooltip, Legend, DoughnutController, ArcElement);

export function cssVar(name) {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

/** Lime-led palette from the design reference, extended with neutrals for multi-series charts. */
export function palette() {
    return [cssVar('--iw-accent'), '#eefbd3', cssVar('--iw-accent-2'), cssVar('--iw-accent-3'), '#8ab4ff', '#f5b841', '#b9b9b4', '#ff8f8f'];
}

export function baseOptions() {
    const grid = cssVar('--iw-chart-grid');
    const muted = cssVar('--iw-muted');
    Chart.defaults.font.family = 'Poppins, system-ui, sans-serif';
    Chart.defaults.color = muted;
    return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: false, labels: { usePointStyle: true, boxWidth: 8, color: muted } },
            tooltip: {
                backgroundColor: cssVar('--iw-surface-3'),
                titleColor: cssVar('--iw-text'),
                bodyColor: cssVar('--iw-text'),
                borderColor: cssVar('--iw-border'),
                borderWidth: 1,
                padding: 10,
                cornerRadius: 10,
            },
        },
        scales: {
            x: { grid: { display: false }, ticks: { color: muted, maxRotation: 0, autoSkipPadding: 18 }, border: { display: false } },
            y: { grid: { color: grid }, ticks: { color: muted }, border: { display: false } },
        },
    };
}

export { Chart };
