<script setup>
import { onBeforeUnmount, ref } from 'vue';
import api from '../api';
import { auth, toast, toastError } from '../store';
import Icon from './Icon.vue';

const url = ref('');
const busy = ref(false);

async function link() {
    busy.value = true;
    try {
        url.value = (await api.post('account/telegram')).url;
        setTimeout(() => { url.value = ''; }, 10 * 60000); // it works no longer, and nobody asks any more
    } catch (e) {
        toastError(e);
    } finally {
        busy.value = false;
    }
}

async function unlink() {
    busy.value = true;
    try {
        await api.delete('account/telegram');
        auth.user.telegram = false;
        toast('បានផ្ដាច់ Telegram');
    } catch (e) {
        toastError(e);
    } finally {
        busy.value = false;
    }
}

// Back from Telegram: see whether it worked.
async function look() {
    if (!url.value || document.visibilityState !== 'visible') return;
    const { user } = await api.get('me').catch(() => ({}));
    if (!user?.telegram) return;
    auth.user.telegram = true;
    url.value = '';
    toast('បានភ្ជាប់ Telegram');
}
const timer = setInterval(look, 4000);
document.addEventListener('visibilitychange', look);
onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', look);
});
</script>

<template>
    <section class="panel p-5">
        <h2 class="text-lg">ទទួលការបញ្ជាទិញក្នុង Telegram</h2>
        <template v-if="auth.user.telegram">
            <p class="mt-2 text-[15px]">បានភ្ជាប់ហើយ។ ការបញ្ជាទិញថ្មីពី Website នឹងទៅ Telegram របស់អ្នក ដោយមានប៊ូតុងទទួល និងបោះបង់។</p>
            <h3 class="mt-4 text-base">ផ្ញើសារបញ្ជាក់ទៅភ្ញៀវដោយស្វ័យប្រវត្តិ</h3>
            <ol class="mt-1 list-decimal space-y-1 pl-5 text-[15px]">
                <li>ក្នុង @BotFather៖ <b>/mybots</b> → ជ្រើស bot → Bot Settings → បើក <b>Secretary Mode</b>។</li>
                <li>ក្នុង Telegram របស់ហាង៖ Settings → <b>Chat Automation</b> → បញ្ចូលឈ្មោះ bot។ លើ iPhone៖ Settings → Edit → Chat Automation។ គណនីធម្មតាប្រើបាន មិនត្រូវការ Premium ទេ។</li>
                <li>អនុញ្ញាតឱ្យវា <b>ឆ្លើយសារ</b>។ Bot នឹងប្រាប់អ្នក ពេលរួចរាល់។</li>
            </ol>
            <button type="button" class="btn btn-line mt-4" :disabled="busy" @click="unlink">ផ្ដាច់</button>
        </template>
        <template v-else>
            <p class="mt-2 text-[15px]">ភ្ជាប់ Telegram របស់អ្នកជាមួយគណនីនេះ ដើម្បីទទួលការបញ្ជាទិញដោយមិនបាច់បើក Admin។</p>
            <a v-if="url" :href="url" target="_blank" rel="noopener" class="btn btn-dark mt-4"><Icon name="send" />បើក Telegram រួចចុច Start</a>
            <button v-else type="button" class="btn btn-dark mt-4" :disabled="busy" @click="link">{{ busy ? 'សូមរង់ចាំ…' : 'ភ្ជាប់ Telegram' }}</button>
            <p v-if="url" class="mt-2 text-sm text-soft">តំណនេះប្រើបានម្ដង ក្នុងរយៈពេល 10 នាទី។ កុំផ្ញើវាទៅអ្នកផ្សេង។</p>
        </template>
    </section>
</template>
