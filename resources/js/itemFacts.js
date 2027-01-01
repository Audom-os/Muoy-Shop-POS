import { usd } from './format';

/** What a card says. It stands for every colour of its item: stock together, and the lowest price. priceOf: the price of one colour. */
export function itemFacts(p, priceOf = (c) => c.selling_price) {
    const all = p.colours?.length > 1 ? p.colours : [p];
    const many = all.length > 1;
    const prices = all.map((c) => priceOf(c) ?? 0);
    const costs = all.map((c) => c.cost ?? 0);
    const range = (values) => [...new Set([Math.min(...values), Math.max(...values)])].map(usd).join(' – ');
    const out = all.filter((c) => c.stock <= 0).length;
    const low = all.filter((c) => c.stock <= c.low_stock).length;
    const stock = many ? all.reduce((sum, c) => sum + Math.max(0, c.stock), 0) : p.stock;
    const hidden = all.filter((c) => !c.is_visible).length;
    return {
        all,
        name: many ? p.title : p.name,
        colours: many ? all.length : 0,
        image: p.images?.[0] ?? all.find((c) => c.images?.length)?.images[0],
        price: Math.min(...prices),
        from: many && Math.min(...prices) < Math.max(...prices),
        cost: range(costs),
        hidden: hidden === all.length ? 'លាក់ពី Website' : hidden ? `លាក់ ${hidden} ពណ៌` : '',
        stock: out === all.length ? `អស់ស្តុក${stock < 0 ? ` (${stock})` : ''}` : `${low && !many ? 'ជិតអស់' : 'ស្តុក'} ${stock}`,
        left: out === all.length ? `អស់ស្តុក${stock < 0 ? ` (${stock})` : ''}` : `សល់ ${stock}`,
        some: many && out && out < all.length ? `អស់ ${out} ពណ៌` : '',
        tone: out === all.length ? 'text-bad' : low === all.length ? 'text-warn' : '',
    };
}
