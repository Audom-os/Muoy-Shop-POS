<?php

namespace App\Http\Controllers;

use App\Support\LiveStamp;
use Illuminate\Http\JsonResponse;

/**
 * Asked by pages that someone is working on, so the CDN answers most of them. No session, no cookies.
 * They ask the server for orders and lists only when a stamp is another one than before. Nobody may ask this all day: see Push.
 */
class LiveController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['app' => LiveStamp::app(), 'shop' => LiveStamp::shop(), 'admin' => LiveStamp::admin(), 'orders' => LiveStamp::orders()])
            ->header('Cache-Control', 'public, max-age=0, s-maxage=10');
    }
}
