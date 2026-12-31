<?php

namespace App\Support;

/** The columns of an inventory file: how we write them, and what else they may be called when a file comes from somewhere else. */
class InventoryColumns
{
    public const TITLES = [
        'sku' => 'កូដ / Barcode',
        'name' => 'ឈ្មោះទំនិញ',
        'variant' => 'ពណ៌ / ម៉ូដ',
        'category' => 'ប្រភេទ',
        'price' => 'តម្លៃលក់ ($)',
        'sale_price' => 'តម្លៃបញ្ចុះ ($)',
        'cost' => 'ថ្លៃដើម ($)',
        'stock' => 'ស្តុក',
        'low_stock' => 'ប្រាប់ពេលសល់',
        'is_visible' => 'បង្ហាញលើ Website',
    ];

    /** The better name comes first: Zobaze has both BARCODE and SKU, and its SKU is empty. */
    private const ALSO = [
        'sku' => ['barcode', 'code', 'sku', 'កូដ'],
        'name' => ['item_name', 'name', 'product', 'product_name', 'ឈ្មោះ'],
        'variant' => ['variant_name', 'variant', 'colour', 'color', 'ពណ៌'],
        'category' => ['category', 'category_name'],
        'price' => ['price', 'selling_price', 'តម្លៃលក់', 'តម្លៃ'],
        'sale_price' => ['sale_price', 'តម្លៃបញ្ចុះ'],
        'cost' => ['cost_price', 'cost', 'ថ្លៃដើម'],
        'stock' => ['stock', 'quantity', 'qty', 'ចំនួន'],
        'low_stock' => ['low_stock'],
        'is_visible' => ['visible', 'website'],
    ];

    /**
     * Where each column is, when this row is the heading.
     *
     * @return array<string, int>|null null when the name or the price is not there
     */
    public static function find(array $row): ?array
    {
        $places = [];
        foreach ($row as $i => $title) {
            $places[self::key($title)] ??= $i;
        }
        $found = [];
        foreach (self::TITLES as $column => $title) {
            foreach ([$title, ...self::ALSO[$column]] as $name) {
                if (isset($places[self::key($name)])) {
                    $found[$column] = $places[self::key($name)];
                    break;
                }
            }
        }

        return isset($found['name'], $found['price']) ? $found : null;
    }

    /** Khmer is typed with and without spaces, some of them invisible. */
    public static function key(mixed $text): string
    {
        return mb_strtolower(preg_replace('/[\s_\x{200B}-\x{200D}\x{FEFF}]+/u', '', is_scalar($text) ? (string) $text : ''));
    }
}
