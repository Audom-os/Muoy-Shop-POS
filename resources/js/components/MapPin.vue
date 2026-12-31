<script setup>
defineProps({ lifted: { type: Boolean, default: false } });
</script>

<template>
    <!-- Laid over the middle of a map, with its point on the exact centre. -->
    <div class="pointer-events-none absolute top-1/2 left-1/2" aria-hidden="true">
        <span class="absolute -translate-1/2 rounded-full bg-black/35 transition-all" :class="lifted ? 'size-2' : 'h-1.5 w-3 blur-[1px]'" />
        <svg viewBox="0 0 32 42" width="40" height="52" class="absolute bottom-0 -translate-x-1/2 drop-shadow transition-transform duration-150" :class="lifted && '-translate-y-2.5'"><path d="M16 41C27 27 31 21 31 15.5a15 15 0 0 0-30 0C1 21 5 27 16 41z" fill="#0b0b0c" stroke="#fff" stroke-width="1.5" /><circle cx="16" cy="15.5" r="5.5" fill="#fff" /></svg>
    </div>
</template>
