<script setup>
/** Under a cart line of an item on a promotion: what is free already, or what more would be. */
defineProps({ item: { type: Object, required: true }, promo: { type: Object, required: true } }); // promo: see freePieces()
</script>

<template>
    <p v-if="item.promo" class="num text-sm font-medium text-bad">{{ item.promo.name }}<template v-if="promo.free.get(item.id)"> · ឥតគិតថ្លៃ {{ promo.free.get(item.id) }}</template><template v-if="promo.more.get(item.id)"> · យក {{ promo.more.get(item.id) }} ទៀតក្នុងប្រភេទដូចគ្នា ថែមមុខថោកជាងគេ</template></p>
</template>
