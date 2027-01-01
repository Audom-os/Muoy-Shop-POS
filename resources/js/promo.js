/** What a promotion gives, in words. Used as its name until the shop writes another one. */
export const promoText = (p) => (p.percent_off != null && p.percent_off !== '' ? `បញ្ចុះ ${p.percent_off}%` : `ទិញ ${p.buy} ថែម ${p.free}`);

/**
 * Who has a discount of their own pays the usual prices less that discount; promotions are for everybody else.
 * An item in a cart knows both: `selling` with its promotion in `offer`, and `usual` without. `price` and `promo` are what counts now.
 */
export function priceItems(items, ownDiscount) {
    for (const item of items) {
        // In the cart since before there were two prices.
        if (item.selling === undefined) Object.assign(item, { selling: item.price, usual: item.price, offer: item.promo ?? null });
        item.price = ownDiscount ? item.usual : item.selling;
        item.promo = ownDiscount ? null : item.offer;
    }
}

/**
 * "Buy X, get Y free" counts the pieces of one category that are on the same promotion, whatever the items; the cheapest ones are free.
 * App\Support\FreePieces counts the same way. Returns the free pieces by id, and how many more would be free now, by the id of
 * the last item of its category in the cart.
 */
export function freePieces(items) {
    const groups = new Map();
    for (const item of items) {
        if (!item.promo?.free) continue;
        const key = `${item.promo.name}|${item.category ?? `item ${item.family}`}`; // a draft from before categories were counted has none
        groups.set(key, [...(groups.get(key) ?? []), item]);
    }
    const free = new Map();
    const more = new Map();
    for (const lines of groups.values()) {
        const { buy, free: get } = lines[0].promo;
        const pieces = lines.reduce((n, i) => n + i.quantity, 0);
        const over = pieces % (buy + get);
        let left = Math.floor(pieces / (buy + get)) * get + Math.max(0, over - buy);
        if (over >= buy) more.set(lines.at(-1).id, buy + get - over);
        for (const item of lines.sort((a, b) => a.price - b.price || a.id - b.id)) {
            const n = Math.min(left, item.quantity);
            free.set(item.id, n);
            left -= n;
        }
    }
    return { free, more };
}
