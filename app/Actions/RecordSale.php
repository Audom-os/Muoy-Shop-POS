<?php

namespace App\Actions;

use App\Models\BankPayment;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Setting;
use App\Support\Numbering;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Writes one sale: totals, customer, invoice number and stock, all or nothing. $data has been validated. */
class RecordSale
{
    public function __invoke(array $data, ?int $userId): Sale
    {
        return DB::transaction(function () use ($data, $userId) {
            // Lock in id order so two sales at once cannot deadlock or lose count.
            $products = Product::query()->whereIn('id', array_column($data['items'], 'product_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $lines = array_map(function (array $item) use ($products) {
                $product = $products[$item['product_id']] ?? null; // deleted while the POS had no Internet
                $price = round((float) $item['unit_price'], 2);
                $free = min((int) ($item['free_quantity'] ?? 0), (int) $item['quantity']);

                return [
                    'product_id' => $product?->id,
                    'product_name' => $product->name ?? $item['name'] ?? 'ទំនិញដែលបានលុប',
                    'unit_price' => $price,
                    'unit_cost' => $product->cost ?? 0,
                    'quantity' => (int) $item['quantity'],
                    'free_quantity' => $free, // of the quantity
                    'line_total' => round($price * ($item['quantity'] - $free), 2),
                    'discount' => round((float) ($item['discount'] ?? 0), 2), // part of the discount of the sale
                ];
            }, $data['items']);

            $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
            $discount = round((float) ($data['discount'] ?? 0), 2);
            $onItems = round(array_sum(array_column($lines, 'discount')), 2);
            if ($discount > $subtotal || $onItems > $discount || array_filter($lines, fn ($l) => $l['discount'] > $l['line_total'])) {
                throw ValidationException::withMessages(['discount' => 'បញ្ចុះតម្លៃមិនអាចលើសតម្លៃសរុបទេ']);
            }

            $total = round($subtotal - $discount, 2);
            $at = match (true) {
                isset($data['ago']) => now()->subSeconds($data['ago']),
                empty($data['sold_on']) => now(),
                default => Carbon::parse($data['sold_on'])->setTimeFrom(now()),
            };
            $rate = (int) ($data['exchange_rate'] ?? Setting::values()['exchange_rate']);
            $cash = $this->cashReceived($data, $total, $rate);
            // Cash says it by itself: only riel was handed over.
            $riel = $data['status'] === 'paid' && ($cash ? $cash['received_khr'] > 0 && $cash['received_usd'] == 0 : (bool) ($data['in_riel'] ?? false));

            $sale = Sale::create($cash + ['in_riel' => $riel, 'exchange_rate' => $riel ? $rate : null] + [
                'client_key' => $data['client_key'] ?? null,
                'offline_no' => $data['offline_no'] ?? null,
                'invoice_no' => Numbering::next('INV', 'sales', 'invoice_no'),
                'customer_id' => $this->customer($data)?->id,
                'user_id' => $userId,
                'channel' => $data['channel'],
                'payment_method' => $data['payment_method'],
                'status' => $data['status'],
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'cost_total' => round(array_sum(array_map(fn ($l) => $l['unit_cost'] * $l['quantity'], $lines)), 2),
                'note' => $data['note'] ?? null,
                'sold_at' => $at,
            ]);
            $sale->items()->createMany($lines);
            if ($data['payment_method'] === 'aba' && $data['status'] === 'paid') {
                // An order was paid with its delivery fee, and perhaps hours ago.
                $late = ($data['ago'] ?? 0) > 60; // then only money from around the sale can be its own
                BankPayment::claim($sale, $data['asked'] ?? $total, $data['bank_payment_id'] ?? null, isset($data['asked']) ? now()->subDay() : $at->copy()->subMinutes(BankPayment::MINUTES), $late ? $at->copy()->addMinutes(2) : null);
            }

            foreach ($lines as $line) {
                ($products[$line['product_id']] ?? null)?->moveStock(-$line['quantity'], 'sale', $sale->invoice_no, (bool) ($data['below_zero'] ?? false));
            }

            return $sale;
        });
    }

    /** Check the cash covers the total. Returns the columns to store, or nothing. */
    private function cashReceived(array $data, float $total, int $rate): array
    {
        $usd = $data['received_usd'] ?? null;
        $khr = $data['received_khr'] ?? null;
        if (($usd === null && $khr === null) || $data['status'] !== 'paid' || $data['payment_method'] !== 'cash') {
            return [];
        }

        // Riel is rounded to 100 at the till, so up to 50 riel short is still paid in full.
        if ((float) $usd * $rate + (int) $khr < $total * $rate - 50.01) {
            throw ValidationException::withMessages(['received_usd' => 'ប្រាក់ទទួលមិនគ្រប់ចំនួនទេ']);
        }

        return ['received_usd' => (float) $usd, 'received_khr' => (int) $khr, 'exchange_rate' => $rate];
    }

    private function customer(array $data): ?Customer
    {
        if (! empty($data['customer_id']) && $customer = Customer::find($data['customer_id'])) {
            return $customer;
        }

        $name = trim($data['customer_name'] ?? '');
        $phone = trim($data['customer_phone'] ?? '');

        if ($phone !== '') {
            $customer = Customer::firstOrCreate(['phone' => $phone], ['name' => $name ?: $phone]);
            if (! $customer->address && ! empty($data['customer_address'])) {
                $customer->update(['address' => $data['customer_address']]);
            }

            return $customer;
        }

        return $name === '' ? null : Customer::create(['name' => $name]);
    }
}
