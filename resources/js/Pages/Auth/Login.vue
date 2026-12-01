<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';

defineProps({ canResetPassword: Boolean, status: String });
const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post(route('login'), { onFinish: () => form.reset('password') });
</script>

<template>
    <Head title="Log in" />
    <GuestLayout title="Welcome back" subtitle="Sign in to your shopping intelligence dashboard.">
        <div v-if="status" class="alert alert-success small">{{ status }}</div>
        <form @submit.prevent="submit" novalidate>
            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input id="email" v-model="form.email" type="email" class="form-control" required autofocus autocomplete="username" />
                <InputError :message="form.errors.email" />
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password</label>
                <input id="password" v-model="form.password" type="password" class="form-control" required autocomplete="current-password" />
                <InputError :message="form.errors.password" />
            </div>
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="form-check">
                    <input id="remember" v-model="form.remember" type="checkbox" class="form-check-input" />
                    <label for="remember" class="form-check-label small">Remember me</label>
                </div>
                <Link v-if="canResetPassword" :href="route('password.request')" class="small">Forgot password?</Link>
            </div>
            <button class="btn btn-primary w-100" :disabled="form.processing">Log in</button>
            <p class="text-center small text-muted mt-4 mb-0">New here? <Link :href="route('register')">Create an account</Link></p>
        </form>
    </GuestLayout>
</template>
