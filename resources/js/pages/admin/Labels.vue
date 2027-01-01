<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watchEffect } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { findCode, findItems, openCatalogue, ready } from '../../catalogue';
import Icon from '../../components/Icon.vue';
import ProductImage from '../../components/ProductImage.vue';
import SearchBox from '../../components/SearchBox.vue';
import { FAMILY, isLuck, usual } from '../../labelLanguages';
import { canBluetooth, findDevice, printLabels, speaks, straighten, tryDark, tryLanguages } from '../../labelPrinter';
import { DARK, KINDS, SIZES, choose, chosen, draw, drawDark, drawNumber, fontsReady, label, needsQr, priceOn, setSize } from '../../labels';
import { asks, openBluetooth, printsItself, printsLabels } from '../../phoneApp';
import { shop, toast, toastError } from '../../store';

const route = useRoute();
const router = useRouter();

// What to print
const search = ref('');
const category = ref('');
const many = ref(false);
const found = computed(() => (!ready.value || (!search.value.trim() && !category.value) ? [] : findItems({ search: search.value, category: category.value }).flatMap((p) => (p.colours.length ? p.colours : [p]))));
const SOME = 30;
const isIn = (p) => chosen.some((c) => c.product.id === p.id);
function scan() {
    const p = findCode(search.value.trim());
    if (!p) return;
    choose(p);
    search.value = '';
}
function chooseAll() {
    for (const p of found.value) if (!isIn(p)) choose(p);
    search.value = category.value = '';
}
const count = (c) => Math.min(999, Math.max(0, Math.floor(Number(c.count) || 0)));
const total = computed(() => chosen.reduce((n, c) => n + count(c), 0));
const countAll = (of) => { for (const c of chosen) c.count = of(c.product); };

onMounted(async () => {
    await openCatalogue();
    // From a product: that one and its other colours.
    const ids = String(route.query.add ?? '').split(',').map(Number).filter(Boolean);
    if (!ids.length) return;
    const colours = findItems({ search: '', category: '' }).flatMap((p) => { const all = p.colours.length ? p.colours : [p]; return all.some((c) => ids.includes(c.id)) ? all : []; });
    for (const p of colours) if (!isIn(p)) choose(p);
    router.replace({ name: 'labels' });
});

// How it looks
const fonts = ref(false);
fontsReady().then(() => { fonts.value = true; });
const paper = ref(null);
const shown = ref(0); // which of the chosen is in the preview
const sample = computed(() => chosen[Math.min(shown.value, chosen.length - 1)]?.product ?? { name: 'ក្រវិល 2540 – ពណ៌មាស', sku: '254012', price: 3.5 });
watchEffect(() => {
    if (!paper.value || !fonts.value) return;
    const { canvas, width, height } = draw(sample.value);
    Object.assign(paper.value, { width, height });
    paper.value.getContext('2d').drawImage(canvas, 0, 0);
}, { flush: 'post' });
const isSize = ([w, h]) => label.width === w && label.height === h;
const ownSize = ref(!SIZES.some(isSize));
const asQr = computed(() => needsQr(sample.value.sku));

// Where to
const old = printsItself && !printsLabels; // an app from before labels
const printers = ref(null); // { bluetooth, printers } of the app
async function look() {
    printers.value = await asks('printers') ?? { bluetooth: 'none', printers: [] };
    if (label.to) return;
    const known = printers.value.printers.find((p) => speaks(p.name) === 'ypl');
    if (known) use(known.id, known.name);
}
const again = () => { if (!document.hidden) look(); };
if (printsLabels) {
    onMounted(() => { look(); document.addEventListener('visibilitychange', again); });
    onBeforeUnmount(() => document.removeEventListener('visibilitychange', again));
} else if (!['ble', 'system'].includes(label.to)) label.to = canBluetooth ? 'ble' : 'system';
if (label.to === 'ble' && !canBluetooth) label.to = 'system';
const use = (to, name) => { if (label.to !== to) Object.assign(label, { to, toName: name, language: usual(name) || speaks(name), sure: Boolean(usual(name)), burn: 0, speed: -1 }); };
const setModel = (language) => Object.assign(label, { language, sure: false });
const family = computed(() => label.to === 'ble' || label.language !== 'tspl' || speaks(label.toName) === 'ypl'); // a Y50P or alike
async function connect(all) {
    try {
        label.toName = await findDevice(all);
    } catch (e) {
        if (e.name !== 'NotFoundError') toastError(e); // nobody chose one
    }
}

