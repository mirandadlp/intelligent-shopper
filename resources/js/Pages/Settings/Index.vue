<script setup>
import { ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import { FREQUENCIES } from '@/utils/labels';

const props = defineProps({
    tab: String, mustVerifyEmail: Boolean, status: String, preferences: Object, retailers: Array, preferredRetailerIds: Array,
    excludedRetailerIds: Array, currencies: Array, frequencies: Array, notificationTypes: Object, timezones: Array,
});
const user = usePage().props.auth.user;
const tab = ref(props.tab || 'profile');
const p = props.preferences;

const profile = useForm({ name: user.name, email: user.email });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });
const prefs = useForm({
    currency: p.currency, country_code: p.country_code, region: p.region, city: p.city, postal_code: p.postal_code,
    latitude: p.latitude, longitude: p.longitude, tax_rate_override: p.tax_rate_override, memberships: p.memberships || [],
    first_time_customer_at: p.first_time_customer_at || [], default_monitoring_frequency: p.default_monitoring_frequency,
    theme: p.theme, wishlist_view: p.wishlist_view, preferred_retailer_ids: props.preferredRetailerIds,
});
const notif = useForm({
    notification_mode: p.notification_mode, notify_in_app: p.notify_in_app, notify_email: p.notify_email,
    min_price_drop_pct: p.min_price_drop_pct, quiet_hours_start: p.quiet_hours_start?.slice(0, 5) || null,
    quiet_hours_end: p.quiet_hours_end?.slice(0, 5) || null, timezone: p.timezone,
    notification_types: p.notification_types || Object.keys(props.notificationTypes),
});
const deleting = ref(false);
const deleteForm = useForm({ password: '' });
const verificationSent = ref(false);

