<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';

const form = useForm({ password: '' });
const submit = () => form.post(route('password.confirm'), { onFinish: () => form.reset() });
</script>

<template>
    <Head title="Confirm password" />
    <GuestLayout title="Confirm your password" subtitle="This is a secure area. Please confirm your password to continue.">
        <form @submit.prevent="submit">
            <div class="mb-4">
                <label for="password" class="form-label">Password</label>
                <input id="password" v-model="form.password" type="password" class="form-control" required autofocus autocomplete="current-password" />
                <InputError :message="form.errors.password" />
            </div>
            <button class="btn btn-primary w-100" :disabled="form.processing">Confirm</button>
        </form>
    </GuestLayout>
</template>
