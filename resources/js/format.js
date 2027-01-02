import { shop } from './store';

export const usd = (value) => `${value < -0.004 ? '-' : ''}$${Math.abs(Number(value ?? 0)).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/** Riel, rounded to the nearest 100 because smaller notes are not used. */
export const rate = () => Number(shop.settings.exchange_rate || 4100);
export const toRiel = (value, at = rate()) => Math.round((Number(value ?? 0) * at) / 100) * 100;
export const riel = (amount) => `${Number(amount ?? 0).toLocaleString('en-US')} ៛`;
export const khr = (value, at) => riel(toRiel(value, at));

/**
 * How the money on an invoice is written: someone who paid in riel sees riel only, at the rate of that day.
 * rounding: from the exact sum of the lines to the 100 riel that were paid.
 */
export function invoiceMoney(sale) {
    const at = sale.exchange_rate ?? rate();
    const onItems = Math.round((sale.items ?? []).reduce((all, i) => all + Number(i.discount ?? 0), 0) * 100) / 100;
    const off = { onItems, onAll: Math.round((Number(sale.discount ?? 0) - onItems) * 100) / 100 }; // the discounts of single items, and the rest
    if (!sale.in_riel) return { ...off, text: usd, total: usd(sale.total), other: khr(sale.total, at), rounding: 0 };
    const exact = (value) => Math.round(Number(value ?? 0) * at);
    const sum = sale.items ? sale.items.reduce((all, i) => all + exact(i.line_total) - exact(i.discount), 0) - exact(off.onAll) : 0;
    return { ...off, text: (value) => riel(exact(value)), total: khr(sale.total, at), other: '', rounding: sale.items ? toRiel(sale.total, at) - sum : 0 };
}

/** Change for cash paid in dollars and riel. Negative means still short. */
export function changeFor(total, usdIn, khrIn, at = rate()) {
    const due = Number(usdIn || 0) + Number(khrIn || 0) / at - Number(total);
    // Up to 50 riel either way is only rounding.
    if (Math.abs(due * at) <= 50.01) return { usd: 0, dollars: 0, riel: 0 };
    const cents = Math.round(due * 100);
    const dollars = cents > 0 ? Math.floor(cents / 100) : 0;
    return { usd: cents / 100, dollars, riel: toRiel(cents / 100 - dollars, at) };
}

const pad = (n) => String(n).padStart(2, '0');

/** YYYY-MM-DD in the browser's own time zone, for date inputs and the API. */
export const isoDay = (date = new Date()) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

export const daysAgo = (n) => {
    const d = new Date();
    d.setDate(d.getDate() - n);
    return isoDay(d);
};

export const dateTime = (value) => {
    const d = new Date(value);
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

/** "2026-12-29" -> "29/12" */
export const shortDay = (iso) => iso.split('-').slice(1).reverse().join('/');

export const CHANNELS = { shop: 'នៅហាង', facebook: 'Facebook', telegram: 'Telegram', tiktok: 'TikTok', phone: 'ទូរស័ព្ទ', website: 'Website' };
/** Ways money is received (same keys as Sale::PAYMENTS). */
export const PAYMENTS = { cash: 'សាច់ប្រាក់', aba: 'KHQR ABA', acleda: 'KHQR AC' };
/** The setting that says whether the shop has a KHQR code at this bank (same as Khqr::BANKS). */
export const KHQR_SETTINGS = { aba: 'shop_khqr', acleda: 'shop_khqr_acleda' };

export function paymentText(sale) {
    if (sale.payment_method === 'cod') return 'បង់ពេលទទួលទំនិញ';
    if (sale.status === 'unpaid') return STATUSES.unpaid;
    return PAYMENTS[sale.payment_method] ?? 'KHQR';
}
export const STATUSES = { paid: 'បង់រួច', unpaid: 'មិនទាន់បង់', cancelled: 'បោះបង់' };

/** Whether money is in riel, for cash and for KHQR: what a payment window starts with. */
export const startRiel = () => ({ cash: false, khqr: true });
export const rielKind = (method) => (KHQR_SETTINGS[method] ? 'khqr' : 'cash');

/** Orders from the website (same keys as Order::AREAS). */
export const ORDER_STATUSES = { new: 'ថ្មី', done: 'ទទួលហើយ', cancelled: 'បោះបង់' };
export const AREAS = { siem_reap: 'ក្នុងសៀមរាប', province: 'តាមខេត្ត' };
/** Same as Order::COURIERS. */
export const COURIERS = { jt: 'J&T', vireak: 'វីរៈប៊ុនថាំ' };
/** "ក្នុងសៀមរាប · Grab 3.2 km", "តាមខេត្ត · J&T" */
export function deliveryText(order) {
    const by = order.delivery === 'grab' ? `Grab${order.distance_km == null ? '' : ` ${order.distance_km} km`}` : COURIERS[order.delivery];
    return AREAS[order.area] + (by ? ` · ${by}` : '');
}
export const mapUrl = (order) => (order.latitude == null ? null : `https://www.google.com/maps?q=${order.latitude},${order.longitude}`);
/** By the code on the website, or with the shop in Telegram while the website has none. */
export const orderPayment = (order) => (order.payment === 'telegram' ? 'ជាមួយហាងតាម Telegram' : 'KHQR');

export const MOVEMENTS = { in: 'ទំនិញចូល', adjust: 'កែតម្រូវ', sale: 'លក់ចេញ', cancel: 'បោះបង់ការលក់' };
export const ICONS = { necklace: 'ខ្សែក', bracelet: 'ខ្សែដៃ', ring: 'ចិញ្ចៀន', earrings: 'ក្រវិល', watch: 'នាឡិកា', glasses: 'វ៉ែនតា', bag: 'កាបូប', hat: 'មួក', belt: 'ខ្សែក្រវាត់', clip: 'ដង្កៀប', keychain: 'បន្តោងសោរ', socks: 'ស្រោមជើង', cream: 'គ្រឿងសម្អាង', toy: 'តុក្កតា', other: 'ផ្សេងៗ' };

export const ROLES = { owner: 'ម្ចាស់ហាង', staff: 'អ្នកលក់' };

/** What can be ticked for a staff account (same keys as User::PERMISSIONS). */
export const PERMISSIONS = [
    ['ការលក់', { payment_edit: ['កែវិធីបង់ប្រាក់', 'ឧ. ប្ដូរសាច់ប្រាក់ទៅ KHQR លើវិក្កយបត្របង់រួច'], sales_cancel: ['បោះបង់ការលក់', 'ទំនិញចូលស្តុកវិញ'] }],
    ['អតិថិជន', { customers_edit: ['កែព័ត៌មានអតិថិជន'], customers_delete: ['លុបអតិថិជន'] }],
    ['ទំនិញ', { products: ['បន្ថែម កែ និងលុបទំនិញ', 'រួមទាំងតម្លៃលក់ រូបភាព និងប្រភេទ'], stock: ['កែស្តុក', 'និងមើលប្រវត្តិស្តុក'] }],
    ['លុយ និងហាង', { reports: ['ផ្ទាំងគ្រប់គ្រង និងរបាយការណ៍', 'ឃើញចំណូលរបស់ហាង'], cost: ['ឃើញថ្លៃដើម និងចំណេញ'], expenses: ['កត់ត្រាចំណាយ', 'បន្ថែម កែ និងលុបចំណាយរបស់ហាង'], settings: ['កែព័ត៌មានហាង', 'លេខទូរស័ព្ទ អាសយដ្ឋាន អត្រាប្ដូរប្រាក់'] }],
];
