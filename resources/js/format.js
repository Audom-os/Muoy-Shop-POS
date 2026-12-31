import { shop } from './store';

export const usd = (value) => `$${Number(value ?? 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/** Riel, rounded to the nearest 100 because smaller notes are not used. */
export const rate = () => Number(shop.settings.exchange_rate || 4100);
export const toRiel = (value, at = rate()) => Math.round((Number(value ?? 0) * at) / 100) * 100;
export const riel = (amount) => `${Number(amount ?? 0).toLocaleString('en-US')} ៛`;
export const khr = (value, at) => riel(toRiel(value, at));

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
/** Ways money is received. KHQR is one choice, stored as "aba"; older sales can also hold "acleda" (see Sale::KHQR). */
export const PAYMENTS = { cash: 'សាច់ប្រាក់', aba: 'KHQR' };
export const paymentKey = (sale) => (sale.payment_method === 'acleda' ? 'aba' : sale.payment_method);

export function paymentText(sale) {
    if (sale.payment_method === 'cod') return 'បង់ពេលទទួលទំនិញ';
    if (sale.status === 'unpaid') return STATUSES.unpaid;
    return PAYMENTS[paymentKey(sale)] ?? 'KHQR';
}
export const STATUSES = { paid: 'បង់រួច', unpaid: 'មិនទាន់បង់', cancelled: 'បោះបង់' };

/** Orders from the website (same keys as Order::AREAS and Order::PAYMENTS). */
export const ORDER_STATUSES = { new: 'ថ្មី', done: 'ទទួលហើយ', cancelled: 'បោះបង់' };
export const AREAS = { siem_reap: 'ក្នុងសៀមរាប', province: 'តាមខេត្ត' };
/** "ក្នុងសៀមរាប · Grab 3.2 km" */
export const deliveryText = (order) => AREAS[order.area] + (order.delivery === 'grab' ? ` · Grab${order.distance_km == null ? '' : ` ${order.distance_km} km`}` : '');
export const mapUrl = (order) => (order.latitude == null ? null : `https://www.google.com/maps?q=${order.latitude},${order.longitude}`);
export const ORDER_PAYMENTS = {
    abapay_khqr: ['KHQR'],
    cards: ['Credit/Debit Card'],
    alipay: ['Alipay'],
    wechat: ['WeChat'],
    payway: ['KHQR'],
    telegram: ['ជាមួយហាងតាម Telegram'],
    transfer: ['ផ្ទេរតាម KHQR', 'ហាងនឹងផ្ញើ QR ទៅអ្នក បន្ទាប់ពីបញ្ជាក់ការបញ្ជាទិញ'],
    cod: ['បង់ពេលទទួលទំនិញ', 'បង់ប្រាក់ឱ្យអ្នកដឹកជញ្ជូន'],
};
/** Paid on ABA PayWay, not to the shop directly. */
export const isPayway = (payment) => !['telegram', 'transfer', 'cod'].includes(payment);

export const MOVEMENTS = { in: 'ទំនិញចូល', adjust: 'កែតម្រូវ', sale: 'លក់ចេញ', cancel: 'បោះបង់ការលក់' };
export const ICONS = { necklace: 'ខ្សែក', bracelet: 'ខ្សែដៃ', ring: 'ចិញ្ចៀន', earrings: 'ក្រវិល', watch: 'នាឡិកា', glasses: 'វ៉ែនតា', bag: 'កាបូប', hat: 'មួក', belt: 'ខ្សែក្រវាត់', clip: 'ដង្កៀប', keychain: 'បន្តោងសោរ', socks: 'ស្រោមជើង', cream: 'គ្រឿងសម្អាង', toy: 'តុក្កតា', other: 'ផ្សេងៗ' };

export const ROLES = { owner: 'ម្ចាស់ហាង', staff: 'អ្នកលក់' };

/** What can be ticked for a staff account (same keys as User::PERMISSIONS). */
export const PERMISSIONS = [
    ['ការលក់', { payment_edit: ['កែវិធីបង់ប្រាក់', 'ឧ. ប្ដូរសាច់ប្រាក់ទៅ KHQR លើវិក្កយបត្របង់រួច'], sales_cancel: ['បោះបង់ការលក់', 'ទំនិញចូលស្តុកវិញ'] }],
    ['អតិថិជន', { customers_edit: ['កែព័ត៌មានអតិថិជន'], customers_delete: ['លុបអតិថិជន'] }],
    ['ទំនិញ', { products: ['បន្ថែម កែ និងលុបទំនិញ', 'រួមទាំងតម្លៃលក់ រូបភាព និងប្រភេទ'], stock: ['កែស្តុក', 'និងមើលប្រវត្តិស្តុក'] }],
    ['លុយ និងហាង', { reports: ['ផ្ទាំងគ្រប់គ្រង និងរបាយការណ៍', 'ឃើញចំណូលរបស់ហាង'], cost: ['ឃើញថ្លៃដើម និងចំណេញ'], settings: ['កែព័ត៌មានហាង', 'លេខទូរស័ព្ទ អាសយដ្ឋាន អត្រាប្ដូរប្រាក់'] }],
];
