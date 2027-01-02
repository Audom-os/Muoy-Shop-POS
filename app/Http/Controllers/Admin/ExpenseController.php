<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class ExpenseController extends Controller
{
    /** The expenses of these days, and what they come to. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
        ]);
        $expenses = Expense::query()->between(Carbon::parse($data['from']), Carbon::parse($data['to']));

        return response()->json(['sum' => round((float) $expenses->clone()->sum('amount'), 2)]
            + $expenses->with('user:id,name')->orderByDesc('spent_on')->orderByDesc('id')->paginate(50)->toArray());
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(Expense::create($this->validated($request) + ['user_id' => $request->user()->id]), 201);
    }

    public function update(Request $request, Expense $expense): JsonResponse
    {
        $expense->update($this->validated($request, $expense));

        return response()->json($expense);
    }

    public function destroy(Expense $expense): Response
    {
        $expense->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?Expense $expense = null): array
    {
        $riel = $request->input('currency') === 'khr';
        $data = $request->validate([
            'currency' => 'required|in:usd,khr',
            'amount' => $riel ? 'required|integer|between:100,4000000000' : 'required|numeric|decimal:0,2|between:0.01,1000000',
            'spent_on' => 'required|date_format:Y-m-d|before_or_equal:today',
            'note' => 'nullable|string|max:500',
        ], [
            'amount.*' => 'សូមដាក់ចំនួនប្រាក់ឱ្យត្រឹមត្រូវ',
            'spent_on.before_or_equal' => 'ថ្ងៃចំណាយមិនអាចនៅថ្ងៃមុខទេ',
        ]);
        $money = ['amount' => $data['amount'], 'riel' => null];
        if ($riel) {
            $money = ['riel' => (int) $data['amount'], 'amount' => round($data['amount'] / max(1, (int) Setting::values()['exchange_rate']), 2)];
            // Only the note was corrected: the dollars stay at the rate of that day.
            if ($expense?->riel === $money['riel']) {
                $money['amount'] = $expense->amount;
            }
        }

        return $money + ['spent_on' => $data['spent_on'], 'note' => $data['note'] ?? null];
    }
}
