<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Support\Numbering;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sample products and sales for trying the app out.
 * Remove everything again with: php artisan migrate:fresh --seed
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Product::exists()) {
            throw new RuntimeException('មានទំនិញរួចហើយ — មិនបញ្ចូលទិន្នន័យសាកល្បងទេ (products already exist).');
        }

        mt_srand(12);
        DB::transaction(function () {
            $ids = Category::pluck('id', 'icon');
            // icon, name, cost, price, sale price, stock, featured
            $rows = [
                ['necklace', 'ខ្សែកប្រាក់ S925 រាងបេះដូង', 6, 14.5, null, 18, true],
                ['necklace', 'ខ្សែកច្រវាក់ដែកអ៊ីណុក', 3.5, 9, 7, 25, false],
                ['necklace', 'ខ្សែកគុជខ្យង', 7, 18, null, 9, true],
                ['bracelet', 'ខ្សែដៃអង្កាំថ្មធម្មជាតិ', 2, 6, null, 30, false],
                ['bracelet', 'ខ្សែដៃស្បែកត្បាញ', 2.5, 7.5, 5.5, 22, true],
                ['ring', 'ចិញ្ចៀនគូស្នេហ៍ កែទំហំបាន', 3, 8, null, 15, false],
                ['ring', 'ចិញ្ចៀនប្រាក់ត្បូងស', 5, 13, null, 11, true],
                ['earrings', 'ក្រវិលកងមូលពណ៌មាស', 1.5, 5, null, 40, false],
                ['earrings', 'ក្រវិលគុជតូច', 1.8, 5.5, 4, 35, true],
                ['watch', 'នាឡិកាខ្សែស្បែក បុរាណ', 12, 28, null, 10, true],
                ['watch', 'នាឡិកាស្ត្រី ខ្សែដែក', 14, 32, 27, 9, false],
                ['glasses', 'វ៉ែនតាការពារពន្លឺថ្ងៃ UV400', 4, 11, null, 20, true],
                ['glasses', 'វ៉ែនតាកញ្ចក់ថ្លា', 3, 8.5, null, 16, false],
                ['bag', 'កាបូបស្ពាយក្រណាត់', 5, 12, null, 14, true],
                ['bag', 'កាបូបលុយស្បែកតូច', 6, 15, 12, 12, false],
                ['hat', 'មួកកាតិបពណ៌ខ្មៅ', 3, 8, null, 24, false],
            ];
            $products = [];
            foreach ($rows as [$icon, $name, $cost, $price, $sale, $stock, $featured]) {
                $product = Product::create([
                    'category_id' => $ids[$icon], 'name' => $name, 'cost' => $cost, 'price' => $price,
                    'sale_price' => $sale, 'low_stock' => 3, 'images' => [], 'is_visible' => true, 'is_featured' => $featured,
                    'description' => 'ទំនិញគំរូសម្រាប់សាកល្បង។ សូមកែឈ្មោះ តម្លៃ និងដាក់រូបពិតរបស់អ្នក។',
                ]);
                $product->update(['sku' => sprintf('MS%04d', $product->id)]);
                $product->moveStock($stock, 'in', 'ស្តុកដំបូង');
                $products[] = $product;
            }

            $customers = [];
            foreach (['អតិថិជនគំរូ ក', 'អតិថិជនគំរូ ខ', 'អតិថិជនគំរូ គ'] as $i => $name) {
                $customers[] = Customer::create(['name' => $name, 'phone' => '000 000 00'.($i + 1)]);
            }

            for ($day = 13; $day >= 0; $day--) {
                for ($n = mt_rand(1, 3); $n > 0; $n--) {
                    $this->sale($products, $customers, $day, $n);
                }
            }
        });
    }

    private function sale(array $products, array $customers, int $day, int $n): void
    {
        $lines = [];
        foreach ((array) array_rand($products, mt_rand(1, 2)) as $key) {
            $product = $products[$key];
            $qty = min(mt_rand(1, 2), $product->stock);
            if ($qty > 0) {
                $lines[$key] = [
                    'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => $qty,
                    'unit_price' => $product->sellingPrice(), 'unit_cost' => $product->cost,
                    'line_total' => $product->sellingPrice() * $qty,
                ];
            }
        }
        if (! $lines) {
            return;
        }

        $total = array_sum(array_column($lines, 'line_total'));
        $soldAt = $day === 0 ? now()->subMinutes($n * 3) : now()->subDays($day)->setTime(17 - $n * 2, mt_rand(0, 59));
        $sale = Sale::create([
            'customer_id' => mt_rand(0, 1) ? $customers[array_rand($customers)]->id : null,
            'channel' => Sale::CHANNELS[mt_rand(0, 4)],
            'payment_method' => Sale::PAYMENTS[mt_rand(0, 2)],
            'status' => mt_rand(1, 7) === 1 ? 'unpaid' : 'paid',
            'subtotal' => $total, 'discount' => 0, 'total' => $total,
            'cost_total' => array_sum(array_map(fn ($l) => $l['unit_cost'] * $l['quantity'], $lines)),
            'sold_at' => $soldAt,
        ]);
        $sale->update(['invoice_no' => Numbering::next('INV', 'sales', 'invoice_no')]);
        $sale->items()->createMany(array_values($lines));
        foreach ($lines as $key => $line) {
            $products[$key]->moveStock(-$line['quantity'], 'sale', $sale->invoice_no);
        }
    }
}
