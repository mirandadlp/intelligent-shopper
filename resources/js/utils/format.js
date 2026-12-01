// Formatting helpers shared by all pages.
import { usePage } from '@inertiajs/vue3';

export function userCurrency() {
    try {
        return usePage().props.preferences?.currency || 'USD';
    } catch {
        return 'USD';
    }
}

export function money(value, currency = null, opts = {}) {
    if (value === null || value === undefined || value === '') return '—';
    const cur = currency || userCurrency();
    try {
        return new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency: cur,
            minimumFractionDigits: opts.compact ? 0 : 2,
            maximumFractionDigits: opts.compact ? 0 : 2,
        }).format(Number(value));
    } catch {
        return `${cur} ${Number(value).toFixed(2)}`;
    }
}

export function pct(value, digits = 0, signed = false) {
    if (value === null || value === undefined) return '—';
    const n = Number(value);
    const s = `${Math.abs(n).toFixed(digits)}%`;
    if (!signed) return s;
    return n > 0 ? `+${s}` : n < 0 ? `−${s}` : s;
}

export function date(value, opts = { month: 'short', day: 'numeric', year: 'numeric' }) {
    if (!value) return '—';
    const d = /^\d{4}-\d{2}-\d{2}$/.test(value) ? new Date(`${value}T00:00:00`) : new Date(value);
    return d.toLocaleDateString(undefined, opts);
}

export function dateTime(value) {
    if (!value) return '—';
    return new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
}

export function relative(value) {
    if (!value) return 'never';
    const diff = (new Date(value).getTime() - Date.now()) / 1000;
    const abs = Math.abs(diff);
    const rtf = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
    const units = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60]];
    for (const [unit, secs] of units) {
        if (abs >= secs) return rtf.format(Math.round(diff / secs), unit);
    }
    return 'just now';
}

export function daysUntil(value) {
    if (!value) return null;
    return Math.ceil((new Date(value).getTime() - Date.now()) / 86400000);
}

export function initials(name = '') {
    return name.split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0].toUpperCase()).join('') || '?';
}

export function titleCase(s = '') {
    return String(s).replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}
