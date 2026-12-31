<?php

namespace App\Http\Controllers;

use App\Support\LiveStamp;
use Illuminate\Http\JsonResponse;

/** Asked every half minute by every open page, so the CDN answers most of them. No session, no cookies. */
class LiveController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['app' => LiveStamp::app(), 'shop' => LiveStamp::shop()])
            ->header('Cache-Control', 'public, max-age=0, s-maxage=10');
    }
}
