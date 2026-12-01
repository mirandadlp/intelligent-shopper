<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';

const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });
const submit = () => form.post(route('register'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head title="Create account" />
    <GuestLayout title="Create your account" subtitle="Track prices, discounts and the best time to buy.">
        <form @submit.prevent="submit" novalidate>
            <div class="mb-3">
                <label for="name" class="form-label">Name</label>
                <input id="name" v-model="form.name" class="form-control" required autofocus autocomplete="name" />
                <InputError :message="form.errors.name" />
            </div>
            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input id="email" v-model="form.email" type="email" class="form-control" required autocomplete="username" />
                <InputError :message="form.errors.email" />
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password</label>
                <input id="password" v-model="form.password" type="password" class="form-control" required autocomplete="new-password" />
                <InputError :message="form.errors.password" />
            </div>
            <div class="mb-4">
                <label for="password_confirmation" class="form-label">Confirm password</label>
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="form-control" required autocomplete="new-password" />
                <InputError :message="form.errors.password_confirmation" />
            </div>
            <button class="btn btn-primary w-100" :disabled="form.processing">Create account</button>
            <p class="text-center small text-muted mt-4 mb-0">Already registered? <Link :href="route('login')">Log in</Link></p>
        </form>
    </GuestLayout>
</template>
