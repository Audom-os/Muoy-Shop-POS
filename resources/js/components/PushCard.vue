<script setup>
import { ref } from 'vue';
import api from '../api';
import { toast } from '../store';
import FormField from './FormField.vue';

/** The shop's own Firebase project, through which the server reaches the phones with the app. */
const PACKAGE = 'com.muoyshop.muoy_shop';
const status = ref(null); // { project, phones, browsers }
const files = ref([]);
const problem = ref('');
const busy = ref(false);
const sure = ref(false); // «disconnect» was pressed once

async function run(work) {
    if (busy.value) return;
    busy.value = true;
    problem.value = '';
    try { await work(); } catch (e) { problem.value = Object.values(e.errors ?? {})[0] ?? e.message; } finally { busy.value = false; }
}
const load = () => run(async () => { status.value = await api.get('admin/settings/push'); });
load();
const choose = (event, n) => { files.value[n] = event.target.files[0]; };
const connect = () => run(async () => {
    status.value = await api.post('admin/settings/push', { files: await Promise.all(files.value.map((f) => f.text())) });
    files.value = [];
    toast('បានភ្ជាប់។ សូមបើក App លើទូរស័ព្ទនីមួយៗម្ដង។');
});
const test = () => run(async () => {
    const { sent } = await api.post('admin/settings/push/test');
    if (sent) toast(`បានផ្ញើទៅទូរស័ព្ទ ${sent}។ វារោទ៍ក្នុង 5 វិនាទី។`);
    else problem.value = 'មិនទាន់មានទូរស័ព្ទទេ។ សូមបើក App កំណែថ្មីម្ដងសិន រួចសាកម្ដងទៀត។';
});
function disconnect() {
    if (!sure.value) return void (sure.value = true);
    sure.value = false;
    run(async () => { status.value = await api.delete('admin/settings/push'); });
}
</script>

<template>
    <section class="panel p-5">
        <h2 class="text-lg">បោះ Order ថ្មីទៅ App</h2>
        <p class="mt-1 text-[15px] text-soft">Server ប្រាប់ទូរស័ព្ទភ្លាម ពេលមាន Order។ App មិនបាច់សួររហូតទេ ដូច្នេះ server អាចដេក។</p>

        <template v-if="status?.project">
            <p class="mt-3 text-[15px]"><span class="mr-2 rounded bg-good-bg px-2 py-0.5 font-medium text-good">បានភ្ជាប់</span><b class="wrap-anywhere">{{ status.project }}</b></p>
            <p class="num mt-1 text-[15px] text-soft">ទូរស័ព្ទ {{ status.phones }} · Browser {{ status.browsers }}</p>
            <div class="mt-4 grid grid-cols-2 gap-2"><button type="button" class="btn btn-dark" :disabled="busy" @click="test">សាកផ្ញើ</button><button type="button" class="btn btn-line" :disabled="busy" @click="disconnect">{{ sure ? 'ចុចម្ដងទៀតដើម្បីផ្ដាច់' : 'ផ្ដាច់' }}</button></div>
            <p v-if="sure" class="mt-2 text-sm text-bad">បើផ្ដាច់ App ត្រូវសួរ server រៀងរាល់ 30 វិនាទីវិញ ហើយ Vercel ស៊ី memory ច្រើន។</p>
        </template>

        <template v-else-if="status">
            <ol class="mt-3 list-decimal space-y-1 pl-5 text-[15px]">
                <li>បើក <a href="https://console.firebase.google.com" target="_blank" rel="noopener" class="link">Firebase</a> រួចបង្កើត project មួយ។ មិនត្រូវការ Google Analytics ទេ។</li>
                <li>បន្ថែម <b>Android app</b> ដែលមាន package name <b class="wrap-anywhere select-all">{{ PACKAGE }}</b> រួចទាញយក google-services.json។</li>
                <li>Project settings → <b>Service accounts</b> → <b>Generate new private key</b>។</li>
                <li>ជ្រើសឯកសារទាំងពីរខាងក្រោម រួចចុចភ្ជាប់។</li>
            </ol>
            <form class="mt-4 space-y-4" @submit.prevent="connect">
                <FormField v-slot="{ id }" label="google-services.json"><input :id="id" type="file" accept=".json,application/json" class="field" @change="choose($event, 0)"></FormField>
                <FormField v-slot="{ id }" label="ឯកសារ Private key" hint="កុំផ្ញើឯកសារនេះឲ្យនរណា។ វារក្សាទុកជាកូដសម្ងាត់ ហើយមិនបង្ហាញវិញទេ។"><input :id="id" type="file" accept=".json,application/json" class="field" @change="choose($event, 1)"></FormField>
                <button class="btn btn-dark" :disabled="busy || !files[0] || !files[1]">{{ busy ? 'កំពុងភ្ជាប់…' : 'ភ្ជាប់' }}</button>
            </form>
        </template>
        <p v-else-if="!problem" class="mt-3 text-soft">កំពុងផ្ទុក…</p>

        <p v-if="problem" role="alert" class="mt-3 rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad">{{ problem }} <button v-if="!status" type="button" class="link" @click="load">សាកម្ដងទៀត</button></p>
    </section>
</template>
