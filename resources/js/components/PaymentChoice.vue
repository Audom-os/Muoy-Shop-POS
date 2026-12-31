<script setup>
import { computed } from 'vue';
import { ORDER_PAYMENTS } from '../format';
import { PAYWAY, paywayMethods } from '../payway';
import Icon from './Icon.vue';

const model = defineModel({ type: String, required: true });
// ABA's methods come first, as its guideline asks. Without them the shop sends a QR itself.
const choices = computed(() => [
    ...(paywayMethods.value.length ? paywayMethods.value : ['transfer']).map((k) => [k, PAYWAY[k] ?? { title: ORDER_PAYMENTS[k][0], text: ORDER_PAYMENTS[k][1] }]),
    ['cod', { title: ORDER_PAYMENTS.cod[0], text: ORDER_PAYMENTS.cod[1] }],
]);
</script>

<template>
    <fieldset>
        <legend class="label">បង់ប្រាក់</legend>
        <div class="space-y-2">
            <label v-for="[key, c] in choices" :key="key" class="flex min-h-16 cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2.5 has-focus-visible:outline-2" :class="model === key ? 'border-ink outline-1 outline-ink' : 'border-line'">
                <img v-if="c.icon" :src="`/images/pay/${c.icon}`" alt="" width="40" height="40" class="size-10 shrink-0 rounded-lg">
                <span v-else class="flex size-10 shrink-0 items-center justify-center rounded-lg text-white" :class="key === 'cards' ? 'bg-[#005d7a]' : 'bg-ink'"><Icon :name="{ cards: 'card', cod: 'box' }[key] ?? 'send'" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block font-medium">{{ c.title }}</span>
                    <span v-if="c.logos" class="mt-1 flex gap-1"><img v-for="[file, name] in c.logos" :key="file" :src="`/images/pay/${file}.png`" :alt="name" class="h-5 w-auto"></span>
                    <span v-else class="mt-1 block text-sm leading-snug text-[#697386]">{{ c.text }}</span>
                </span>
                <input v-model="model" type="radio" name="payment" :value="key" class="size-4 shrink-0 accent-ink">
            </label>
        </div>
    </fieldset>
</template>
