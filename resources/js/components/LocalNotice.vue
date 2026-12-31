<script setup>
import { useRoute } from 'vue-router';

// The shop sells online. The copy on this computer has its own data, so a sale made here would be lost to the shop.
const ONLINE = 'https://muoy-shop.vercel.app';
const local = ['127.0.0.1', 'localhost'].includes(location.hostname);
const route = useRoute();
</script>

<template>
    <p v-if="local" class="no-print shrink-0 bg-warn-bg px-4 py-2 text-center text-[15px] text-warn sm:px-6">
        នេះជាច្បាប់សាកលើម៉ាស៊ីននេះ។ ការលក់ និងការបញ្ជាទិញពិតនៅ <a :href="ONLINE + route.path" class="font-bold underline underline-offset-4">muoy-shop.vercel.app</a>
    </p>
</template>
