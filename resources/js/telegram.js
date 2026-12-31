import { deliveryText, mapUrl, usd } from './format';
import { shop } from './store';

const MAX_LINES = 12; // a longer text can be too much for a t.me link

/** Opens a chat with the customer, by phone number, with the text already typed. */
export function telegramTo(phone, text) {
    const number = phone.replace(/^0/, '855').replace(/^\+/, '');
    return `https://t.me/+${number}?text=${encodeURIComponent(text)}`;
}

/** Opens the shop's Telegram chat with the order already typed. */
export function telegramOrder(order) {
    const chat = shop.settings.telegram;
    if (!chat || !order) return null;
    const more = order.items.length - MAX_LINES;
    const text = [
        `សួស្ដី! ខ្ញុំចង់បញ្ជាទិញ ${order.order_no}`,
        ...order.items.slice(0, MAX_LINES).map((i) => `• ${i.product_name} × ${i.quantity}${i.free_quantity ? ` (ថែម ${i.free_quantity})` : ''} = ${usd(i.line_total)}`),
        ...(more > 0 ? [`… និង ${more} មុខទៀត`] : []),
        ...(order.discount ? [`បញ្ចុះតម្លៃ ${order.discount_percent}% -${usd(order.discount)}`] : []),
        ...(order.delivery_fee ? [`ថ្លៃដឹក ${usd(order.delivery_fee)}`] : []),
        `សរុប ${usd(order.total)}`,
        '',
        `${order.name} · ${order.phone}`,
        `ដឹកទៅ ${deliveryText(order)}៖ ${order.address}`,
        ...(mapUrl(order) ? [mapUrl(order)] : []),
        ...(order.note ? [`ចំណាំ៖ ${order.note}`] : []),
    ].join('\n');
    return `${chat}${chat.includes('?') ? '&' : '?'}text=${encodeURIComponent(text)}`;
}
