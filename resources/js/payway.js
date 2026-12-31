import { computed } from 'vue';
import { shop } from './store';

/**
 * Names, texts and logos follow ABA's Merchant Integration Guideline 2.11: official files, unchanged,
 * at least 20px high and 4px apart in a row, 40px beside a label. The keys are PayWay's own names.
 */
export const PAYWAY = {
    abapay_khqr: { title: 'ABA KHQR', text: 'Scan to pay with any banking app', icon: 'abapay_khqr.svg', chips: [['aba', 'ABA'], ['khqr', 'KHQR']] },
    cards: {
        title: 'Credit/Debit Card',
        logos: [['visa-blue', 'Visa'], ['mastercard-black', 'Mastercard'], ['unionpay-small', 'UnionPay'], ['jcb-small', 'JCB']],
        chips: [['visa', 'Visa'], ['mastercard', 'Mastercard'], ['unionpay', 'UnionPay'], ['jcb', 'JCB']],
    },
    alipay: { title: 'Alipay', text: 'Scan to pay with Alipay', icon: 'alipay.png', chips: [['alipay', 'Alipay']] },
    wechat: { title: 'WeChat', text: 'Scan to pay with WeChat', icon: 'wechat.png', chips: [['wechat', 'WeChat']] },
};

/** Whether customers choose how to pay in the cart. Otherwise they pay the shop in Telegram. */
export const payOnWebsite = computed(() => shop.settings.pay_on_website === '1');

/** Only what ABA has approved for this shop, ticked by the owner in the settings. */
export const paywayMethods = computed(() => {
    const on = (shop.settings.payway_methods ?? '').split(',');
    return payOnWebsite.value && shop.settings.payway_link ? Object.keys(PAYWAY).filter((k) => on.includes(k)) : [];
});
