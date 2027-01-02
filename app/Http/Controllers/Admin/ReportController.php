<?php

namespace App\Http\Controllers\Admin;

use App\Exports\SalesReport;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Revenue counts every sale that is not cancelled, including unpaid ones;
 * money still owed is reported separately. Profit is revenue minus cost. What the shop
 * spent (expenses) comes off the revenue only, as «left»: buying goods may be written down
 * there too, and their cost is already out of the profit.
 */
class ReportController extends Controller
{
    public function dashboard(): JsonResponse
    {
        $today = today();

        return response()->json([
            'today' => $this->withExpenses($this->totals($today, $today), $today, $today),
            'yesterday' => $this->totals($today->copy()->subDay(), $today->copy()->subDay()),
            'owed' => (float) Sale::where('status', 'unpaid')->sum('total'),
            'owed_count' => Sale::where('status', 'unpaid')->count(),
            'daily' => $this->daily($today->copy()->subDays(13), $today),
            'low_stock_count' => Product::whereColumn('stock', '<=', 'low_stock')->count(),
            'low_stock' => Product::query()->with('category:id,name,icon')->whereColumn('stock', '<=', 'low_stock')
                ->orderBy('stock')->limit(6)->get(['id', 'category_id', 'name', 'sku', 'stock', 'low_stock', 'images']),
            'recent' => Sale::query()->with('customer:id,name')->orderByDesc('sold_at')->orderByDesc('id')->limit(6)->get(),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->report(...$this->range($request), by: $this->by($request), products: 20, expenses: 5));
    }

    /** The invoices behind one line of the best sellers, newest first. */
    public function product(Request $request): JsonResponse
    {
        $name = $request->validate(['name' => 'required|string|max:255'])['name'];
        $sales = $this->between(Sale::query()->active(), ...$this->range($request))
            ->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')->where('sale_items.product_name', $name)
            ->select(['sales.id', 'sales.invoice_no', 'sales.sold_at', 'sales.status', 'sales.customer_id'])
            ->selectRaw('SUM(sale_items.quantity) as qty, SUM(sale_items.line_total - sale_items.discount) as revenue')
            ->groupBy('sales.id', 'sales.invoice_no', 'sales.sold_at', 'sales.status', 'sales.customer_id')
            ->with('customer:id,name')->withCasts(['qty' => 'integer', 'revenue' => 'float'])
            ->orderByDesc('sales.sold_at')->orderByDesc('sales.id')->get();

        return response()->json(['sales' => $sales, 'qty' => (int) $sales->sum('qty'), 'revenue' => round((float) $sales->sum('revenue'), 2)]);
    }

    /** The same report as an Excel file, with every invoice and product. */
    public function export(Request $request): BinaryFileResponse
    {
        [$from, $to] = $this->range($request);
        $sales = $this->between(Sale::query()->active(), $from, $to)
            ->with(['customer:id,name,phone', 'user:id,name'])->withSum('items as items_count', 'quantity')->withCasts(['items_count' => 'integer'])
            ->orderBy('sold_at')->orderBy('id')->get();
        $withoutCost = $this->between(SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', '!=', 'cancelled')->where('sale_items.unit_cost', 0), $from, $to)
            ->distinct()->count('sale_items.product_name');

        $file = tempnam(sys_get_temp_dir(), 'report');
        (new SalesReport($this->report($from, $to, $this->by($request)) + ['without_cost' => $withoutCost], $sales, $from, $to,
            $request->user()->allows('cost'), $request->user()->name))->save($file);

        $days = $from->isSameDay($to) ? $from->format('Y-m-d') : "{$from->format('Y-m-d')}_{$to->format('Y-m-d')}";

        return response()->download($file, "muoy-shop-report-{$days}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** @return array{Carbon, Carbon} */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
        ]);
        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to']);
        abort_if($from->diffInDays($to) > 366, 422, 'សូមជ្រើសរយៈពេលមិនលើស 1 ឆ្នាំ');

        return [$from, $to];
    }

    /** The best sellers come first by money or by pieces. */
    private function by(Request $request): string
    {
        return $request->validate(['by' => 'nullable|in:revenue,qty'])['by'] ?? 'revenue';
    }

    /** Pieces, money and profit of the goods sold, best first; what they are grouped by is still to be added. */
    private function sold(Carbon $from, Carbon $to, string $by): Builder
    {
        return $this->between(SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.status', '!=', 'cancelled'), $from, $to)
            ->selectRaw('SUM(sale_items.quantity) as qty, SUM(sale_items.line_total - sale_items.discount) as revenue, SUM(sale_items.line_total - sale_items.discount - sale_items.unit_cost * sale_items.quantity) as profit')
            ->withCasts(['qty' => 'integer', 'revenue' => 'float', 'profit' => 'float'])
            ->orderByDesc($by)->orderByDesc($by === 'qty' ? 'revenue' : 'qty')->orderBy('name');
    }

    private function bestProducts(Carbon $from, Carbon $to, string $by, ?int $limit): Collection
    {
        $rows = $this->sold($from, $to, $by)->selectRaw('sale_items.product_name as name, MAX(sale_items.product_id) as product_id')
            ->groupBy('sale_items.product_name')->when($limit, fn ($q) => $q->limit($limit))->get();
        $photos = $limit ? Product::query()->findMany($rows->pluck('product_id')->filter(), ['id', 'images'])->keyBy('id') : collect();

        return $rows->each(fn ($row) => $row->setAttribute('image', $photos->get($row->product_id)?->images[0] ?? null));
    }

    private function report(Carbon $from, Carbon $to, string $by, ?int $products = null, ?int $expenses = null): array
    {
        $sales = fn () => $this->between(Sale::query()->active(), $from, $to);

        return [
            'by' => $by,
            'totals' => $this->withExpenses($this->totals($from, $to), $from, $to),
            'expenses' => Expense::query()->between($from, $to)->with('user:id,name')
                ->orderByDesc('spent_on')->orderByDesc('id')->when($expenses, fn ($q) => $q->limit($expenses))->get(),
            'daily' => $this->daily($from, $to),
            'channels' => $sales()->selectRaw('channel as name, COUNT(*) as orders, SUM(total) as revenue')
                ->groupBy('channel')->orderByDesc('revenue')->withCasts(['revenue' => 'float'])->get(),
            'payments' => $this->payments($from, $to),
            'products' => $this->bestProducts($from, $to, $by, $products),
            'categories' => $this->sold($from, $to, $by)
                ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')->leftJoin('categories', 'categories.id', '=', 'products.category_id')
                ->selectRaw("COALESCE(categories.name, 'ទំនិញដែលបានលុប') as name")->groupBy('categories.id', 'categories.name')->get(),
        ];
    }

    /**
     * Money by where it went: cash, KHQR at ABA or ACLEDA, still owed. "other" only holds
     * sales whose method is no longer offered, so the parts always add up to revenue.
     */
    private function payments(Carbon $from, Carbon $to): array
    {
        $result = array_fill_keys([...Sale::PAYMENTS, 'unpaid', 'other'], ['orders' => 0, 'revenue' => 0.0]);

        $rows = $this->between(Sale::query()->active(), $from, $to)
            ->selectRaw('status, payment_method, COUNT(*) as orders, SUM(total) as revenue')
            ->groupBy('status', 'payment_method')->toBase()->get();

        foreach ($rows as $row) {
            $key = match (true) {
                $row->status === 'unpaid' => 'unpaid',
                in_array($row->payment_method, Sale::PAYMENTS, true) => $row->payment_method,
                default => 'other',
            };
            $result[$key]['orders'] += (int) $row->orders;
            $result[$key]['revenue'] = round($result[$key]['revenue'] + (float) $row->revenue, 2);
        }

        return $result;
    }

    private function between(Builder $query, Carbon $from, Carbon $to): Builder
    {
        return $query->whereBetween('sales.sold_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);
    }

    private function totals(Carbon $from, Carbon $to): array
    {
        $row = $this->between(Sale::query()->active(), $from, $to)
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(total), 0) as revenue, COALESCE(SUM(total - cost_total), 0) as profit, COALESCE(SUM(discount), 0) as discount')
            ->toBase()->first();

        return [
            'orders' => (int) $row->orders,
            'revenue' => round((float) $row->revenue, 2),
            'discount' => round((float) $row->discount, 2),
        ] + (auth()->user()->allows('cost') ? ['profit' => round((float) $row->profit, 2)] : []);
    }

    /** What was spent in these days, and what is left of the revenue. */
    private function withExpenses(array $totals, Carbon $from, Carbon $to): array
    {
        $row = Expense::query()->between($from, $to)->selectRaw('COUNT(*) as number, COALESCE(SUM(amount), 0) as spent')->toBase()->first();
        $spent = round((float) $row->spent, 2);

        return $totals + ['expenses' => $spent, 'expenses_count' => (int) $row->number, 'left' => round($totals['revenue'] - $spent, 2)];
    }

    /** One row per day, with zero for days without sales. */
    private function daily(Carbon $from, Carbon $to): array
    {
        $rows = $this->between(Sale::query()->active(), $from, $to)
            ->selectRaw("DATE(sold_at) as day, COUNT(*) as orders, SUM(total) as revenue,
                SUM(CASE WHEN status = 'paid' AND payment_method = 'cash' THEN total ELSE 0 END) as cash,
                SUM(CASE WHEN status = 'paid' AND payment_method = 'aba' THEN total ELSE 0 END) as aba,
                SUM(CASE WHEN status = 'paid' AND payment_method = 'acleda' THEN total ELSE 0 END) as acleda,
                SUM(CASE WHEN status = 'unpaid' THEN total ELSE 0 END) as unpaid")
            ->groupByRaw('DATE(sold_at)')->toBase()->get()->keyBy('day');
        $spent = Expense::query()->between($from, $to)->selectRaw('spent_on, SUM(amount) as spent')->groupBy('spent_on')->toBase()->pluck('spent', 'spent_on');

        return collect(CarbonPeriod::create($from, $to))->map(function ($date) use ($rows, $spent) {
            $row = $rows->get($date->format('Y-m-d'));

            return [
                'date' => $date->format('Y-m-d'),
                'orders' => (int) ($row->orders ?? 0),
                'revenue' => round((float) ($row->revenue ?? 0), 2),
                'cash' => round((float) ($row->cash ?? 0), 2),
                'aba' => round((float) ($row->aba ?? 0), 2),
                'acleda' => round((float) ($row->acleda ?? 0), 2),
                'unpaid' => round((float) ($row->unpaid ?? 0), 2),
                'expenses' => round((float) ($spent[$date->format('Y-m-d')] ?? 0), 2),
            ];
        })->values()->all();
    }
}
