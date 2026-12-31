<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BankPayment;
use App\Models\Order;
use App\Support\BankGroup;
use App\Support\Khqr;
use App\Support\KhqrCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The shop's KHQR card of one bank with an amount in it, for a customer at the till. */
class KhqrController extends Controller
{
    /** Which code, and what it asks for. */
    public const CHOICE = ['bank' => 'sometimes|in:aba,acleda', 'currency' => 'sometimes|in:'.Khqr::DOLLAR.','.Khqr::RIEL];

    public function __invoke(Request $request): Response
    {
        $data = $request->validate(['amount' => 'required|numeric|between:0.01,9999999'] + self::CHOICE); // in dollars

        return self::card(Khqr::forAmount(round((float) $data['amount'], 2), $data['bank'] ?? 'aba', $data['currency'] ?? Khqr::RIEL));
    }

    /**
     * Has the money for the ABA code on the screen arrived? The till asks every two seconds.
     * waited: for how many seconds the code has been there. Money from before it was shown is only mentioned,
     * and so is money that a customer of the website may have sent: the cashier knows who is standing there.
     */
    public function payment(Request $request): JsonResponse
    {
        $data = $request->validate(['amount' => 'required|numeric|between:0.01,9999999', 'in_riel' => 'sometimes|boolean', 'waited' => 'required|integer|min:0']);
        if (! BankGroup::ready()) {
            return response()->json(['watching' => false]);
        }
        $amount = round((float) $data['amount'], 2);
        $money = BankPayment::asked($amount, $request->boolean('in_riel'));
        BankGroup::tillWaits($money);
        $shown = now()->subSeconds(min($data['waited'], 3600) + 2);
        $free = BankPayment::query()->free($amount, $request->boolean('in_riel'))
            ->where('paid_at', '>=', $shown->copy()->subMinutes(BankPayment::MINUTES))->get(['id', 'currency', 'amount', 'payer', 'paid_at']);

        $shown = $shown->startOfSecond();
        $arrived = $free->first(fn ($p) => $p->paid_at >= $shown);
        $website = $arrived && Order::withCodeFor($money)->contains(fn (Order $order) => $order->isBeingPaid());

        return response()->json([
            'watching' => true,
            'payment' => $website ? null : $arrived,
            'earlier' => $website ? $arrived : $free->last(fn ($p) => $p->paid_at < $shown),
            'website' => $website,
        ]);
    }

    public static function card(?array $khqr): Response
    {
        abort_if($khqr === null, 404);

        return response(KhqrCard::png($khqr), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }
}
