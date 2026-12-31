<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import { adminHome, auth } from '../../store';

const route = useRoute();
const router = useRouter();
// Only the email is kept on this device, never the password (the browser can offer to save that).
const REMEMBERED = 'muoy-login-email';
const remembered = localStorage.getItem(REMEMBERED) ?? '';
const form = reactive({ email: remembered, password: '', remember: true });
const error = ref('');
const busy = ref(false);

async function submit() {
    busy.value = true;
    error.value = '';
    try {
        auth.user = (await api.post('login', form)).user;
        auth.checked = true;
        if (form.remember) localStorage.setItem(REMEMBERED, form.email);
        else localStorage.removeItem(REMEMBERED);
        const next = String(route.query.next ?? '');
        router.replace(/^\/admin(\/|$|\?)/.test(next) ? next : adminHome());
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-mist p-4">
        <div class="panel w-full max-w-sm p-7">
            <img src="/images/logo-full.png" alt="Muoy Shop — Fashion & accessories" width="1000" height="609" class="mx-auto w-48">
            <h1 class="mt-6 mb-4 text-center text-lg">ចូលគ្រប់គ្រងហាង</h1>
            <form class="space-y-4" @submit.prevent="submit">
                <FormField v-slot="{ id }" label="អ៊ីមែល"><input :id="id" v-model="form.email" type="email" class="field" autocomplete="username" :autofocus="!remembered" required></FormField>
                <FormField v-slot="{ id }" label="ពាក្យសម្ងាត់"><input :id="id" v-model="form.password" type="password" class="field" autocomplete="current-password" :autofocus="!!remembered" required></FormField>
                <label class="flex items-center gap-2 text-[15px]"><input v-model="form.remember" type="checkbox" class="size-4 accent-ink">ចងចាំខ្ញុំ</label>
                <p v-if="error" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">{{ error }}</p>
                <button class="btn btn-dark w-full" :disabled="busy">{{ busy ? 'កំពុងចូល…' : 'ចូល' }}</button>
            </form>
            <p class="mt-5 text-center text-[15px]"><RouterLink :to="{ name: 'home' }" class="link">ត្រឡប់ទៅ Website</RouterLink></p>
        </div>
    </div>
</template>
