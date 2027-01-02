<?php

namespace App\Http\Controllers;

use App\Support\LiveStamp;
use Illuminate\Http\JsonResponse;

/**
 * Asked three times a minute by every open page and phone, so the CDN answers most of them. No session, no cookies.
 * They ask the server for orders and lists only when a stamp is another one than before: that saves most of its memory and time.
 */
class LiveController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['app' => LiveStamp::app(), 'shop' => LiveStamp::shop(), 'admin' => LiveStamp::admin(), 'orders' => LiveStamp::orders()])
            ->header('Cache-Control', 'public, max-age=0, s-maxage=10');
    }
}
