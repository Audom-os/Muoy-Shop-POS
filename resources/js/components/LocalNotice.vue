<script setup>
import { useRoute } from 'vue-router';
import { lookForUpdate, mustReplace } from '../phoneApp';

// The shop sells online. The copy on this computer has its own data, so a sale made here would be lost to the shop.
const ONLINE = 'https://muoyshop.com';
const local = ['127.0.0.1', 'localhost'].includes(location.hostname);
const route = useRoute();
</script>

<template>
    <p v-if="local" class="no-print shrink-0 bg-warn-bg px-4 py-2 text-center text-[15px] text-warn sm:px-6">
        នេះជាច្បាប់សាកលើម៉ាស៊ីននេះ។ ការលក់ និងការបញ្ជាទិញពិតនៅ <a :href="ONLINE + route.path" class="font-bold underline underline-offset-4">muoyshop.com</a>
    </p>
    <div v-if="mustReplace" class="no-print flex shrink-0 items-center justify-between gap-3 bg-warn-bg px-4 py-2 text-[15px] text-warn sm:px-6">
        <span>មាន App ថ្មី។ ទាញយក រួចដំឡើងពីលើ App នេះ</span>
        <button type="button" class="btn btn-dark px-4" @click="lookForUpdate">ទាញយក</button>
    </div>
</template>
