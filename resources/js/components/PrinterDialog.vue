<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { asks, printsItself, openBluetooth } from '../phoneApp';
import { choosing, onlyLabels, printer, printing, tryPrinter } from '../printer';
import Icon from './Icon.vue';
import Modal from './Modal.vue';

const found = ref(null); // { bluetooth, printers }
const look = async () => { found.value = await asks('printers') ?? { bluetooth: 'none', printers: [] }; };
// Back from Android's Bluetooth page the new printer is in the list.
const again = () => { if (!document.hidden) look(); };
if (printsItself) {
    onMounted(() => { look(); document.addEventListener('visibilitychange', again); });
    onBeforeUnmount(() => document.removeEventListener('visibilitychange', again));
}
const choose = (to, name) => Object.assign(printer, { to, name });
const box = (on) => ['flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-[15px] font-medium has-focus-visible:outline-2', on ? 'border-ink bg-ink text-white' : 'border-line'];
</script>

<template>
    <Modal title="ម៉ាស៊ីនបោះពុម្ព" sheet @close="choosing = false">
        <div class="space-y-5">
            <fieldset>
                <legend class="mb-2 font-medium">ទំហំក្រដាស</legend>
                <div class="grid grid-cols-2 gap-2">
                    <label v-for="mm in [58, 80]" :key="mm" class="num justify-center" :class="box(printer.paper === mm)"><input v-model="printer.paper" type="radio" name="paper" :value="mm" class="sr-only">{{ mm }} MM</label>
                </div>
            </fieldset>

            <p v-if="!printsItself" class="text-[15px] text-soft">ក្នុងផ្ទាំងបោះពុម្ពរបស់ម៉ាស៊ីននេះ សូមជ្រើសម៉ាស៊ីនបោះពុម្ព និងក្រដាស {{ printer.paper }} MM ដូចគ្នា។</p>
            <template v-else>
                <fieldset>
                    <legend class="mb-2 font-medium">បោះពុម្ពទៅ</legend>
                    <div class="space-y-2">
                        <template v-for="p in found?.printers" :key="p.id">
                            <RouterLink v-if="onlyLabels(p.name)" :to="{ name: 'labels' }" class="flex min-h-12 items-center gap-3 rounded-lg border border-line bg-mist px-3 py-2 text-[15px] font-medium" @click="choosing = false">
                                <Icon name="print" /><span class="min-w-0 flex-1"><span class="block truncate">{{ p.name }}</span><span class="block text-sm text-soft">សម្រាប់តែស្លាក Barcode មិនមែនវិក្កយបត្រ</span></span><span class="text-sm underline underline-offset-4">បោះពុម្ពស្លាក</span>
                            </RouterLink>
                            <label v-else :class="box(printer.to === p.id)">
                                <input type="radio" name="to" :checked="printer.to === p.id" class="sr-only" @change="choose(p.id, p.name)">
                                <Icon name="print" /><span class="min-w-0 flex-1 truncate">{{ p.name }}</span><span class="text-sm opacity-70">{{ p.by === 'usb' ? 'ខ្សែ USB' : 'Bluetooth' }}</span>
                            </label>
                        </template>
                        <label v-if="found && printer.to && printer.to !== 'system' && !onlyLabels(printer.name) && !found.printers.some((p) => p.id === printer.to)" :class="box(true)">
                            <input type="radio" name="to" checked class="sr-only"><Icon name="print" /><span class="min-w-0 flex-1 truncate">{{ printer.name }}</span><span class="text-sm opacity-70">រកមិនឃើញ</span>
                        </label>
                        <label :class="box(printer.to === 'system')">
                            <input type="radio" name="to" :checked="printer.to === 'system'" class="sr-only" @change="choose('system', '')">
                            <Icon name="phone" />ផ្ទាំងបោះពុម្ពរបស់ Android ឬ PDF
                        </label>
                    </div>
                    <div v-if="found && found.bluetooth !== 'none'" class="mt-3 text-[15px] text-soft">
                        <p v-if="found.bluetooth === 'off'">Bluetooth បិទ។ សូមបើកវា ដើម្បីឃើញម៉ាស៊ីនបោះពុម្ព។</p>
                        <p v-else-if="found.bluetooth === 'denied'">សូមអនុញ្ញាត «Nearby devices» ឱ្យ App នេះ ដើម្បីឃើញម៉ាស៊ីនបោះពុម្ព Bluetooth។</p>
                        <p v-else>មិនឃើញម៉ាស៊ីន? ភ្ជាប់វាក្នុង Bluetooth របស់ទូរស័ព្ទសិន (លេខកូដធម្មតា <span class="num">0000</span>) ឬដោតខ្សែ USB (OTG)។</p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <button type="button" class="btn btn-line px-3" @click="openBluetooth">បើក Bluetooth</button>
                            <button type="button" class="btn btn-line px-3" @click="look">រកម្ដងទៀត</button>
                        </div>
                    </div>
                </fieldset>

                <template v-if="printer.to && printer.to !== 'system' && !onlyLabels(printer.name)">
                    <fieldset>
                        <legend class="mb-2 font-medium">របៀបម៉ាស៊ីន</legend>
                        <div class="grid grid-cols-2 gap-2">
                            <label v-for="[labels, text] in [[false, 'បង្កាន់ដៃ (Receipt)'], [true, 'ស្លាក (Label)']]" :key="text" class="justify-center text-center" :class="box(printer.labels === labels)"><input v-model="printer.labels" type="radio" name="labels" :value="labels" class="sr-only">{{ text }}</label>
                        </div>
                        <p class="mt-2 text-sm text-soft">បើចេញអក្សរចម្លែក ឬមិនចេញសោះ សូមប្ដូរទៅមួយទៀត។</p>
                    </fieldset>
                    <div v-if="printer.paper === 58" class="flex items-center gap-2">
                        <span class="flex-1"><span class="font-medium">រំកិលទៅស្ដាំ</span><span class="block text-sm text-soft">បើអក្សរមិនចំកណ្ដាលក្រដាស 58 MM</span></span>
                        <button type="button" class="icon-btn border border-line" aria-label="បន្ថយ" :disabled="printer.shift <= 0" @click="printer.shift--"><Icon name="minus" /></button>
                        <span class="num w-14 text-center font-medium">{{ printer.shift }} mm</span>
                        <button type="button" class="icon-btn border border-line" aria-label="បន្ថែម" :disabled="printer.shift >= 24" @click="printer.shift++"><Icon name="plus" /></button>
                    </div>
                    <button type="button" class="btn btn-dark w-full" :disabled="printing" @click="tryPrinter"><Icon name="print" />{{ printing ? 'កំពុងបោះពុម្ព…' : 'សាកបោះពុម្ព' }}</button>
                </template>
            </template>
        </div>
    </Modal>
</template>
