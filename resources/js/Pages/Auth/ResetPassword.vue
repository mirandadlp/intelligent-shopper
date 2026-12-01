<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';

const props = defineProps({ email: String, token: String });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const submit = () => form.post(route('password.store'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head title="Reset password" />
    <GuestLayout title="Choose a new password">
        <form @submit.prevent="submit">
            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input id="email" v-model="form.email" type="email" class="form-control" required autocomplete="username" />
                <InputError :message="form.errors.email" />
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">New password</label>
                <input id="password" v-model="form.password" type="password" class="form-control" required autocomplete="new-password" />
                <InputError :message="form.errors.password" />
            </div>
            <div class="mb-4">
                <label for="password_confirmation" class="form-label">Confirm password</label>
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="form-control" required autocomplete="new-password" />
                <InputError :message="form.errors.password_confirmation" />
            </div>
            <button class="btn btn-primary w-100" :disabled="form.processing">Reset password</button>
        </form>
    </GuestLayout>
</template>
