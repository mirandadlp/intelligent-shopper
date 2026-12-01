<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';

const props = defineProps({ status: String });
const form = useForm({});
const sent = computed(() => props.status === 'verification-link-sent');
</script>

<template>
    <Head title="Verify email" />
    <GuestLayout title="Verify your email" subtitle="Before you start, please confirm your email address using the link we just sent you.">
        <div v-if="sent" class="alert alert-success small">A new verification link has been sent to your email address.</div>
        <form @submit.prevent="form.post(route('verification.send'))" class="d-flex justify-content-between align-items-center">
            <button class="btn btn-primary" :disabled="form.processing">Resend email</button>
            <Link :href="route('logout')" method="post" as="button" class="btn btn-link">Log out</Link>
        </form>
    </GuestLayout>
</template>
