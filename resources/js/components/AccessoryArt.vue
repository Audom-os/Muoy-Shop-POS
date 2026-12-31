<script setup>
/** Line drawings used for categories in Admin and for products without a photo. */
defineProps({ icon: { type: String, default: 'other' } });
</script>

<template>
    <svg viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <g v-if="icon === 'necklace'">
            <path d="M24 8c-6 30 4 54 26 62 22-8 32-32 26-62" />
            <circle cx="50" cy="73" r="3" />
            <path d="M50 76l9 9-9 11-9-11z" fill="currentColor" />
        </g>
        <g v-else-if="icon === 'bracelet'">
            <ellipse cx="50" cy="52" rx="36" ry="30" stroke-width="9" pathLength="16" stroke-dasharray="0.01 0.99" />
            <path d="M50 82v7" />
            <circle cx="50" cy="93" r="4" fill="currentColor" />
        </g>
        <g v-else-if="icon === 'ring'">
            <circle cx="50" cy="64" r="28" />
            <circle cx="50" cy="64" r="21" />
            <path d="M38 14h24l9 10-21 18-21-18z" fill="currentColor" />
            <path d="M29 24h42M42 24l8 18 8-18" stroke="#fff" stroke-width="1.8" />
        </g>
        <g v-else-if="icon === 'earrings'">
            <path d="M28 14c-6 0-8 8-2 10l2 6M72 14c-6 0-8 8-2 10l2 6" />
            <circle cx="28" cy="46" r="16" /><circle cx="72" cy="46" r="16" />
            <path d="M28 62v8M72 62v8" />
            <circle cx="28" cy="78" r="7" fill="currentColor" /><circle cx="72" cy="78" r="7" fill="currentColor" />
        </g>
        <g v-else-if="icon === 'watch'">
            <path d="M37 31L40 6h20l3 25M37 69l3 25h20l3-25" fill="currentColor" />
            <circle cx="50" cy="50" r="24" fill="#fff" />
            <circle cx="50" cy="50" r="18" stroke-width="1.6" />
            <path d="M50 39v11l8 5M75 50h4" />
        </g>
        <g v-else-if="icon === 'glasses'">
            <path d="M8 44c0-7 5-9 16-9s18 2 18 9c0 13-6 21-17 21S8 57 8 44zM58 44c0-7 7-9 18-9s16 2 16 9c0 13-6 21-17 21S58 57 58 44z" fill="currentColor" />
            <path d="M42 43c4-5 12-5 16 0M8 42l-4-6M92 42l4-6" />
            <path d="M17 43l7-3M67 43l7-3" stroke="#fff" />
        </g>
        <g v-else-if="icon === 'bag'">
            <path d="M34 40V26c0-20 32-20 32 0v14" />
            <path d="M18 40h64l6 50H12z" />
            <path d="M16 54h68l-2-14H18z" fill="currentColor" />
            <path d="M45 54v9h10v-9" fill="#fff" />
        </g>
        <g v-else-if="icon === 'hat'">
            <path d="M16 62c0-26 14-40 34-40s34 14 34 40" />
            <path d="M50 22c-9 9-12 22-12 38M50 22c9 9 12 22 12 38" stroke-width="1.6" />
            <circle cx="50" cy="20" r="3" fill="currentColor" />
            <path d="M12 62c22-8 54-8 76 0 4 6 6 11 5 15-24-11-62-11-86 0-1-4 1-9 5-15z" fill="currentColor" />
        </g>
        <g v-else-if="icon === 'belt'">
            <path d="M4 40h26M56 40h40M4 60h26M56 60h40" />
            <rect x="28" y="30" width="30" height="40" rx="5" stroke-width="5" />
            <path d="M34 50h28" stroke-width="4" />
            <path d="M72 50h.01M82 50h.01" stroke-width="5" />
        </g>
        <g v-else-if="icon === 'clip'">
            <path d="M50 26c-20 0-34 12-36 34l8 14 6-12 8 14 6-13 8 14 8-14 6 13 8-14 6 12 8-14c-2-22-16-34-36-34z" fill="currentColor" />
            <path d="M38 24c0-12 24-12 24 0" />
            <circle cx="50" cy="42" r="5" fill="#fff" />
        </g>
        <g v-else-if="icon === 'keychain'">
            <circle cx="50" cy="24" r="17" />
            <path d="M50 41v6M50 53v6" stroke-width="5" />
            <path d="M50 92c-28-16-22-34-10-34 6 0 10 6 10 6s4-6 10-6c12 0 18 18-10 34z" fill="currentColor" />
        </g>
        <g v-else-if="icon === 'socks'">
            <path d="M40 10h28v44c0 6-2 9-6 13L44 85c-12 12-32-4-20-17l16-18z" />
            <path d="M40 10h28v13H40zM24 68c-12 13 8 29 20 17l5-5c-3-10-12-18-20-17z" fill="currentColor" />
        </g>
        <g v-else-if="icon === 'cream'">
            <path d="M40 8h20v14H40z" fill="currentColor" />
            <path d="M44 22v8M56 22v8M32 42c0-8 5-12 12-12h12c7 0 12 4 12 12v44c0 4-2 6-6 6H38c-4 0-6-2-6-6z" />
            <path d="M32 54h36v22H32z" fill="currentColor" />
        </g>
        <g v-else-if="icon === 'toy'">
            <circle cx="27" cy="24" r="11" fill="currentColor" /><circle cx="73" cy="24" r="11" fill="currentColor" />
            <path d="M50 16c20 0 32 14 32 32S70 84 50 84 18 66 18 48s12-32 32-32z" fill="#fff" />
            <path d="M37 44h.01M63 44h.01" stroke-width="7" />
            <ellipse cx="50" cy="62" rx="14" ry="11" /><path d="M46 58h8l-4 4z" fill="currentColor" />
        </g>
        <g v-else>
            <path d="M50 14l9 25 26 1-21 16 8 26-22-15-22 15 8-26-21-16 26-1z" />
        </g>
    </svg>
</template>
