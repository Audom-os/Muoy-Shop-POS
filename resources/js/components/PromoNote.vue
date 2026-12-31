<script setup>
import { PROMO } from '../promo';

/** Under a cart line of an item on the promotion: what is free already, or that one more would be. */
defineProps({ item: { type: Object, required: true }, promo: { type: Object, required: true } }); // promo: see freePieces()
</script>

<template>
    <p v-if="item.promo" class="num text-sm font-medium text-good">{{ PROMO }}<template v-if="promo.free.get(item.id)"> · ឥតគិតថ្លៃ {{ promo.free.get(item.id) }}</template><template v-if="promo.almost.has(item.family)"> · យក 1 ទៀត មិនគិតថ្លៃ</template></p>
</template>
