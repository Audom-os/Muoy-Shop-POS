<script setup>
import { toasts } from './store';
</script>

<template>
    <RouterView />
    <div class="no-print pointer-events-none fixed inset-x-4 bottom-5 z-50 flex flex-col items-center gap-2" role="status" aria-live="polite">
        <p v-for="t in toasts" :key="t.id" class="max-w-md rounded-lg px-4 py-2.5 text-[15px] text-white shadow-lg" :class="t.bad ? 'bg-bad' : 'bg-ink'">
            {{ t.text }}
        </p>
    </div>
</template>