function useMyLocation() {
    navigator.geolocation?.getCurrentPosition((pos) => {
        prefs.latitude = Number(pos.coords.latitude.toFixed(5));
        prefs.longitude = Number(pos.coords.longitude.toFixed(5));
    });
}
function savePrefs() {
    prefs.patch(route('settings.preferences'), {
        preserveScroll: true,
        onSuccess: () => {
            localStorage.setItem('iw-theme', prefs.theme);
            const t = prefs.theme === 'system' ? (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark') : prefs.theme;
            document.documentElement.setAttribute('data-bs-theme', t);
        },
    });
}
const tabs = { profile: 'Profile', shopping: 'Shopping preferences', notifications: 'Notifications', privacy: 'Privacy & data' };
</script>

<template>
    <Head title="Settings" />
    <PageHeader title="Settings" subtitle="Your account, shopping preferences and notifications." />

    <ul class="nav nav-pills gap-1 mb-4">
        <li v-for="(label, key) in tabs" :key="key" class="nav-item"><button class="nav-link" :class="{ active: tab === key }" @click="tab = key">{{ label }}</button></li>
    </ul>

    <!-- Profile -->
    <div v-show="tab === 'profile'" class="row g-4">
        <div class="col-lg-6">
            <form class="iw-card h-100" @submit.prevent="profile.patch(route('profile.update'), { preserveScroll: true })">
                <h2 class="iw-card-title mb-3">Profile information</h2>
                <div class="mb-3"><label class="form-label" for="s-name">Name</label><input id="s-name" v-model="profile.name" class="form-control" required autocomplete="name" /><InputError :message="profile.errors.name" /></div>
                <div class="mb-3"><label class="form-label" for="s-email">Email</label><input id="s-email" v-model="profile.email" type="email" class="form-control" required autocomplete="username" /><InputError :message="profile.errors.email" /></div>
                <div v-if="mustVerifyEmail && !user.email_verified_at" class="small mb-3">
                    Your email address is unverified.
                    <Link :href="route('verification.send')" method="post" as="button" class="btn btn-link btn-sm p-0" @click="verificationSent = true">Resend verification email</Link>
                </div>
                <button class="btn btn-primary" :disabled="profile.processing">Save</button>
                <span v-if="profile.recentlySuccessful" class="small text-saving ms-2">Saved.</span>
            </form>
        </div>
        <div class="col-lg-6">
            <form class="iw-card h-100" @submit.prevent="password.put(route('password.update'), { preserveScroll: true, onSuccess: () => password.reset() })">
                <h2 class="iw-card-title mb-3">Update password</h2>
                <div class="mb-3"><label class="form-label" for="s-cur">Current password</label><input id="s-cur" v-model="password.current_password" type="password" class="form-control" autocomplete="current-password" /><InputError :message="password.errors.current_password" /></div>
                <div class="mb-3"><label class="form-label" for="s-new">New password</label><input id="s-new" v-model="password.password" type="password" class="form-control" autocomplete="new-password" /><InputError :message="password.errors.password" /></div>
                <div class="mb-3"><label class="form-label" for="s-conf">Confirm password</label><input id="s-conf" v-model="password.password_confirmation" type="password" class="form-control" autocomplete="new-password" /></div>
                <button class="btn btn-primary" :disabled="password.processing">Update password</button>
                <span v-if="password.recentlySuccessful" class="small text-saving ms-2">Saved.</span>
            </form>
        </div>
    </div>

    <!-- Shopping -->
    <form v-show="tab === 'shopping'" class="iw-card" @submit.prevent="savePrefs">
        <div class="row g-4">
            <div class="col-lg-6">
                <h2 class="iw-card-title mb-3">Location & currency</h2>
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label" for="pf-cur">Preferred currency</label>
                        <select id="pf-cur" v-model="prefs.currency" class="form-select"><option v-for="c in currencies" :key="c" :value="c">{{ c }}</option></select>
                    </div>
                    <div class="col-6"><label class="form-label" for="pf-country">Country (ISO code)</label><input id="pf-country" v-model="prefs.country_code" maxlength="2" class="form-control text-uppercase" /><InputError :message="prefs.errors.country_code" /></div>
                    <div class="col-6"><label class="form-label" for="pf-region">State / province code</label><input id="pf-region" v-model="prefs.region" class="form-control text-uppercase" placeholder="e.g. CA, NY, ON" /></div>
                    <div class="col-6"><label class="form-label" for="pf-city">City</label><input id="pf-city" v-model="prefs.city" class="form-control" /></div>
                    <div class="col-6"><label class="form-label" for="pf-zip">ZIP / postal code</label><input id="pf-zip" v-model="prefs.postal_code" class="form-control" /><InputError :message="prefs.errors.postal_code" /></div>
                    <div class="col-6"><label class="form-label" for="pf-tax">Sales tax override (%)</label><input id="pf-tax" v-model="prefs.tax_rate_override" type="number" min="0" max="30" step="0.001" class="form-control" placeholder="Estimate automatically" /></div>
                    <div class="col-12">
                        <label class="form-label">Location for distance filters (optional)</label>
                        <div class="input-group">
                            <input v-model="prefs.latitude" type="number" step="0.00001" class="form-control" placeholder="Latitude" aria-label="Latitude" />
                            <input v-model="prefs.longitude" type="number" step="0.00001" class="form-control" placeholder="Longitude" aria-label="Longitude" />
                            <button type="button" class="btn btn-soft" @click="useMyLocation"><i class="bi bi-geo-alt"></i> Use mine</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <h2 class="iw-card-title mb-3">Retailers & memberships</h2>
                <div class="mb-3">
                    <label class="form-label" for="pf-pref">Preferred retailers</label>
                    <select id="pf-pref" v-model="prefs.preferred_retailer_ids" class="form-select" multiple size="4"><option v-for="r in retailers" :key="r.id" :value="r.id">{{ r.name }}</option></select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="pf-mem">Memberships / loyalty accounts (unlocks member-only codes)</label>
                    <select id="pf-mem" v-model="prefs.memberships" class="form-select" multiple size="3"><option v-for="r in retailers" :key="r.id" :value="r.id">{{ r.name }}</option></select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="pf-first">Retailers where I'd be a first-time customer</label>
                    <select id="pf-first" v-model="prefs.first_time_customer_at" class="form-select" multiple size="3"><option v-for="r in retailers" :key="r.id" :value="r.id">{{ r.name }}</option></select>
                </div>
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label" for="pf-freq">Default monitoring</label>
                        <select id="pf-freq" v-model="prefs.default_monitoring_frequency" class="form-select"><option v-for="f in frequencies" :key="f" :value="f">{{ FREQUENCIES[f] }}</option></select>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="pf-theme">Theme</label>
                        <select id="pf-theme" v-model="prefs.theme" class="form-select"><option value="dark">Dark</option><option value="light">Light</option><option value="system">System</option></select>
                    </div>
                </div>
                <p class="small text-muted mt-3 mb-0">Excluded retailers are managed on the <Link :href="route('retailers.index')">Retailers</Link> page ({{ excludedRetailerIds.length }} excluded).</p>
            </div>
        </div>
        <button class="btn btn-primary mt-4" :disabled="prefs.processing">Save preferences</button>
    </form>

    <!-- Notifications -->
    <form v-show="tab === 'notifications'" class="iw-card" @submit.prevent="notif.patch(route('settings.notifications'), { preserveScroll: true })">
        <div class="row g-4">
            <div class="col-lg-6">
                <h2 class="iw-card-title mb-3">Delivery</h2>
                <div class="mb-3">
                    <label class="form-label">Frequency</label>
                    <div class="d-flex flex-column gap-1">
                        <div v-for="(label, key) in { immediate: 'Immediately', daily_digest: 'Daily digest', weekly_digest: 'Weekly digest' }" :key="key" class="form-check">
                            <input :id="`nm-${key}`" v-model="notif.notification_mode" class="form-check-input" type="radio" :value="key" /><label class="form-check-label" :for="`nm-${key}`">{{ label }}</label>
                        </div>
                    </div>
                </div>
                <div class="form-check form-switch"><input id="n-app" v-model="notif.notify_in_app" class="form-check-input" type="checkbox" /><label class="form-check-label" for="n-app">In-app notifications</label></div>
                <div class="form-check form-switch mb-3"><input id="n-mail" v-model="notif.notify_email" class="form-check-input" type="checkbox" /><label class="form-check-label" for="n-mail">Email notifications</label></div>
                <div class="row g-3">
                    <div class="col-6"><label class="form-label" for="n-min">Minimum price drop (%)</label><input id="n-min" v-model="notif.min_price_drop_pct" type="number" min="0" max="90" step="0.5" class="form-control" /></div>
                    <div class="col-6">
                        <label class="form-label" for="n-tz">Timezone</label>
                        <select id="n-tz" v-model="notif.timezone" class="form-select"><option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option></select>
                    </div>
                    <div class="col-6"><label class="form-label" for="n-qs">Quiet hours from</label><input id="n-qs" v-model="notif.quiet_hours_start" type="time" class="form-control" /></div>
                    <div class="col-6"><label class="form-label" for="n-qe">Quiet hours until</label><input id="n-qe" v-model="notif.quiet_hours_end" type="time" class="form-control" /><InputError :message="notif.errors.quiet_hours_end" /></div>
                </div>
                <p class="small text-muted mt-2 mb-0">Emails held during quiet hours are sent once they end.</p>
            </div>
            <div class="col-lg-6">
                <h2 class="iw-card-title mb-3">Alert types</h2>
                <div v-for="(label, key) in notificationTypes" :key="key" class="form-check form-switch">
                    <input :id="`nt-${key}`" v-model="notif.notification_types" class="form-check-input" type="checkbox" :value="key" /><label class="form-check-label" :for="`nt-${key}`">{{ label }}</label>
                </div>
            </div>
        </div>
        <button class="btn btn-primary mt-4" :disabled="notif.processing">Save notification settings</button>
    </form>

    <!-- Privacy -->
    <div v-show="tab === 'privacy'" class="row g-4">
        <div class="col-lg-6">
            <div class="iw-card h-100">
                <h2 class="iw-card-title mb-2">Export your data</h2>
                <p class="text-muted small">Download everything stored about you — profile, preferences, wishlist, alerts, saved filters, purchases and notifications — as JSON.</p>
                <a :href="route('settings.export')" class="btn btn-soft"><i class="bi bi-download me-1"></i> Download export</a>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="iw-card h-100">
                <h2 class="iw-card-title mb-2">Delete account</h2>
                <p class="text-muted small">Permanently deletes your account, wishlist, preferences, alerts and notifications. This cannot be undone.</p>
                <button class="btn btn-outline-soft text-increase" @click="deleting = true"><i class="bi bi-trash me-1"></i> Delete account</button>
            </div>
        </div>
        <div class="col-12 small text-muted">We never store payment card information. Prices are collected only from authorized data sources and published structured data.</div>
    </div>

    <Modal :show="deleting" title="Delete your account?" @close="deleting = false">
        <p class="small text-muted">Enter your password to confirm permanent deletion.</p>
        <input v-model="deleteForm.password" type="password" class="form-control" placeholder="Password" aria-label="Password" autocomplete="current-password" />
        <InputError :message="deleteForm.errors.password" />
        <template #footer>
            <button class="btn btn-soft" @click="deleting = false">Cancel</button>
            <button class="btn btn-primary" style="--bs-btn-bg: var(--iw-increase); --bs-btn-border-color: var(--iw-increase); --bs-btn-color: #fff" :disabled="deleteForm.processing" @click="deleteForm.delete(route('profile.destroy'), { preserveScroll: true })">Delete permanently</button>
        </template>
    </Modal>
</template>