const busy = ref(false);
const out = ref(0);
const goal = ref(0);
let stop = false;
// A Y50P may speak one of several languages: labels with a number on them show which.
const unknown = ref(false); // it did not say which
const trying = ref(0);
const tried = ref(false);
const nothing = ref(false);
const said = ref('');
async function findLanguage() {
    if (busy.value) return;
    busy.value = true;
    [tried.value, nothing.value, trying.value] = [false, false, 1];
    try {
        await fontsReady();
        said.value = await tryLanguages(drawNumber, { to: label.to, tried: (n) => { trying.value = n; } });
        tried.value = true;
    } catch (e) {
        if (e.name !== 'NotFoundError') toastError(e);
    } finally {
        busy.value = false;
        trying.value = 0;
    }
}
// How dark is clearest: seen on labels with a number, each one darker.
const step = ref('');
const dark = ref(null); // { levels, said }
async function findDark() {
    if (busy.value) return;
    busy.value = true;
    [dark.value, step.value] = [null, 'កំពុងសួរម៉ាស៊ីន…'];
    try {
        await fontsReady();
        dark.value = await tryDark(drawDark, { to: label.to, language: label.language, tried: (n, all) => { step.value = `កំពុងចេញ ${n} / ${all}…`; } });
    } catch (e) {
        if (e.name !== 'NotFoundError') toastError(e);
    } finally {
        busy.value = false;
        step.value = '';
    }
}
const isClearest = (level) => label.dark === 3 && label.burn === level.burn && label.speed === level.speed;
function clearest(level) {
    Object.assign(label, { dark: 3, ...level });
    toast('ចាំហើយ។ ស្លាកបន្ទាប់ប្រើភាពដិតនេះ');
}
async function straight() {
    if (busy.value) return;
    busy.value = true;
    try {
        await straighten({ to: label.to, language: label.language });
    } catch (e) {
        if (e.name !== 'NotFoundError') toastError(e);
    } finally {
        busy.value = false;
    }
}
function itWas(language) {
    Object.assign(label, { language, sure: true });
    tried.value = unknown.value = false;
    toast('ចាំហើយ។ ឥឡូវបោះពុម្ពស្លាកបាន');
}
const sheet = ref([]); // pictures for the browser's own print window
async function print(list) {
    if (busy.value || !list.length) return;
    if (!label.to) return toast('សូមជ្រើសម៉ាស៊ីនស្លាកសិន', true);
    const { language, sure } = label;
    if (label.to !== 'system' && family.value && label.width > 50) return toast('ម៉ាស៊ីននេះប្រើស្លាកទទឹងធំបំផុត 50 mm', true);
    busy.value = true;
    [stop, out.value, goal.value] = [false, 0, list.reduce((n, c) => n + count(c), 0)];
    try {
        await fontsReady();
        if (label.to === 'system') {
            sheet.value = list.flatMap((c) => Array(count(c)).fill(draw(c.product).canvas.toDataURL()));
            await nextTick();
            await Promise.all([...document.querySelectorAll('.label-sheet img')].map((i) => i.decode()));
            window.print();
            return;
        }
        const spoken = await printLabels(list.map((c) => ({ picture: () => draw(c.product), count: count(c) })), { to: label.to, name: label.toName, dark: label.dark, burn: label.burn, speed: label.speed, family: family.value, sure: sure && language !== 'tspl', language, kind: label.kind, printed: (n) => { out.value = n; }, stopped: () => stop });
        unknown.value = !spoken;
        if (!spoken) return toast('ម៉ាស៊ីនមិនប្រាប់ភាសារបស់វាទេ។ សូមចុច «សាករកភាសា»', true);
        label.language = spoken;
        toast(stop ? `បានឈប់។ ចេញ ${out.value} ស្លាក` : `បានបោះពុម្ព ${out.value} ស្លាក`);
    } catch (e) {
        if (e.name !== 'NotFoundError') toastError(out.value ? new Error(`${e.message} (ផ្ញើបាន ${out.value} ក្នុង ${goal.value})`) : e);
    } finally {
        busy.value = false;
        if (sheet.value.length) setTimeout(() => { sheet.value = []; }, 1000);
    }
}
const printAll = () => print(chosen.filter((c) => count(c)));
const tryOne = () => print([{ product: sample.value, count: 1 }]);

