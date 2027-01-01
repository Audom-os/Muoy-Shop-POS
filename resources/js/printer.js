import { nextTick, reactive, ref, watch } from 'vue';
import { speaks } from './labelPrinter';
import { asks, printsItself } from './phoneApp';
import { toast, toastError } from './store';

/**
 * How this phone or computer prints receipts. Each device keeps its own.
 * auto: a receipt comes out by itself after a payment.
 * to: the printer in the Android app, 'system' for Android's print window, or empty when nobody chose yet.
 */
const KEY = 'muoy-printer';
const clean = (p) => ({
    paper: p?.paper === 58 ? 58 : 80,
    to: typeof p?.to === 'string' ? p.to : '',
    name: typeof p?.name === 'string' ? p.name : '',
    labels: p?.labels === true,
    auto: p?.auto !== false,
    shift: Number.isInteger(p?.shift) ? Math.min(24, Math.max(0, p.shift)) : 0,
});
function kept() {
    try {
        return clean(JSON.parse(localStorage.getItem(KEY)));
    } catch {
        return clean();
    }
}
export const printer = reactive(kept());
export const choosing = ref(false); // the window PrinterDialog is open
export const printing = ref(false);

watch(printer, () => {
    document.documentElement.dataset.paper = printer.paper;
    try {
        localStorage.setItem(KEY, JSON.stringify(printer));
    } catch {
        // private window: kept until the page closes
    }
}, { immediate: true });

const PROBLEMS = {
    off: 'Bluetooth បិទ។ សូមបើក Bluetooth រួចសាកម្ដងទៀត។',
    denied: 'App មិនទាន់មានសិទ្ធិភ្ជាប់ម៉ាស៊ីនបោះពុម្ពទេ។ សូមអនុញ្ញាត រួចសាកម្ដងទៀត។',
    unreachable: 'ភ្ជាប់ម៉ាស៊ីនបោះពុម្ពមិនបាន។ សូមពិនិត្យថាវាបើក នៅជិត និងមិនកំពុងភ្ជាប់ជាមួយទូរស័ព្ទផ្សេង។',
};

/** A Y50P does not know the language of receipts: it would feed empty paper. */
export const onlyLabels = (name) => speaks(name ?? '') === 'ypl';

async function send(trial) {
    if (printing.value) return;
    if (onlyLabels(printer.name)) {
        choosing.value = true;
        return toast(`${printer.name} បោះពុម្ពបានតែស្លាក Barcode។ សូមជ្រើសម៉ាស៊ីនវិក្កយបត្រ`, true);
    }
    printing.value = true;
    const root = document.documentElement.dataset;
    try {
        root.strip = ''; // no margins: the paper is exactly as wide as the print
        const { to, paper, labels, shift } = printer;
        const problem = await asks('receipt', { to, paper, labels, shift: paper === 58 ? shift : 0, trial });
        if (problem) throw new Error(PROBLEMS[problem] ?? 'បោះពុម្ពមិនបាន។ សូមសាកម្ដងទៀត។');
        toast('បានផ្ញើទៅម៉ាស៊ីនបោះពុម្ព');
    } catch (e) {
        toastError(e);
    } finally {
        delete root.strip;
        printing.value = false;
    }
}

/** Prints the receipt that is on the page. */
export async function printReceipt() {
    await nextTick();
    if (!printsItself || printer.to === 'system') window.print();
    else if (printer.to) await send(false);
    else choosing.value = true;
}
/** Nobody has said yet where the app should print. */
export const noPrinter = () => printsItself && !printer.to;
export const tryPrinter = () => send(true);
