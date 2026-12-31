<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Khqr;
use App\Support\KhqrCard;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The shop's KHQR card with an amount in it, for a customer at the till. */
class KhqrController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate(['amount' => 'required|numeric|between:0.01,9999999']); // in dollars
        $khqr = Khqr::forAmount(round((float) $data['amount'], 2));
        abort_if($khqr === null, 404);

        return response(KhqrCard::png($khqr), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }
}
