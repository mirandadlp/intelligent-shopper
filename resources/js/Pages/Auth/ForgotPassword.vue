<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';

defineProps({ status: String });
const form = useForm({ email: '' });
</script>

<template>
    <Head title="Forgot password" />
    <GuestLayout title="Reset your password" subtitle="Enter your email and we'll send you a reset link.">
        <div v-if="status" class="alert alert-success small">{{ status }}</div>
        <form @submit.prevent="form.post(route('password.email'))">
            <div class="mb-4">
                <label for="email" class="form-label">Email</label>
                <input id="email" v-model="form.email" type="email" class="form-control" required autofocus autocomplete="username" />
                <InputError :message="form.errors.email" />
            </div>
            <button class="btn btn-primary w-100" :disabled="form.processing">Email reset link</button>
        </form>
    </GuestLayout>
</template>
