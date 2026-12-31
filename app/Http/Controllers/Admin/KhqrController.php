<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Khqr;
use App\Support\KhqrCard;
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

        return self::card(Khqr::forAmount(round((float) $data['amount'], 2), $data['bank'] ?? 'aba', $data['currency'] ?? null));
    }

    public static function card(?array $khqr): Response
    {
        abort_if($khqr === null, 404);

        return response(KhqrCard::png($khqr), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }
}
