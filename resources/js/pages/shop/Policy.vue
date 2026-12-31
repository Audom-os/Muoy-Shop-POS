<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { COURIERS, usd } from '../../format';
import { shop } from '../../store';

const route = useRoute();
const s = computed(() => shop.settings);
const days = computed(() => Number(s.value.return_days || 0));
const fees = computed(() => [['ក្នុងសៀមរាប', s.value.delivery_siem_reap], ...Object.entries(COURIERS).map(([key, name]) => [`តាមខេត្ត · ${name}`, s.value[`delivery_${key}`]])]
    .map(([area, fee]) => [area, fee === '' || fee == null ? 'ហាងនឹងប្រាប់ពេលបញ្ជាក់ការបញ្ជាទិញ' : Number(fee) ? usd(fee) : 'ឥតគិតថ្លៃ']));
</script>

<template>
    <article class="mx-auto max-w-2xl px-4 pt-10 sm:px-6 [&_h2]:mt-8 [&_h2]:mb-2 [&_h2]:text-xl [&_li]:ml-5 [&_li]:list-disc">
        <h1 class="text-3xl">{{ route.meta.title }}</h1>

        <template v-if="route.name === 'returns'">
            <h2>ការបោះបង់ការបញ្ជាទិញ</h2>
            <p>អ្នកអាចបោះបង់ដោយឥតគិតថ្លៃ មុនពេលហាងផ្ញើទំនិញ ដោយទាក់ទងហាង និងប្រាប់លេខបញ្ជាទិញ។ បើបានបង់ប្រាក់រួច ហាងនឹងសងប្រាក់វិញពេញចំនួន។</p>
            <h2>ការប្ដូរ និងសងប្រាក់</h2>
            <p v-if="days">អ្នកអាចស្នើប្ដូរ ឬសងទំនិញវិញក្នុងរយៈពេល <b>{{ days }} ថ្ងៃ</b> គិតពីថ្ងៃទទួលទំនិញ។</p>
            <p v-else>បើទំនិញខូច ឬខុសពីអ្វីដែលបានបញ្ជាទិញ សូមទាក់ទងហាងភ្លាមៗពេលទទួលទំនិញ ដើម្បីដោះស្រាយជាមួយគ្នា។</p>
            <ul class="mt-3">
                <li>សូមរក្សាទំនិញឱ្យនៅដដែល មិនទាន់ប្រើ និងមានកញ្ចប់ដើម។</li>
                <li>សូមប្រាប់លេខវិក្កយបត្រ ឬលេខបញ្ជាទិញ និងផ្ញើរូបថតទំនិញមកហាង។</li>
                <li>ប្រាក់ដែលត្រូវសង ហាងនឹងផ្ទេរត្រឡប់ទៅគណនីរបស់អ្នក បន្ទាប់ពីហាងពិនិត្យទំនិញរួច។</li>
            </ul>
            <h2>ការដឹកជញ្ជូន</h2>
            <dl class="num"><div v-for="[area, fee] in fees" :key="area" class="flex justify-between gap-4 border-b border-line py-2"><dt>{{ area }}</dt><dd class="text-right">{{ fee }}</dd></div>
                <div v-if="s.shop_lat" class="flex justify-between gap-4 border-b border-line py-2"><dt>Delivery by Grab (ក្នុងសៀមរាប)</dt><dd class="text-right">គិតតាមចម្ងាយ ចាប់ពី {{ Number(s.grab_min).toLocaleString('en-US') }} ៛</dd></div></dl>
        </template>

        <template v-else>
            <h2>ព័ត៌មានដែលយើងទទួល</h2>
            <p>ពេលអ្នកបញ្ជាទិញ យើងរក្សាទុកឈ្មោះ លេខទូរស័ព្ទ អាសយដ្ឋាន ទីតាំងដែលអ្នកដាក់លើផែនទី និងទំនិញដែលអ្នកបានទិញ។ បុគ្គលិកហាងអាចទទួលព័ត៌មាននេះតាម Telegram។</p>
            <h2>យើងប្រើវាសម្រាប់អ្វី</h2>
            <ul>
                <li>បញ្ជាក់ រៀបចំ និងដឹកទំនិញទៅអ្នក។</li>
                <li>ដោះស្រាយការប្ដូរ ឬសងប្រាក់។</li>
            </ul>
            <h2>ការចែករំលែក</h2>
            <p>យើងមិនលក់ព័ត៌មានរបស់អ្នកទេ។ យើងប្រាប់តែឈ្មោះ លេខទូរស័ព្ទ និងអាសយដ្ឋានទៅអ្នកដឹកជញ្ជូន ដើម្បីដឹកទំនិញទៅអ្នក។</p>
            <p class="mt-2">ពេលអ្នកបើកផែនទី រូបផែនទីមកពី OpenFreeMap ដូច្នេះ OpenFreeMap ទទួលអាសយដ្ឋាន IP និងតំបន់ផែនទីដែលអ្នកមើល។</p>
            <h2>ក្នុង browser របស់អ្នក</h2>
            <p>វេបសាយនេះប្រើ cookie ចាំបាច់សម្រាប់ដំណើរការ និងរក្សាទុកទំនិញក្នុងកន្ត្រកនៅលើឧបករណ៍របស់អ្នក។</p>
            <h2>សិទ្ធិរបស់អ្នក</h2>
            <p>អ្នកអាចសុំមើល កែ ឬលុបព័ត៌មានរបស់អ្នកបាន ដោយទាក់ទងហាង។</p>
        </template>

        <h2>ទាក់ទងហាង</h2>
        <p>{{ s.shop_name }}<template v-if="s.phone"> · <a :href="`tel:${s.phone.replace(/\s/g, '')}`" class="link num">{{ s.phone }}</a></template><template v-if="s.telegram"> · <a :href="s.telegram" target="_blank" rel="noopener" class="link">Telegram</a></template></p>
    </article>
</template>
