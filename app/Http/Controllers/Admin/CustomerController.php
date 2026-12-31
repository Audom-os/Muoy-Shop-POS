<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = $request->validate(['search' => 'nullable|string|max:100'])['search'] ?? null;

        return response()->json(
            Customer::query()
                ->withCount(['sales' => fn ($q) => $q->active()])
                ->withSum(['sales as spent' => fn ($q) => $q->where('status', 'paid')], 'total')
                ->withSum(['sales as owed' => fn ($q) => $q->where('status', 'unpaid')], 'total')
                ->withCasts(['spent' => 'float', 'owed' => 'float']) // MySQL and TiDB return sums as text
                ->when($search, fn ($q) => $q->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))
                ->latest('id')->paginate(24)
        );
    }

    /** The customer with a discount who has exactly this name and phone number, or nothing. */
    public function match(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'phone' => 'required|string|max:30']);

        return response()->json(['customer' => Customer::withDiscount($data['name'], $data['phone'])]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(Customer::create($this->validated($request)), 201);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $customer->update($this->validated($request, $customer));

        return response()->json($customer);
    }

    public function destroy(Customer $customer): Response
    {
        $customer->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'phone' => ['nullable', 'string', 'max:30', Rule::unique('customers')->ignore($customer)],
            'address' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:255',
            'discount' => 'nullable|numeric|between:0,100', // percent
        ]);
        // Anyone at the till may add a customer, but a discount is money.
        if ($request->user()->allows('customers_edit') && $request->has('discount')) {
            $data['discount'] ??= 0;
        } else {
            unset($data['discount']);
        }

        return $data;
    }
}