const box = (on) => ['flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-[15px] font-medium has-focus-visible:outline-2', on ? 'border-ink bg-ink text-white' : 'border-line hover:border-ink'];
</script>

<template>
    <div class="no-print grid items-start gap-5 lg:grid-cols-[1.4fr_1fr]">
        <section class="panel p-4 sm:p-5">
            <h2 class="mb-3 text-lg">ទំនិញដែលត្រូវបោះពុម្ព</h2>
            <form role="search" class="grid gap-3 sm:grid-cols-[1fr_auto]" @submit.prevent="scan">
                <SearchBox v-model="search" placeholder="ឈ្មោះ កូដ ឬស្កេន" aria-label="ស្វែងរកទំនិញ" />
                <select v-model="category" class="field sm:w-48" aria-label="ប្រភេទ"><option value="">ប្រភេទទាំងអស់</option><option v-for="c in shop.categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
            </form>
            <p v-if="!ready" class="py-6 text-center text-soft">កំពុងផ្ទុក…</p>
            <div v-else-if="search.trim() || category" class="mt-3 overflow-hidden rounded-lg border border-ink">
                <p v-if="!found.length" class="p-4 text-center text-soft">រកមិនឃើញទំនិញទេ</p>
                <template v-else>
                    <button type="button" class="flex min-h-11 w-full items-center gap-2 border-b border-line bg-mist px-3 text-left text-[15px] font-medium hover:bg-line" @click="chooseAll"><Icon name="plus" />បន្ថែមទាំងអស់ <span class="num">({{ found.length }})</span></button>
                    <ul class="max-h-80 divide-y divide-line overflow-y-auto">
                        <li v-for="p in many ? found : found.slice(0, SOME)" :key="p.id">
                            <button type="button" class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-mist" @click="choose(p)">
                                <ProductImage :src="p.images[0]" :icon="p.category.icon" class="w-11! shrink-0 rounded" />
                                <span class="min-w-0 flex-1"><span class="line-clamp-2 text-[15px] leading-normal">{{ p.name }}</span><span class="num text-sm text-soft">{{ p.sku }} · {{ priceOn(p) }} · ស្តុក {{ p.stock }}</span></span>
                                <Icon :name="isIn(p) ? 'check' : 'plus'" />
                            </button>
                        </li>
                        <li v-if="!many && found.length > SOME"><button type="button" class="min-h-11 w-full text-[15px] font-medium hover:bg-mist" @click="many = true">បង្ហាញទាំងអស់</button></li>
                    </ul>
                </template>
            </div>

            <p v-if="!chosen.length" class="py-12 text-center text-soft">ស្វែងរកទំនិញខាងលើ រួចចុចដើម្បីបន្ថែម</p>
            <template v-else>
                <div class="mt-4 flex flex-wrap items-center gap-2 text-[15px]">
                    <span class="mr-auto font-medium"><span class="num">{{ chosen.length }}</span> មុខ · <span class="num">{{ total }}</span> ស្លាក</span>
                    <button type="button" class="btn btn-line px-3" @click="countAll(() => 1)">មួយមុខ 1</button>
                    <button type="button" class="btn btn-line px-3" @click="countAll((p) => Math.min(999, Math.max(0, p.stock)))">តាមស្តុក</button>
                    <button type="button" class="btn btn-line px-3" @click="chosen.splice(0)"><Icon name="trash" />សម្អាត</button>
                </div>
                <ul class="mt-2 divide-y divide-line border-t border-line">
                    <li v-for="(c, i) in chosen" :key="c.product.id" class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                        <button type="button" class="flex min-w-0 flex-1 items-center gap-3 rounded-lg text-left" :aria-label="`មើលស្លាក ${c.product.name}`" @click="shown = i">
                            <ProductImage :src="c.product.images[0]" :icon="c.product.category.icon" class="w-12! shrink-0 rounded border-2" :class="sample === c.product ? 'border-ink' : 'border-transparent'" />
                            <span class="min-w-0"><span class="line-clamp-2 text-[15px] leading-normal">{{ c.product.name }}</span><span class="num text-sm text-soft">{{ c.product.sku }} · ស្តុក {{ c.product.stock }}</span></span>
                        </button>
                        <div class="ml-auto flex items-center gap-1">
                            <button type="button" class="btn btn-line w-11 px-0!" :aria-label="`បន្ថយ ${c.product.name}`" :disabled="!count(c)" @click="c.count = count(c) - 1"><Icon name="minus" /></button>
                            <input v-model="c.count" type="number" min="0" max="999" inputmode="numeric" class="field num w-14! px-1! text-center font-bold [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none" :aria-label="`ចំនួនស្លាក ${c.product.name}`" @focus="$event.target.select()">
                            <button type="button" class="btn btn-line w-11 px-0!" :aria-label="`បន្ថែម ${c.product.name}`" @click="c.count = count(c) + 1"><Icon name="plus" /></button>
                            <button type="button" class="icon-btn hover:text-bad" :aria-label="`ដក ${c.product.name}`" @click="chosen.splice(i, 1)"><Icon name="close" /></button>
                        </div>
                    </li>
                </ul>
            </template>
        </section>

        <div class="space-y-5">
            <section class="panel space-y-5 p-4 sm:p-5">
                <div class="rounded-lg bg-mist p-4 text-center">
                    <canvas ref="paper" class="mx-auto h-auto max-w-full rounded border border-line bg-white" :style="{ width: `${label.width * 6}px` }" role="img" :aria-label="`ស្លាក ${sample.name}`" />
                    <p class="num mt-2 text-sm text-soft">{{ label.width }} × {{ label.height }} mm<template v-if="asQr"> · កូដនេះវែងពេកសម្រាប់ Barcode លើស្លាកតូច ដូច្នេះប្រើ QR</template></p>
                </div>
                <fieldset>
                    <legend class="mb-2 font-medium">ទំហំស្លាក (ទទឹង × កម្ពស់ mm)</legend>
                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-3">
                        <label v-for="s in SIZES" :key="s.join()" class="num justify-center px-1!" :class="box(!ownSize && isSize(s))"><input type="radio" name="size" class="sr-only" :checked="!ownSize && isSize(s)" @change="ownSize = false; setSize(...s)">{{ s[0] }} × {{ s[1] }}</label>
                        <label class="justify-center px-1!" :class="box(ownSize)"><input type="radio" name="size" class="sr-only" :checked="ownSize" @change="ownSize = true">ផ្សេង</label>
                    </div>
                    <div v-if="ownSize" class="mt-3 grid grid-cols-2 gap-3">
                        <label><span class="label">ទទឹង (15–80 mm)</span><input type="number" min="15" max="80" class="field num" :value="label.width" @change="setSize($event.target.value, label.height); $event.target.value = label.width"></label>
                        <label><span class="label">កម្ពស់ (10–100 mm)</span><input type="number" min="10" max="100" class="field num" :value="label.height" @change="setSize(label.width, $event.target.value); $event.target.value = label.height"></label>
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="mb-2 font-medium">ប្រភេទក្រដាស</legend>
                    <div class="grid grid-cols-3 gap-2"><label v-for="(text, kind) in KINDS" :key="kind" class="justify-center px-1! text-center text-sm!" :class="box(label.kind === kind)"><input v-model="label.kind" type="radio" name="kind" :value="kind" class="sr-only">{{ text }}</label></div>
                </fieldset>
                <fieldset>
                    <legend class="mb-2 font-medium">លើស្លាក</legend>
                    <div class="grid grid-cols-2 gap-2"><label v-for="[code, text] in [['bars', 'Barcode'], ['qr', 'QR']]" :key="code" class="justify-center" :class="box(label.code === code)"><input v-model="label.code" type="radio" name="code" :value="code" class="sr-only">{{ text }}</label></div>
                    <div class="mt-3 flex flex-wrap gap-x-5 gap-y-2"><label v-for="[key, text] in [['name', 'ឈ្មោះទំនិញ'], ['price', 'តម្លៃ'], ['shop', 'ឈ្មោះហាង']]" :key="key" class="flex min-h-9 items-center gap-2"><input v-model="label[key]" type="checkbox" class="size-5 accent-ink">{{ text }}</label></div>
                </fieldset>
                <fieldset>
                    <legend class="mb-2 font-medium">ភាពដិត</legend>
                    <div class="grid grid-cols-3 gap-2"><label v-for="(text, dark) in DARK" :key="dark" class="justify-center px-1! text-center" :class="box(label.dark === Number(dark))"><input type="radio" name="dark" class="sr-only" :checked="label.dark === Number(dark)" @change="label.dark = Number(dark)">{{ text }}</label></div>
                </fieldset>
            </section>

            <section class="panel space-y-4 p-4 sm:p-5">
                <h2 class="text-lg">ម៉ាស៊ីនស្លាក</h2>
                <p v-if="old" class="rounded-lg bg-warn-bg px-3 py-2 text-[15px] text-warn">App លើទូរស័ព្ទនេះចាស់បន្តិច មិនទាន់ភ្ជាប់ម៉ាស៊ីនស្លាកបានទេ។ សូមចុច ម៉ឺនុយ → «Update App»។</p>
                <template v-else-if="printsLabels">
                    <div class="space-y-2">
                        <label v-for="p in printers?.printers" :key="p.id" :class="box(label.to === p.id)"><input type="radio" name="to" class="sr-only" :checked="label.to === p.id" @change="use(p.id, p.name)"><Icon name="print" /><span class="min-w-0 flex-1 truncate">{{ p.name }}</span><span class="text-sm opacity-70">{{ p.by === 'usb' ? 'ខ្សែ USB' : 'Bluetooth' }}</span></label>
                        <p v-if="printers && label.to && !printers.printers.some((p) => p.id === label.to)" class="rounded-lg border border-line px-3 py-2 text-[15px] text-soft">រកមិនឃើញ {{ label.toName }}</p>
                    </div>
                    <div v-if="printers && printers.bluetooth !== 'none'" class="text-[15px] text-soft">
                        <p v-if="printers.bluetooth === 'off'">Bluetooth បិទ។ សូមបើកវា ដើម្បីឃើញម៉ាស៊ីន។</p>
                        <p v-else-if="printers.bluetooth === 'denied'">សូមអនុញ្ញាត «Nearby devices» ឱ្យ App នេះ។</p>
                        <p v-else>មិនឃើញ <span class="num">DP_Y50P…</span>? បើកម៉ាស៊ីន រួចភ្ជាប់វាក្នុង Bluetooth របស់ទូរស័ព្ទសិន។</p>
                        <div class="mt-2 grid grid-cols-2 gap-2"><button type="button" class="btn btn-line px-3" @click="openBluetooth">បើក Bluetooth</button><button type="button" class="btn btn-line px-3" @click="look">រកម្ដងទៀត</button></div>
                    </div>
                    <fieldset v-if="label.to">
                        <legend class="mb-2 text-[15px] font-medium">ម៉ូដែល</legend>
                        <div class="grid grid-cols-2 gap-2"><label v-for="[language, text] in [['ypl', 'Y50P'], ['tspl', 'Xprinter / ផ្សេង']]" :key="language" class="justify-center px-1! text-center" :class="box((label.language === 'tspl') === (language === 'tspl'))"><input type="radio" name="language" :checked="(label.language === 'tspl') === (language === 'tspl')" class="sr-only" @change="setModel(language)">{{ text }}</label></div>
                    </fieldset>
                </template>
                <template v-else>
                    <div class="space-y-2">
                        <label v-if="canBluetooth" :class="box(label.to === 'ble')"><input v-model="label.to" type="radio" name="to" value="ble" class="sr-only"><Icon name="print" />Y50P តាម Bluetooth</label>
                        <label :class="box(label.to === 'system')"><input v-model="label.to" type="radio" name="to" value="system" class="sr-only"><Icon name="print" />ផ្ទាំងបោះពុម្ពរបស់ម៉ាស៊ីននេះ</label>
                    </div>
                    <div v-if="label.to === 'ble'" class="text-[15px] text-soft">
                        <p>បើកម៉ាស៊ីនស្លាក រួចជ្រើសវាក្នុងផ្ទាំងដែលលោតឡើង<template v-if="label.toName"> (មុននេះ <span class="num">{{ label.toName }}</span>)</template>។</p>
                        <div class="mt-2 grid grid-cols-2 gap-2"><button type="button" class="btn btn-line px-3" @click="connect(false)">ជ្រើសម៉ាស៊ីន</button><button type="button" class="btn btn-line px-3" @click="connect(true)">រកមិនឃើញ?</button></div>
                    </div>
                    <p v-else class="text-[15px] text-soft">ក្នុងផ្ទាំងបោះពុម្ព សូមជ្រើសម៉ាស៊ីនស្លាក និងក្រដាស <span class="num">{{ label.width }} × {{ label.height }} mm</span>។</p>
                </template>
                <div v-if="!old && label.to && label.to !== 'system' && family && (!usual(label.toName) || tried || trying)" class="space-y-3 rounded-lg p-3 text-[15px]" :class="unknown || !label.sure ? 'bg-warn-bg' : 'border border-line'">
                    <template v-if="tried">
                        <p class="font-medium">លេខណាចេញពេញលើស្លាកមួយ? បើមានច្រើន សូមយកលេខតូចជាងគេ។</p>
                        <div class="grid grid-cols-5 gap-2"><button v-for="(language, i) in FAMILY" :key="language" type="button" class="btn btn-dark num px-0! text-xl" @click="itWas(language)">{{ i + 1 }}</button></div>
                        <button type="button" class="btn btn-line w-full" @click="nothing = true">ទទេទាំងអស់</button>
                        <p v-if="nothing">សូមកោសមុខស្លាកដោយក្រចក៖ ខាងដែលចេញស្នាមខ្មៅ ត្រូវបែរទៅក្បាលបោះពុម្ព។ បើត្រឹមត្រូវហើយ សូមថតអេក្រង់នេះផ្ញើមកអ្នកធ្វើ App។</p>
                        <p v-if="nothing" class="num text-sm break-all text-soft">{{ label.toName }} · {{ said }}</p>
                    </template>
                    <template v-else>
                        <p><b class="font-medium">ស្លាកចេញមកទទេ គ្មានអក្សរ?</b> ម៉ាស៊ីនប្រភេទនេះមានភាសាច្រើន។ ចុចខាងក្រោម វាចេញស្លាក {{ FAMILY.length }} មានលេខ រួចប្រាប់ថាលេខណាចេញអក្សរ។ ធ្វើតែម្ដងគត់។</p>
                        <button type="button" class="btn btn-line w-full" :disabled="busy" @click="findLanguage"><Icon name="print" />{{ trying ? `កំពុងសាក ${trying} / ${FAMILY.length}…` : 'សាករកភាសា' }}</button>
                    </template>
                </div>
                <div v-if="!old && label.to !== 'system' && isLuck(label.language)" class="space-y-3 rounded-lg border border-line p-3 text-[15px]">
                    <p><b class="font-medium">អក្សរមិនច្បាស់?</b> ចុចខាងក្រោម វាចេញស្លាកមានលេខ ដិតខុសៗគ្នា រួចចុចលេខដែលច្បាស់ជាងគេ។</p>
                    <button type="button" class="btn btn-line w-full" :disabled="busy" @click="findDark"><Icon name="print" />{{ step || 'សាកភាពដិត' }}</button>
                    <template v-if="dark">
                        <p class="font-medium">លេខណាច្បាស់ជាងគេ?</p>
                        <div class="flex gap-2"><button v-for="(level, i) in dark.levels" :key="i" type="button" class="btn num flex-1 px-0! text-xl" :class="isClearest(level) ? 'btn-dark' : 'btn-line'" :aria-pressed="isClearest(level)" @click="clearest(level)">{{ i + 1 }}</button></div>
                        <p>លេខល្អ៖ ឆ្នូតខ្មៅខាងលើពេញ គ្មានបន្ទាត់ស ហើយអក្សរមិនរាលជាប់គ្នា។</p>
                        <p class="num text-sm break-all text-soft">{{ label.toName }} · {{ dark.said }}</p>
                    </template>
                </div>
                <div v-if="!old && label.to !== 'system' && isLuck(label.language) && label.kind !== 'long'" class="flex items-center gap-3 text-[15px]">
                    <span class="flex-1"><span class="block font-medium">ដាក់ក្រដាសថ្មី ឬស្លាកចេញលើស?</span><span class="block text-sm text-soft">វារុញក្រដាសទៅចន្លោះស្លាកឲ្យត្រង់ មុនបោះពុម្ព។</span></span>
                    <button type="button" class="btn btn-line px-4" :disabled="busy" @click="straight">តម្រង់ក្រដាស</button>
                </div>
                <details v-if="!old" class="text-[15px]">
                    <summary class="min-h-9 cursor-pointer font-medium">អក្សរមិនចំកណ្ដាលស្លាក?</summary>
                    <div v-for="[key, text] in [['right', 'រំកិលទៅស្ដាំ'], ['down', 'រំកិលចុះក្រោម']]" :key="key" class="mt-2 flex items-center gap-2">
                        <span class="flex-1">{{ text }}</span>
                        <button type="button" class="icon-btn border border-line" :aria-label="`${text} បន្ថយ`" :disabled="label[key] <= -10" @click="label[key]--"><Icon name="minus" /></button>
                        <span class="num w-16 text-center font-medium">{{ label[key] / 2 }} mm</span>
                        <button type="button" class="icon-btn border border-line" :aria-label="`${text} បន្ថែម`" :disabled="label[key] >= 10" @click="label[key]++"><Icon name="plus" /></button>
                    </div>
                </details>
                <div v-if="!old" class="grid grid-cols-[auto_1fr] gap-2">
                    <button type="button" class="btn btn-line px-4" :disabled="busy" @click="tryOne">សាក 1</button>
                    <button v-if="busy && label.to !== 'system'" type="button" class="btn btn-bad" @click="stop = true"><span class="num">{{ out }} / {{ goal }}</span> · ឈប់</button>
                    <button v-else type="button" class="btn btn-dark" :disabled="busy || !total" @click="printAll"><Icon name="print" />បោះពុម្ព <span class="num">{{ total || '' }}</span> ស្លាក</button>
                </div>
            </section>
        </div>
    </div>
    <div v-if="sheet.length" class="label-sheet hidden print:block">
        <component :is="'style'">@page label { size: {{ label.width }}mm {{ label.height }}mm; margin: 0; }</component>
        <img v-for="(src, i) in sheet" :key="i" :src="src" alt="" :style="{ width: `${label.width}mm`, height: `${label.height}mm` }">
    </div>
</template>
